<?php

/**
 * ChecksOwnPdf — the caller's own PDF for the accessibility endpoints, and their answers.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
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

namespace OCA\Filinq\Controller;

use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Service\Validation\AccessibilityChecks;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use Throwable;

/**
 * Resolves the PDF an accessibility endpoint works on and builds the answers
 * when there is none or no verdict (used by AccessibilityConformanceController,
 * whose `$ownFiles`, `$l10n`, `$logger` and `$regeneration` properties it reads).
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
 */
trait ChecksOwnPdf {
	use ResolvesOwnFile;

	/**
	 * The 503 answer when veraPDF gave no verdict.
	 *
	 * @param VeraPdfException $e Why no verdict came.
	 *
	 * @return JSONResponse The 503 response, with validated:false.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
	 */
	private function noVerdict(VeraPdfException $e): JSONResponse {
		return $this->answerUnavailable(
			body: ['validated' => false, 'reason' => $e->getReason(), 'error' => $this->unavailableMessage(reason: $e->getReason())]
		);

	}//end noVerdict()

	/**
	 * The 409 answer for a PDF Filinq did not generate.
	 *
	 * @param string $reason The refusal reason.
	 *
	 * @return JSONResponse The 409 response.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-document-filinq-generated-can-be-regenerated-as-pdfua-an-imported-one-cannot-req-ddpum-008
	 */
	private function notGeneratedByFilinq(string $reason): JSONResponse {
		return new JSONResponse(
			[
				'reason' => $reason,
				'error' => $this->l10n->t(
					'Filinq did not generate this PDF and does not retag imported pages, so it cannot make it accessible. Re-author it from an accessible source.'
				),
			],
			Http::STATUS_CONFLICT
		);

	}//end notGeneratedByFilinq()

	/**
	 * The PDF to regenerate, or why it cannot be before anything is tried: the caller cannot
	 * open or change it, it is not a PDF, or regeneration is not wired.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return File|JSONResponse The PDF, or the 404, 400, 403 or 500 answer.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-document-filinq-generated-can-be-regenerated-as-pdfua-an-imported-one-cannot-req-ddpum-008
	 */
	private function regenerablePdf(int $fileId): File|JSONResponse {
		$file = $this->ownPdf(fileId: $fileId);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		if ($file->isUpdateable() === false) {
			return new JSONResponse(['error' => $this->l10n->t('You cannot change this file.')], Http::STATUS_FORBIDDEN);
		}

		if ($this->regeneration === null) {
			return new JSONResponse(
				['error' => $this->l10n->t('The document could not be made accessible. Try again later.')],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}

		return $file;

	}//end regenerablePdf()

	/**
	 * The heuristic accessibility findings of a file at default severities.
	 *
	 * @param File $file The PDF.
	 *
	 * @return array<int, array<string, mixed>> The findings; none when the file cannot be read.
	 */
	private function heuristicFindings(File $file): array {
		try {
			$content = $file->getContent();
		} catch (Throwable) {
			return [];
		}

		return (new AccessibilityChecks())->findings(profile: [], mime: 'application/pdf', content: $content);

	}//end heuristicFindings()

	/**
	 * The PDF with this id in the caller's own folder, or the answer when there is none.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return File|JSONResponse The PDF; 404 for a file the caller cannot open, 400 for one that is not a PDF.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
	 */
	private function ownPdf(int $fileId): File|JSONResponse {
		$file = $this->ownFile(fileId: $fileId);
		if ($file === null) {
			return $this->answerNotFound(body: ['error' => $this->l10n->t('File not found')]);
		}

		if ($file->getMimetype() !== 'application/pdf') {
			return $this->answerBadRequest(body: ['error' => $this->l10n->t('Only a PDF can be checked against the PDF/UA standard.')]);
		}

		return $file;

	}//end ownPdf()

	/**
	 * Why no verdict came, for the person who asked. Never a verdict itself.
	 *
	 * @param string $reason A VeraPdfException reason.
	 *
	 * @return string The sentence.
	 */
	private function unavailableMessage(string $reason): string {
		return match ($reason) {
			VeraPdfException::REASON_UNAVAILABLE => $this->l10n->t(
				'The PDF/UA validator is not installed on the server, so this document was not checked for PDF/UA conformance.'
			),
			VeraPdfException::REASON_TIMEOUT => $this->l10n->t(
				'The PDF/UA validator took too long and was stopped, so this document was not checked for PDF/UA conformance.'
			),
			default => $this->l10n->t('The PDF/UA validator could not read this document, so it was not checked for PDF/UA conformance.'),
		};

	}//end unavailableMessage()
}//end trait
