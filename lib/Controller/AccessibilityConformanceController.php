<?php

/**
 * POST api/validation/accessibility/{fileId}: validate a file against PDF/UA-1.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 * @spec     openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Exception\AccessibleRegenerationRefused;
use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\AccessibleRegenerationServiceInterface;
use OCA\Filinq\Kernel\Contracts\OwnFileResolverInterface;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceState;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the PDF/UA-1 check on a file in the caller's own folder and stores the report.
 */
class AccessibilityConformanceController extends Controller {
	use ChecksOwnPdf;

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request       The request.
	 * @param AccessibilityConformanceService $accessibility The PDF/UA check.
	 * @param OwnFileResolverInterface $ownFiles The caller's own files.
	 * @param IL10N                           $l10n          Translations.
	 * @param LoggerInterface                 $logger        The log.
	 * @param AccessibilityConformanceState   $states        Which accessibility signal is surfaced.
	 * @param AccessibleRegenerationServiceInterface|null $regeneration Regenerates a generated PDF as PDF/UA.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly AccessibilityConformanceService $accessibility,
		private readonly OwnFileResolverInterface $ownFiles,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly AccessibilityConformanceState $states = new AccessibilityConformanceState(),
		private readonly ?AccessibleRegenerationServiceInterface $regeneration = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Validate a file against PDF/UA-1 and store the report.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse {report}; 400 for a file that is not a PDF, 404 for
	 *                      one the caller cannot open, 503 with validated:false
	 *                      when veraPDF gives no verdict, 500 when the report
	 *                      cannot be stored.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
	 */
	#[NoAdminRequired]
	public function check(int $fileId): JSONResponse {
		$file = $this->ownPdf(fileId: $fileId);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		return $this->runCheck(file: $file, fileId: $fileId);

	}//end check()

	/**
	 * Run the validator on a file and answer with its report or the failure.
	 *
	 * @param \OCP\Files\File $file   The PDF file.
	 * @param int  $fileId The file id.
	 *
	 * @return JSONResponse The report, or the refusal.
	 *
	 * @spec exclude Helper of check(); the behaviour is specified there.
	 */
	private function runCheck($file, int $fileId): JSONResponse {
		try {
			$report = $this->accessibility->checkFile(file: $file, trigger: AccessibilityConformanceService::TRIGGER_MANUAL);
		} catch (VeraPdfException $e) {
			return $this->noVerdictFor(fileId: $fileId, e: $e);
		} catch (Throwable $e) {
			return $this->reportNotStored(fileId: $fileId, e: $e);
		}

		return new JSONResponse(['validated' => true, 'report' => $report]);
	}//end runCheck()

	/**
	 * The accessibility state of a file: its stored PDF/UA-1 report, the
	 * heuristic findings, and which of the two is surfaced. The validator's
	 * verdict wins when there is one; without it the heuristics are labelled
	 * as heuristic. Runs no validation.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse {report, conformance, heuristicFindings}; 400 for a
	 *                      file that is not a PDF, 404 for one the caller
	 *                      cannot open, 500 when the report cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-validator-verdict-is-the-authoritative-conformance-heuristics-remain-the-floor-req-ddpum-004
	 */
	#[NoAdminRequired]
	public function show(int $fileId): JSONResponse {
		$file = $this->ownPdf(fileId: $fileId);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		return $this->stateOf(file: $file, fileId: $fileId);

	}//end show()

	/**
	 * Read the stored report and answer with the file's accessibility state.
	 *
	 * @param \OCP\Files\File $file   The PDF file.
	 * @param int  $fileId The file id.
	 *
	 * @return JSONResponse The state, or the failure.
	 *
	 * @spec exclude Helper of show(); the behaviour is specified there.
	 */
	private function stateOf($file, int $fileId): JSONResponse {
		try {
			$report = $this->accessibility->reportFor(fileId: $fileId);
		} catch (Throwable $e) {
			return $this->stepFailed(
				log: '[AccessibilityConformanceController] the report could not be read',
				fileId: $fileId,
				e: $e,
				message: $this->l10n->t('The accessibility report could not be read. Try again later.')
			);
		}

		return $this->stateResponse(state: ['report' => $report, 'file' => $file, 'fileId' => $fileId]);
	}//end stateOf()

	/**
	 * The state answer: report, resolved conformance and heuristic findings.
	 *
	 * @param array{report: array|null, file: \OCP\Files\File, fileId: int} $state The stored report, the PDF file and its id.
	 *
	 * @return JSONResponse The state.
	 *
	 * @spec exclude Helper of show(); the behaviour is specified there.
	 */
	private function stateResponse(array $state): JSONResponse {
		$report    = $state['report'];
		$heuristic = $this->heuristicFindings(file: $state['file']);

		$available = $this->accessibility->isAvailable();

		return new JSONResponse(
			[
				'report' => $report,
				'conformance' => $this->states->resolve(report: $report, heuristicFindings: $heuristic, validatorAvailable: $available),
				'heuristicFindings' => $heuristic,
				'regenerable' => $this->isRegenerable(fileId: $state['fileId']),
			]
		);
	}//end stateResponse()

	/**
	 * Whether Filinq generated the file, so it can be regenerated as PDF/UA.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return bool True when regeneration is available and the file has a provenance.
	 */
	private function isRegenerable(int $fileId): bool {
		return ($this->regeneration !== null && $this->regeneration->provenanceOf(fileId: $fileId) !== null);
	}//end isRegenerable()

	/**
	 * Regenerate a PDF Filinq generated as PDF/UA: a new version is stored
	 * only when the new copy passes the check, otherwise the original stays.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse {replaced, report}; 400 for a file that is not a PDF,
	 *                      403 for one the caller cannot change, 404 for one
	 *                      they cannot open, 409 with not-generated-by-filinq
	 *                      for a PDF Filinq did not generate, 503 when veraPDF
	 *                      gives no verdict, 500 when the copy cannot be made.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-document-filinq-generated-can-be-regenerated-as-pdfua-an-imported-one-cannot-req-ddpum-008
	 */
	#[NoAdminRequired]
	public function regenerate(int $fileId): JSONResponse {
		$file = $this->regenerablePdf(fileId: $fileId);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		return $this->regenerated(file: $file, fileId: $fileId);

	}//end regenerate()

	/**
	 * Regenerate the PDF and answer with the result or the refusal.
	 *
	 * @param \OCP\Files\File $file   The PDF file.
	 * @param int  $fileId The file id.
	 *
	 * @return JSONResponse The result, or the refusal.
	 *
	 * @spec exclude Helper of regenerate(); the behaviour is specified there.
	 */
	private function regenerated($file, int $fileId): JSONResponse {
		try {
			$result = $this->regeneration->regenerate(file: $file, userId: $this->ownFiles->userId());
		} catch (AccessibleRegenerationRefused $e) {
			return $this->notGeneratedByFilinq(reason: $e->getReason());
		} catch (VeraPdfException $e) {
			return $this->noVerdict(reason: $e->getReason(), message: $this->unavailableMessage(reason: $e->getReason()));
		} catch (Throwable $e) {
			return $this->copyNotMade(fileId: $fileId, e: $e);
		}//end try

		return new JSONResponse($result);
	}//end regenerated()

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

	/**
	 * Log and answer a run that gave no verdict.
	 *
	 * @param int              $fileId The file id.
	 * @param VeraPdfException $e      The validator failure, with its reason and message.
	 *
	 * @return JSONResponse The 503 answer.
	 *
	 * @spec exclude Helper of check(); the behaviour is specified there.
	 */
	private function noVerdictFor(int $fileId, VeraPdfException $e): JSONResponse {
		$reason = $e->getReason();
		$this->logger->warning(
			message: '[AccessibilityConformanceController] no verdict',
			context: ['fileId' => $fileId, 'reason' => $reason, 'error' => $e->getMessage()]
		);

		return $this->noVerdict(reason: $reason, message: $this->unavailableMessage(reason: $reason));
	}//end noVerdictFor()

	/**
	 * Answer a check whose report could not be stored.
	 *
	 * @param int       $fileId The file id.
	 * @param Throwable $e      The failure.
	 *
	 * @return JSONResponse The 500 answer.
	 *
	 * @spec exclude Helper of check(); the behaviour is specified there.
	 */
	private function reportNotStored(int $fileId, Throwable $e): JSONResponse {
		return $this->stepFailed(
			log: '[AccessibilityConformanceController] the report could not be stored',
			fileId: $fileId,
			e: $e,
			message: $this->l10n->t('The check ran, but its report could not be stored. Try again later.')
		);
	}//end reportNotStored()

	/**
	 * Answer a regeneration that could not make the accessible copy.
	 *
	 * @param int       $fileId The file id.
	 * @param Throwable $e      The failure.
	 *
	 * @return JSONResponse The 500 answer.
	 *
	 * @spec exclude Helper of regenerate(); the behaviour is specified there.
	 */
	private function copyNotMade(int $fileId, Throwable $e): JSONResponse {
		return $this->stepFailed(
			log: '[AccessibilityConformanceController] the accessible copy could not be made',
			fileId: $fileId,
			e: $e,
			message: $this->l10n->t('The document could not be made accessible. Try again later.')
		);
	}//end copyNotMade()
}//end class
