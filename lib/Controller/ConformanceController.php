<?php

/**
 * The PDF/A conformance check on a document: read the stored reports, or
 * run veraPDF and store a new one.
 *
 * A file is looked up in the caller's own folder only; one they cannot
 * open is a 404 with the same body as one that does not exist.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-2.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\ConformanceServiceInterface;
use OCA\Filinq\Kernel\Contracts\OwnFileResolverInterface;
use OCA\Filinq\Settings\FilinqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GET and POST api/validation/conformance/{fileId}.
 */
class ConformanceController extends Controller {
	use ResolvesOwnFile;

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request     The request.
	 * @param ConformanceServiceInterface $conformance The conformance check.
	 * @param OwnFileResolverInterface $ownFiles The caller's own files.
	 * @param IL10N              $l10n        Translations.
	 * @param LoggerInterface    $logger      The log.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly ConformanceServiceInterface $conformance,
		private readonly OwnFileResolverInterface $ownFiles,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * The PDF/A validator's status for the admin settings row.
	 *
	 * GET /api/validation/conformance-status
	 *
	 * @return JSONResponse {enabled, available, version}
	 *
	 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-3.2
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function status(): JSONResponse {
		return new JSONResponse($this->conformance->status());

	}//end status()

	/**
	 * The stored reports for a file, and whether a new check can run.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse {available, reports: {file?, conversionOutput?}}, or 404.
	 *
	 * @no-admin-idor-exempt the file is resolved by ownFile(), which opens it
	 *       only in the caller's own folder, and the reports are read only after
	 *       that, so a caller who cannot open the file gets a 404.
	 *
	 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-2.3
	 */
	#[NoAdminRequired]
	public function show(int $fileId): JSONResponse {
		$file = $this->ownFile(fileId: $fileId);
		if ($file === null) {
			return $this->notFound();
		}

		return $this->reportsOf(fileId: $fileId);

	}//end show()

	/**
	 * The stored reports of a file and whether the validator is available.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The reports, or the failure.
	 *
	 * @spec exclude Helper of show(); the behaviour is specified there.
	 */
	private function reportsOf(int $fileId): JSONResponse {
		try {
			$reports = $this->conformance->reportsFor(fileId: $fileId);
		} catch (Throwable $e) {
			return $this->stepFailed(
				log: '[ConformanceController] reports could not be read',
				fileId: $fileId,
				e: $e,
				message: $this->l10n->t('The conformance report could not be read. Try again later.')
			);
		}

		return new JSONResponse(['available' => $this->conformance->isAvailable(), 'reports' => (object) $reports]);
	}//end reportsOf()

	/**
	 * Run veraPDF on a file and store the report.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The report; 400 for a file that is not a PDF,
	 *                      404 for one the caller cannot open, 503 when
	 *                      veraPDF gives no verdict.
	 *
	 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-2.3
	 */
	#[NoAdminRequired]
	public function check(int $fileId): JSONResponse {
		$file = $this->ownFile(fileId: $fileId);
		if ($file === null) {
			return $this->notFound();
		}

		if ($file->getMimetype() !== 'application/pdf') {
			return $this->answerBadRequest(body: ['error' => $this->l10n->t('Only a PDF can be checked against the PDF/A standard.')]);
		}

		return $this->runCheck(file: $file, fileId: $fileId);

	}//end check()

	/**
	 * Run veraPDF on a file and answer with the report or the failure.
	 *
	 * @param \OCP\Files\File $file   The PDF.
	 * @param int               $fileId The file id.
	 *
	 * @return JSONResponse The report, or the failure.
	 *
	 * @spec exclude Helper of check(); the behaviour is specified there.
	 */
	private function runCheck($file, int $fileId): JSONResponse {
		try {
			$report = $this->conformance->checkFile(file: $file, trigger: ConformanceServiceInterface::TRIGGER_MANUAL);
		} catch (VeraPdfException $e) {
			return $this->noVerdict(fileId: $fileId, reason: $e->getReason(), error: $e->getMessage());
		} catch (Throwable $e) {
			return $this->reportNotStored(fileId: $fileId, e: $e);
		}

		return new JSONResponse(['report' => $report]);
	}//end runCheck()

	/**
	 * Log and answer a run that gave no verdict.
	 *
	 * @param int    $fileId The file id.
	 * @param string $reason The VeraPdfException reason.
	 * @param string $error  The exception message.
	 *
	 * @return JSONResponse The 503 answer.
	 *
	 * @spec exclude Helper of check(); the behaviour is specified there.
	 */
	private function noVerdict(int $fileId, string $reason, string $error): JSONResponse {
		$this->logger->warning(
			message: '[ConformanceController] no verdict',
			context: ['fileId' => $fileId, 'reason' => $reason, 'error' => $error]
		);

		return $this->answerUnavailable(body: ['reason' => $reason, 'error' => $this->unavailableMessage(reason: $reason)]);
	}//end noVerdict()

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
			log: '[ConformanceController] the report could not be stored',
			fileId: $fileId,
			e: $e,
			message: $this->l10n->t('The check ran, but its report could not be stored. Try again later.')
		);
	}//end reportNotStored()

	/**
	 * The 404 every unresolvable file gets.
	 *
	 * @return JSONResponse The response.
	 */
	private function notFound(): JSONResponse {
		return $this->answerNotFound(body: ['error' => $this->l10n->t('File not found')]);

	}//end notFound()

	/**
	 * Why no verdict came, for the person who asked.
	 *
	 * @param string $reason A VeraPdfException reason.
	 *
	 * @return string The sentence.
	 */
	private function unavailableMessage(string $reason): string {
		return match ($reason) {
			VeraPdfException::REASON_UNAVAILABLE => $this->l10n->t('The PDF/A validator is not installed on the server, so this document was not checked.'),
			VeraPdfException::REASON_TIMEOUT => $this->l10n->t('The PDF/A validator took too long and was stopped, so this document was not checked.'),
			default => $this->l10n->t('The PDF/A validator could not read this document, so it was not checked.'),
		};

	}//end unavailableMessage()
}//end class
