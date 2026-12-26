<?php

/**
 * Filinq Flow Operation Job
 *
 * The cron-side half of a Filinq Flow operation: takes the queued run, starts
 * it, resolves the file in its owner's folder tree, runs the operation as the
 * owner and records how it ended. Everything that can go wrong ends the run
 * failed with a reason; nothing leaves a run stuck in queued.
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
use OCA\Filinq\Flow\Operation\AnonymizeDocumentOperation;
use OCA\Filinq\Flow\Operation\ConvertToPdfaOperation;
use OCA\Filinq\Flow\Operation\RunOcrOperation;
use OCA\Filinq\Flow\Operation\RunValidationOperation;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs one queued Flow operation.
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
class FlowOperationJob extends QueuedJob {

	/**
	 * The operations a job may run: a stored job argument names a class, and
	 * only these are ever resolved from it.
	 *
	 * @var array<int, class-string<AbstractFileOperation>>
	 */
	public const OPERATIONS = [
		AnonymizeDocumentOperation::class,
		RunOcrOperation::class,
		ConvertToPdfaOperation::class,
		RunValidationOperation::class,
	];

	/**
	 * Reason: the job named no known operation or carried malformed options.
	 */
	public const REASON_INVALID = 'invalid_operation';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory               $clock       The clock.
	 * @param FlowOperationRunRepository $runs        The run store.
	 * @param IRootFolder                $rootFolder  Resolves the owner's folder tree.
	 * @param IUserManager               $users       Resolves the owner.
	 * @param IUserSession               $userSession Carries the owner while the operation runs.
	 * @param ContainerInterface         $container   Resolves the operation.
	 * @param LoggerInterface            $logger      The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ITimeFactory $clock,
		private readonly FlowOperationRunRepository $runs,
		private readonly IRootFolder $rootFolder,
		private readonly IUserManager $users,
		private readonly IUserSession $userSession,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $clock);

	}//end __construct()

	/**
	 * Run the queued operation and record the outcome on its run.
	 *
	 * @param mixed $argument `operationClass`, `config` and the queued `run`.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome is a stateless helper or named
	 * constructor; an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
	 */
	protected function run(mixed $argument): void {
		$argument = (array) $argument;
		$run = (array) ($argument['run'] ?? []);
		if ((string) ($run['uuid'] ?? '') === '') {
			$this->logger->warning('Filinq Flow: a queued job carried no run');
			return;
		}

		$run = $this->runs->save(
			run: array_merge($run, ['status' => FlowRunStatus::RUNNING, 'startedAt' => $this->now()])
		);

		$this->finish(run: $run, outcome: $this->safeOutcome(argument: $argument, run: $run));

	}//end run()

	/**
	 * Run the operation and turn an exception into a failed outcome, so the run is always closed.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 * @param array<string, mixed> $run      The started run.
	 *
	 * @return FlowOperationOutcome The outcome, failed when the operation threw.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome::failed is a named constructor.
	 */
	private function safeOutcome(array $argument, array $run): FlowOperationOutcome {
		try {
			return $this->outcome(argument: $argument, run: $run);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Filinq Flow: the operation failed',
				['run' => $run['uuid'], 'exception' => $e->getMessage()]
			);
			return FlowOperationOutcome::failed(reason: FlowRunStatus::REASON_ERROR, message: $e->getMessage());
		}

	}//end safeOutcome()

	/**
	 * Store the run as finished with the outcome's status, reason and result.
	 *
	 * @param array<string, mixed> $run     The started run.
	 * @param FlowOperationOutcome $outcome The outcome.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.3
	 */
	private function finish(array $run, FlowOperationOutcome $outcome): void {
		$this->runs->save(
			run: array_merge(
				$run,
				[
					'status' => $outcome->status,
					'statusReason' => $outcome->reason,
					'finishedAt' => $this->now(),
					'resultSummary' => $outcome->resultSummary,
					'producedFileId' => $outcome->producedFileId,
					'errorMessage' => $outcome->errorMessage,
				]
			)
		);

	}//end finish()

	/**
	 * Resolve the operation, the owner and the file, and run the operation as the owner.
	 *
	 * @param array<string, mixed> $argument The job argument: the operation class the run was queued for
	 *                                       (`operationClass`) and the rule's stored options (`config`).
	 * @param array<string, mixed> $run      The started run.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome is a stateless helper or named
	 * constructor; an instance would add nothing.
	 */
	private function outcome(array $argument, array $run): FlowOperationOutcome {
		$operation = $this->operationOf(argument: $argument);
		if ($operation === null) {
			return FlowOperationOutcome::failed(reason: self::REASON_INVALID, message: 'Unknown Flow operation');
		}

		try {
			// The options are checked again: a rule stored before a profile was removed is still refused.
			$config = (string) ($argument['config'] ?? '');
			$operation->validateOperation(name: '', checks: [], operation: $config);
			$options = $operation->decodeConfig(operation: $config);
		} catch (Throwable $e) {
			return FlowOperationOutcome::failed(reason: self::REASON_INVALID, message: $e->getMessage());
		}

		return $this->ownedOutcome(run: $run, job: ['operation' => $operation, 'options' => $options]);

	}//end outcome()

	/**
	 * The operation a run was queued for; null when it is not one of ours.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return AbstractFileOperation|null The operation.
	 */
	private function operationOf(array $argument): ?AbstractFileOperation {
		$class = (string) ($argument['operationClass'] ?? '');
		if (in_array($class, self::OPERATIONS, true) === false) {
			return null;
		}

		$operation = $this->container->get($class);

		if ($operation instanceof AbstractFileOperation === false) {
			return null;
		}

		return $operation;
	}//end operationOf()

	/**
	 * Find the file owner and run the operation as them.
	 *
	 * @param array<string, mixed> $run The started run.
	 * @param array<string, mixed> $job The operation and its decoded options.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome is a stateless helper or named
	 * constructor; an instance would add nothing.
	 */
	private function ownedOutcome(array $run, array $job): FlowOperationOutcome {
		$uid = (string) ($run['ownerUserId'] ?? '');
		$owner = $this->users->get($uid);
		if ($owner === null) {
			return FlowOperationOutcome::failed(reason: FlowRunStatus::REASON_OWNER_GONE, message: 'The file owner no longer exists');
		}

		return $this->runAsOwner(owner: $owner, job: $job + ['uid' => $uid, 'fileId' => (int) ($run['fileId'] ?? 0)]);
	}//end ownedOutcome()

	/**
	 * Run the operation on the file as its owner, and switch back to whoever was active.
	 *
	 * @param IUser                $owner The file owner.
	 * @param array<string, mixed> $job   operation (AbstractFileOperation), options, uid (the owner'''s), fileId.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome and FlowOutputGuard are stateless helpers.
	 */
	private function runAsOwner(IUser $owner, array $job): FlowOperationOutcome {
		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser($owner);
		try {
			return $this->produce(job: $job);
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}

	}//end runAsOwner()

	/**
	 * Run the operation on the owner's file.
	 *
	 * @param array<string, mixed> $job operation (AbstractFileOperation), options, uid (the owner's), fileId.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome and FlowOutputGuard are stateless helpers.
	 */
	private function produce(array $job): FlowOperationOutcome {
		$home = $this->rootFolder->getUserFolder($job['uid']);
		$file = $home->getFirstNodeById($job['fileId']);
		if ($file instanceof File === false) {
			return FlowOperationOutcome::failed(reason: FlowRunStatus::REASON_FILE_GONE, message: 'The file is gone');
		}

		$operation = $job['operation'];
		$options = $job['options'];

		return FlowOutputGuard::producing(
			static fn (): FlowOperationOutcome => $operation->execute(file: $file, config: $options, ownerHome: $home)
		);
	}//end produce()

	/**
	 * The current moment, as the register stores it.
	 *
	 * @return string The moment.
	 */
	private function now(): string {
		return $this->clock->getDateTime()->format(DATE_ATOM);

	}//end now()
}//end class
