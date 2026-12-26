<?php

/**
 * Batch Progress: the progress figures of a batch, computed from its own files.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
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

namespace OCA\Filinq\Service;

/**
 * Succeeded, failed and pending files, the percentage done in the current
 * phase, and documents per hour since the batch started. Computed from the
 * batch's own file entries on every write, in the same object, so the
 * figures a list shows can never drift from the files they count.
 *
 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-per-batch-progress-reporting-req-ddras-003
 */
final class BatchProgress {

	/**
	 * File statuses that count as failed.
	 */
	private const FAILED = ['error', 'prohibitionViolation'];

	/**
	 * The progress figures of a batch.
	 *
	 * @param array<string, mixed> $batch The batch.
	 * @param int                  $now   The current time (unix seconds).
	 *
	 * @return array{filesSucceeded: int, filesFailed: int, filesPending: int, progressPercent: float,
	 *     documentsPerHour: float|null, startedOn: string|null}
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-per-batch-progress-reporting-req-ddras-003
	 */
	public function figuresFor(array $batch, int $now): array {
		$files = (array)($batch['files'] ?? []);
		[$succeeded, $failed, $extracted] = self::statusCounts(files: $files);

		$total = count($files);
		$done = ($succeeded + $failed + self::extractedWhileExtracting(batch: $batch, extracted: $extracted));

		return [
			'filesSucceeded' => $succeeded,
			'filesFailed' => $failed,
			'filesPending' => ($total - $succeeded - $failed),
			'progressPercent' => self::percentOf(done: $done, total: $total),
			'documentsPerHour' => $this->perHour(batch: $batch, succeeded: $succeeded, now: $now),
			'startedOn' => $this->startedOn(batch: $batch),
		];

	}//end figuresFor()

	/**
	 * The files already extracted, which count as done only while the batch is still extracting.
	 *
	 * @param array<string, mixed> $batch     The batch.
	 * @param int                  $extracted How many files are extracted.
	 *
	 * @return int The extracted files, or zero once the batch is past extracting.
	 */
	private static function extractedWhileExtracting(array $batch, int $extracted): int {
		if (($batch['status'] ?? '') === 'extracting') {
			return $extracted;
		}

		return 0;

	}//end extractedWhileExtracting()

	/**
	 * How many files are anonymized, failed and extracted.
	 *
	 * @param array<int|string, mixed> $files The batch's files.
	 *
	 * @return array{0: int, 1: int, 2: int} Anonymized, failed and extracted counts.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-per-batch-progress-reporting-req-ddras-003
	 */
	private static function statusCounts(array $files): array {
		$succeeded = 0;
		$failed = 0;
		$extracted = 0;
		foreach ($files as $file) {
			$status = (string)($file['status'] ?? '');
			$succeeded += (int)($status === 'anonymized');
			$failed += (int)in_array($status, self::FAILED, true);
			$extracted += (int)($status === 'extracted');
		}

		return [$succeeded, $failed, $extracted];

	}//end statusCounts()

	/**
	 * The share of files done, in percent to one decimal; 0 for an empty batch.
	 *
	 * @param int $done  Files done.
	 * @param int $total Files in the batch.
	 *
	 * @return float The percentage.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-per-batch-progress-reporting-req-ddras-003
	 */
	private static function percentOf(int $done, int $total): float {
		if ($total === 0) {
			return 0.0;
		}

		return round((((float)$done / (float)$total) * 100.0), 1);

	}//end percentOf()

	/**
	 * Documents per hour since the batch started, or null before a minute has passed.
	 *
	 * @param array<string, mixed> $batch     The batch.
	 * @param int                  $succeeded Files that succeeded.
	 * @param int                  $now       The current time.
	 *
	 * @return float|null
	 */
	private function perHour(array $batch, int $succeeded, int $now): ?float {
		if (isset($batch['startedAt']) === false) {
			return null;
		}

		$end = (int)($batch['completedAt'] ?? $now);
		$seconds = ($end - (int)$batch['startedAt']);
		if ($seconds < 60) {
			return null;
		}

		return round(($succeeded * 3600) / $seconds, 1);

	}//end perHour()

	/**
	 * When the batch started, as an ISO 8601 date and time, or null before it started.
	 *
	 * The stored startedAt is unix seconds, which a list shows as a bare number;
	 * this is the same moment in the form a list shows as a date.
	 *
	 * @param array<string, mixed> $batch The batch.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-per-batch-progress-reporting-req-ddras-003
	 */
	private function startedOn(array $batch): ?string {
		$started = ($batch['startedAt'] ?? null);
		if (is_int($started) === false || $started <= 0) {
			return null;
		}

		return gmdate(DATE_ATOM, $started);

	}//end startedOn()
}//end class
