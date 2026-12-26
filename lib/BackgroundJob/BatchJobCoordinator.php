<?php

/**
 * Batch Job Coordinator: the cron job that runs background anonymization batches in work units.
 *
 * @category  BackgroundJob
 * @package   OCA\Filinq\BackgroundJob
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/redaction-at-scale/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\BackgroundJob;

use OCA\Filinq\Kernel\Contracts\BatchRoutingInterface;
use OCA\Filinq\Kernel\Contracts\BatchStateServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchWorkUnitInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Every five minutes, claims the oldest background batch with work left and
 * runs one work unit on it: at most `batch.files_per_tick` files (default
 * 25) and at most `batch.seconds_per_tick` seconds (default 120), whichever
 * ends first. Parallel runs are switched off, so one instance never runs
 * two work units at once. With `batch.engine = legacy-sync` it does nothing.
 *
 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-chunked-background-processing-under-cron-req-ddras-002
 */
class BatchJobCoordinator extends TimedJob {

	/**
	 * Default file budget of one work unit.
	 */
	public const DEFAULT_FILES_PER_TICK = 25;

	/**
	 * Default time budget of one work unit, in seconds.
	 */
	public const DEFAULT_SECONDS_PER_TICK = 120;

	/**
	 * How often the coordinator runs, in seconds.
	 */
	public const INTERVAL = 300;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory      $time         The clock.
	 * @param BatchStateServiceInterface $stateService Lists the batches with work left.
	 * @param BatchWorkUnitInterface     $workUnit     Runs one unit of a batch.
	 * @param BatchRoutingInterface      $routing      The engine switch.
	 * @param IAppConfig        $appConfig    The tick budgets.
	 * @param LoggerInterface   $logger       Logger.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly BatchStateServiceInterface $stateService,
		private readonly BatchWorkUnitInterface $workUnit,
		private readonly BatchRoutingInterface $routing,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL);
		$this->setAllowParallelRuns(allow: false);

	}//end __construct()

	/**
	 * The file budget of one work unit.
	 *
	 * @return int At least 1.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-chunked-background-processing-under-cron-req-ddras-002
	 */
	public function filesPerTick(): int {
		return max(
			1,
			(int)$this->appConfig->getValueString('filinq', 'batch.files_per_tick', (string)self::DEFAULT_FILES_PER_TICK)
		);

	}//end filesPerTick()

	/**
	 * The time budget of one work unit.
	 *
	 * @return int Seconds, at least 1.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-chunked-background-processing-under-cron-req-ddras-002
	 */
	public function secondsPerTick(): int {
		return max(
			1,
			(int)$this->appConfig->getValueString('filinq', 'batch.seconds_per_tick', (string)self::DEFAULT_SECONDS_PER_TICK)
		);

	}//end secondsPerTick()

	/**
	 * Run one work unit on the oldest background batch with work left.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) `$argument` is Nextcloud's job argument; the base
	 * class dictates the signature and this job takes none.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-chunked-background-processing-under-cron-req-ddras-002
	 */
	protected function run(mixed $argument): void {
		if ($this->routing->backgroundEnabled() === false) {
			return;
		}

		$batchId = $this->nextBatchId();
		if ($batchId === null) {
			return;
		}

		$this->runUnit(batchId: $batchId);

	}//end run()

	/**
	 * The active background batch to work on this tick, or null when there is none or the list failed.
	 *
	 * @return string|null The batch id.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-chunked-background-processing-under-cron-req-ddras-002
	 */
	private function nextBatchId(): ?string {
		try {
			$batches = $this->stateService->listActiveBackground();
		} catch (Throwable $e) {
			$this->logger->warning('BatchJobCoordinator: could not list background batches', ['error' => $e->getMessage()]);
			return null;
		}

		if ($batches === []) {
			return null;
		}

		return (string)$batches[0]['batchId'];

	}//end nextBatchId()

	/**
	 * Run one bounded work unit of the batch and log how it went.
	 *
	 * @param string $batchId The batch.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-chunked-background-processing-under-cron-req-ddras-002
	 */
	private function runUnit(string $batchId): void {
		$outcome = $this->unitOutcome(batchId: $batchId);
		if ($outcome === null) {
			return;
		}

		$this->logger->info('BatchJobCoordinator: work unit done', $outcome);

	}//end runUnit()

	/**
	 * Run one unit of a batch; a unit that fails is logged and answers null.
	 *
	 * @param string $batchId The batch.
	 *
	 * @return array<string, mixed>|null What the unit reports, or null after a failure.
	 */
	private function unitOutcome(string $batchId): ?array {
		try {
			return $this->workUnit->run(
				batchId: $batchId,
				maxFiles: $this->filesPerTick(),
				maxSeconds: $this->secondsPerTick()
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'BatchJobCoordinator: work unit failed',
				['batchId' => $batchId, 'error' => $e->getMessage()]
			);

			return null;
		}

	}//end unitOutcome()
}//end class
