<?php

/**
 * Filinq Portal Contribution Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Filinq's contribution to the shared Portaliq external portal (hydra
 * ADR-046, contribution contract v2.1, extended by v2.2 `rowActions`).
 * Portaliq — the ONE shared portal for people WITHOUT Nextcloud accounts —
 * discovers this class by convention FQCN
 * (`OCA\{Namespace}\Portal\PortalContributionProvider`) and duck-types it via
 * method_exists(), never instanceof. This class is therefore deliberately
 * PLAIN: no portaliq imports, no `implements` clause, no info.xml dependency,
 * no constructor dependencies. Without portaliq installed it is inert and
 * Filinq behaves exactly as before (amendment A1).
 *
 * It declares — for the `data-subject` (a WOO-affected entity exercising their
 * consent/objection rights) and `signer` (an external party invited to sign a
 * document) audiences — the OpenRegister collections a portal subject may read
 * and the field whitelists projected onto each. All scoping uses the STABLE
 * claim contract `claims.filinq.contactId` / `claims.filinq.signerEmail`;
 * see openspec/changes/portal-contribution/design.md. No create/endpoint
 * actions ship at the manifest top level (see design.md "Deferred actions"):
 * consent objection and document signing are UPDATE / A6 flows the
 * create-action vocabulary cannot express safely, and remain deferred.
 *
 * `portal-signing-surface` (this file, extended) adds contract-v2.2
 * `rowActions` (`sign`, `decline`) declared directly on the
 * `signerSigningRequests` collection — pure data, no I/O, no new imports.
 * `portal-signing-actions` (this file, further extended) adds the SAME three
 * acts as top-level contract-v2 A6 `endpoint` actions (`sign`, `decline`,
 * `viewDocument`, REQ-DDPSA-001) — both point at
 * `/apps/filinq/api/portal/signing/{sign,decline,viewDocument}`, now backed
 * by a real receiver: `Controller\PortalSigningReceiverController` +
 * `Portal\PortalAssertionVerifier` validate portaliq's frozen
 * `X-Portal-Subject` assertion, derive the invited signer's identity
 * server-side, and drive the honest `SigningService::sign()`/`decline()`
 * primitive via its verified-actor entrypoint. `signing-trust-rebuild`'s
 * identity-bound `v: 2` assertion MAC (`NativeSigningProvider`,
 * `SigningVerificationService`) is implemented alongside it, and the
 * portal-subject identity claims (`subjectRef`/`identityRef`/`trust`/`jti`)
 * are folded into that SAME MAC for a portal-originated signature
 * (REQ-DDPSS-004), closing the portaliq#3 forgeable-signer class for the
 * portal seam too. The one remaining apply-blocker (design.md "Open
 * questions"): portaliq's frozen A6 wire format does not yet forward a
 * resolved `signerEmail` scope claim, so the receiver fails closed (403) on
 * every act until that lands — safe to ship early by design.
 *
 * @category  Portal
 * @package   OCA\Filinq\Portal
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
 * @spec openspec/specs/portal-signing-surface/spec.md
 * @spec openspec/specs/portal-signing-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Portal;

use OCA\Filinq\Kernel\Contracts\DownloadAgreementGateInterface;
use OCA\Filinq\Kernel\Contracts\DocumentReleaseServiceInterface;
use OCP\L10N\IFactory;
use Throwable;

/**
 * Declares what an external portal subject may see in Filinq.
 *
 * The contribution is a declarative manifest (pure data — no I/O, no
 * callbacks). All subject identity (subjectRef, audience, organisation, trust)
 * is derived server-side by portaliq's auth edge and MUST never be trusted
 * from the client (ADR-005). Scoping uses server-managed portalAccount claims
 * (a contact-record reference for the data subject, the invited signer email
 * for the signer) — never Nextcloud user ids, because externals have no
 * Nextcloud account by premise (amendment A4).
 *
 * Every read collection ships an explicit `fields` whitelist so portaliq (which
 * whitelist-projects rows AFTER per-row verification — identifiers always
 * survive, a malformed declaration degrades to identifiers-only) never hands a
 * subject a staff-only or other-party column. The `signerSigningRequests`
 * collection uses the contract-v2.1 one-hop `via` join (A5): it routes through
 * the subject's own `signerRecord` rows to reach the parent `signingRequest`,
 * because `signingRequest` carries no direct subject-scope property. Rationale +
 * whitelist tables: openspec/changes/portal-contribution/design.md.
 *
 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
 */
class PortalContributionProvider {

	/**
	 * The fields of a signing request the portal reads.
	 *
	 * @var list<string>
	 */
	private const SIGNING_REQUEST_FIELDS = [
		'documentName',
		'signatureLevel',
		'signingMode',
		'status',
		'deadline',
		'provider',
	];

	/**
	 * The OpenRegister register slug holding the consent surfaces.
	 *
	 * `filinq`, not `consent`: this app declares ONE register holding all 23
	 * schemas. The five it used to declare are retired.
	 *
	 * @var string
	 */
	private const REGISTER_CONSENT = 'filinq';

	/**
	 * The OpenRegister register slug holding the signing surfaces.
	 *
	 * `filinq`, not `signing`, for the same reason. The two constants now hold
	 * the same value and are deliberately NOT collapsed into one: they name two
	 * different portal surfaces, and folding them together would lose the
	 * record of which surface each call site is addressing the moment anything
	 * ever moves again.
	 *
	 * @var string
	 */
	private const REGISTER_SIGNING = 'filinq';

	/**
	 * The human label portaliq renders for this app's portal section.
	 *
	 * @var string
	 */
	private const LABEL = 'Filinq';

	/**
	 * Instance-local relative endpoint the `sign` rowAction resolves to.
	 *
	 * Targets the `portal-signing-actions` receiver's `signDocument` act
	 * (design.md "The identity chain"). NOT YET implemented at HEAD (see this
	 * class's docblock) — declared here so the manifest and the future
	 * receiver ship in sync.
	 *
	 * @var string
	 */
	private const SIGN_ENDPOINT = '/apps/filinq/api/portal/signing/sign';

	/**
	 * Instance-local relative endpoint the `decline` rowAction resolves to.
	 *
	 * Targets the `portal-signing-actions` receiver's `declineDocument` act.
	 * NOT YET implemented at HEAD — see `SIGN_ENDPOINT`.
	 *
	 * @var string
	 */
	private const DECLINE_ENDPOINT = '/apps/filinq/api/portal/signing/decline';

	/**
	 * Instance-local relative endpoint the `accept` rowAction resolves to.
	 *
	 * Targets the receiver's `acceptDocument` act: an accept-only recipient
	 * accepts the document without signing it (signing-accept-only-recipient D5).
	 *
	 * @var string
	 */
	private const ACCEPT_ENDPOINT = '/apps/filinq/api/portal/signing/accept';

	/**
	 * Instance-local relative endpoint the `viewDocument` A6 action resolves to.
	 *
	 * Targets the `portal-signing-actions` receiver's `viewDocument` act
	 * (REQ-DDPSA-006) — lets the verified invited signer read the target
	 * document before signing.
	 *
	 * @var string
	 */
	private const VIEW_DOCUMENT_ENDPOINT = '/apps/filinq/api/portal/signing/viewDocument';

	/**
	 * Instance-local relative endpoint the data subject's `consent` action resolves to.
	 *
	 * Targets `PortalConsentReceiverController::consent` (portal-consent-actions).
	 *
	 * @var string
	 */
	private const CONSENT_ENDPOINT = '/apps/filinq/api/portal/consent/consent';

	/**
	 * Instance-local relative endpoint the data subject's `object` action resolves to.
	 *
	 * Targets `PortalConsentReceiverController::object` (portal-consent-actions).
	 *
	 * @var string
	 */
	private const OBJECT_ENDPOINT = '/apps/filinq/api/portal/consent/object';

	/**
	 * The consent statuses in which the subject may still answer; a consent in any other is read only.
	 *
	 * @var list<string>
	 */
	private const ANSWERABLE_CONSENT_STATUSES = ['pending', 'no_response'];

	/**
	 * The data subject's actions: id, English label, endpoint and the fields each posts.
	 *
	 * @var list<array{id: string, label: string, endpoint: string, fields: list<string>}>
	 */
	private const SUBJECT_ACTS = [
		['id' => 'consent', 'label' => 'Give consent', 'endpoint' => self::CONSENT_ENDPOINT, 'fields' => []],
		['id' => 'object', 'label' => 'Object', 'endpoint' => self::OBJECT_ENDPOINT, 'fields' => ['reason']],
	];

	/**
	 * Minimum eIDAS-aligned portal trust required to sign or decline.
	 *
	 * An advanced-electronic-signature-grade act requires a
	 * substantial-assurance portal session (design.md "eIDAS levels"). This
	 * surface exposes SES/AES assurance only and never claims QES
	 * (qualified electronic signature, eIDAS Article 3(12)) — QES is
	 * certificate-backed via an external QTSP and is explicitly out of scope
	 * (REQ-DDPSS-005); the exposed assurance MUST NOT exceed this session
	 * trust.
	 *
	 * @var string
	 */
	private const SIGNING_MIN_TRUST = 'substantial';

	/**
	 * The statuses of a signing request a signer can still act on.
	 *
	 * @var list<string>
	 */
	public const OPEN_REQUEST_STATUSES = ['PENDING', 'IN_PROGRESS'];

	/**
	 * The publicationConsent fields a data subject reads about themselves; the rest stays inside Filinq.
	 *
	 * @var array<int, string>
	 */
	private const SUBJECT_CONSENT_FIELDS = [
		'scope',
		'consentStatus',
		'objectionDeadline',
		'objectionReceivedAt',
		'objectionReason',
		'publicationDecision',
		'legalBasis',
		'validFrom',
		'validUntil',
		'consentScope',
		'consentMethod',
		'active',
	];

	/**
	 * Constructor.
	 *
	 * Optional, so the provider still builds plain. Labels are translated
	 * when a contribution is asked for, in the language portaliq sets for
	 * that call.
	 *
	 * @param IFactory|null                       $l10nFactory Resolves Filinq's translator.
	 * @param DocumentReleaseServiceInterface|null          $releases    The documents released to a requester.
	 * @param DownloadAgreementGateInterface|null $agreements  The download conditions a released document carries.
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory = null,
		private readonly ?DocumentReleaseServiceInterface $releases = null,
		private readonly ?DownloadAgreementGateInterface $agreements = null,
	) {
	}//end __construct()

	/**
	 * The documents of one release, for portaliq's `documents` provider call.
	 *
	 * Portaliq calls this only with the id of a `subjectDocuments` row it has
	 * proven is the person's own, keeps the `file` reference on the server
	 * and streams the file only for an id this method returned. A withdrawn
	 * release lists nothing, and without the release service nothing is
	 * listed at all.
	 *
	 * @param string $releaseId The release (a `documentRelease` id).
	 *
	 * @return array<int, array<string, mixed>> The entry, or none.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-5.1
	 */
	public function releasedDocuments(string $releaseId): array {
		if ($this->releases === null) {
			return [];
		}

		return $this->releases->portalEntries(releaseId: $releaseId);
	}//end releasedDocuments()

	/**
	 * Portaliq's `opened` hook: whether a released document may be streamed now.
	 *
	 * A document that carries download conditions is served only once this
	 * portal subject accepted the version in force; anything that cannot be
	 * decided (no gate, no subject, an unknown document, a failure) refuses.
	 *
	 * @param string               $releaseId  The release.
	 * @param string               $documentId The listed entry's id.
	 * @param array<string, mixed> $subject    The session's subject, as portaliq passes it.
	 *
	 * @return bool True only when the download may go ahead.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	public function releasedDocumentOpened(string $releaseId, string $documentId, array $subject): bool {
		$fileId = $this->releasedFileId(releaseId: $releaseId, documentId: $documentId);
		$person = $this->portalPerson(subject: $subject);
		if ($fileId === null || $person === null) {
			return false;
		}

		try {
			$decision = $this->agreements->check(document: $fileId, person: $person);
		} catch (Throwable) {
			return false;
		}

		return ($decision['mayDownload'] ?? false) === true;
	}//end releasedDocumentOpened()

	/**
	 * Portaliq's `terms` hook: the download conditions to show before a released document is opened.
	 *
	 * Answers whether this portal subject may download the document now and,
	 * when not, the conditions in force with their version, so the portal can
	 * show them with an Accept button. Null when it cannot be decided (no
	 * gate, no subject, an unknown document, a failure): the portal then
	 * offers nothing to accept, and the `opened` hook still refuses.
	 *
	 * @param string               $releaseId  The release.
	 * @param string               $documentId The listed entry's id.
	 * @param array<string, mixed> $subject    The session's subject, as portaliq passes it.
	 *
	 * @return array<string, mixed>|null `mayDownload`, and `agreement` with the terms and version when not.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	public function releasedDocumentTerms(string $releaseId, string $documentId, array $subject): ?array {
		$fileId = $this->releasedFileId(releaseId: $releaseId, documentId: $documentId);
		$person = $this->portalPerson(subject: $subject);
		if ($fileId === null || $person === null) {
			return null;
		}

		try {
			$decision = $this->agreements->check(document: $fileId, person: $person);
		} catch (Throwable) {
			return null;
		}

		return array_intersect_key($decision, array_flip(['mayDownload', 'gated', 'reason', 'message', 'agreement']));
	}//end releasedDocumentTerms()

	/**
	 * Portaliq's `accept` hook: record that this portal subject accepted the conditions shown.
	 *
	 * The acceptance is written for `portal:<subjectRef>` and the version the
	 * subject was shown; the gate refuses a version that is no longer in
	 * force. True only when the document may be downloaded afterwards;
	 * anything that cannot be decided records nothing and answers false.
	 *
	 * @param string               $releaseId  The release.
	 * @param string               $documentId The listed entry's id.
	 * @param array<string, mixed> $subject    The session's subject, as portaliq passes it.
	 * @param string               $version    The version of the conditions the subject was shown.
	 *
	 * @return bool True when the download may now go ahead.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	public function releasedDocumentAccept(string $releaseId, string $documentId, array $subject, string $version): bool {
		$fileId = $this->releasedFileId(releaseId: $releaseId, documentId: $documentId);
		$person = $this->portalPerson(subject: $subject);
		if ($fileId === null || $person === null || trim($version) === '') {
			return false;
		}

		try {
			$decision = $this->agreements->accept(document: $fileId, person: $person, version: trim($version));
		} catch (Throwable) {
			return false;
		}

		return ($decision['mayDownload'] ?? false) === true;
	}//end releasedDocumentAccept()

	/**
	 * The file id of a listed released document, or null when it is not listed or nothing can decide.
	 *
	 * @param string $releaseId  The release.
	 * @param string $documentId The listed entry's id.
	 *
	 * @return string|null The file id.
	 */
	private function releasedFileId(string $releaseId, string $documentId): ?string {
		if ($this->releases === null || $this->agreements === null) {
			return null;
		}

		foreach ($this->releases->portalEntries(releaseId: $releaseId) as $entry) {
			if ($entry['id'] === $documentId) {
				return (string)$entry['file']['fileId'];
			}
		}

		return null;
	}//end releasedFileId()

	/**
	 * Who accepts, as the agreement gate names a portal subject, or null without one.
	 *
	 * @param array<string, mixed> $subject The session's subject.
	 *
	 * @return string|null `portal:<subjectRef>`.
	 */
	private function portalPerson(array $subject): ?string {
		$person = trim((string)($subject['subjectRef'] ?? ''));
		if ($person === '') {
			return null;
		}

		return 'portal:' . $person;
	}//end portalPerson()

	/**
	 * The audiences this provider contributes to (contract v2, preferred).
	 *
	 * The registry probes for this method first. Filinq serves WOO-affected
	 * data subjects (`data-subject`), external document signers (`signer`) and
	 * a client portal's contact who is asked to sign (`client`), the last two
	 * scoped by the same admitted `signerEmail` claim.
	 *
	 * @return array<int, string> The audience identifiers.
	 *
	 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
	 * @spec openspec/changes/client-audience-signing/specs/portal-signing-surface/spec.md
	 */
	public function getAudiences(): array {
		return ['data-subject', 'signer', 'client'];
	}//end getAudiences()

	/**
	 * The primary audience this provider contributes to (contract v1 fallback).
	 *
	 * Kept alongside getAudiences() so the provider also works against a v1
	 * registry that predates multi-audience support.
	 *
	 * @return string The primary audience identifier.
	 *
	 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
	 */
	public function getAudience(): string {
		return 'data-subject';
	}//end getAudience()

	/**
	 * Build the declarative portal manifest for one resolved subject.
	 *
	 * The subject array is server-derived by portaliq (subjectRef UUID,
	 * audience, organisation, trust level low|substantial|high). Returns null
	 * for any audience Filinq does not serve (fail-closed; the registry
	 * already filters by audience, but a provider must not rely on that). This
	 * wave declares read collections plus the subject's own consent and objection actions.
	 *
	 * @param array<string, mixed> $subject The resolved portal subject.
	 *
	 * @return array<string, mixed>|null The manifest, or null when not contributing.
	 *
	 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
	 */
	public function getContribution(array $subject): ?array {
		$audience = ($subject['audience'] ?? '');

		if ($audience === 'data-subject') {
			return $this->dataSubjectContribution();
		}

		// A client's contact signs the same way an invited signer does: the
		// rows stay scoped by the admitted signerEmail claim, never the organisation.
		if ($audience === 'signer' || $audience === 'client') {
			return $this->signerContribution();
		}

		return null;
	}//end getContribution()

	/**
	 * Manifest for the `data-subject` audience (a WOO-affected entity).
	 *
	 * Scoped by `publicationConsent.contactRef` — the linkage pointer to the
	 * canonical Nextcloud Contact record — via the `contactId` claim. The
	 * PII-in-clear `contactEmail` is deliberately NOT used as the scope: a
	 * cleartext email is a weaker identity binding than the contact reference
	 * (design.md "Claim-names contract"). `minTrust: substantial` because a
	 * consent/objection case file carries the subject's own GDPR/WOO rights
	 * data (mirrors the Wave-1 avgVerzoek gating). The field whitelist projects
	 * only subject-safe transparency + objection-rights columns; every internal
	 * detection key, notification-delivery internal, staff note, matching rule
	 * and the polymorphic prohibition linkage is dropped (design.md exclusions).
	 *
	 * @return array<string, mixed> The data-subject manifest.
	 *
	 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
	 */
	private function dataSubjectContribution(): array {
		return [
			'label' => self::LABEL,
			'collections' => [
				[
					'id' => 'subjectConsents',
					'register' => self::REGISTER_CONSENT,
					'schema' => 'publicationConsent',
					'scopeField' => 'contactRef',
					'scopeClaim' => 'contactId',
					'label' => $this->translate(text: 'My publication consents'),
					'listable' => true,
					'minTrust' => 'substantial',
					'fields' => self::SUBJECT_CONSENT_FIELDS,
				],
				$this->subjectDocumentsCollection(),
			],
			'actions' => $this->subjectActions(),
			'notifications' => [],
		];

	}//end dataSubjectContribution()

	/**
	 * The documents released to the requester of a record, one row per document.
	 *
	 * Scoped by `documentRelease.contactRef` through the same `contactId`
	 * claim as the consents, at `substantial` trust because a decision on a
	 * request is personal. A withdrawn release keeps its row but lists no
	 * document. Each row's document is served through portaliq's documents
	 * call (`releasedDocuments`) and its `opened` hook
	 * (`releasedDocumentOpened`), which refuses a download whose conditions
	 * the person has not accepted. The `terms` hook (`releasedDocumentTerms`)
	 * answers the conditions to show and the `accept` hook
	 * (`releasedDocumentAccept`) records the person's acceptance.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-5.1
	 */
	private function subjectDocumentsCollection(): array {
		return [
			'id' => 'subjectDocuments',
			'register' => self::REGISTER_CONSENT,
			'schema' => 'documentRelease',
			'scopeField' => 'contactRef',
			'scopeClaim' => 'contactId',
			'label' => $this->translate(text: 'My documents'),
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => [
				'documentName',
				'kind',
				'releasedAt',
				'withdrawnAt',
			],
			'documents' => [
				'label' => $this->translate(text: 'Documents'),
				'provider' => 'releasedDocuments',
				'opened' => 'releasedDocumentOpened',
				'terms' => 'releasedDocumentTerms',
				'accept' => 'releasedDocumentAccept',
			],
		];

	}//end subjectDocumentsCollection()

	/**
	 * Manifest for the `signer` audience (an external document signer).
	 *
	 * `signerRecord` is scoped directly by the invited `email` via the
	 * `signerEmail` claim: the record carries no external-contact UUID, and its
	 * `userId` is a Nextcloud account id — unusable for accountless externals
	 * (amendment A4) — so the verified invitation email is the only stable
	 * subject key (design.md documents this PII-in-clear scope choice). Its
	 * whitelist exposes only the signer's own participation facts; the base64
	 * `signatureData` (schema `visible:false`), captured `ipAddress`, internal
	 * `userId` and parent linkage are dropped.
	 *
	 * `signerSigningRequests` reaches the parent `signingRequest` through the
	 * one-hop `via` join over the subject's own `signerRecord` rows
	 * (targetField `signingRequestId`); it is gated at `substantial` because it
	 * reveals which binding documents await the subject's signature, and its
	 * whitelist drops the initiator's identity (`initiatorUserId`), the full
	 * co-signer roster (`signerIds`) and the internal Nextcloud `documentFileId`
	 * — every other-party and system-internal column.
	 *
	 * `signerSigningRequests` additionally carries contract-v2.2 `rowActions`
	 * — `sign` and `decline` (REQ-DDPSS-001) — so portaliq renders a
	 * per-document sign/decline control on exactly the rows awaiting the
	 * subject. Each rowAction is gated `minTrust: substantial`
	 * (eIDAS-aligned: an AES-grade act needs a substantial-assurance
	 * session — `SIGNING_MIN_TRUST`) and resolves to an instance-local
	 * relative endpoint (`SIGN_ENDPOINT` / `DECLINE_ENDPOINT`). This surface
	 * exposes SES/AES assurance only; QES (qualified electronic signature,
	 * certificate-backed via an external QTSP, eIDAS Article 3(12)) is
	 * delegated and never claimed here (REQ-DDPSS-005). The rowActions are
	 * pure data — no I/O, no callbacks — keeping this class plain and
	 * dependency-free; the `signerRecords` collection and the entire
	 * `data-subject` manifest carry no write action. The endpoints they name
	 * target the `portal-signing-actions` receiver
	 * (`PortalSigningReceiverController`), now implemented — a row already
	 * in a terminal state (`signed`/`declined`) must not offer the actions,
	 * which is the receiver's terminal-state guard (via the honest
	 * `SigningService` status machine) to enforce, not something this
	 * pure-data manifest can express.
	 *
	 * The manifest's top-level `actions` array additionally declares the
	 * SAME acts as contract-v2 A6 `endpoint`-type actions — `sign`,
	 * `decline`, `accept`, `viewDocument` (REQ-DDPSA-001) — for the A6
	 * `POST /portal/api/actions/{appId}/{actionId}` forward mechanism, which
	 * is a distinct rendering path from the per-row `rowActions` above (both
	 * ultimately hit the SAME `PortalSigningReceiverController` endpoints).
	 * `viewDocument` (GET, REQ-DDPSA-006) has no rowAction equivalent — it
	 * lets the signer read the target document before deciding to sign or
	 * decline.
	 *
	 * @return array<string, mixed> The signer manifest.
	 *
	 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	private function signerContribution(): array {
		return [
			'label' => self::LABEL,
			'collections' => [
				$this->signerRecordsCollection(),
				$this->signerSigningRequestsCollection(),
			],
			'actions' => $this->signerActions(),
			'notifications' => [],
		];

	}//end signerContribution()

	/**
	 * The signer's own `signerRecord` rows, scoped by the invited email.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	private function signerRecordsCollection(): array {
		return [
			'id' => 'signerRecords',
			'register' => self::REGISTER_SIGNING,
			'schema' => 'signerRecord',
			'scopeField' => 'email',
			'scopeClaim' => 'signerEmail',
			'label' => $this->translate(text: 'My signatures'),
			'listable' => true,
			'fields' => [
				'displayName',
				'status',
				'order',
				'signedAt',
				'declineReason',
			],
		];

	}//end signerRecordsCollection()

	/**
	 * The `signingRequest` rows awaiting the signer, reached through their
	 * own `signerRecord` rows, with the sign and decline row actions.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	private function signerSigningRequestsCollection(): array {
		return [
			'id' => 'signerSigningRequests',
			'register' => self::REGISTER_SIGNING,
			'schema' => 'signingRequest',
			'scopeField' => '',
			'scopeClaim' => 'signerEmail',
			'via' => [
				'register' => self::REGISTER_SIGNING,
				'schema' => 'signerRecord',
				'scopeField' => 'email',
				'targetField' => 'signingRequestId',
			],
			'label' => $this->translate(text: 'Documents awaiting my signature'),
			'listable' => true,
			'minTrust' => 'substantial',
			'fields' => self::SIGNING_REQUEST_FIELDS,
			'columns' => $this->signingRequestColumns(),
			'rowActions' => $this->signingActs(),
		];

	}//end signerSigningRequestsCollection()

	/**
	 * The columns of the awaiting-signature list: what the signer reads, the
	 * document, where it stands and by when; the rest stays in the detail.
	 *
	 * @return list<array<string, mixed>> The columns.
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	private function signingRequestColumns(): array {
		return [
			['field' => 'documentName', 'label' => $this->translate(text: 'Document'), 'render' => 'text'],
			['field' => 'status', 'label' => $this->translate(text: 'Status'), 'render' => 'badge', 'valueLabels' => $this->requestStatusLabels()],
			['field' => 'deadline', 'label' => $this->translate(text: 'Sign before'), 'render' => 'date'],
		];

	}//end signingRequestColumns()

	/**
	 * How each signing request status reads to the signer.
	 *
	 * @return array<string, string> Status => words.
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 */
	private function requestStatusLabels(): array {
		return [
			'DRAFT' => $this->translate(text: 'Draft'),
			'PENDING' => $this->translate(text: 'Waiting for signature'),
			'IN_PROGRESS' => $this->translate(text: 'Being signed'),
			'COMPLETED' => $this->translate(text: 'Signed'),
			'DECLINED' => $this->translate(text: 'Declined'),
			'EXPIRED' => $this->translate(text: 'Expired'),
			'CANCELLED' => $this->translate(text: 'Cancelled'),
		];

	}//end requestStatusLabels()

	/**
	 * The sign, decline, accept and viewDocument acts: id, label, endpoint,
	 * method, minimum trust and the body fields portaliq forwards.
	 *
	 * `fields` is the whitelist portaliq rebuilds the forwarded body from:
	 * the signing dialog sends `consent`, the decline dialog `reason`, and
	 * viewing the document and accepting send nothing but the row.
	 * `viewDocument` is a row action too, so portaliq's signing dialog can
	 * fetch the document of the row being signed and show it before the
	 * resident signs (portaliq REQ-SGN-004); the portal shows it inside that
	 * dialog, not as a button.
	 *
	 * Sign, decline and accept are declared on every row: the collection
	 * lists `signingRequest` fields and the recipient's role sits on the
	 * `signerRecord` it is reached through, so the receiver answers the
	 * wrong act for a role with 422 (signing-accept-only-recipient D5).
	 * Accepting needs the same trust as signing, because the acceptance is
	 * attributed to a named person.
	 *
	 * @return array<int, array<string, mixed>> The four acts.
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#3-portal
	 */
	private function signingActs(): array {
		return [
			$this->signingAct(
				act: ['id' => 'sign', 'label' => 'Sign', 'endpoint' => self::SIGN_ENDPOINT, 'method' => 'POST', 'fields' => ['consent']]
			),
			$this->signingAct(
				act: ['id' => 'decline', 'label' => 'Decline to sign', 'endpoint' => self::DECLINE_ENDPOINT, 'method' => 'POST', 'fields' => ['reason']]
			),
			$this->signingAct(
				act: ['id' => 'accept', 'label' => 'Accept', 'endpoint' => self::ACCEPT_ENDPOINT, 'method' => 'POST', 'fields' => []]
			),
			$this->signingAct(
				act: ['id' => 'viewDocument', 'label' => 'View document', 'endpoint' => self::VIEW_DOCUMENT_ENDPOINT, 'method' => 'GET', 'fields' => []]
			),
		];

	}//end signingActs()

	/**
	 * One endpoint-forward signing action, gated at the signing trust floor.
	 *
	 * @param array{id: string, label: string, endpoint: string, method: string, fields: list<string>} $act The action
	 *        id, its English label (translated here), the relative endpoint, the HTTP method and the fields it posts.
	 *
	 * @return array<string, mixed> The action.
	 */
	private function signingAct(array $act): array {
		return [
			'id' => $act['id'],
			'label' => $this->translate(text: $act['label']),
			'endpoint' => $act['endpoint'],
			'method' => $act['method'],
			'minTrust' => self::SIGNING_MIN_TRUST,
			'fields' => $act['fields'],
		];

	}//end signingAct()

	/**
	 * The actions on the `signer` manifest.
	 *
	 * Contract-v2 A6 endpoint-forward actions (REQ-DDPSA-001): the
	 * ONLY four actions on the `signer` manifest, all instance-local
	 * relative endpoints under `/apps/filinq/api/portal/signing/`,
	 * all gated `minTrust: substantial`. Handled by
	 * `PortalSigningReceiverController` +
	 * `Portal\PortalAssertionVerifier`.
	 *
	 * All four are endpoint ROW actions in portaliq's
	 * contract (portaliq#804 / #833): `rowField` is the body key the
	 * portal stamps the proven row's id under, and `scopeClaim` rides
	 * in the signed X-Portal-Subject assertion. The receiver reads
	 * exactly `signingRequestId` and `signerEmail`; without these two
	 * keys portaliq drops the row buttons and the receiver refuses.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#3-portal
	 */
	private function signerActions(): array {
		$actions = [];
		foreach ($this->signingActs() as $act) {
			$act += ['rowField' => 'signingRequestId', 'scopeClaim' => 'signerEmail'];
			// Signing, declining and accepting are offered only on a request that is still open; a finished one keeps View document.
			if ($act['id'] !== 'viewDocument') {
				$act['rowWhen'] = ['field' => 'status', 'in' => self::OPEN_REQUEST_STATUSES];
			}

			$actions[] = $act;
		}

		return $actions;

	}//end signerActions()

	/**
	 * The actions on the `data-subject` manifest: give consent or object, on the subject's own consent.
	 *
	 * Contract-v2 A6 endpoint row actions, gated `minTrust: substantial` like the
	 * consents they act on and offered only on a consent still awaiting an answer.
	 * `rowField` is the body key the portal stamps the proven row's id under;
	 * `scopeClaim` rides in the signed X-Portal-Subject assertion. The receiver
	 * (`PortalConsentReceiverController`) reads exactly `consentId` and the
	 * `contactId` claim.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	private function subjectActions(): array {
		return array_map(fn (array $act): array => $this->subjectAct(act: $act), self::SUBJECT_ACTS);

	}//end subjectActions()

	/**
	 * One data-subject endpoint row action.
	 *
	 * @param array{id: string, label: string, endpoint: string, fields: list<string>} $act The action id, English label, endpoint and posted fields.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	private function subjectAct(array $act): array {
		return [
			'id' => $act['id'],
			'label' => $this->translate(text: $act['label']),
			'endpoint' => $act['endpoint'],
			'method' => 'POST',
			'minTrust' => 'substantial',
			'fields' => $act['fields'],
			'rowField' => 'consentId',
			'scopeClaim' => 'contactId',
			'rowWhen' => ['field' => 'consentStatus', 'in' => self::ANSWERABLE_CONSENT_STATUSES],
		];

	}//end subjectAct()

	/**
	 * A label in the language of the current call, or as written without a translator.
	 *
	 * @param string $text The English source label.
	 *
	 * @return string The label.
	 */
	private function translate(string $text): string {
		if ($this->l10nFactory === null) {
			return $text;
		}

		return $this->l10nFactory->get('filinq')->t($text);
	}//end translate()
}//end class
