<?php

/**
 * Filinq Flow Operation Trigger
 *
 * The request-side half of every Filinq Flow operation. onEvent() runs inside
 * the request that touched the file, so this does only the cheap part: find
 * the file, ask the engine which of the operation's rules matched, skip the
 * operation's own output and in-flight duplicates, record a queued run and
 * enqueue one FlowOperationJob. No document is read here.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Flow;

use OCA\Filinq\Flow\Operation\AbstractFileOperation;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\GenericEvent;
use OCP\Files\Events\Node\AbstractNodeEvent;
use OCP\Files\Events\Node\AbstractNodesEvent;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\SystemTag\MapperEvent;
use OCP\WorkflowEngine\IRuleMatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Matches a Flow event and queues the run.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The class joins the Flow event, the operation
 * registry and the run log of one Filinq operation; its value objects and exceptions count toward
 * the coupling too.
 *
 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
 */
class FlowOperationTrigger {

	/**
	 * Short names for the file entity's trigger events.
	 *
	 * @var array<string, string>
	 */
	private const EVENT_NAMES = [
		'\OCP\Files::postCreate' => 'postCreate',
		'\OCP\Files::postWrite' => 'postWrite',
		'\OCP\Files::postRename' => 'postRename',
		'\OCP\Files::postCopy' => 'postCopy',
		'\OCP\Files::postTouch' => 'postTouch',
		MapperEvent::EVENT_ASSIGN => 'tag_assigned',
	];

	/**
	 * Constructor.
	 *
	 * @param FlowOperationRunRepository $runs       The run store.
	 * @param IJobList                   $jobList    The background job list.
	 * @param IRootFolder                $rootFolder Resolves a tagged file by id.
	 * @param LoggerInterface            $logger     The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowOperationRunRepository $runs,
		private readonly IJobList $jobList,
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Queue a run of the operation for the event's file when one of its rules matched.
	 *
	 * Never throws: a Flow operation that fails here would fail the upload
	 * that triggered it.
	 *
	 * @param AbstractFileOperation $operation   The operation the engine called.
	 * @param string                $eventName   The engine's event name.
	 * @param Event                 $event       The event.
	 * @param IRuleMatcher          $ruleMatcher The engine's matcher for this event.
	 *
	 * @return string|null The queued run's uuid, or null when nothing was queued.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
	 */
	public function trigger(AbstractFileOperation $operation, string $eventName, Event $event, IRuleMatcher $ruleMatcher): ?string {
		try {
			return $this->queue(operation: $operation, eventName: $eventName, event: $event, ruleMatcher: $ruleMatcher);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Filinq Flow: the operation could not be queued',
				['operation' => $operation->key(), 'event' => $eventName, 'exception' => $e->getMessage()]
			);
			return null;
		}

	}//end trigger()

	/**
	 * The work of trigger(), allowed to throw.
	 *
	 * @param AbstractFileOperation $operation   The operation.
	 * @param string                $eventName   The event name.
	 * @param Event                 $event       The event.
	 * @param IRuleMatcher          $ruleMatcher The matcher.
	 *
	 * @return string|null The queued run's uuid, or null.
	 */
	private function queue(AbstractFileOperation $operation, string $eventName, Event $event, IRuleMatcher $ruleMatcher): ?string {
		$file = $this->fileOf(event: $event);
		$flows = $ruleMatcher->getFlows(false);
		$run = null;
		if ($file !== null && $flows !== []) {
			// Folders and non-file entities are not Filinq's business.
			$run = $this->runOf(operation: $operation, event: ['name' => $eventName, 'file' => $file]);
		}

		if ($run === null || $this->isDuplicate(operation: $operation, run: $run) === true) {
			return null;
		}

		return $this->enqueue(operation: $operation, queued: ['run' => $run, 'flows' => $flows]);

	}//end queue()

	/**
	 * Whether the run is Filinq's own output or the operation already runs for the file.
	 *
	 * @param AbstractFileOperation $operation The operation.
	 * @param array<string, mixed>  $run       The run as it would be stored.
	 *
	 * @return bool True when the run must not be queued.
	 */
	private function isDuplicate(AbstractFileOperation $operation, array $run): bool {
		return $this->skippedAsOwnOutput(run: $run) === true
			|| $this->runs->hasRunInFlight(operation: $operation->key(), fileId: (int) $run['fileId']) === true;

	}//end isDuplicate()

	/**
	 * The run as it would be stored for the file, or null when the file has no owner.
	 *
	 * @param AbstractFileOperation              $operation The operation.
	 * @param array{name: string, file: File} $event     The event name and the file it is about.
	 *
	 * @return array<string, mixed>|null The run, or null.
	 */
	private function runOf(AbstractFileOperation $operation, array $event): ?array {
		$eventName = $event['name'];
		$file      = $event['file'];
		$owner = (string) ($file->getOwner()?->getUID() ?? '');
		if ($owner === '') {
			return null;
		}

		return [
			'operation' => $operation->key(),
			'fileId' => (int) $file->getId(),
			'fileName' => $file->getName(),
			'ownerUserId' => $owner,
			'triggerEvent' => (self::EVENT_NAMES[$eventName] ?? $this->shortName(eventName: $eventName)),
			'resultSummary' => [],
		];

	}//end runOf()

	/**
	 * Record a skipped run when the file is one of Filinq's own flow outputs, so a flow never feeds itself.
	 *
	 * @param array<string, mixed> $run The run as it would be stored.
	 *
	 * @return bool True when the file is Filinq's own output and the run was recorded as skipped.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOutputGuard is a process-wide flag.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
	 */
	private function skippedAsOwnOutput(array $run): bool {
		if (FlowOutputGuard::isProducing() === false && $this->runs->isProducedFile(fileId: (int) $run['fileId']) === false) {
			return false;
		}

		$this->runs->save(
			run: $run + ['status' => FlowRunStatus::SKIPPED, 'statusReason' => FlowRunStatus::REASON_OWN_OUTPUT]
		);

		return true;

	}//end skippedAsOwnOutput()

	/**
	 * Store the run as queued and hand it to the background job.
	 *
	 * One run per {operation, file}: the first matching rule's options win.
	 *
	 * @param AbstractFileOperation                                      $operation The operation.
	 * @param array{run: array<string, mixed>, flows: array<mixed>} $queued    The run as it would be stored, and the matching flows.
	 *
	 * @return string The stored run's uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
	 */
	private function enqueue(AbstractFileOperation $operation, array $queued): string {
		['run' => $run, 'flows' => $flows] = $queued;
		$stored = $this->runs->save(run: $run + ['status' => FlowRunStatus::QUEUED]);
		$this->jobList->add(
			FlowOperationJob::class,
			[
				'operationClass' => $operation::class,
				'config' => $this->firstConfig(flows: $flows),
				'run' => $stored,
			]
		);

		return (string) ($stored['uuid'] ?? '');

	}//end enqueue()

	/**
	 * The operation options of the first matching rule, or '' when it carries none.
	 *
	 * @param array<mixed> $flows The matching flows.
	 *
	 * @return string The options.
	 */
	private function firstConfig(array $flows): string {
		$first = reset($flows);
		if (is_array($first) === true) {
			return (string) ($first['operation'] ?? '');
		}

		return '';
	}//end firstConfig()

	/**
	 * The file an event is about, or null for a folder, a non-file object or an unknown event shape.
	 *
	 * @param Event $event The event.
	 *
	 * @return File|null The file.
	 */
	private function fileOf(Event $event): ?File {
		$node = $this->nodeOf(event: $event);
		if ($node instanceof File) {
			return $node;
		}

		return null;

	}//end fileOf()

	/**
	 * The node an event carries, whatever its shape, or null when it carries none.
	 *
	 * @param Event $event The event.
	 *
	 * @return mixed The node, or null.
	 */
	private function nodeOf(Event $event): mixed {
		if ($event instanceof MapperEvent) {
			return $this->mappedNode(event: $event);
		}

		if ($event instanceof AbstractNodesEvent) {
			return $event->getTarget();
		}

		if ($event instanceof AbstractNodeEvent) {
			return $event->getNode();
		}

		if ($event instanceof GenericEvent) {
			return $this->subjectNode(event: $event);
		}

		return null;

	}//end nodeOf()

	/**
	 * The file a mapper event names; null for any other object type.
	 *
	 * @param MapperEvent $event The event.
	 *
	 * @return mixed The node, or null.
	 */
	private function mappedNode(MapperEvent $event): mixed {
		if ($event->getObjectType() !== 'files') {
			return null;
		}

		return $this->rootFolder->getFirstNodeById((int) $event->getObjectId());
	}//end mappedNode()

	/**
	 * The node a generic event's subject carries.
	 *
	 * @param GenericEvent $event The event.
	 *
	 * @return mixed The node.
	 */
	private function subjectNode(GenericEvent $event): mixed {
		$node = $event->getSubject();
		if (is_array($node) === true) {
			// Rename and copy carry [source, target]; the target is the file now.
			return end($node);
		}

		return $node;
	}//end subjectNode()

	/**
	 * The part of an event name after its last `::`.
	 *
	 * @param string $eventName The event name.
	 *
	 * @return string The short name.
	 */
	private function shortName(string $eventName): string {
		$position = strrpos($eventName, '::');
		if ($position === false) {
			return $eventName;
		}

		return substr($eventName, ($position + 2));

	}//end shortName()
}//end class
