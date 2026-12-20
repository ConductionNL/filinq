<?php

/**
 * Signing Service
 *
 * Orchestrates the signing request lifecycle.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Support\AgentSigningRequestReader;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use OCA\Filinq\Exception\RegisterNotConfiguredException;
use OCA\Filinq\Exception\SigningRequestWithdrawnException;
use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Kernel\SigningAuditActor;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Kernel\SigningAuditSubject;
use OCA\Filinq\Service\Signing\FieldValueChecker;
use OCA\Filinq\Service\Signing\NewRequestParts;
use OCA\Filinq\Service\Signing\PortalAddress;
use OCA\Filinq\Service\Signing\PortalSignatureAssurance;
use OCA\Filinq\Service\Signing\RequestCancellation;
use OCA\Filinq\Service\Signing\SignerRecordWriter;
use OCA\Filinq\Service\Signing\SigningRequestReads;
use OCA\Filinq\Service\Signing\SigningCompletion;
use OCA\Filinq\Service\Signing\SigningDelegation;
use OCA\Filinq\Service\Signing\SigningRecordReader;
use OCA\Filinq\Service\Signing\RecipientRole;
use OCA\Filinq\Service\Signing\SignerEntries;
use OCA\Filinq\Service\Signing\SigningAttribution;
use OCA\Filinq\Service\Signing\SigningAct;
use OCA\Filinq\Service\Signing\SigningTurn;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Mcp\Attribute\McpTool;
use RuntimeException;

/**
 * Service for managing signing request lifecycle
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * The request validator, the guardian consent rule, the identity gate and the
 * mandate reach this class as one SigningGuards bundle; the audit trail, the
 * artifact producer and the conclusion emitter as one SigningOutputs bundle.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The audit value objects, the
 * signing act and the portal assurance this class builds count as well as its
 * four collaborators; inlining them elsewhere would split one lifecycle.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) Each method is one step of the signing request lifecycle
 * (create, sign, accept, decline, progress); splitting the class would spread that lifecycle over
 * two.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Each public method is one lifecycle operation of
 * SigningServiceInterface; accept() is the accept-only recipient's counterpart of sign().
 *
 * @spec openspec/specs/document-signing/spec.md
 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
 */
class SigningService implements SigningServiceInterface {

	/**
	 * The refusal when an accept-only recipient tries to sign.
	 */
	public const ACCEPT_NOT_SIGN = 'This document asks you to accept it, not to sign it';

	/**
	 * The refusal when a recipient who signs tries to accept.
	 */
	public const SIGN_NOT_ACCEPT = 'This document asks you to sign it, not to accept it';

	/**
	 * How an agent's request is attributed: started via mcp, through Hermiq's approval gate.
	 *
	 * @var string
	 */
	private const VIA_MCP = 'mcp';

	/**
	 * Valid status transitions for signing requests
	 *
	 * @var array<string, array<string>>
	 */
	private const STATUS_TRANSITIONS = [
		'DRAFT' => ['PENDING', 'CANCELLED'],
		'PENDING' => ['IN_PROGRESS', 'DECLINED', 'CANCELLED', 'EXPIRED'],
		'IN_PROGRESS' => ['COMPLETED', 'DECLINED', 'CANCELLED', 'EXPIRED'],
		'COMPLETED' => [],
		'DECLINED' => [],
		'EXPIRED' => [],
		'CANCELLED' => [],
	];

	/**
	 * Constructor
	 *
	 * @param SettingsService $settingsService Settings service
	 * @param SigningActorResolver $actorResolver Resolves the acting identity + authorises it
	 * @param SigningGuards $guards The request validator, guardian consent rule, identity gate and mandate
	 * @param SigningOutputs $outputs The audit trail, signed artifact producer and conclusion emitter
	 * @param FieldValueChecker $fieldValueChecker Checks what a signer typed into the fields placed for them
	 * @param ReadableFileResolver|null $files Finds the file an agent names, to name its document
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly SigningActorResolver $actorResolver,
		private readonly SigningGuards $guards,
		private readonly SigningOutputs $outputs,
		private readonly FieldValueChecker $fieldValueChecker = new FieldValueChecker(),
		private readonly ?ReadableFileResolver $files = null,
	) {
	}//end __construct()

	// The attribute stands before the docblock for the reason DocumentAgentService
	// gives: the spec-coverage gate cannot walk past a multi-line attribute's `)]`.
	//
	// This is the only signing method an agent may reach, and only to START a
	// request: createRequest() (the form, bulk and envelope paths), sign(),
	// decline(), bulkSign(), cancelRequest() and every class under
	// Service/Signing/ stay attribute-free. It is a separate entry point so the
	// request it creates says it came via mcp; createRequest() cannot tell an
	// agent's call from the form's. The write hints route the tool
	// through Hermiq's human-approval gate; Filinq adds no gate of its own.

	#[McpTool(
		name: 'startSigningRequest',
		subject: 'signingRequest',
		action: 'create',
		description: 'Start a signing request for a document in your Files: give documentFileId, the signers '
			. '(each with a name and email) and optionally signatureLevel (SES/AES/QES), signingMode '
			. '(sequential/parallel), provider and deadline. Creates the request and notifies the signers, '
			. 'so a person must approve the resolved request first. It never signs, declines or cancels.',
		readOnlyHint: false,
		destructiveHint: false,
		idempotentHint: false,
		scope: 'create'
	)]
	/**
	 * Start a signing request on an agent's behalf, attributed `mcp`.
	 *
	 * The same creation createRequest() runs, as the signed-in user (the
	 * invoking principal), with every validation unchanged. The persisted
	 * request carries `initiatedVia: mcp` and its CREATED audit entry records
	 * `via: mcp` beside the actor, so an agent-started request is told apart
	 * from one started in Filinq. Neither can be set through the request data.
	 *
	 * The agent's request is read as the tool describes it (AgentSigningRequestReader):
	 * one object, signers with `name`, the document named by its file.
	 *
	 * @param array<string, mixed> $data The signing request as one object: {"documentFileId": <fileId>,
	 *                                   "signers": [{"name": "...", "email": "..."}], and optionally
	 *                                   "signatureLevel", "signingMode", "provider", "deadline"}.
	 *
	 * @return array<string, mixed> The created signing request.
	 *
	 * @throws RuntimeException If creation fails.
	 * @throws \InvalidArgumentException With code 400 when the request or a guardian entry is invalid.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-an-approval-gated-signing-request-initiation-tool-exists-req-ddhat-001
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-agent-initiated-writes-are-attributable-req-ddhat-003
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	public function startSigningRequest(array $data): array {
		return $this->createRequest(data: (new AgentSigningRequestReader(files: $this->files))->read(data: $data), via: self::VIA_MCP);

	}//end startSigningRequest()

	/**
	 * Create a new signing request
	 *
	 * @param array<string, mixed> $data The signing request data
	 * @param string               $via  How it was started: `mcp` from startSigningRequest(), ''
	 *                                   (the default) for Filinq's own paths. The request data
	 *                                   cannot set it.
	 *
	 * @return array<string, mixed> The created signing request
	 *
	 * @throws RuntimeException If creation fails
	 * @throws \InvalidArgumentException With code 400 when a guardian entry is invalid,
	 *                                   or a signer under the age of consent has no guardian.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function createRequest(array $data, string $via=''): array {
		// Throws RuntimeException('No authenticated user') when there is no session user.
		[$initiatorUserId, $initiatorDisplayName] = $this->actorResolver->resolveActingIdentity();

		$objectService = $this->settingsService->getObjectService();

		$request = $this->draftRequest(data: $data, initiatorUserId: $initiatorUserId);
		$signers = (array)($data['signers'] ?? []);

		// A request that names nobody who can sign is refused before anything
		// is stored, instead of being saved as PENDING for ever (#1209).
		$this->guards->validator->validateSigners(signers: $signers);
		// A request of accept-only recipients signs nothing (signing-accept-only-recipient D1).
		RecipientRole::assertSomeoneSigns(entries: $signers);
		$prepared = $this->guards->consentGuard->prepareSigners(signers: $signers, age: $request['guardianConsentAge'], now: new DateTimeImmutable());

		$request = $this->completeRequest(request: $request, data: $data, signers: $signers, via: $via);

		$createdRequest = $this->persistRequest(
			objectService: $objectService,
			request: $request,
			entries: new SignerEntries(entries: $signers, prepared: $prepared)
		);
		$createdRequest['assuranceFloor'] = $this->guards->assuranceGate->floorFor(request: $request);

		$this->newParts()->logCreated(
			request: $request,
			by: ['requestId' => (string)($createdRequest['id'] ?? $createdRequest['uuid'] ?? ''), 'initiator' => [$initiatorUserId, $initiatorDisplayName], 'via' => $via]
		);
		$this->completion()->mailTurn(request: $createdRequest, after: null);

		return $createdRequest;
	}//end createRequest()

	/**
	 * Draft a new signing request from the caller's data and the app defaults, and validate it.
	 *
	 * Provider/level honesty at creation time (signing-trust-rebuild
	 * REQ-DDSTR-002 point 1): an unsupported provider/level pair is rejected
	 * with 400 BEFORE any object is persisted, so a QES request can never be
	 * routed to a provider that will later silently complete it with a
	 * lower-assurance (e.g. native SES) artifact.
	 *
	 * Guardian consent (signer-identity-rails REQ-DDSIR-008/009): every request
	 * records the age of consent that governs it; the required assurance is
	 * never below the level's floor (REQ-DDSIR-002).
	 *
	 * @param array<string, mixed> $data            The caller's request data
	 * @param string               $initiatorUserId The initiating user
	 *
	 * @return array<string, mixed> The validated draft request
	 *
	 * @throws \InvalidArgumentException When the data or the provider/level pair is invalid.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	private function draftRequest(array $data, string $initiatorUserId): array {
		// SettingsService owns these keys and defaults ('30', 'SES', 'native'); getFeatureToggles()
		// is the cheap accessor (plain IAppConfig reads, no register discovery), safe on a write path.
		$toggles = $this->settingsService->getFeatureToggles();
		$deadline = (new DateTimeImmutable())->modify('+' . (int)$toggles['signing_request_expiry_days'] . ' days');

		$request = [
			'documentFileId' => $data['documentFileId'] ?? '',
			'documentName' => $data['documentName'] ?? '',
			'initiatorUserId' => $initiatorUserId,
			'signatureLevel' => $data['signatureLevel'] ?? (string)$toggles['signing_default_level'],
			'signingMode' => $data['signingMode'] ?? 'sequential',
			'status' => 'PENDING',
			'provider' => $data['provider'] ?? (string)$toggles['signing_provider'],
			'deadline' => $data['deadline'] ?? $deadline->format(DateTimeInterface::ATOM),
			'signerIds' => [],
		];

		$this->guards->validator->validateRequestData(data: $request);
		$this->guards->validator->validateProviderLevelPair(provider: (string)$request['provider'], level: (string)$request['signatureLevel']);

		$request['guardianConsentAge'] = $this->guards->consentGuard->appliedAge(data: $data);

		return $this->guards->assuranceGate->applyToRequest(request: $request, data: $data);
	}//end draftRequest()

	/**
	 * Add the document, provenance, placements, delegation and attribution to a validated request.
	 *
	 * Cross-app delegated-signing contract (filinq-signing-events): when a
	 * consumer raised this request through DocumentSigningRequestedEvent it
	 * carries provenance fields, persisted onto the signing-request object
	 * (additive/optional) so the terminal SigningConcludedEvent can correlate
	 * back to the originating consumer. Internal requests omit these.
	 *
	 * @param array<string, mixed>       $request The validated draft request
	 * @param array<string, mixed>       $data    The caller's request data
	 * @param array<int, array<string, mixed>> $signers The signer entries
	 * @param string                     $via     The channel the request came in through
	 *
	 * @return array<string, mixed> The request ready to store
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	private function completeRequest(array $request, array $data, array $signers, string $via): array {
		$request = $this->newParts()->withInitiatorDocument(request: $request);
		$request = $this->newParts()->withProvenance(request: $request, data: $data);
		$request = $this->guards->validator->withPlacements(request: $request, data: $data, producer: $this->outputs->artifactProducer);
		$request = $this->outputs->artifactProducer->delegate(request: $request, signers: $signers);

		return (new SigningAttribution(via: $via))->onto(request: $request);
	}//end completeRequest()

	/**
	 * Store the request, then its signers, then the request again with their IDs.
	 *
	 * @param object               $objectService OpenRegister's object service
	 * @param array<string, mixed> $request       The request ready to store
	 * @param SignerEntries        $entries       The signer entries and their prepared consent
	 *
	 * @return array<string, mixed> The stored request, with its id and signerIds
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	private function persistRequest(object $objectService, array $request, SignerEntries $entries): array {
		['register' => $register, 'schema' => $schema] = $this->records()->requestBinding();
		$savedRequest = $objectService->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), actor: new SaveActor(unowned: true)),
			_rbac: false
		);
		$createdRequest = $this->records()->toArray(object: $savedRequest);

		$requestId = (string)($createdRequest['id'] ?? $createdRequest['uuid'] ?? '');
		$createdRequest['signerIds'] = $this->signerWriter()->persistSigners(requestId: $requestId, entries: $entries);
		$objectService->saveObject(
			object: $createdRequest,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false
		);
		return $createdRequest;
	}//end persistRequest()

	/**
	 * Get a signing request by ID
	 *
	 * Access control: a SCOPED caller (non-empty $callerUserId) must be the
	 * initiator or a listed signer. Pass callerUserId='' to read UNSCOPED —
	 * that is the single, explicit bypass, used by an NC admin caller and by
	 * internal methods that have already verified access.
	 *
	 * There is deliberately no separate `isAdmin` flag: the previous guard was
	 * `$callerUserId !== '' && $isAdmin === false`, so an admin caller and an
	 * unscoped caller already took the identical path. Collapsing the two
	 * spellings into one means there is exactly ONE way to bypass scoping, and
	 * it is visible at the call site.
	 *
	 * @param string $requestId The signing request ID
	 * @param string $callerUserId UID to scope the read to ('' = unscoped)
	 *
	 * @return array<string, mixed>|null The signing request, or null when a
	 *                                   scoped caller (callerUserId set,
	 *                                   non-admin) is neither initiator nor
	 *                                   signer, or the request does not exist.
	 *
	 * @throws RegisterNotConfiguredException When the signing register is not configured.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-1
	 */
	public function getRequest(string $requestId, string $callerUserId = ''): ?array {
		return (new SigningRequestReads(settingsService: $this->settingsService, actorResolver: $this->actorResolver))
			->getRequest(requestId: $requestId, callerUserId: $callerUserId);
	}//end getRequest()

	/**
	 * List signing requests scoped to the calling user
	 *
	 * A SCOPED caller (non-empty $callerUserId) sees only requests where they
	 * are the initiator or a listed signer (WF2 fix: previously returned all
	 * requests regardless of ownership — full cross-tenant data disclosure).
	 * Pass callerUserId='' to list UNSCOPED — that is the single, explicit
	 * bypass, used by an NC admin caller.
	 *
	 * As in getRequest(), there is deliberately no separate `isAdmin` flag:
	 * the previous guard was `$isAdmin === false && $callerUserId !== ''`, so
	 * an admin caller and an unscoped caller already took the identical path.
	 *
	 * @param string $callerUserId UID to scope the listing to ('' = unscoped)
	 *
	 * @return array<int, array<string, mixed>> List of signing requests
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-1
	 */
	public function listRequests(string $callerUserId = ''): array {
		return (new SigningRequestReads(settingsService: $this->settingsService, actorResolver: $this->actorResolver))
			->listRequests(callerUserId: $callerUserId);
	}//end listRequests()

	/**
	 * Sign a document within a signing request
	 *
	 * @param string $requestId The signing request ID
	 * @param string $signerId The signer record ID
	 * @param array<string, mixed>|null $verifiedActor The already-resolved, verified
	 *                                                 external actor (portal-signing-actions
	 *                                                 REQ-DDPSA-005): `email` (invited signer
	 *                                                 identity), and optionally `subjectRef`,
	 *                                                 `identityRef`, `trust`, `jti` from the
	 *                                                 verified portal assertion. When null
	 *                                                 (default) the actor is the Nextcloud
	 *                                                 session user, exactly as before — this
	 *                                                 parameter is an ADDITIVE seam, not a
	 *                                                 behaviour change for existing callers.
	 * @param array<string, mixed>|null $signatureData Optional evidence to record on the
	 *                                                 signer record's `signatureData` field
	 *                                                 (portal-signing-surface REQ-DDPSS-002:
	 *                                                 consent confirmation + optional drawn
	 *                                                 signature). Never trusted for identity.
	 * @param array<array-key, mixed>|null $fields     What the signer typed into the text fields
	 *                                                 placed for them, keyed by placement position
	 *                                                 (signing-field-validation REQ-SFV-003); null
	 *                                                 when the act carries no fields.
	 *
	 * @return array<string, mixed> The updated signer record
	 *
	 * @throws RuntimeException If signing fails
	 * @throws \OCA\Filinq\Exception\StepUpRequiredException With code 403, before any write, when the
	 *                                                         identity evidence is missing, stale, from an
	 *                                                         unregistered provider or below the assurance
	 *                                                         this signer needs (signer-identity-rails
	 *                                                         REQ-DDSIR-003). The evidence goes onto the
	 *                                                         record and the SIGNED audit entry.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-3
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.2
	 */
	public function sign(string $requestId, string $signerId, ?array $verifiedActor = null, ?array $signatureData = null, ?array $fields = null): array {
		return $this->signAct(
			act: [
				'requestId'     => $requestId,
				'signerId'      => $signerId,
				'verifiedActor' => $verifiedActor,
				'signatureData' => $signatureData,
				'onBehalfOf'    => null,
				'fields'        => $fields,
			]
		);
	}//end sign()

	/**
	 * Sign, as a delegate, a document that waits for the signer who delegated to them.
	 *
	 * The session user is the delegate. The delegation must cover today and the
	 * document's type, or the signature is refused naming the delegation, before
	 * anything is written. The signer record keeps both names: `signedBy` is the
	 * delegate, `signedOnBehalfOf` the signer; the audit entry is the delegate's.
	 *
	 * @param string $requestId The signing request ID
	 * @param string $signerId  The signer record ID of the signer who delegated
	 * @param string $delegator The signer who delegated
	 *
	 * @return array<string, mixed> The updated signer record
	 *
	 * @throws RuntimeException When no delegation covers it, or signing fails
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function signOnBehalfOf(string $requestId, string $signerId, string $delegator): array {
		if (trim($delegator) === '') {
			throw new RuntimeException('A delegated signature names the signer it is for');
		}

		return $this->signAct(
			act: [
				'requestId'     => $requestId,
				'signerId'      => $signerId,
				'verifiedActor' => null,
				'signatureData' => null,
				'onBehalfOf'    => $delegator,
				'fields'        => null,
			]
		);
	}//end signOnBehalfOf()

	/**
	 * The signing act behind sign() and signOnBehalfOf().
	 *
	 * The act holds the signing request id (`requestId`), the signer record id
	 * (`signerId`), the verified external actor or null (`verifiedActor`), the
	 * evidence for `signatureData` or null, and the signer a delegate signs for
	 * or null (`onBehalfOf`), and what the signer typed into the fields placed
	 * for them or null (`fields`).
	 *
	 * @param array<string, mixed> $act The act.
	 *
	 * @return array<string, mixed> The updated signer record
	 *
	 * @throws RuntimeException If signing fails
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 */
	private function signAct(array $act): array {
		$requestId     = $act['requestId'];
		$signerId      = $act['signerId'];
		$verifiedActor = $act['verifiedActor'];
		$onBehalfOf    = $act['onBehalfOf'];
		[$actorUserId, $actorDisplayName] = $this->actorResolver->resolveActingIdentity(verifiedActor: $verifiedActor);

		// A delegated signature is refused before anything is read unless a
		// delegation from the signer to this user covers today (REQ-SCR-003).
		$signerUserId = $this->delegation()->signerUserId(onBehalfOf: $onBehalfOf, actorUserId: $actorUserId);

		$store = ['objects' => $this->settingsService->getObjectService(), 'binding' => $this->records()->signerBinding()];

		// Authorise the signer first, so someone who is not the signer learns
		// neither whether the request exists nor what its status is.
		$signer = $this->actorResolver->loadAuthorisedSigner(
			requestId: $requestId,
			signerId: $signerId,
			verifiedActor: $verifiedActor,
			actorUserId: $signerUserId,
			action: 'sign'
		);

		// Accepting is not signing: an accept-only recipient accepts (D2).
		if (RecipientRole::accepts(recipient: $signer) === true) {
			throw new RuntimeException(self::ACCEPT_NOT_SIGN, 422);
		}

		$request = $this->loadSignableRequest(requestId: $requestId);

		$this->delegation()->assertCoversType(acting: ['onBehalfOf' => $onBehalfOf, 'actorUserId' => $actorUserId], request: $request);

		// The mandate is declared in Nextcloud groups, which an invited portal
		// signer is not in; the portal path has its own verified-assertion gate.
		// A delegate exercises the signer's own authority, so the signer's mandate applies.
		if ($this->guards->mandateService !== null && $verifiedActor === null) {
			$this->guards->mandateService->assertMaySign(request: $request, userId: $signerUserId);
		}

		$signingAct = new SigningAct(
			request: $request,
			target: ['requestId' => $requestId, 'signerId' => $signerId],
			actor: ['userId' => $actorUserId, 'displayName' => $actorDisplayName, 'verified' => $verifiedActor],
			signatureData: $act['signatureData']
		);

		if (($signer['status'] ?? '') !== 'PENDING') {
			throw new RuntimeException('Signer has already responded to this request');
		}

		return $this->recordSignature(
			act: $signingAct,
			signer: $signer,
			store: $store,
			given: ['fields' => ($act['fields'] ?? null), 'onBehalfOf' => $onBehalfOf]
		);
	}//end signAct()

	/**
	 * Take the evidence and consent for a signature, save the signed signer and complete the request.
	 *
	 * @param SigningAct           $act        The act being signed.
	 * @param array<string, mixed> $signer     The authorised, still pending signer.
	 * @param array<string, mixed> $store      The object service and the signer register binding.
	 * @param array<string, mixed> $given      The typed `fields` and the `onBehalfOf` signer a delegate acts for.
	 *
	 * @return array<string, mixed> The updated signer record
	 */
	private function recordSignature(SigningAct $act, array $signer, array $store, array $given): array {
		$requestId     = $act->requestId;
		$signerId      = $act->signerId;
		$request       = $act->request;
		$verifiedActor = $act->verifiedActor;
		$actorUserId   = $act->actor['userId'];
		$onBehalfOf    = $given['onBehalfOf'];
		['register' => $signerRegister, 'schema' => $signerSchema] = $store['binding'];

		$typed = $this->checkBeforeWrite(request: $request, signer: $signer + ['id' => $signerId], fields: $given['fields']);

		$signer['identityEvidence'] = $this->guards->assuranceGate->evidenceForAct(
			request: $request + ['id' => $requestId],
			signer: $signer + ['id' => $signerId],
			verifiedActor: $verifiedActor,
			actorUserId: $actorUserId,
			now: $act->now
		)->toArray();
		$consent = $this->guards->consentGuard->guardSigningAct(
			requestId: $requestId,
			request: $request,
			signer: $signer + ['id' => $signerId],
			verifiedActor: $verifiedActor,
			now: $act->now
		);

		$signer = $act->stampSigned(signer: array_merge($signer, $consent['record']), ipAddress: $this->actorResolver->getClientIp());
		$signer = (new PortalSignatureAssurance())->recordOn(signer: $signer, request: $request, verifiedActor: $verifiedActor);
		$signer = array_merge($signer, $typed);
		$signer    = $this->delegation()->stamp(signer: $signer, acting: ['onBehalfOf' => $onBehalfOf, 'actorUserId' => $actorUserId]);
		$delegated = array_filter(['signedOnBehalfOf' => $onBehalfOf], static fn ($value): bool => $value !== null);

		$store['objects']->saveObject(
			object: $signer,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $signerRegister, schema: $signerSchema)),
			_rbac: false
		);

		$this->logSigned(act: $act, metadata: array_merge($consent['audit'], ['identityEvidence' => $signer['identityEvidence']], $delegated));
		$this->guards->assuranceGate->consume(requestId: $requestId, signerId: $signerId);
		$this->completion()->updateRequestStatus(act: $act);

		return $signer;
	}//end recordSignature()

	/**
	 * What a signature checks before any evidence is taken or anything is
	 * written: a sequential signer whose turn has not come is refused, typed
	 * field values are checked (REQ-SFV-003), and the request's provider must
	 * be able to complete it at all. Without the last, a native request on a
	 * server with no signing secret stored the signature and its SIGNED audit
	 * entry and then failed at completion, leaving a request no signer could
	 * finish.
	 *
	 * @param array<string, mixed>      $request The signing request.
	 * @param array<string, mixed>      $signer  The authorised signer record, with its `id`.
	 * @param array<string, mixed>|null $fields  The typed field values sent with the act.
	 *
	 * @return array<string, mixed> The checked typed values to store on the signer.
	 *
	 * @throws RuntimeException When it is not the signer's turn, a value is refused or no artifact could be produced.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SigningTurn is a stateless rule.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function checkBeforeWrite(array $request, array $signer, ?array $fields): array {
		$signerId = (string)$signer['id'];
		if ((string)($request['signingMode'] ?? '') !== SigningTurn::PARALLEL) {
			SigningTurn::assertTurn(
				request: $request,
				signerId: $signerId,
				signers: $this->records()->signerRecords(request: $request, known: [$signerId => $signer])
			);
		}

		$typed = $this->fieldValueChecker->valuesForAct(request: $request, signerId: $signerId, fields: $fields);
		$this->outputs->artifactProducer->assertCanProduce(request: $request);

		return $typed;
	}//end checkBeforeWrite()

	/**
	 * Accept a request as an accept-only recipient (signing-accept-only-recipient D2, D4).
	 *
	 * The same checks as sign(): the authorised recipient, a request that can
	 * still be acted on, and a recipient still PENDING; in sequential mode
	 * every recipient before this one has signed or accepted. It writes
	 * ACCEPTED and acceptedAt, never signatureData, and the audit entry
	 * ACCEPTED. The signing mandate is not asked: accepting is not signing.
	 *
	 * @param string                    $requestId     The signing request ID.
	 * @param string                    $signerId      The recipient's signer record ID.
	 * @param array<string, mixed>|null $verifiedActor The verified portal actor, or null for the session user.
	 *
	 * @return array<string, mixed> The updated recipient record.
	 *
	 * @throws RuntimeException With code 422 for a recipient who signs, or when the request or recipient cannot accept.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	public function accept(string $requestId, string $signerId, ?array $verifiedActor = null): array {
		[$actorUserId, $actorDisplayName] = $this->actorResolver->resolveActingIdentity(verifiedActor: $verifiedActor);
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->records()->signerBinding();

		$signer = $this->actorResolver->loadAuthorisedSigner(
			requestId: $requestId,
			signerId: $signerId,
			verifiedActor: $verifiedActor,
			actorUserId: $actorUserId,
			action: 'accept'
		);
		if (RecipientRole::accepts(recipient: $signer) === false) {
			throw new RuntimeException(self::SIGN_NOT_ACCEPT, 422);
		}

		$request = $this->loadSignableRequest(requestId: $requestId);
		if (($signer['status'] ?? '') !== 'PENDING') {
			throw new RuntimeException('Signer has already responded to this request');
		}

		$this->records()->assertEarlierRecipientsDone(request: $request, signer: $signer + ['id' => $signerId]);

		$act = new SigningAct(
			request: $request,
			target: ['requestId' => $requestId, 'signerId' => $signerId],
			actor: ['userId' => $actorUserId, 'displayName' => $actorDisplayName, 'verified' => $verifiedActor],
			signatureData: null
		);
		$signer['status'] = RecipientRole::ACCEPTED;
		$signer['acceptedAt'] = $act->now->format(DateTimeInterface::ATOM);
		$signer['ipAddress'] = $this->actorResolver->getClientIp();
		$this->settingsService->getObjectService()->saveObject(
			object: $signer,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $signerRegister, schema: $signerSchema)),
			_rbac: false
		);

		$this->logAccepted(act: $act, ipAddress: $signer['ipAddress']);
		$this->completion()->updateRequestStatus(act: $act);

		return $signer;
	}//end accept()

	/**
	 * Write the ACCEPTED audit entry.
	 *
	 * @param SigningAct $act       The accept act
	 * @param string     $ipAddress The recipient's client IP, as stored on the record
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	private function logAccepted(SigningAct $act, string $ipAddress): void {
		$this->outputs->auditService->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(
					id: $act->requestId,
					signatureLevel: $act->request['signatureLevel'] ?? 'SES',
					provider: $act->request['provider'] ?? 'native'
				),
				action: 'ACCEPTED',
				actor: new SigningAuditActor(userId: $act->actor['userId'], displayName: $act->actor['displayName'], ipAddress: $ipAddress),
				metadata: $this->actorResolver->actorAuditMetadata(verifiedActor: $act->verifiedActor)
			)
		);
	}//end logAccepted()

	/**
	 * Load a signing request that can still be signed.
	 *
	 * @param string $requestId The signing request ID
	 *
	 * @return array<string, mixed> The signing request
	 *
	 * @throws RuntimeException When the request does not exist or is not PENDING or IN_PROGRESS
	 * @throws SigningRequestWithdrawnException When the request was cancelled
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-3
	 */
	private function loadSignableRequest(string $requestId): array {
		// Without a caller user ID access-denied is impossible, so null means not found.
		$request = $this->getRequest(requestId: $requestId);
		if ($request === null) {
			throw new RuntimeException('Signing request not found: ' . $requestId);
		}

		$status = $request['status'] ?? '';
		if ($status === 'CANCELLED') {
			throw new SigningRequestWithdrawnException();
		}

		if (in_array($status, ['PENDING', 'IN_PROGRESS'], true) === false) {
			throw new RuntimeException('Signing request is not in a signable state: ' . $status);
		}

		return $request;
	}//end loadSignableRequest()

	/**
	 * Write the SIGNED audit entry.
	 *
	 * @param SigningAct           $act      The signing act
	 * @param array<string, mixed> $metadata Consent and identity evidence for the entry
	 *
	 * @return void
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-3
	 */
	private function logSigned(SigningAct $act, array $metadata): void {
		$this->outputs->auditService->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(
					id: $act->requestId,
					signatureLevel: $act->request['signatureLevel'] ?? 'SES',
					provider: $act->request['provider'] ?? 'native'
				),
				action: 'SIGNED',
				actor: new SigningAuditActor(
					userId: $act->actor['userId'],
					displayName: $act->actor['displayName'],
					ipAddress: $this->actorResolver->getClientIp()
				),
				metadata: array_merge($this->actorResolver->actorAuditMetadata(verifiedActor: $act->verifiedActor), $metadata)
			)
		);
	}//end logSigned()

	/**
	 * Decline a signing request
	 *
	 * @param string $requestId The signing request ID
	 * @param string $signerId The signer record ID
	 * @param string $reason The decline reason
	 * @param array<string, mixed>|null $verifiedActor The already-resolved, verified
	 *                                                 external actor (see `sign()`); null
	 *                                                 (default) behaves exactly as before.
	 *
	 * @return array<string, mixed> The updated signer record
	 *
	 * @throws RuntimeException If the request is not in a state that can be
	 *                          declined, or the actor is not authorised.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 * @spec openspec/specs/document-signing/spec.md
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	public function decline(string $requestId, string $signerId, string $reason, ?array $verifiedActor = null): array {
		[$actorUserId, $actorDisplayName] = $this->actorResolver->resolveActingIdentity(verifiedActor: $verifiedActor);

		$objectService = $this->settingsService->getObjectService();

		// Authorise the signer first, so someone who is not the signer learns
		// neither whether the request exists nor what its status is.
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->records()->signerBinding();

		$signer = $this->actorResolver->loadAuthorisedSigner(
			requestId: $requestId,
			signerId: $signerId,
			verifiedActor: $verifiedActor,
			actorUserId: $actorUserId,
			action: 'decline'
		);

		$requestBinding = $this->records()->requestBinding();
		$request = $this->loadDeclinableRequest(requestId: $requestId, objectService: $objectService, binding: $requestBinding);

		$act = new SigningAct(
			request: $request,
			target: ['requestId' => $requestId, 'signerId' => $signerId],
			actor: ['userId' => $actorUserId, 'displayName' => $actorDisplayName, 'verified' => $verifiedActor],
			signatureData: null
		);
		$signer = $this->declineSigner(act: $act, signer: $signer, reason: $reason, store: [$objectService, $signerRegister, $signerSchema]);

		$request['status'] = 'DECLINED';
		$objectService->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $requestBinding['register'], schema: $requestBinding['schema'])),
			_rbac: false
		);

		// Cross-app delegated-signing contract: a declined request is terminal —
		// emit SigningConcludedEvent (status=declined) for a delegated request.
		$this->outputs->emitter->emitIfDelegated(request: $request, status: 'declined');
		$this->completion()->mailDeclined(request: $request + ['id' => $requestId], decline: [$signer, $actorDisplayName, $reason]);

		$this->logDeclined(act: $act, reason: $reason, identityEvidence: $signer['identityEvidence']);

		return $signer;
	}//end decline()

	/**
	 * Record the signer's decline: the identity gate, then the DECLINED status.
	 *
	 * The same identity gate as sign() (REQ-DDSIR-003) runs before any write.
	 *
	 * @param SigningAct           $act    The decline act
	 * @param array<string, mixed> $signer The authorised signer record
	 * @param string               $reason The decline reason
	 * @param array{0: object, 1: mixed, 2: mixed} $store The object service, signer register and schema
	 *
	 * @return array<string, mixed> The saved signer record
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function declineSigner(SigningAct $act, array $signer, string $reason, array $store): array {
		[$objectService, $signerRegister, $signerSchema] = $store;
		$signer['identityEvidence'] = $this->guards->assuranceGate->evidenceForAct(
			request: $act->request + ['id' => $act->requestId],
			signer: $signer + ['id' => $act->signerId],
			verifiedActor: $act->verifiedActor,
			actorUserId: $act->actor['userId'],
			now: $act->now
		)->toArray();

		$signer['status'] = 'DECLINED';
		$signer['declineReason'] = $reason;
		$objectService->saveObject(
			object: $signer,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $signerRegister, schema: $signerSchema)),
			_rbac: false
		);

		return $signer;
	}//end declineSigner()

	/**
	 * Load a signing request whose status may still move to DECLINED.
	 *
	 * Gates the terminal-state status machine BEFORE any signer/request
	 * mutation (signing-trust-rebuild REQ-DDSTR-003, closing the #282 residual
	 * where decline() skipped isValidTransition() entirely — a
	 * COMPLETED/CANCELLED/EXPIRED request could still be flipped to DECLINED).
	 * Same latent defect as getRequest(): unconfigured, find() returns null and
	 * this reports "not found" for a request that exists.
	 *
	 * @param string               $requestId     The signing request ID
	 * @param object               $objectService OpenRegister's object service
	 * @param array<string, mixed> $binding       The request register and schema
	 *
	 * @return array<string, mixed> The signing request
	 *
	 * @throws RuntimeException When the request does not exist or cannot be declined.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function loadDeclinableRequest(string $requestId, object $objectService, array $binding): array {
		$requestObject = $objectService->find(
			id: $requestId,
			options: new ObjectFindOptions(register: $binding['register'], schema: $binding['schema']),
			_rbac: false
		);
		if ($requestObject === null) {
			throw new RuntimeException('Signing request not found: ' . $requestId);
		}

		$request = $this->records()->toArray(object: $requestObject);

		if ($this->isValidTransition(currentStatus: $request['status'] ?? '', newStatus: 'DECLINED') === false) {
			throw new RuntimeException('Cannot decline request in status: ' . ($request['status'] ?? 'unknown'));
		}

		return $request;
	}//end loadDeclinableRequest()

	/**
	 * Write the DECLINED audit entry.
	 *
	 * @param SigningAct           $act              The decline act
	 * @param string               $reason           The decline reason
	 * @param array<string, mixed> $identityEvidence The identity evidence recorded on the signer
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function logDeclined(SigningAct $act, string $reason, array $identityEvidence): void {
		$metadata = $this->actorResolver->actorAuditMetadata(verifiedActor: $act->verifiedActor);
		$metadata['reason'] = $reason;
		$metadata['identityEvidence'] = $identityEvidence;

		$this->outputs->auditService->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(
					id: $act->requestId,
					signatureLevel: $act->request['signatureLevel'] ?? 'SES',
					provider: $act->request['provider'] ?? 'native'
				),
				action: 'DECLINED',
				actor: new SigningAuditActor(
					userId: $act->actor['userId'],
					displayName: $act->actor['displayName'],
					ipAddress: $this->actorResolver->getClientIp()
				),
				metadata: $metadata
			)
		);
	}//end logDeclined()

	/**
	 * Cancel a signing request
	 *
	 * @param string $requestId The signing request ID
	 *
	 * @return array<string, mixed>|null The cancelled request, or null
	 *                                   when the request is not found (or
	 *                                   not accessible to a non-admin
	 *                                   caller). Wilco #6 fix (filinq#100,
	 *                                   2026-06-06): callers must collapse
	 *                                   null to a single 404 — never split
	 *                                   into 404-vs-403, which would be an
	 *                                   existence-probing oracle.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	public function cancelRequest(string $requestId): ?array {
		// Throws RuntimeException('No authenticated user') when there is no
		// session user — exactly as the inline check here did before.
		[$actorUserId, $actorDisplayName] = $this->actorResolver->resolveActingIdentity();

		$objectService = $this->settingsService->getObjectService();
		['register' => $register, 'schema' => $schema] = $this->records()->requestBinding();

		// Use getRequest() so not-found / access-denied collapse to the
		// same null shape. The controller already gated on initiator/admin
		// before calling us; a null here means truly not-found from the
		// service's perspective (Wilco #6 fix).
		$request = $this->getRequest(requestId: $requestId);
		if ($request === null) {
			return null;
		}

		if ($this->isValidTransition(currentStatus: $request['status'] ?? '', newStatus: 'CANCELLED') === false) {
			throw new RuntimeException('Cannot cancel request in status: ' . ($request['status'] ?? 'unknown'));
		}

		$request = $this->cancellation()->conclude(
			request: $request,
			cancel: ['id' => $requestId, 'actor' => [$actorUserId, $actorDisplayName], 'store' => [$objectService, $register, $schema]]
		);

		return $request;
	}//end cancelRequest()

	/**
	 * The steps that conclude a cancelled request.
	 *
	 * @return RequestCancellation The cancellation steps.
	 */
	private function cancellation(): RequestCancellation {
		return new RequestCancellation(
			settingsService: $this->settingsService,
			outputs: $this->outputs,
			actorResolver: $this->actorResolver
		);
	}//end cancellation()

	/**
	 * Bulk sign multiple signing requests
	 *
	 * @param array<string> $requestIds Array of request IDs to sign
	 *
	 * @return array<string, array<string, mixed>> Results keyed by request ID
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-4
	 */
	public function bulkSign(array $requestIds): array {
		$results = [];
		// Tolerant lookup: '' when there is no session user, so bulkSign()
		// reports a per-request failure instead of throwing, exactly as the
		// inline null-check here did before.
		$userId = $this->actorResolver->currentUserId();

		foreach ($requestIds as $requestId) {
			try {
				$request = $this->getRequest(requestId: $requestId, callerUserId: $userId);
				if ($request === null) {
					// Treat null as not-found in bulk context (Wilco #6
					// fix) — generic error, no existence leak.
					$results[$requestId] = [
						'success' => false,
						'error' => 'Request not accessible',
					];
					continue;
				}

				$signerIds = $request['signerIds'] ?? [];
				$targetSignerId = $this->actorResolver->findSignerForUser(signerIds: $signerIds, userId: $userId);

				$results[$requestId] = [
					'success' => false,
					'error' => 'No pending signer record found for current user',
				];
				if ($targetSignerId !== null) {
					$results[$requestId] = [
						'success' => true,
						'signer' => $this->sign(requestId: $requestId, signerId: $targetSignerId),
					];
				}
			} catch (Exception $e) {
				$results[$requestId] = [
					'success' => false,
					'error' => $e->getMessage(),
				];
			}//end try
		}//end foreach

		return $results;
	}//end bulkSign()

	/**
	 * Validate a status transition
	 *
	 * @param string $currentStatus The current status
	 * @param string $newStatus The proposed new status
	 *
	 * @return bool True if transition is valid
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	public function isValidTransition(string $currentStatus, string $newStatus): bool {
		$allowed = self::STATUS_TRANSITIONS[$currentStatus] ?? [];
		return in_array($newStatus, $allowed, true) === true;
	}//end isValidTransition()

	/**
	 * The recipients of a request, in order, with their role and state.
	 *
	 * The caller has already been allowed to read the request; see
	 * SigningRecordReader::recipientsOf() for the allow-list projection.
	 *
	 * @param array<string, mixed> $request The signing request, as getRequest() returned it.
	 *
	 * @return list<array<string, mixed>> The recipients.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#4-screens
	 */
	public function recipientsOf(array $request): array {
		return $this->records()->recipientsOf(request: $request);

	}//end recipientsOf()

	/**
	 * The parts of a new request that need no state of their own, built per call.
	 *
	 * @return NewRequestParts The parts.
	 */
	private function newParts(): NewRequestParts {
		return new NewRequestParts(outputs: $this->outputs, actorResolver: $this->actorResolver);

	}//end newParts()

	/**
	 * The delegation rules of a delegated signature, built per call.
	 *
	 * @return SigningDelegation The delegation rules.
	 */
	private function delegation(): SigningDelegation {
		return new SigningDelegation(guards: $this->guards);

	}//end delegation()

	/**
	 * The writer of a new request's signer records, built per call.
	 *
	 * @return SignerRecordWriter The writer.
	 */
	private function signerWriter(): SignerRecordWriter {
		return new SignerRecordWriter(settingsService: $this->settingsService);

	}//end signerWriter()

	/**
	 * The step that moves a request on after a signature, built per call.
	 *
	 * @return SigningCompletion The completion step.
	 */
	private function completion(): SigningCompletion {
		return new SigningCompletion(settingsService: $this->settingsService, guards: $this->guards, outputs: $this->outputs);

	}//end completion()

	/**
	 * The reader of signer records and register bindings, stateless, so one per call.
	 *
	 * @return SigningRecordReader The reader.
	 */
	private function records(): SigningRecordReader {
		return new SigningRecordReader(settingsService: $this->settingsService);

	}//end records()

	/**
	 * Emit a terminal SigningConcludedEvent for an expired request.
	 *
	 * Public entry point for the SigningExpirationJob, which marks requests
	 * EXPIRED outside this service. Delegates to the shared fail-soft helper so
	 * the cross-app contract has a single emission source. Only fires for a
	 * delegated (provenance-carrying) request; internal requests emit nothing.
	 *
	 * @param array<string, mixed> $request The persisted (EXPIRED) signing-request array
	 *
	 * @spec openspec/changes/filinq-signing-events/specs/filinq-signing-events/spec.md
	 *
	 * @return void
	 */
	public function emitExpiredConclusion(array $request): void {
		$this->outputs->emitter->emitIfDelegated(request: $request, status: 'expired');

	}//end emitExpiredConclusion()

}//end class
