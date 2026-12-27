<?php

/**
 * Portal Signing Receiver Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Filinq-side receiver for portaliq's ADR-046 contract-v2/v2.2 A6
 * endpoint-forward actions (`portal-signing-actions`, `portal-signing-surface`).
 * Gives an external, accountless **signer** a real signing surface: portaliq
 * forwards `sign`/`decline`/`accept`/`viewDocument` server-to-server, attaching a
 * short-lived `X-Portal-Subject` HS256 assertion and NEVER the client's own
 * `Authorization` header. This controller verifies that assertion, derives
 * the acting signer's identity SERVER-SIDE from it (never from the request
 * body), resolves the invited `signerRecord` on the exact target request
 * (the anti-IDOR boundary), and drives the honest `SigningService::sign()` /
 * `decline()` primitive via its verified-actor entrypoint.
 *
 * Fail-closed ordering every A6 receiver follows (see the fleet reference,
 * `apps-extra/petstore/lib/Controller/PortalActionController.php`):
 *   verify (401) -> derive scope from claims (403) -> validate input (403) ->
 *   authorize against the domain row (403, uniform — no existence oracle) ->
 *   act -> relay (200/502).
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 * @spec openspec/specs/portal-signing-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Controller\Support\PortalSignAct;
use OCA\Filinq\Kernel\Contracts\OpenRegisterResolverInterface;
use OCA\Filinq\Kernel\Contracts\PortalSignerActsInterface;
use OCA\Filinq\Kernel\Contracts\PortalSigningDocumentResolverInterface;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Portal\PortalAssertionVerifier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Receives portaliq's forwarded signing actions on the `signer` and `client` audiences.
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth type is
 * PortalSignAct, which reads the sign act's consent, drawn signature and typed
 * field values and answers a refused value with 422, so the controller itself
 * stays one call and one branch.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity is the sum of small independent
 * checks of the portal's signing callbacks.
 */
class PortalSigningReceiverController extends Controller {
	/**
	 * Brute-force throttler action for rejected portal signing assertions.
	 *
	 * One action across sign / decline / viewDocument: they share
	 * `authoriseAct()`, so a caller must not be able to spread guesses over
	 * three endpoints to stay under a per-endpoint ceiling.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'filinq_portal_signing_assertion';

	/**
	 * Minimum eIDAS-aligned portal trust required to act (mirrors
	 * `PortalContributionProvider::SIGNING_MIN_TRUST` — re-checked here as
	 * defence in depth; the receiver MUST NOT rely on portaliq's own gate).
	 */
	private const MIN_TRUST = 'substantial';

	/**
	 * Ordered trust levels, low to high, for the `>=` comparison.
	 *
	 * @var list<string>
	 */
	private const TRUST_ORDER = ['low', 'substantial', 'high'];

	/**
	 * The audiences this receiver serves: an invited signer, and a client
	 * portal's contact asked to sign. Both are scoped by the same verified
	 * `signerEmail` claim, never by the organisation alone.
	 *
	 * @var list<string>
	 */
	private const SIGNING_AUDIENCES = ['signer', 'client'];

	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Request object.
	 * @param PortalAssertionVerifier $verifier Verifies the X-Portal-Subject assertion.
	 * @param PortalSignerActsInterface $signerActs The signer's acts, run across organisations once the binding holds.
	 * @param SettingsServiceInterface $settingsService Settings service (resolves OR's ObjectService).
	 * @param OpenRegisterResolverInterface $registerResolver Resolves register/schema bindings, failing closed.
	 * @param LoggerInterface $logger Logger.
	 * @param PortalSigningDocumentResolverInterface $documentResolver Resolves the target document for viewDocument.
	 * @param IThrottler $throttler Brute-force throttler; rejected portal assertions are registered against it.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PortalAssertionVerifier $verifier,
		private readonly PortalSignerActsInterface $signerActs,
		private readonly SettingsServiceInterface $settingsService,
		private readonly OpenRegisterResolverInterface $registerResolver,
		private readonly LoggerInterface $logger,
		private readonly PortalSigningDocumentResolverInterface $documentResolver,
		private readonly IThrottler $throttler,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * POST /apps/filinq/api/portal/signing/sign
	 *
	 * The signDocument act (portal-signing-actions REQ-DDPSA-005,
	 * portal-signing-surface REQ-DDPSS-002): records the signer's consent
	 * confirmation + optional drawn-signature payload, then drives
	 * `SigningService::sign()` acting as the resolved, verified external
	 * signer. A refusal by the guardian consent rule answers 403
	 * `signing_refused` rather than 502 (signer-identity-rails REQ-DDSIR-008).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.3
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function signDocument(): JSONResponse {
		$context = $this->authoriseAct();
		if ($context instanceof JSONResponse) {
			return $context;
		}

		[$verifiedActor, $signerRecord] = $context;

		// Consent, the optional drawn signature and the typed field values
		// (signing-field-validation D7).
		$act = new PortalSignAct(request: $this->request);

		try {
			$signer = $this->signerActs->sign(
				signerRecord: $signerRecord,
				verifiedActor: $verifiedActor,
				signatureData: $act->signatureData,
				fields: $act->fields
			);
		} catch (Throwable $e) {
			return $this->signFailure(exception: $e, act: $act);
		}

		// REQ-DDPSS-005: the answer names the assurance the signature
		// recorded, which is never above the session trust and never QES.
		return new JSONResponse(
			[
				'status' => ($signer['status'] ?? 'signed'),
				'assurance' => ($signer['signatureAssurance'] ?? 'SES'),
			]
		);

	}//end signDocument()

	/**
	 * Map a failed sign act onto its response.
	 *
	 * @param Throwable     $exception What the sign act threw.
	 * @param PortalSignAct $act       The sign act.
	 *
	 * @return JSONResponse The refusal or failure response.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function signFailure(Throwable $exception, PortalSignAct $act): JSONResponse {
		// A value that fails its check: nothing was signed (REQ-SFV-003).
		$refused = $act->refusal(exception: $exception);
		if ($refused !== null) {
			return new JSONResponse($refused, Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return $this->signFailureByCode(exception: $exception);

	}//end signFailure()

	/**
	 * Map a failed sign act that is not a value refusal onto its response, by the exception's code.
	 *
	 * @param Throwable $exception What the sign act threw.
	 *
	 * @return JSONResponse The refusal or failure response.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function signFailureByCode(Throwable $exception): JSONResponse {
		// A refusal by the guardian consent rule (signer-identity-rails
		// REQ-DDSIR-008/009) carries code 403: the act was refused, nothing
		// failed downstream. It is not a rejected assertion either, so it
		// does not go through forbidden() and the brute-force counter.
		if ($exception->getCode() === Http::STATUS_FORBIDDEN) {
			$this->logger->info('Filinq: portal signing refused: ' . $exception->getMessage());
			return new JSONResponse(['error' => 'signing_refused'], Http::STATUS_FORBIDDEN);
		}

		// An accept-only recipient sent the sign act (signing-accept-only-recipient D5).
		if ($exception->getCode() === Http::STATUS_UNPROCESSABLE_ENTITY) {
			return $this->wrongAct(exception: $exception);
		}

		if ($exception->getCode() === Http::STATUS_CONFLICT) {
			return $this->notYourTurn();
		}

		return $this->downstreamFailure(context: 'signDocument', exception: $exception);

	}//end signFailureByCode()

	/**
	 * POST /apps/filinq/api/portal/signing/decline
	 *
	 * The declineDocument act (portal-signing-actions REQ-DDPSA-005,
	 * portal-signing-surface REQ-DDPSS-003): records the client-supplied
	 * reason, then drives `SigningService::decline()` acting as the resolved,
	 * verified external signer.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function declineDocument(): JSONResponse {
		$context = $this->authoriseAct();
		if ($context instanceof JSONResponse) {
			return $context;
		}

		[$verifiedActor, $signerRecord] = $context;

		$reason = (string)$this->request->getParam('reason', '');

		try {
			$signer = $this->signerActs->decline(
				signerRecord: $signerRecord,
				reason: $reason,
				verifiedActor: $verifiedActor
			);
		} catch (Throwable $e) {
			return $this->declineFailure(exception: $e);
		}

		return new JSONResponse(
			[
				'status' => ($signer['status'] ?? 'declined'),
			]
		);

	}//end declineDocument()

	/**
	 * Map a failed decline act onto its response.
	 *
	 * @param Throwable $exception What the decline act threw.
	 *
	 * @return JSONResponse The refusal or failure response.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function declineFailure(Throwable $exception): JSONResponse {
		// The identity gate (signer-identity-rails REQ-DDSIR-003/007) refuses
		// a portal trust below the request's assurance with code 403: the
		// same refusal as sign, not a downstream failure.
		if ($exception->getCode() === Http::STATUS_FORBIDDEN) {
			$this->logger->info('Filinq: portal decline refused: ' . $exception->getMessage());
			return new JSONResponse(['error' => 'signing_refused'], Http::STATUS_FORBIDDEN);
		}

		return $this->downstreamFailure(context: 'declineDocument', exception: $exception);

	}//end declineFailure()


	/**
	 * POST /apps/filinq/api/portal/signing/accept
	 *
	 * The acceptDocument act (signing-accept-only-recipient REQ-SAO-004): an
	 * accept-only recipient accepts the document without signing it. Guarded
	 * by the same assertion and invited-recipient scope as signDocument, then
	 * drives `SigningService::accept()` acting as the verified recipient. A
	 * recipient who must sign gets 422 with the service's message, and
	 * nothing is written.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#3-portal
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function acceptDocument(): JSONResponse {
		$context = $this->authoriseAct();
		if ($context instanceof JSONResponse) {
			return $context;
		}

		[$verifiedActor, $signerRecord] = $context;

		try {
			$recipient = $this->signerActs->accept(
				signerRecord: $signerRecord,
				verifiedActor: $verifiedActor
			);
		} catch (Throwable $e) {
			return $this->acceptFailure(exception: $e);
		}

		return new JSONResponse(
			[
				'status' => ($recipient['status'] ?? 'ACCEPTED'),
			]
		);

	}//end acceptDocument()

	/**
	 * Map a failed accept act onto its response.
	 *
	 * @param Throwable $exception What the accept act threw.
	 *
	 * @return JSONResponse The refusal or failure response.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#3-portal
	 */
	private function acceptFailure(Throwable $exception): JSONResponse {
		if ($exception->getCode() === Http::STATUS_UNPROCESSABLE_ENTITY) {
			return $this->wrongAct(exception: $exception);
		}

		if ($exception->getCode() === Http::STATUS_FORBIDDEN) {
			$this->logger->info('Filinq: portal acceptance refused: ' . $exception->getMessage());
			return new JSONResponse(['error' => 'signing_refused'], Http::STATUS_FORBIDDEN);
		}

		if ($exception->getCode() === Http::STATUS_CONFLICT) {
			return $this->notYourTurn();
		}

		return $this->downstreamFailure(context: 'acceptDocument', exception: $exception);

	}//end acceptFailure()

	/**
	 * GET /apps/filinq/api/portal/signing/viewDocument
	 *
	 * The viewDocument act (portal-signing-actions REQ-DDPSA-006): lets the
	 * verified, invited signer read the target document BEFORE signing.
	 * Scoped by the IDENTICAL invited-signer guard as sign/decline.
	 * portaliq's A6 forward relays a decoded JSON body only, so the document
	 * is returned as `{documentName, mimeType, contentBase64}` inside the
	 * single JSON hop.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function viewDocument(): JSONResponse {
		$context = $this->authoriseAct();
		if ($context instanceof JSONResponse) {
			return $context;
		}

		[, $signerRecord] = $context;

		try {
			$signingRequest = $this->signerActs->requestOf(signerRecord: $signerRecord);
		} catch (Throwable $e) {
			return $this->downstreamFailure(context: 'viewDocument', exception: $e);
		}

		if ($signingRequest === null) {
			// Uniform not-authorised — no existence oracle (REQ-DDPSA-004).
			return $this->forbidden();
		}

		return $this->documentResponse(signingRequest: $signingRequest);

	}//end viewDocument()

	/**
	 * The signing request's document as a base64 payload.
	 *
	 * @param array<string, mixed> $signingRequest The signing request the signer may view.
	 *
	 * @return JSONResponse The document, 404 when it is unavailable.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function documentResponse(array $signingRequest): JSONResponse {
		$file = $this->documentResolver->resolve(signingRequest: $signingRequest);
		if ($file === null) {
			return new JSONResponse(['error' => 'document_unavailable'], Http::STATUS_NOT_FOUND);
		}

		$payload = $this->documentPayload(signingRequest: $signingRequest, file: $file);
		if ($payload instanceof JSONResponse) {
			return $payload;
		}

		return new JSONResponse($payload);

	}//end documentResponse()

	/**
	 * The document's name, type and base64 bytes, or the downstream failure when the bytes cannot be read.
	 *
	 * @param array<string, mixed> $signingRequest The signing request the signer may view.
	 * @param File                 $file           The resolved document.
	 *
	 * @return array<string, string>|JSONResponse The payload, or the failure response.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function documentPayload(array $signingRequest, File $file): array|JSONResponse {
		try {
			$content = $file->getContent();
		} catch (Throwable $e) {
			return $this->downstreamFailure(context: 'viewDocument', exception: $e);
		}

		return [
			'documentName' => (string)($signingRequest['documentName'] ?? $file->getName()),
			'mimeType' => $file->getMimeType(),
			'contentBase64' => base64_encode($content),
		];

	}//end documentPayload()

	/**
	 * Verify the assertion, derive identity, validate the target, and resolve
	 * the invited signer — the SAME guard for sign/decline/viewDocument
	 * (portal-signing-actions REQ-DDPSA-002/003/004).
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}|JSONResponse
	 *                                                                              On success: `[verifiedActor, signerRecord]`. On any
	 *                                                                              failure: the fail-closed JSONResponse to return directly.
	 */
	private function authoriseAct(): array|JSONResponse {
		$verified = $this->verifiedAssertion();
		if ($verified instanceof JSONResponse) {
			return $verified;
		}

		[$claims, , $signerEmail] = $verified;

		// 3. Validate the client-chosen target: an opaque object reference
		// ONLY — reject anything resembling a URL/path/scheme (SSRF hardening,
		// REQ-DDPSA-004).
		$signingRequestId = $this->request->getParam('signingRequestId');
		if ($this->isValidOpaqueId(value: $signingRequestId) === false) {
			return $this->forbidden();
		}

		// 4. Authorise against the domain row: the acting signer MUST be a
		// genuinely invited signerRecord on the EXACT target request. Foreign
		// request, wrong email, and non-existent request id all collapse to
		// the SAME response (no existence oracle).
		$signerRecord = $this->resolveInvitedSigner(email: $signerEmail, signingRequestId: (string)$signingRequestId);
		if ($signerRecord === null) {
			return $this->forbidden();
		}

		$verifiedActor = self::verifiedActorOf(claims: $claims);

		return [$verifiedActor, $signerRecord];
	}//end authoriseAct()

	/**
	 * Verify the portal assertion and read its audience, trust and invited email.
	 *
	 * @return array{0: array<string, mixed>, 1: string, 2: string}|JSONResponse The claims, trust and email, or the refusal.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function verifiedAssertion(): array|JSONResponse {
		// 1. Verify — the assertion is the ONLY credential (fail-closed 401).
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifier::HEADER));
		if ($claims === null) {
			// The assertion is the only credential, so a failed verify is a
			// presented-secret failure -- exactly what the counter is for.
			$this->registerRejectedAssertion();
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		// 2. Derive scope from the verified claims — re-check audience + trust
		// server-side as defence in depth (REQ-DDPSA-003); never trust that
		// portaliq already gated this.
		if ($this->scopeAllowed(claims: $claims) === false) {
			return $this->forbidden();
		}

		// The invited email is the assertion's resolved `signerEmail` scope
		// claim (the same claim `portal-contribution` scopes the signer
		// collections by) — sourced ONLY from the verified assertion, NEVER
		// the request body. Until the named portaliq A6 amendment lands
		// (design.md Open Question 1), this claim is absent and every act
		// fails closed 403 here — which is the intended, safe posture.
		$signerEmail = $claims['signerEmail'] ?? null;
		if (is_string($signerEmail) === false || $signerEmail === '') {
			return $this->forbidden();
		}

		return [$claims, (string)($claims['trust'] ?? ''), $signerEmail];

	}//end verifiedAssertion()

	/**
	 * Whether the verified claims are for a signing audience at the minimum trust level.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return boolean True when both the audience and the trust level pass.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/changes/client-audience-signing/specs/portal-signing-actions/spec.md
	 */
	private function scopeAllowed(array $claims): bool {
		if (in_array((string)($claims['audience'] ?? ''), self::SIGNING_AUDIENCES, true) === false) {
			return false;
		}

		return $this->trustAtLeast(trust: (string)($claims['trust'] ?? ''), minimum: self::MIN_TRUST);

	}//end scopeAllowed()

	/**
	 * The verified actor an act is recorded for, from the verified assertion's claims.
	 *
	 * The email and trust are the `signerEmail` and `trust` claims, which
	 * verifiedAssertion() has already checked.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return array<string, string> The verified actor.
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	private static function verifiedActorOf(array $claims): array {
		return [
			'email' => (string)$claims['signerEmail'],
			// The frozen A6 wire format carries only `sub` as the portal
			// subject reference; there is no distinct `identityRef` claim.
			// Until portaliq's contract grows one, `identityRef` mirrors
			// `subjectRef` (design.md Open Question 2 — coordinated at apply
			// time) so the portal-signing-surface evidence binding
			// (REQ-DDPSS-004) always has both keys populated from the SAME
			// verified value.
			'subjectRef' => (string)$claims['sub'],
			'identityRef' => (string)$claims['sub'],
			'trust' => (string)($claims['trust'] ?? ''),
			'jti' => (string)($claims['jti'] ?? ''),
		];

	}//end verifiedActorOf()

	/**
	 * Resolve the invited signerRecord for the given email + target request.
	 *
	 * The anti-IDOR boundary (REQ-DDPSA-004): a row is returned ONLY when a
	 * `signerRecord` exists whose `email` equals the verified assertion email
	 * AND whose `signingRequestId` equals the target. Wrong email, wrong
	 * request, or a non-existent request id all return null identically.
	 *
	 * @param string $email The verified assertion's signer email.
	 * @param string $signingRequestId The client-supplied (opaque) target request id.
	 *
	 * @return array<string, mixed>|null The resolved signerRecord, or null.
	 */
	private function resolveInvitedSigner(string $email, string $signingRequestId): ?array {
		// This is the anti-IDOR boundary (REQ-DDPSA-004), and the register and
		// schema are two of the four filters that scope the lookup. They used
		// to be read here with an empty-string default and passed straight
		// through, so the boundary's correctness depended entirely on
		// OpenRegister choosing to match nothing for an empty filter — an
		// assumption this code never stated and does not control. If findAll
		// ever read an empty register as "unscoped", this lookup would resolve
		// a signerRecord from ANY register, which is precisely the
		// cross-request signer resolution the requirement forbids.
		//
		// requireSignerRecordBinding() throws instead. The catch below already
		// collapses any failure to null, which is the same answer the
		// wrong-email and wrong-request cases give, so no new signal is
		// exposed to a caller probing the endpoint.
		$results = $this->signerRows(email: $email, signingRequestId: $signingRequestId);

		if (is_iterable($results) === false) {
			return null;
		}

		foreach ($results as $entry) {
			$row = $this->normalise(row: $entry);
			if ($row === null) {
				continue;
			}

			$rowEmail = (string)($row['email'] ?? '');
			$rowReq = (string)($row['signingRequestId'] ?? '');
			if (strcasecmp($rowEmail, $email) === 0 && $rowReq === $signingRequestId) {
				return $row;
			}
		}

		return null;
	}//end resolveInvitedSigner()

	/**
	 * The signer rows of one invited email on one request, or null when the lookup fails.
	 *
	 * The register and schema are two of the four filters that scope the lookup;
	 * the resolver throws instead of passing an empty one, and every failure
	 * collapses to null, the same answer as a wrong email or request.
	 *
	 * The rows are also null when OpenRegister's ObjectService cannot be had.
	 *
	 * @param string $email            The invited email.
	 * @param string $signingRequestId The signing request id.
	 *
	 * @return mixed The rows, or null.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function signerRows(string $email, string $signingRequestId): mixed {
		$objectService = $this->objectServiceOrNull();
		if ($objectService === null) {
			return null;
		}

		try {
			return $this->findSignerRows(objectService: $objectService, filters: $this->signerFilters(email: $email, signingRequestId: $signingRequestId));
		} catch (Throwable $e) {
			$this->logger->debug('Filinq: portal signer lookup failed', ['reason' => $e->getMessage()]);
			return null;
		}

	}//end signerRows()

	/**
	 * Query the signer rows for a filter set, without RBAC or multitenancy scoping.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string,string> $filters       The lookup filters.
	 *
	 * @return mixed The rows.
	 *
	 * @spec exclude Helper of signerRows(); the behaviour is specified there.
	 */
	private function findSignerRows(object $objectService, array $filters): mixed {
		return $objectService->findAll(['filters' => $filters], _rbac: false, _multitenancy: false);
	}//end findSignerRows()

	/**
	 * The four filters that scope the signer lookup; throws when the register or schema is not configured.
	 *
	 * @param string $email            The invited email.
	 * @param string $signingRequestId The signing request id.
	 *
	 * @return array<string, string> The filters.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function signerFilters(string $email, string $signingRequestId): array {
		['register' => $register, 'schema' => $schema] = $this->registerResolver->getSignerRecordRegisterAndSchema();

		return [
			'register' => $register,
			'schema' => $schema,
			'email' => $email,
			'signingRequestId' => $signingRequestId,
		];

	}//end signerFilters()

	/**
	 * OpenRegister's ObjectService, or null when it cannot be had; the lookup then answers null.
	 *
	 * @return object|null The ObjectService.
	 */
	private function objectServiceOrNull(): ?object {
		try {
			return $this->settingsService->getObjectService();
		} catch (Throwable $e) {
			return null;
		}

	}//end objectServiceOrNull()

	/**
	 * Normalise an OpenRegister result (array or ObjectEntity) to an array.
	 *
	 * @param mixed $row The fetched object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function normalise(mixed $row): ?array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$data = $row->jsonSerialize();
			if (is_array($data) === true) {
				return $data;
			}
		}

		return null;
	}//end normalise()

	/**
	 * Check the client-supplied target is an opaque id — never a URL/path.
	 *
	 * SSRF hardening (REQ-DDPSA-004): accepts only the character set OR
	 * ids/uuids actually use; anything containing a scheme, host, or path
	 * separator is rejected before any lookup.
	 *
	 * @param mixed $value The candidate signingRequestId.
	 *
	 * @return bool True when the value is a safe opaque identifier.
	 */
	private function isValidOpaqueId(mixed $value): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		return (bool)preg_match('/^[A-Za-z0-9_-]+$/', $value);
	}//end isValidOpaqueId()

	/**
	 * Compare a trust level against a minimum on the ordered trust scale.
	 *
	 * @param string $trust The candidate trust level.
	 * @param string $minimum The minimum required trust level.
	 *
	 * @return bool True when the candidate is at or above the minimum.
	 */
	private function trustAtLeast(string $trust, string $minimum): bool {
		$trustIndex = array_search($trust, self::TRUST_ORDER, true);
		$minimumIndex = array_search($minimum, self::TRUST_ORDER, true);

		if ($trustIndex === false || $minimumIndex === false) {
			return false;
		}

		return $trustIndex >= $minimumIndex;
	}//end trustAtLeast()

	/**
	 * The uniform not-authorised response — identical for wrong audience,
	 * insufficient trust, no signer-identifying claim, a malformed target, a
	 * foreign request, and a non-existent request (no existence oracle,
	 * REQ-DDPSA-004/007).
	 *
	 * @return JSONResponse
	 */
	private function forbidden(): JSONResponse {
		// A verified assertion that fails the audience or trust check is still
		// a rejected credential presentation: the signature held but the claims
		// did not authorise this act. Counted with the 401s, since an attacker
		// probing for a usable assertion sees both.
		$this->registerRejectedAssertion();
		return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
	}//end forbidden()

	/**
	 * Record a rejected assertion with the brute-force throttler.
	 *
	 * This is the half that COUNTS. The half that ENFORCES is the
	 * `#[BruteForceProtection]` attribute on sign / decline / viewDocument —
	 * `BruteForceMiddleware` only calls `sleepDelayOrThrowOnMax()` when that
	 * attribute is present, so registering without it writes a counter nothing
	 * ever reads. Both are required; see ADR-082.
	 *
	 * @return void
	 */
	private function registerRejectedAssertion(): void {
		try {
			$this->throttler->registerAttempt(
				action: self::THROTTLE_ACTION,
				ip: $this->request->getRemoteAddress()
			);
		} catch (\Throwable $throttlerFailure) {
			// Never let throttler bookkeeping change a fail-closed 401/403 into
			// a 500 — the fail-closed answer is the security-relevant one.
			$this->logger->warning(
				'PortalSigningReceiverController: registerAttempt failed: ' . $throttlerFailure->getMessage()
			);
		}
	}//end registerRejectedAssertion()

	/**
	 * The answer when an earlier signer or recipient still has to act: 409.
	 * The signer is already bound to the request, so this says only that
	 * they must wait, never who they wait for. Not a rejected assertion, so
	 * it does not count against the brute-force throttle.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function notYourTurn(): JSONResponse {
		return new JSONResponse(['error' => 'not_your_turn'], Http::STATUS_CONFLICT);
	}//end notYourTurn()

	/**
	 * The answer to the wrong act for the recipient's role: 422 with the
	 * service's message ("This document asks you to accept it, not to sign
	 * it", or the reverse). Not a rejected assertion, so it does not count
	 * against the brute-force throttle.
	 *
	 * @param Throwable $exception The service's 422 refusal.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#3-portal
	 */
	private function wrongAct(Throwable $exception): JSONResponse {
		return new JSONResponse(
			['error' => 'wrong_act', 'message' => $exception->getMessage()],
			Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end wrongAct()

	/**
	 * Relay a downstream/OpenRegister failure as 502 — never leaking
	 * transport or exception internals (REQ-DDPSA-005/007).
	 *
	 * @param string $context Log context (which act failed).
	 * @param Throwable $exception The caught failure.
	 *
	 * @return JSONResponse
	 */
	private function downstreamFailure(string $context, Throwable $exception): JSONResponse {
		$this->logger->error(
			'Filinq: portal signing receiver ' . $context . ' failed: ' . $exception->getMessage(),
			['exception' => $exception]
		);

		return new JSONResponse(['error' => 'downstream_failure'], Http::STATUS_BAD_GATEWAY);
	}//end downstreamFailure()
}//end class
