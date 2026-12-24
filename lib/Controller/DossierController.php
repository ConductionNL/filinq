<?php

/**
 * Dossier Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * HTTP entry points for dossier-level operations. Currently surfaces a
 * single endpoint — `POST /api/anonymization/dossier/{dossierId}/grondslagen-pdf`
 * — which (re)generates the per-dossier grondslagen summary PDF aggregating
 * every redacted entity under the dossier's folder. See
 * `LegalBasesSummaryService::renderDossierSummary` for the render itself.
 *
 * Authentication is required (the route is `@NoAdminRequired` but
 * non-anonymous).
 *
 * ⚠️ Authorisation, stated accurately. This header used to say the caller
 * "MUST be able to read the dossier object via OpenRegister's standard RBAC".
 * Half of that sentence is enforced and half is not:
 *
 *  - The FILE half is real. `renderDossierSummary` walks the dossier folder
 *    through the session user's view, so a file the operator cannot see does
 *    not enter the summary.
 *  - The OBJECT half is not. The pre-render check resolves to an existence
 *    test only, because the `dossier` schema declares `"authorization": null`
 *    and OpenRegister treats an unconfigured cascade as open. See
 *    `DossierSummaryDataService::assertDossierReadable()`.
 *
 * So any authenticated user in the organisation can trigger a regen for any
 * dossier uuid they can name; what they get back is scoped to the files they
 * can already see. Tracked in ConductionNL/filinq#441.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use Exception;
use OCA\Filinq\Kernel\Contracts\LegalBasesSummaryServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for dossier-level endpoints.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class DossierController extends Controller {
	use AnswersNotAuthenticated;
	/**
	 * Constructor for DossierController.
	 *
	 * @param string $appName The application name.
	 * @param IRequest $request The current HTTP request.
	 * @param LoggerInterface $logger Logger for error reporting.
	 * @param LegalBasesSummaryServiceInterface $grondslagenSummary Per-dossier renderer.
	 * @param IL10N $l10n Localisation service.
	 * @param IUserSession $userSession User session for auth check.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly LegalBasesSummaryServiceInterface $grondslagenSummary,
		private readonly IL10N $l10n,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Regenerate the per-dossier grondslagen summary PDF.
	 *
	 * Walks every file under the dossier folder, aggregates anonymised
	 * entities + their grondslagen, and writes the resulting summary PDF
	 * to `<dossier-folder>/grondslagen.pdf`. The dossier object's
	 * `configuration.grondslagen.{fileId, lastGeneratedAt}` is updated on
	 * success so the dossier UI can badge the report as fresh.
	 *
	 * @param string $dossierId The OR dossier object UUID.
	 *
	 * @return JSONResponse The generated file's metadata, or an error payload.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/archive/2026-11-17-fix-dossier-grondslagen-route-mismatch/tasks.md#task-R-2.1
	 */
	public function generateGrondslagenSummary(string $dossierId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->grondslagenSummary->authorizeAccess(dossierId: $dossierId);
		} catch (Exception $e) {
			// OpenRegister's mapper throws DoesNotExistException for an unknown
			// id; the access check throws code 403. Both are a refusal.
			if (($e instanceof DoesNotExistException) === false && $e->getCode() !== Http::STATUS_FORBIDDEN) {
				throw $e;
			}

			return $this->refused();
		}

		return $this->renderSummary(dossierId: $dossierId);
	}//end generateGrondslagenSummary()

	/**
	 * Render the dossier's summary and describe the file, or answer 500 when the render fails.
	 *
	 * Only called after the access check in generateGrondslagenSummary() passed.
	 *
	 * @param string $dossierId The OR dossier object UUID.
	 *
	 * @return JSONResponse The generated file's metadata, or an error payload.
	 *
	 * @spec openspec/changes/archive/2026-11-17-fix-dossier-grondslagen-route-mismatch/tasks.md#task-R-2.1
	 */
	private function renderSummary(string $dossierId): JSONResponse {
		try {
			$file = $this->grondslagenSummary->renderDossierSummary(dossierUuid: $dossierId);

			return $this->summaryResponse(file: $file);
		} catch (Exception $e) {
			$this->logger->error(
				'DossierController::generateGrondslagenSummary failed: ' . $e->getMessage(),
				['dossierId' => $dossierId, 'exception' => $e]
			);
			return $this->summaryFailure(exception: $e);
		}//end try
	}//end renderSummary()

	/**
	 * The generated dossier summary file as a response.
	 *
	 * @param mixed $file The generated file.
	 *
	 * @return JSONResponse The file's id, name, path and size.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function summaryResponse(mixed $file): JSONResponse {
		return new JSONResponse(
			[
				'fileId' => $file->getId(),
				'filename' => $file->getName(),
				'filePath' => $file->getPath(),
				'size' => $file->getSize(),
				'generatedAt' => date('c'),
			]
		);

	}//end summaryResponse()

	/**
	 * The 500 response for a dossier summary that could not be generated.
	 *
	 * @param Exception $exception What failed.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function summaryFailure(Exception $exception): JSONResponse {
		return new JSONResponse(
			[
				'error' => $this->l10n->t(
					'Failed to generate dossier summary: %s',
					[$exception->getMessage()]
				),
			],
			500
		);

	}//end summaryFailure()

	/**
	 * The answer for a dossier that is unknown or not readable. One answer for
	 * both, so the endpoint does not tell an outsider which dossiers exist.
	 *
	 * @return JSONResponse A 403 with a localised error.
	 *
	 * @spec openspec/changes/archive/2026-11-17-fix-dossier-grondslagen-route-mismatch/tasks.md#task-R-2.1
	 */
	private function refused(): JSONResponse {
		return new JSONResponse(
			['error' => $this->l10n->t('This dossier does not exist or you may not read it.')],
			Http::STATUS_FORBIDDEN
		);

	}//end refused()
}//end class
