<?php

/**
 * Prohibition Backstop Scan
 *
 * Finds the confident prohibition matches among a file's un-redacted occurrences.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Psr\Log\LoggerInterface;

/**
 * The redaction backstop of the prohibition gate: every confident prohibition
 * match a file is about to leave un-redacted, each logged.
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
 */
final class ProhibitionBackstopScan {

	/**
	 * The warning logged for each un-redacted absolute match the backstop catches.
	 *
	 * @var string
	 */
	private const BACKSTOP_CAUGHT = 'Prohibition backstop caught an un-redacted absolute match';

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs every caught occurrence.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every confident prohibition match among the file's un-redacted occurrences, each logged.
	 *
	 * @param array{matcher: mixed, mapper: mixed, reads?: mixed} $sources The PolicyMatchService, the EntityRelationMapper and the redaction reads.
	 * @param int                                                 $fileId  The Nextcloud file id.
	 *
	 * @return array<int, array<string, mixed>> Absolute-tier violations (may be empty).
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
	 */
	public function scan(array $sources, int $fileId): array {
		['matcher' => $matcher, 'mapper' => $mapper] = $sources;
		$reads = ($sources['reads'] ?? $mapper);
		$threshold = (float)$matcher->highConfidenceThreshold();
		$violations = [];
		foreach ($this->unredactedOccurrences(sources: ['mapper' => $mapper, 'reads' => $reads], fileId: $fileId) as $row) {
			$match = $this->prohibitionMatchOf(matcher: $matcher, row: $row);
			if ($match === null || ((float)($row['confidence'] ?? 0.0)) < $threshold) {
				continue;
			}

			$this->logger->warning(self::BACKSTOP_CAUGHT, $this->caughtContext(rule: $match, row: $row) + ['fileId' => $fileId]);
			$violations[] = $this->backstopViolation(rule: $match, row: $row);
		}

		return $violations;

	}//end scan()

	/**
	 * The file's detected occurrences that are left un-redacted and carry a value.
	 *
	 * "Skipped" = detected for the file but absent from the anonymise set
	 * (`findEntitiesForAnonymization`, which already excludes skipAnonymization).
	 *
	 * @param array{mapper: mixed, reads: mixed} $sources OpenRegister's EntityRelationMapper and the service holding the redaction reads.
	 * @param int                                $fileId  The Nextcloud file id.
	 *
	 * @return array<int, array<string, mixed>> The rows, in detection order.
	 */
	private function unredactedOccurrences(array $sources, int $fileId): array {
		$redactIds = $this->collectRedactionRelationIds(reads: $sources['reads'], fileId: $fileId);
		$rows = [];
		foreach ($sources['mapper']->findEntitiesForFile($fileId) as $row) {
			// Being redacted — fine; and an occurrence without a value proves nothing.
			if (isset($redactIds[(int)($row['relation_id'] ?? 0)]) === true || (string)($row['entity_value'] ?? '') === '') {
				continue;
			}

			$rows[] = $row;
		}

		return $rows;

	}//end unredactedOccurrences()

	/**
	 * The prohibition matching one occurrence, at any confidence.
	 *
	 * @param mixed                $matcher The PolicyMatchService.
	 * @param array<string, mixed> $row     The detected occurrence.
	 *
	 * @return array<string, mixed>|null The matching rule, or null.
	 */
	private function prohibitionMatchOf(mixed $matcher, array $row): ?array {
		return $matcher->matchProhibition(
			entityText: (string)($row['entity_value'] ?? ''),
			entityType: (string)($row['entity_type'] ?? 'OTHER')
		);

	}//end prohibitionMatchOf()

	/**
	 * The log context of a caught occurrence, without the file.
	 *
	 * @param array<string, mixed> $rule  The matching rule.
	 * @param array<string, mixed> $row   The detected occurrence.
	 *
	 * @return array<string, mixed>
	 */
	private function caughtContext(array $rule, array $row): array {
		return ['ruleId' => $rule['uuid'], 'entityId' => (int)($row['entity_id'] ?? 0)];

	}//end caughtContext()

	/**
	 * The violation record of a caught occurrence.
	 *
	 * @param array<string, mixed> $rule  The matching rule.
	 * @param array<string, mixed> $row   The detected occurrence.
	 *
	 * @return array<string, mixed>
	 */
	private function backstopViolation(array $rule, array $row): array {
		return [
			'entityId' => (int)($row['entity_id'] ?? 0),
			'entityName' => (string)($row['entity_value'] ?? ''),
			'ruleId' => $rule['uuid'],
			'ruleName' => $rule['primaryName'],
			'confidence' => (float)($row['confidence'] ?? 0.0),
			'absolute' => true,
		];

	}//end backstopViolation()

	/**
	 * Collect the relation ids that are actually going to be redacted.
	 *
	 * @param mixed $reads  The service holding the redaction reads (the reads interface, or the mapper).
	 * @param int   $fileId The Nextcloud file id.
	 *
	 * @return array<int, bool> Relation ids present in the anonymise set, keyed for isset() lookup.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
	 */
	private function collectRedactionRelationIds(mixed $reads, int $fileId): array {
		$redactIds = [];
		foreach ($reads->findEntitiesForAnonymization($fileId) as $row) {
			$redactIds[(int)($row['relation_id'] ?? 0)] = true;
		}

		return $redactIds;
	}//end collectRedactionRelationIds()
}//end class
