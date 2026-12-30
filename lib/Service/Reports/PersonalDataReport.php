<?php

/**
 * The personal data report: which documents hold personal data
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Reports
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Reports;

use OCA\Filinq\Kernel\Contracts\PersonalDataReportInterface;
use OCA\Filinq\Service\FileEntityStatsService;
use OCA\Filinq\Service\ReadableFileResolver;
use OCA\Filinq\Service\Redaction\AnonymizationLinkReader;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists, across the organisation, the documents the reader may read in which
 * detection found personal data: per document the entity types with their
 * counts and whether an anonymised copy exists.
 *
 * Counts only. A detected value never leaves this class: the rows are built
 * from the per-type counts of {@see FileEntityStatsService::entityCountsByType()}.
 *
 * The candidates come from OpenRegister's entity relations, page by page.
 * Every candidate passes {@see ReadableFileResolver::node()} first, so a
 * document the reader may not read is left out without a trace.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Reports
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/management-reports/spec.md#requirement-the-personal-data-report-lists-which-documents-hold-personal-data-req-scr-010
 */
class PersonalDataReport implements PersonalDataReportInterface {

	/**
	 * How many file ids are read from OpenRegister per page.
	 */
	public const PAGE_SIZE = 500;

	/**
	 * At most this many candidate files are looked at in one report.
	 */
	public const MAX_SCANNED = 5000;

	/**
	 * At most this many rows are listed in one report.
	 */
	public const MAX_ROWS = 1000;

	/**
	 * The `copy` value of a document that has an anonymised copy.
	 */
	public const COPY_PRESENT = 'present';

	/**
	 * The `copy` value of a document without an anonymised copy.
	 */
	public const COPY_MISSING = 'missing';

	/**
	 * The OpenRegister mapper method that lists the files holding entities.
	 */
	private const LISTING_METHOD = 'findFileIdsWithEntities';

	/**
	 * Constructor.
	 *
	 * @param FileEntityStatsService  $stats  Entity counts per file.
	 * @param ReadableFileResolver    $files  The file behind an id, as the reader may read it.
	 * @param AnonymizationLinkReader $links  Pairs a source file with its anonymised copy.
	 * @param LoggerInterface         $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FileEntityStatsService $stats,
		private readonly ReadableFileResolver $files,
		private readonly AnonymizationLinkReader $links,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The report for the signed-in reader.
	 *
	 * `available` is false when the installed OpenRegister cannot list the
	 * files that hold entities; the report is then empty rather than partial.
	 * `truncated` is true when the scan stopped at {@see self::MAX_SCANNED}
	 * candidates or {@see self::MAX_ROWS} rows.
	 *
	 * @return array<string, mixed> `results` (the rows {@see self::row()} builds), `available` and `truncated`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/management-reports/spec.md#requirement-the-personal-data-report-lists-which-documents-hold-personal-data-req-scr-010
	 */
	public function forReader(): array {
		$mapper = $this->stats->tryGetEntityRelationMapper();
		if ($mapper === null || method_exists($mapper, self::LISTING_METHOD) === false) {
			return ['results' => [], 'available' => false, 'truncated' => false];
		}

		$scan = $this->scan(mapper: $mapper);

		return ['results' => $scan['rows'], 'available' => true, 'truncated' => $scan['truncated']];

	}//end forReader()

	/**
	 * Walk the candidate files page by page and collect their rows, up to the scan limits.
	 *
	 * @param object $mapper OpenRegister's entity relation mapper.
	 *
	 * @return array{rows: list<array<string, mixed>>, truncated: bool} The rows and whether a limit stopped the scan.
	 */
	private function scan(object $mapper): array {
		$rows    = [];
		$scanned = 0;
		$after   = 0;
		do {
			$page = $this->page(mapper: $mapper, afterFileId: $after);
			if ($this->collectRows(page: $page, mapper: $mapper, rows: $rows, scanned: $scanned) === true) {
				return ['rows' => $rows, 'truncated' => true];
			}

			$after = max([$after, ...$page]);
			$full  = count($page) === self::PAGE_SIZE;
		} while ($full === true);

		return ['rows' => $rows, 'truncated' => false];

	}//end scan()

	/**
	 * Add the rows of one page of files, stopping at the scan limits.
	 *
	 * @param list<int>                  $page    The candidate file ids of the page.
	 * @param object                     $mapper  OpenRegister's entity relation mapper.
	 * @param list<array<string, mixed>> $rows    The rows so far, extended in place.
	 * @param int                        $scanned The files scanned so far, counted on in place.
	 *
	 * @return bool True when a limit stopped the page before its last file.
	 */
	private function collectRows(array $page, object $mapper, array &$rows, int &$scanned): bool {
		foreach ($page as $fileId) {
			if ($scanned >= self::MAX_SCANNED || count($rows) >= self::MAX_ROWS) {
				return true;
			}

			$scanned++;
			$row = $this->row(fileId: $fileId, mapper: $mapper);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return false;
	}//end collectRows()

	/**
	 * One page of candidate file ids, or none when the read fails.
	 *
	 * @param object $mapper      OpenRegister's entity relation mapper.
	 * @param int    $afterFileId Only ids above this one.
	 *
	 * @return list<int> The ids, ascending.
	 */
	private function page(object $mapper, int $afterFileId): array {
		try {
			$ids = $mapper->{self::LISTING_METHOD}(afterFileId: $afterFileId, limit: self::PAGE_SIZE);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[PersonalDataReport] the files holding entities could not be listed',
				context: ['afterFileId' => $afterFileId, 'error' => $e->getMessage()]
			);
			return [];
		}

		return array_values(array_map(intval(...), array_filter((array) $ids, static fn (mixed $id): bool => (int) $id > $afterFileId)));

	}//end page()

	/**
	 * The row of one file, or null when the reader may not read it or detection found nothing.
	 *
	 * @param int                                       $fileId The file.
	 * @param \OCA\OpenRegister\Db\EntityRelationMapper $mapper OpenRegister's entity relation mapper.
	 *
	 * @return array<string, mixed>|null fileId, name, entityCounts, entityTypes, entityTotal, anonymisedCopy and copy.
	 */
	private function row(int $fileId, object $mapper): ?array {
		$node = $this->files->node(fileId: $fileId);
		if ($node === null) {
			return null;
		}

		$counts = $this->stats->entityCountsByType(fileId: $fileId, entityRelationMapper: $mapper);
		if ($counts === []) {
			return null;
		}

		$anonymised = $this->links->forSource(sourceFileId: $fileId) !== null;
		$copy = self::COPY_MISSING;
		if ($anonymised === true) {
			$copy = self::COPY_PRESENT;
		}

		return [
			'fileId' => $fileId,
			'name' => $node->getName(),
			'entityCounts' => $counts,
			'entityTypes' => $this->typeSummary(counts: $counts),
			'entityTotal' => array_sum($counts),
			'anonymisedCopy' => $anonymised,
			'copy' => $copy,
		];

	}//end row()

	/**
	 * The entity types with their counts as one line, such as "PERSON 2, EMAIL 1".
	 *
	 * @param array<string, int> $counts The count per entity type.
	 *
	 * @return string
	 */
	private function typeSummary(array $counts): string {
		$types = [];
		foreach ($counts as $type => $count) {
			$types[] = $type . ' ' . $count;
		}

		return implode(', ', $types);
	}//end typeSummary()
}//end class
