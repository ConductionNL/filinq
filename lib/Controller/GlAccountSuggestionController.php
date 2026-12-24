<?php

/**
 * GL Account Suggestion Controller
 *
 * REST API controller for the GL-account ("grootboekrekening") suggestion
 * endpoint that sits on top of an existing financial extraction.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Controller\Support\AnswersMissingRecord;
use Exception;
use OCA\Filinq\Controller\Support\TranslatedErrorAnswer;
use OCA\Filinq\Kernel\Contracts\GlAccountSuggestionServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for the GL-account suggestion endpoint.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
 */
class GlAccountSuggestionController extends Controller {

	use AnswersMissingRecord;
	use AnswersNotAuthenticated;

	/**
	 * Constructor.
	 *
	 * @param string $appName The application name.
	 * @param IRequest $request The request object.
	 * @param GlAccountSuggestionServiceInterface $suggestionService Suggestion orchestration service.
	 * @param IUserSession $userSession User session for authentication.
	 * @param IL10N $l10n Localization service.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly GlAccountSuggestionServiceInterface $suggestionService,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Compute a GL-account suggestion for a prior financial extraction
	 * (REQ-GLS-06).
	 *
	 * Accepts an optional `{candidateAccounts: [{code, label}]}` body to
	 * constrain/seed ranking, and dispatches
	 * `nl.conduction.filinq.gl-account.suggested` on success.
	 *
	 * @param string $id The `financialExtraction` object id.
	 *
	 * @return JSONResponse The ranked suggestion result.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
	 */
	public function suggestAccount(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$sourceApp = (string)$this->request->getParam('sourceApp', '');

			$result = $this->suggestionService->suggest(
				extractionId: $id,
				candidateAccounts: $this->candidateAccounts(),
				sourceApp: $sourceApp,
				requestedBy: $user->getUID()
			);

			return new JSONResponse($result);
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to compute GL-account suggestion', exception: $e);
		}

	}//end suggestAccount()

	/**
	 * The candidate accounts of the request; anything that is not a list counts as none.
	 *
	 * @return array<int|string, mixed> The candidate accounts.
	 */
	private function candidateAccounts(): array {
		$candidateAccounts = $this->request->getParam('candidateAccounts', []);
		if (is_array($candidateAccounts) === false) {
			return [];
		}

		return $candidateAccounts;

	}//end candidateAccounts()

	/**
	 * Build an error JSON response with logging (mirrors
	 * ExtractionController::errorResponse() — never echoes exception text).
	 *
	 * @param string $message The log message prefix.
	 * @param Exception $exception The exception.
	 *
	 * @return JSONResponse The error response.
	 */
	private function errorResponse(string $message, Exception $exception): JSONResponse {
		return (new TranslatedErrorAnswer(logger: $this->logger, l10n: $this->l10n))->answer(message: $message, exception: $exception);

	}//end errorResponse()
}//end class
