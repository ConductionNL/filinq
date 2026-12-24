<?php

/**
 * The usual anonymise run burns the reviewer's stored page scopes into its output.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/image-redaction/spec.md#requirement-a-page-a-page-range-or-a-whole-document-is-redacted-in-one-action-req-ddimr-009
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCP\Files\File;
use Throwable;

/**
 * Blanks the pages of stored page and range decisions in an anonymised PDF.
 *
 * A reviewer may decide pages (or ranges) of a PDF on a ground and leave the
 * commit to the usual anonymise run, the batch or the folder job. Those runs
 * write the `_anonymized` PDF through OpenRegister; this class then hands one
 * full-page region per decided page to OpenRegister's seam, which blanks the
 * page whatever it holds, and writes the bytes back. Filinq burns nothing.
 *
 * Fail closed: when page scopes are stored but cannot be burned (the source is
 * not a PDF, or the seam cannot burn PDF pages) the run is refused before
 * anything is written; when the burn of the written output fails, that output
 * is removed so no copy with the decided pages leaves the run.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/image-redaction/spec.md#requirement-a-page-a-page-range-or-a-whole-document-is-redacted-in-one-action-req-ddimr-009
 */
class PageScopeBurner {

	/**
	 * The refusal for a stored page scope on a document that is not a PDF.
	 */
	public const NOT_A_PDF = 'Pages of this document were decided for redaction, but only the pages of a PDF can be burned '
		. 'in an anonymise run, so nothing was written. Commit the decision on the document itself.';

	/**
	 * Constructor.
	 *
	 * @param ImageSeamGateway   $seam   OpenRegister's image seam.
	 * @param ScopeDecisionStore $scopes The reviewer's scope decisions.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ImageSeamGateway $seam,
		private readonly ScopeDecisionStore $scopes,
	) {

	}//end __construct()

	/**
	 * The pages the stored page and range decisions of a document cover, and their grounds.
	 *
	 * @param int $fileId The source document.
	 *
	 * @return array{pages: list<int>, bases: list<string>} The distinct pages in order, and the grounds.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function decidedPages(int $fileId): array {
		$pages = [];
		$bases = [];
		foreach ($this->scopes->decisionsFor(fileId: $fileId) as $decision) {
			$scope = (string) ($decision['scope'] ?? '');
			if ($scope !== ScopeRedactionService::SCOPE_PAGE && $scope !== ScopeRedactionService::SCOPE_RANGE) {
				continue;
			}

			$from = (int) ($decision['fromPage'] ?? 0);
			$to = (int) ($decision['toPage'] ?? $from);
			if ($from < 1 || $to < $from) {
				continue;
			}

			$pages = array_merge($pages, range($from, $to));
			$bases = array_merge($bases, array_map('strval', array_filter((array) ($decision['bases'] ?? []), 'is_scalar')));
		}

		$pages = array_values(array_unique($pages));
		sort($pages);

		return ['pages' => $pages, 'bases' => array_values(array_unique($bases))];

	}//end decidedPages()

	/**
	 * Refuse the run before anything is written when its stored page scopes cannot be burned.
	 *
	 * @param File $source The source document.
	 *
	 * @return void
	 *
	 * @throws ScopeDecisionRefusedException When pages are decided but the source is no PDF or the seam cannot burn them.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function assertBurnable(File $source): void {
		if ($this->decidedPages(fileId: (int) $source->getId())['pages'] === []) {
			return;
		}

		if ((string) $source->getMimeType() !== ImageSeamGateway::PDF_TYPE) {
			throw new ScopeDecisionRefusedException(message: self::NOT_A_PDF);
		}

		if ($this->seam->burnsPdfPages() === false) {
			throw new ScopeDecisionRefusedException(message: ScopeRedactionService::NO_SEAM);
		}

	}//end assertBurnable()

	/**
	 * Burn the decided pages of a document into the output its run wrote.
	 *
	 * @param int       $sourceFileId The source document.
	 * @param File|null $output       The `_anonymized` output, null when the run wrote none.
	 *
	 * @return int The pages burned, 0 when none were decided.
	 *
	 * @throws ScopeDecisionRefusedException When the output is missing, no PDF, or the seam refuses; the output is
	 *                                       removed and the link marked `imageRedactionPending`.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function burnInto(int $sourceFileId, ?File $output): int {
		$decided = $this->decidedPages(fileId: $sourceFileId);
		if ($decided['pages'] === []) {
			return 0;
		}

		if ($output === null) {
			throw new ScopeDecisionRefusedException(message: 'Pages were decided for redaction, but the run wrote no output to burn them into.');
		}

		$regions = array_map(
			static fn (int $page): array => ['page' => $page, 'box' => ScopeRedactionService::FULL_PAGE],
			$decided['pages']
		);

		try {
			$this->burnPages(output: $output, burn: ['regions' => $regions, 'bases' => $decided['bases']]);
		} catch (Throwable $e) {
			self::remove(output: $output);
			$this->scopes->markPending(fileId: $sourceFileId);
			throw new ScopeDecisionRefusedException(
				message: 'The decided pages could not be burned, so the anonymised copy was removed: ' . $e->getMessage(),
				previous: $e
			);
		}

		return count($regions);

	}//end burnInto()

	/**
	 * Burn the regions into the PDF output through the seam.
	 *
	 * @param File  $output The run's output.
	 * @param array $burn   The regions to burn (regions) and the bases per page (bases).
	 *
	 * @return void
	 *
	 * @throws ScopeDecisionRefusedException When the output is no PDF.
	 */
	private function burnPages(File $output, array $burn): void {
		if ((string) $output->getMimeType() !== ImageSeamGateway::PDF_TYPE) {
			throw new ScopeDecisionRefusedException(message: 'the output of this run is not a PDF.');
		}

		$output->putContent($this->seam->burnPdfBytes(pdf: $output, regions: $burn['regions'], bases: $burn['bases']));

	}//end burnPages()

	/**
	 * Remove an output that still shows decided pages; a failing removal is not hidden behind the refusal.
	 *
	 * @param File $output The output.
	 *
	 * @return void
	 */
	private static function remove(File $output): void {
		try {
			$output->delete();
		} catch (Throwable) {
			// The refusal that follows names the burn failure and the link is
			// marked pending, so a copy that could not be removed is not
			// reported as redacted.
			return;
		}

	}//end remove()
}//end class
