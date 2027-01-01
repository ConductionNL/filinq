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
	 * @param ConsentCrudServiceInterface $crudService Reads the consent records
	 * @param IL10N                       $l10n        Translates the refusals
	 * @param LoggerInterface             $logger      Logs a failed read
	 * @param IUserSession                $userSession Tells who is signed in
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ConsentAccess $access,
		private readonly ConsentCrudServiceInterface $crudService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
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

			return new JSONResponse($this->build(consents: $consents));
		} catch (Exception $e) {
			$this->logger->error('Failed to list consents' . $e->getMessage(), ['exception' => $e]);

			return new JSONResponse(['error' => $this->l10n->t('Failed to list consents')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

	}//end answerFor()

	/**
	 * Keep the per-document records, mark the policy-pre-empted ones and count them by status.
	 *
	 * A record without a scope counts as a document record. Records of scope
	 * entity belong to the Standing consents page and are left out of both the
	 * rows and the figures.
	 *
	 * @param array<int, array<string, mixed>> $consents The caller's consent records
	 *
	 * @return array{results: array<int, array<string, mixed>>, stats: array{total: int, pending: int, approved: int, objected: int}}
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
	 */
	private function build(array $consents): array {
		$rows = array_map([$this, 'withPolicyFlag'], $this->documentRecords(consents: $consents));

		return [
			'results' => $rows,
			'stats'   => [
				'total'    => count($rows),
				'pending'  => $this->countStatus(rows: $rows, status: 'pending'),
				'approved' => $this->countStatus(rows: $rows, status: 'consent_given'),
				'objected' => $this->countStatus(rows: $rows, status: 'objection_received'),
			],
		];
	}//end build()

	/**
	 * The records of scope document, in their order.
	 *
	 * @param array<int, array<string, mixed>> $consents The consent records
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function documentRecords(array $consents): array {
		return array_values(
			array_filter(
				$consents,
				static fn (array $consent): bool => (($consent['scope'] ?? 'document') === 'document')
			)
		);
	}//end documentRecords()

	/**
	 * The record with the marker the table shows beside an entity the policy pre-empted.
	 *
	 * @param array<string, mixed> $consent The consent record
	 *
	 * @return array<string, mixed>
	 */
	private function withPolicyFlag(array $consent): array {
		$consent['policyFlag'] = '';
		if (empty($consent['policyMatch']) === false) {
			$consent['policyFlag'] = 'policy';
		}

		return $consent;
	}//end withPolicyFlag()

	/**
	 * How many rows have this consent status.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows
	 * @param string                           $status The consent status
	 *
	 * @return int
	 */
	private function countStatus(array $rows, string $status): int {
		return count(array_filter($rows, static fn (array $row): bool => (($row['consentStatus'] ?? null) === $status)));
	}//end countStatus()
}//end class
