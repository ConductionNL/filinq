<?php

/**
 * Consent overview controller
 *
 * Answers the rows and key figures the Consent page reads.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 * @copyright 2026 Conduction B.V.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use Exception;
use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Service\ConsentAccess;
use OCA\Filinq\Service\ConsentOverview;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The consent overview endpoint.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 */
class ConsentOverviewController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * Constructor for ConsentOverviewController
	 *
	 * @param string                      $appName     The application name
	 * @param IRequest                    $request     The request object
	 * @param ConsentAccess               $access      Says which records the caller may read
	 * @param ConsentOverview             $overview    Shapes the rows and the key figures
	 * @param ConsentCrudServiceInterface $crudService Reads the consent records
	 * @param IUserSession                $userSession Tells who is signed in
	 * @param IL10N                       $l10n        Translates the refusals
	 * @param LoggerInterface             $logger      Logs a failed read
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ConsentAccess $access,
		private readonly ConsentOverview $overview,
		private readonly ConsentCrudServiceInterface $crudService,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * List the caller's per-document consent records with the key figures
	 *
	 * `results` are the rows, `stats` the totals above them. The access path is
	 * the consent list's: 401 when nobody is signed in, 400 when the register is
	 * not configured, and only the caller's own records unless they are an officer.
	 *
	 * @return JSONResponse JSON response with `results` and `stats`
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
	 */
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		$config = $this->crudService->getConsentConfig();
		if ($config === null) {
			return new JSONResponse(
				['error' => $this->l10n->t('PublicationConsent register/schema not configured')],
				Http::STATUS_BAD_REQUEST
			);
		}

		return $this->answerFor(uid: $user->getUID(), config: $config);

	}//end index()

	/**
	 * The overview of the records this user may read, or the 500 when the read fails.
	 *
	 * @param string $uid    The signed-in user
	 * @param array  $config The consent register configuration
	 *
	 * @return JSONResponse
	 */
	private function answerFor(string $uid, array $config): JSONResponse {
		try {
			$filter   = $this->access->ownerFilter(uid: $uid);
			$consents = $this->crudService->listConsents($config['register'], $config['schema'], $filter);

			return new JSONResponse($this->overview->build($consents));
		} catch (Exception $e) {
			$this->logger->error('Failed to list consents' . $e->getMessage(), ['exception' => $e]);

			return new JSONResponse(['error' => $this->l10n->t('Failed to list consents')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

	}//end answerFor()
}//end class
