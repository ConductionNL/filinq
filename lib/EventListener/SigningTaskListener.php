<?php

/**
 * SigningTaskListener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Bridges OpenRegister's task-sequence events into filinq's typed
 * `Signer*Event` family, and triggers the matching
 * `SigningProviderInterface` invocation when a sequence position linked to a
 * filinq signing-request becomes enabled. Replaces the retired
 * `ApprovalStepListener`: openregister#3302 (flow-approval-consolidation)
 * removed the four `ApprovalStep*Event` classes with no alias, and this
 * listener consumes their published replacements — a committed
 * `TaskTransitionedEvent` to `enabled` (position pending), a committed
 * `TaskTerminalEvent` with state `completed` (approved or rejected by
 * outcome), and `TaskSequenceCompletedEvent` (final approval).
 *
 * This is the ONLY file that touches OpenRegister's task surface, and only
 * inside {@see handle()}: events are routed by class-name string and every
 * value is read through {@see read()}, a dynamic getter call that works for
 * real methods and for the NC `Entity::__call` magic getters alike
 * (`method_exists()` answers false for the latter, which is why it is not
 * the guard here — `is_callable()` is). Everything is reduced to scalars
 * before it reaches {@see SignerEventTranslator}, so filinq loads with
 * OpenRegister older, newer or absent.
 *
 * Ownership: an event belongs to filinq when its anchor object
 * (`task.objectUuid`, or `sequence.anchorObjectUuid`) resolves in the
 * configured signingRequest register/schema. When the binding is not
 * configured (fresh install, schema not yet imported), every event is
 * treated as foreign and skipped — the retired listener's exact behaviour.
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Listener for OR task-sequence events relevant to filinq signing requests.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
 */
class SigningTaskListener implements IEventListener {

	/**
	 * Logged when an enabled position follows one without an approving outcome and signer.
	 */
	private const NO_SIGNER_ASKED = 'enabled position follows a position without an approving outcome and signer; no signer is asked';

	/**
	 * Logged when a completed sequence has a position without an approving outcome and signer.
	 */
	private const NO_CHAIN_EVENT = 'completed sequence has a position without an approving outcome and signer; no chain event dispatched';

	/**
	 * FQN of OR's committed task-transition event, as a string on purpose:
	 * a cross-app class name is a runtime lookup, and a literal cannot
	 * accidentally autoload or hard-couple (openregister#3302 mapping).
	 *
	 * @var string
	 */
	public const EVENT_TASK_TRANSITIONED = 'OCA\\OpenRegister\\Event\\TaskTransitionedEvent';

	/**
	 * FQN of OR's terminal-task event.
	 *
	 * @var string
	 */
	public const EVENT_TASK_TERMINAL = 'OCA\\OpenRegister\\Event\\TaskTerminalEvent';

	/**
	 * FQN of OR's sequence-completed event.
	 *
	 * @var string
	 */
	public const EVENT_SEQUENCE_COMPLETED = 'OCA\\OpenRegister\\Event\\TaskSequenceCompletedEvent';

	/**
	 * FQN of OR's task-state vocabulary class.
	 *
	 * @var string
	 */
	private const TASK_STATE_CLASS = 'OCA\\OpenRegister\\Service\\Task\\TaskState';

	/**
	 * The task state meaning "this position is the one a person can act on".
	 *
	 * @var string
	 */
	private const STATE_ENABLED = 'enabled';

	/**
	 * The task state meaning "the work finished with an explicit outcome".
	 *
	 * @var string
	 */
	private const STATE_COMPLETED = 'completed';

	/**
	 * OR's published rejecting-outcome vocabulary, as a fallback when
	 * `TaskState` cannot be resolved. On the live path it always can — OR
	 * just dispatched the event — so the fallback exists for test
	 * environments and defence in depth, mirroring
	 * `TaskState::REJECTING_OUTCOMES` (approval-events-migration.md).
	 *
	 * @var array<int, string>
	 */
	private const REJECTING_OUTCOMES_FALLBACK = ['rejected', 'returned', 'declined', 'denied'];

	/**
	 * Constructor.
	 *
	 * @param SignerEventTranslator $translator Translates the extracted
	 *                                          scalars into filinq signer
	 *                                          events and notifies the provider.
	 * @param SettingsServiceInterface $settingsService Resolves the signingRequest
	 *                                         binding and the object service
	 *                                         for the ownership check.
	 * @param LoggerInterface $logger Logger.
	 * @param SignerSequenceTasks $sequenceTasks Reads every position of a
	 *                                          completed sequence.
	 * @param SignerApprovals $approvals What counts as a signed approval.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SignerEventTranslator $translator,
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly SignerSequenceTasks $sequenceTasks,
		private readonly SignerApprovals $approvals = new SignerApprovals(),
	) {

	}//end __construct()

	/**
	 * Handle an OR task-sequence event.
	 *
	 * @param Event $event The OR-dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
	 */
	public function handle(Event $event): void {
		try {
			switch ($event::class) {
				case self::EVENT_TASK_TRANSITIONED:
					$this->handleTransitioned(event: $event);
					return;
				case self::EVENT_TASK_TERMINAL:
					$this->handleTerminal(event: $event);
					return;
				case self::EVENT_SEQUENCE_COMPLETED:
					$this->handleSequenceCompleted(event: $event);
					return;
				default:
					return;
			}
		} catch (Throwable $e) {
			// The task event surface is best-effort for consumers; a listener
			// failure must not break OR's own write-path. Log and move on so
			// other listeners (audit, notifications) still run.
			$this->logger->error(
				'SigningTaskListener failed handling ' . $event::class . ': ' . $e->getMessage(),
				['exception' => $e]
			);
		}//end try

	}//end handle()

	/**
	 * A committed task transition: a position becoming enabled is a signer's
	 * turn — the replacement for the retired `ApprovalStepInitiatedEvent`
	 * and the retired approved event's `nextStep` branch.
	 *
	 * @param Event $event OR's TaskTransitionedEvent.
	 *
	 * @return void
	 */
	private function handleTransitioned(Event $event): void {
		$task = $this->newlyEnabledTask(event: $event);
		if ($task === null) {
			return;
		}

		$sequenceUuid = (string) ($this->read(subject: $task, getter: 'getSequenceUuid') ?? '');
		$objectUuid = (string) ($this->read(subject: $task, getter: 'getObjectUuid') ?? '');
		if ($this->isFilinqSequenceTask(sequenceUuid: $sequenceUuid, objectUuid: $objectUuid) === false) {
			return;
		}

		$position = $this->read(subject: $task, getter: 'getSequencePosition');
		if ($this->isSignersTurn(task: $task, position: $position) === false) {
			$this->warnUnsigned(message: self::NO_SIGNER_ASKED, context: compact('sequenceUuid', 'objectUuid') + ['taskUuid' => $this->uuidOf(task: $task)]);
			return;
		}

		$this->translator->onPositionEnabled(
			sequenceUuid: $sequenceUuid,
			taskUuid: (string) ($this->read(subject: $task, getter: 'getUuid') ?? ''),
			position: (int) $position,
			role: $this->roleOf(task: $task),
			objectUuid: $objectUuid
		);

	}//end handleTransitioned()

	/**
	 * The event's task when this transition just enabled it; a task that stays enabled is no new turn.
	 *
	 * @param Event $event OR's TaskTransitionedEvent.
	 *
	 * @return object|null The task, or null when this is not a newly enabled position.
	 *
	 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
	 */
	private function newlyEnabledTask(Event $event): ?object {
		$task = $this->read(subject: $event, getter: 'getTask');
		if (is_object($task) === false) {
			return null;
		}

		if ((string) ($this->read(subject: $task, getter: 'getState') ?? '') !== self::STATE_ENABLED) {
			return null;
		}

		// A transition that keeps an already-enabled task enabled (e.g. a
		// reassignment) is not a new turn; announce each position once.
		$previousState = $this->read(subject: $event, getter: 'getPreviousState');
		if ((string) ($previousState ?? '') === self::STATE_ENABLED) {
			return null;
		}

		return $task;

	}//end newlyEnabledTask()

	/**
	 * The role a position asks to sign: its first candidate group.
	 *
	 * @param object $task The enabled task.
	 *
	 * @return string|null The role, or null when the task names no group.
	 *
	 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
	 */
	private function roleOf(object $task): ?string {
		$candidateGroups = $this->read(subject: $task, getter: 'getCandidateGroups');
		if (is_array($candidateGroups) === true && $candidateGroups !== []) {
			return (string) reset($candidateGroups);
		}

		return null;

	}//end roleOf()

	/**
	 * A terminal task: state `completed` on a filinq sequence task is a
	 * signer's decision — the replacement for the retired approved and
	 * rejected events, told apart by the outcome vocabulary. Uncommitted
	 * dispatches (the in-transaction one from TaskMapper) and terminal
	 * states that are not completions (cancel, moot, run termination) are
	 * skipped: the retired surface had no equivalent for those.
	 *
	 * @param Event $event OR's TaskTerminalEvent.
	 *
	 * @return void
	 */
	private function handleTerminal(Event $event): void {
		$task = $this->completedTask(event: $event);
		if ($task === null) {
			return;
		}

		$ids = [
			'sequenceUuid' => (string) ($this->read(subject: $task, getter: 'getSequenceUuid') ?? ''),
			'objectUuid' => (string) ($this->read(subject: $task, getter: 'getObjectUuid') ?? ''),
		];
		if ($this->isFilinqSequenceTask(sequenceUuid: $ids['sequenceUuid'], objectUuid: $ids['objectUuid']) === false) {
			return;
		}

		$this->translateDecision(task: $task, ids: $ids);
	}//end handleTerminal()

	/**
	 * The task of a committed terminal event whose state is `completed`, or null.
	 *
	 * @param Event $event OR's TaskTerminalEvent.
	 *
	 * @return object|null The completed task.
	 */
	private function completedTask(Event $event): ?object {
		if ((bool) $this->read(subject: $event, getter: 'isCommitted') === false) {
			return null;
		}

		$task = $this->read(subject: $event, getter: 'getTask');
		if (is_object($task) === false) {
			return null;
		}

		if ((string) ($this->read(subject: $task, getter: 'getState') ?? '') !== self::STATE_COMPLETED) {
			return null;
		}

		return $task;
	}//end completedTask()

	/**
	 * Hand a completed task's decision to the translator, signed by the task's own completedBy.
	 *
	 * @param object $task The completed task.
	 * @param array{sequenceUuid: string, objectUuid: string} $ids The task's sequence and anchor object.
	 *
	 * @return void
	 */
	private function translateDecision(object $task, array $ids): void {
		$outcome = (string) ($this->read(subject: $task, getter: 'getOutcome') ?? '');

		$this->translator->onTaskDecided(
			task: new SignerStepTask(
				sequenceUuid: $ids['sequenceUuid'],
				taskUuid: (string) ($this->read(subject: $task, getter: 'getUuid') ?? ''),
				position: (int) ($this->read(subject: $task, getter: 'getSequencePosition') ?? 0),
				objectUuid: $ids['objectUuid']
			),
			decision: new SignerStepDecision(
				userId: $this->nullableString(subject: $task, getter: 'getCompletedBy'),
				comment: $this->nullableString(subject: $task, getter: 'getComment'),
				isRejecting: $this->isRejectingOutcome(outcome: $outcome),
				isApproving: $this->approvals->isApprovingOutcome(outcome: $outcome)
			)
		);
	}//end translateDecision()

	/**
	 * A getter's value as a string, keeping null as null.
	 *
	 * @param object $subject The object to read.
	 * @param string $getter The getter name.
	 *
	 * @return string|null The value.
	 */
	private function nullableString(object $subject, string $getter): ?string {
		$value = $this->read(subject: $subject, getter: $getter);
		if ($value === null) {
			return null;
		}

		return (string) $value;
	}//end nullableString()

	/**
	 * A completed sequence: the final position approved — the replacement
	 * for the retired `ApprovalStepCompletedEvent`, dispatched by OR at
	 * exactly the same moment.
	 *
	 * @param Event $event OR's TaskSequenceCompletedEvent.
	 *
	 * @return void
	 */
	private function handleSequenceCompleted(Event $event): void {
		$completed = $this->completedSequence(event: $event);
		if ($completed === null) {
			return;
		}

		['sequenceUuid' => $sequenceUuid, 'objectUuid' => $objectUuid, 'finalTask' => $finalTask] = $completed;

		if ($this->isApprovedByEverySigner(sequenceUuid: $sequenceUuid, finalTask: $finalTask) === false) {
			$this->warnUnsigned(
				message: self::NO_CHAIN_EVENT,
				context: compact('sequenceUuid', 'objectUuid') + ['finalTaskUuid' => $this->uuidOf(task: $finalTask)]
			);
			return;
		}

		$this->translator->onSequenceCompleted(
			sequenceUuid: $sequenceUuid,
			finalTaskUuid: (string) ($this->read(subject: $finalTask, getter: 'getUuid') ?? ''),
			userId: $this->nullableString(subject: $event, getter: 'getDecider'),
			statusOnApprove: (string) ($this->read(subject: $event, getter: 'getStatusOnApprove') ?? ''),
			objectUuid: $objectUuid
		);

	}//end handleSequenceCompleted()

	/**
	 * The sequence a completion event names, when it is one of Filinq's own.
	 *
	 * @param Event $event OR's TaskSequenceCompletedEvent.
	 *
	 * @return array{sequenceUuid: string, objectUuid: string, finalTask: object}|null Null for an event that is not a Filinq signing sequence.
	 */
	private function completedSequence(Event $event): ?array {
		$sequence = $this->read(subject: $event, getter: 'getSequence');
		$finalTask = $this->read(subject: $event, getter: 'getFinalTask');
		if (is_object($sequence) === false || is_object($finalTask) === false) {
			return null;
		}

		$sequenceUuid = (string) ($this->read(subject: $sequence, getter: 'getUuid') ?? '');
		$objectUuid = (string) ($this->read(subject: $sequence, getter: 'getAnchorObjectUuid') ?? '');
		if ($this->isFilinqSequenceTask(sequenceUuid: $sequenceUuid, objectUuid: $objectUuid) === false) {
			return null;
		}

		return ['sequenceUuid' => $sequenceUuid, 'objectUuid' => $objectUuid, 'finalTask' => $finalTask];

	}//end completedSequence()

	/**
	 * Log that a position or sequence lacks an approving outcome and signer, so nothing is dispatched.
	 *
	 * @param string               $message What was refused.
	 * @param array<string, mixed> $context The sequence, object and task uuids.
	 *
	 * @return void
	 */
	private function warnUnsigned(string $message, array $context): void {
		$this->logger->warning('SigningTaskListener: ' . $message, $context);

	}//end warnUnsigned()

	/**
	 * The uuid of a task, for a log context; empty when it has none.
	 *
	 * @param object $task The task.
	 *
	 * @return string The uuid.
	 */
	private function uuidOf(object $task): string {
		return (string) ($this->read(subject: $task, getter: 'getUuid') ?? '');

	}//end uuidOf()

	/**
	 * Whether every position of a sequence was completed with an approving
	 * outcome by a named signer. OR also advances a sequence on outcomes
	 * filinq does not count as signing, so its completion event alone does
	 * not prove each signer approved. An unreadable or empty sequence fails
	 * closed.
	 *
	 * @param string $sequenceUuid UUID of the completed sequence.
	 * @param object $finalTask    The final position's task from the event.
	 *
	 * @return bool True when every position is a signed approval.
	 */
	private function isApprovedByEverySigner(string $sequenceUuid, object $finalTask): bool {
		$tasks = $this->sequenceTasks->forSequence(sequenceUuid: $sequenceUuid);
		if ($tasks === null || $tasks === []) {
			return false;
		}

		$tasks[] = $finalTask;

		return $this->approvals->areSigned(tasks: $tasks);
	}//end isApprovedByEverySigner()

	/**
	 * Whether a newly enabled position is a signer's turn: it has a position,
	 * and every earlier position the chain declares holds one signed approval
	 * on the same document. A missing or unprovable position fails closed.
	 *
	 * @param object $task     The enabled task.
	 * @param mixed  $position The task's sequence position, as read.
	 *
	 * @return bool True when the position may ask its signer.
	 */
	private function isSignersTurn(object $task, mixed $position): bool {
		if (is_numeric($position) === false) {
			return false;
		}

		$earlier = $this->sequenceTasks->earlierPositions(
			step: new SignerStepTask(
				sequenceUuid: (string) ($this->read(subject: $task, getter: 'getSequenceUuid') ?? ''),
				taskUuid: (string) ($this->read(subject: $task, getter: 'getUuid') ?? ''),
				position: (int) $position,
				objectUuid: (string) ($this->read(subject: $task, getter: 'getObjectUuid') ?? '')
			)
		);

		return $earlier !== null && $this->approvals->areSigned(tasks: $earlier);
	}//end isSignersTurn()


	/**
	 * Read one getter off a cross-app object, ducking the type system.
	 *
	 * `is_callable()` rather than `method_exists()`, deliberately: OR's
	 * Task entity serves its getters through `Entity::__call`, for which
	 * `method_exists()` answers false while the call works fine. A getter
	 * that is not callable reads as null, and every caller treats null as
	 * "absent", which fails closed.
	 *
	 * @param object $subject The OR event or entity.
	 * @param string $getter The getter name.
	 *
	 * @return mixed The getter's value, or null when not callable.
	 */
	private function read(object $subject, string $getter): mixed {
		if (is_callable([$subject, $getter]) === false) {
			return null;
		}

		return $subject->{$getter}();
	}//end read()

	/**
	 * Decide whether a sequence task (or a sequence) belongs to a filinq
	 * signing-request.
	 *
	 * It does iff BOTH hold: the task is part of a sequence (plain workflow
	 * tasks never reach the object lookup), and its anchor object resolves
	 * in the configured signingRequest register/schema. With the binding
	 * unconfigured every event is foreign — fail closed, exactly as the
	 * retired slug filter did.
	 *
	 * @param string $sequenceUuid The task's sequence uuid ('' when none).
	 * @param string $objectUuid The anchor object uuid ('' when none).
	 *
	 * @return bool True when the event targets a filinq signing-request.
	 *
	 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
	 */
	private function isFilinqSequenceTask(string $sequenceUuid, string $objectUuid): bool {
		if ($sequenceUuid === '' || $objectUuid === '') {
			return false;
		}

		$binding = $this->settingsService->resolveSigningRequestBinding();
		if ($binding === null) {
			return false;
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return false;
		}

		try {
			return $objectService->find(
				id: $objectUuid,
				options: new ObjectFindOptions(register: $binding['register'], schema: $binding['schema']),
				_rbac: false
			) !== null;
		} catch (Throwable $e) {
			// A lookup failure cannot prove ownership: fail closed.
			$this->logger->warning(
				'SigningTaskListener: ownership lookup failed for object ' . $objectUuid . ': ' . $e->getMessage()
			);
			return false;
		}
	}//end isFilinqSequenceTask()

	/**
	 * Classify an outcome against OR's rejecting vocabulary.
	 *
	 * Delegates to `TaskState::isRejectingOutcome()` when the class
	 * resolves — on the live path it always does, because OR just
	 * dispatched the event — and otherwise falls back to the published
	 * vocabulary. The `class_exists()` here runs at event time, never at
	 * register() time, so the bootstrap-order invariant holds.
	 *
	 * @param string $outcome The task's outcome.
	 *
	 * @return bool True when the outcome is rejecting.
	 */
	private function isRejectingOutcome(string $outcome): bool {
		$classifier = [self::TASK_STATE_CLASS, 'isRejectingOutcome'];
		if (class_exists('\\' . self::TASK_STATE_CLASS) === true && is_callable($classifier) === true) {
			return (bool) call_user_func($classifier, $outcome);
		}

		return in_array(strtolower(trim($outcome)), self::REJECTING_OUTCOMES_FALLBACK, true);
	}//end isRejectingOutcome()
}//end class
