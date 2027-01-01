<?php

/**
 * Consent Controller
 *
 * Controller for GDPR publication consent operations.
 * Provides endpoints for managing consent records.
 * Delegates CRUD logic to ConsentCrudService.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/consent-management/spec.md
 * @spec openspec/specs/consent-management/spec.md
 * @spec openspec/specs/consent-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use Exception;
use OCA\Filinq\Exception\PolicyRejectedException;
use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Service\ConsentAccess;
use OCA\Filinq\Service\ConsentOverview;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for consent-specific endpoints
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/consent-endpoint-hardening/spec.md
 */
class ConsentController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * Longest value each text field of a publicationConsent may hold, as the
	 * register's schema declares it (lib/Settings/filinq_register.json). The
	 * store has columns of exactly that width, so a longer value is refused
	 * here with a 400 instead of failing in the database with a 500.
	 *
	 * @var array<string, int>
	 */
	private const MAX_LENGTHS = [
		'entityText'      => 500,
		'entityKey'       => 50,
		'contactEmail'    => 255,
		'contactAddress'  => 500,
		'objectionReason' => 2000,
		'legalBasis'      => 500,
		'notes'           => 2000,
	];

	/**
	 * Who may read and change which consent record.
	 *
	 * @var ConsentAccess
	 */
	private readonly ConsentAccess $access;

	/**
	 * Constructor for ConsentController
	 *
	 * @param string $appName The application name
	 * @param IRequest $request The request object
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param ConsentCrudServiceInterface $crudService CRUD service for consent records
	 * @param IL10N $l10n The localization service
	 * @param IUserSession $userSession User session for authentication
	 * @param IGroupManager $groupManager Group manager for admin checks
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly ConsentCrudServiceInterface $crudService,
		private readonly IL10N $l10n,
		private readonly IUserSession $userSession,
		IGroupManager $groupManager,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->access = new ConsentAccess(userSession: $userSession, groupManager: $groupManager);

	}//end __construct()

	/**
	 * Build an error JSON response with logging
	 *
	 * Oracle-free (signing-trust-rebuild REQ-DDSTR-009, closing the #283
	 * residual): the response body carries ONLY a generic translated message —
	 * never the exception text, a record identifier, or any other detail that
	 * differs by failure class. Full detail goes to the logger only. Mirrors
	 * the fix already shipped on `SigningController::errorResponse()`
	 * (filinq#100 / Wilco #6). A legitimate HTTP status carried on the
	 * exception code (e.g. 400 for invalid input) is still honoured so client
	 * errors are not masked as a generic 500.
	 *
	 * @param string $message The log message prefix
	 * @param Exception $exception The exception
	 *
	 * @return JSONResponse The error response
	 *
	 * @spec openspec/specs/consent-endpoint-hardening/spec.md
	 */
	private function errorResponse(string $message, Exception $exception): JSONResponse {
		$this->logger->error($message . $exception->getMessage(), ['exception' => $exception]);

		$statusCode = Http::STATUS_INTERNAL_SERVER_ERROR;
		if ($exception->getCode() >= 400 && $exception->getCode() < 600) {
			$statusCode = $exception->getCode();
		}

		return new JSONResponse(
			['error' => $this->l10n->t($message)],
			$statusCode
		);

	}//end errorResponse()

	/**
	 * Build a not-configured error response
	 *
	 * @return JSONResponse The 400 error response
	 */
	private function notConfiguredResponse(): JSONResponse {
		return new JSONResponse(
			['error' => $this->l10n->t('PublicationConsent register/schema not configured')],
			400
		);

	}//end notConfiguredResponse()

	/**
	 * The signed-in caller with the consent register configuration, or the
	 * refusal: 401 when nobody is signed in (before the configuration is
	 * read), 400 when the configuration is missing.
	 *
	 * @return array{user: \OCP\IUser, config: array}|JSONResponse
	 */
	private function signedInConsentRequest(): array|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		$config = $this->crudService->getConsentConfig();
		if ($config === null) {
			return $this->notConfiguredResponse();
		}

		return ['user' => $user, 'config' => $config];

	}//end signedInConsentRequest()

	/**
	 * The 404 for a consent record that does not exist or that the caller may
	 * not see; both answer the same so existence cannot be probed.
	 *
	 * @return JSONResponse
	 */
	private function consentNotFound(): JSONResponse {
		return new JSONResponse(
			['error' => $this->l10n->t('Consent record not found')],
			404
		);

	}//end consentNotFound()

	/**
	 * List consent records
	 *
	 * @return JSONResponse JSON response with list of consent records
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function index(): JSONResponse {
		try {
			$request = $this->signedInConsentRequest();
			if ($request instanceof JSONResponse) {
				return $request;
			}

			// The caller is bound once by the guard, rather than fetched a
			// second time and re-checked, so the non-null is provable to every
			// analyser and no second session lookup is made.
			$config = $request['config'];
			$filter = $this->access->ownerFilter(uid: $request['user']->getUID());

			return new JSONResponse($this->crudService->listConsents($config['register'], $config['schema'], $filter));
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to list consents', exception: $e);
		}//end try

	}//end index()

	/**
	 * List the caller's per-document consent records with the key figures
	 *
	 * The Consent page reads this: `results` are the rows, `stats` the totals above them.
	 *
	 * @return JSONResponse JSON response with `results` and `stats`
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
	 */
	public function overview(): JSONResponse {
		try {
			$request = $this->signedInConsentRequest();
			if ($request instanceof JSONResponse) {
				return $request;
			}

			$config = $request['config'];
			$filter = $this->access->ownerFilter(uid: $request['user']->getUID());
			$consents = $this->crudService->listConsents($config['register'], $config['schema'], $filter);

			return new JSONResponse(ConsentOverview::build($consents));
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to list consents', exception: $e);
		}//end try

	}//end overview()

	/**
	 * Build the 403 response for a policy-prohibited consent request
	 *
	 * A `PolicyRejectedException` is NOT an internal failure: it is the
	 * deliberate, client-visible outcome mandated by the `consent-management`
	 * capability ("Requirement: Prohibition match MUST throw
	 * `PolicyRejectedException` ... No publicationConsent record MUST be
	 * created or updated"). Routing it through {@see errorResponse()} mapped
	 * its `code = 0` onto HTTP 500 and discarded the rule identity the
	 * exception exists to carry, so every prohibited create looked like a
	 * server crash.
	 *
	 * The rule UUID and name ARE returned to the caller. This is a deliberate,
	 * bounded carve-out from the oracle-free rule on {@see errorResponse()}:
	 * the identical disclosure is already mandated on the anonymise gate's 422
	 * body by `anonymisation-prohibition-gate` ("The `ruleName` MUST be the
	 * prohibition rule's `primaryName`, included to help the operator
	 * understand WHY the entity is required to be anonymised"). The caller
	 * supplied the matching entity text itself, so the response reveals only
	 * which rule answered — not the existence of any record it does not own.
	 *
	 * @param PolicyRejectedException $exception The typed rejection.
	 *
	 * @return JSONResponse The 403 response carrying the rule identity
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	private function policyRejectedResponse(PolicyRejectedException $exception): JSONResponse {
		$rule = ['ruleUuid' => $exception->getRuleUuid(), 'ruleName' => $exception->getRuleName()];
		$this->logger->info('Consent creation rejected by a publication-prohibition rule', $rule);

		return new JSONResponse(
			(['error' => $this->l10n->t('Publication prohibited by policy rule'), 'matchKind' => 'prohibition'] + $rule),
			Http::STATUS_FORBIDDEN
		);

	}//end policyRejectedResponse()

	/**
	 * Create a new consent request for a detected entity
	 *
	 * Idempotent on `(documentId, entityKey, scope: "document")`. The service
	 * reports which branch it took through `wasUpdated`; the status line MUST
	 * agree with it. HTTP 201 is reserved for "a new resource was created"
	 * (RFC 9110 §15.3.2), so an idempotent re-submit — which creates nothing —
	 * answers 200. Before this fix the controller returned a hardcoded 201
	 * while the very same body said `wasUpdated: true`.
	 *
	 * @return JSONResponse JSON response with the created (201) or updated (200) consent record
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 *
	 * @no-admin-idor-exempt object access runs under OpenRegister's RBAC,
	 * which is ON by default. This method passes no `_rbac: false`, and none
	 * of the services it reaches does either — the 22 real opt-outs in this
	 * app are in the dossier, policy, consent-validator and custom-dictionary
	 * paths, none of which this endpoint touches. The data layer is the guard,
	 * so an id belonging to another tenant returns nothing.
	 */
	public function create(): JSONResponse {
		try {
			return $this->createConsent();
		} catch (PolicyRejectedException $e) {
			return $this->policyRejectedResponse(exception: $e);
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to create consent', exception: $e);
		}//end try

	}//end create()

	/**
	 * Validate the request and create the consent.
	 *
	 * @return JSONResponse 401 without a user, 400 for invalid input, else the saved consent.
	 *
	 * @throws PolicyRejectedException When a publication-prohibition rule refuses the consent.
	 * @throws Exception               When the consent cannot be saved.
	 */
	private function createConsent(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		$data = $this->request->getParams();
		$invalid = ($this->missingFieldResponse(data: $data) ?? $this->tooLongResponse(data: $data));
		if ($invalid !== null) {
			return $invalid;
		}

		return $this->persistedResponse(data: $data);

	}//end createConsent()

	/**
	 * Save a validated consent: 201 when it is new, 200 when it updated an existing one.
	 *
	 * @param array<string, mixed> $data The validated request data.
	 *
	 * @return JSONResponse The saved consent, or the not-configured answer.
	 *
	 * @throws PolicyRejectedException When a publication-prohibition rule refuses the consent.
	 * @throws Exception               When the consent cannot be saved.
	 */
	private function persistedResponse(array $data): JSONResponse {
		$config = $this->crudService->getConsentConfig();
		if ($config === null) {
			return $this->notConfiguredResponse();
		}

		$result     = $this->crudService->createFromRequest($data, $config['register'], $config['schema']);
		$statusCode = Http::STATUS_CREATED;
		if (($result['wasUpdated'] ?? false) === true) {
			$statusCode = Http::STATUS_OK;
		}

		return new JSONResponse($result, $statusCode);

	}//end persistedResponse()

	/**
	 * The 400 answer for the first required consent field the request leaves empty.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return JSONResponse|null The refusal, or null when every required field is there.
	 */
	private function missingFieldResponse(array $data): ?JSONResponse {
		foreach (['documentId', 'entityType', 'entityText'] as $field) {
			if (empty($data[$field]) === true) {
				return new JSONResponse(
					['error' => $this->l10n->t('Missing required field: %s', [$field])],
					400
				);
			}
		}

		return null;

	}//end missingFieldResponse()

	/**
	 * Get a specific consent record
	 *
	 * @param string $id The consent record UUID
	 *
	 * @return JSONResponse JSON response with consent record
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function show(string $id): JSONResponse {
		try {
			$request = $this->signedInConsentRequest();
			if ($request instanceof JSONResponse) {
				return $request;
			}

			$consent = $this->crudService->getConsent($id, $request['config']['register'], $request['config']['schema']);

			// Per-object ownership guard (security finding #283): return 404
			// (not 403) so non-owners cannot probe for record existence.
			if ($consent === null || $this->access->canAccess(consent: $consent) === false) {
				return $this->consentNotFound();
			}

			return new JSONResponse($consent);
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to get consent', exception: $e);
		}//end try

	}//end show()

	/**
	 * Update a consent record
	 *
	 * @param string $id The consent record UUID
	 *
	 * @return JSONResponse JSON response with updated consent record
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function update(string $id): JSONResponse {
		try {
			$request = $this->signedInConsentRequest();
			if ($request instanceof JSONResponse) {
				return $request;
			}

			return $this->recordedResponse(id: $id, config: $request['config']);
		} catch (Exception $e) {
			return $this->updateFailed(exception: $e);
		}//end try

	}//end update()

	/**
	 * Record the outcome of a consent request on a consent the caller may see.
	 *
	 * @param string                $id     The consent uuid.
	 * @param array<string, string> $config The consent register and schema.
	 *
	 * @return JSONResponse 404 for an unknown or foreign consent, 403 for a non-officer, 400 for too long input, else the record.
	 *
	 * @throws Exception When the consent cannot be read or updated.
	 */
	private function recordedResponse(string $id, array $config): JSONResponse {
		// Per-object ownership guard (security finding #283): a non-owner
		// must not be able to overwrite another user's consent record.
		$existing = $this->crudService->getConsent($id, $config['register'], $config['schema']);
		if ($existing === null || $this->access->canAccess(consent: $existing) === false) {
			return $this->consentNotFound();
		}

		$refusal = $this->outcomeRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		// Plumb the acting user so ConsentService can re-check the
		// standing-consent admin group when the existing record is
		// scope=entity (revoke/expire RBAC).
		$user = $this->userSession->getUser();

		return new JSONResponse($this->crudService->updateConsentStatus($id, $config['register'], $config['schema'], $this->request->getParams(), $user));

	}//end recordedResponse()

	/**
	 * The refusal of an outcome from a non-officer, or of input that is too long.
	 *
	 * @return JSONResponse|null The refusal, null when the outcome may be recorded.
	 */
	private function outcomeRefusal(): ?JSONResponse {
		if ($this->access->isOfficer(uid: $this->userSession->getUser()->getUID()) === false) {
			return new JSONResponse(
				['error' => $this->l10n->t('Only a consent officer can record the outcome of a consent request.')],
				Http::STATUS_FORBIDDEN
			);
		}

		return $this->tooLongResponse(data: $this->request->getParams());

	}//end outcomeRefusal()

	/**
	 * Refuse a text field longer than the schema allows.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return JSONResponse|null A 400 for the first field that is too long, or null.
	 */
	private function tooLongResponse(array $data): ?JSONResponse {
		foreach (self::MAX_LENGTHS as $field => $max) {
			$value = $data[$field] ?? null;
			if (is_string($value) === false || mb_strlen($value) <= $max) {
				continue;
			}

			return $this->tooLongAnswer(field: (string) $field, max: (int) $max);
		}

		return null;

	}//end tooLongResponse()

	/**
	 * The 400 for a field that is longer than the schema allows.
	 *
	 * @param string $field The field name.
	 * @param int    $max   The most characters it may hold.
	 *
	 * @return JSONResponse The answer, naming the field and its limit.
	 */
	private function tooLongAnswer(string $field, int $max): JSONResponse {
		return new JSONResponse(
			[
				'error'     => $this->l10n->t('Field %1$s is too long: at most %2$s characters', [$field, (string) $max]),
				'field'     => $field,
				'maxLength' => $max,
			],
			Http::STATUS_BAD_REQUEST
		);

	}//end tooLongAnswer()

	/**
	 * Answer a failed consent update by the kind of failure.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse 400 for an undeclared status move or missing evidence, 403 for a
	 *                      standing consent the caller may not change, otherwise the logged error.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	private function updateFailed(Exception $exception): JSONResponse {
		if ($exception instanceof \InvalidArgumentException) {
			return new JSONResponse(['error' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		if ($exception instanceof \OCP\AppFramework\OCS\OCSForbiddenException) {
			return new JSONResponse(
				['error' => $this->l10n->t('You are not allowed to revoke or modify standing consents.')],
				Http::STATUS_FORBIDDEN
			);
		}

		return $this->errorResponse(message: 'Failed to update consent', exception: $exception);
	}//end updateFailed()

	/**
	 * Get all consent records for a specific document
	 *
	 * @param string $documentId The document UUID
	 *
	 * @return JSONResponse JSON response with consent records for the document
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function byDocument(string $documentId): JSONResponse {
		try {
			$request = $this->signedInConsentRequest();
			if ($request instanceof JSONResponse) {
				return $request;
			}

			// Same as index(): bound once by the guard, so no second
			// getUser() and no re-check.
			$config = $request['config'];
			$filter = $this->access->ownerFilter(uid: $request['user']->getUID());

			return new JSONResponse($this->crudService->getConsentsByDocument($documentId, $config['register'], $config['schema'], $filter));
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to get consents for document', exception: $e);
		}//end try

	}//end byDocument()
}//end class
