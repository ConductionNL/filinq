---
status: done
---

# document-signing Specification

## Purpose
Provides digital signing of documents with eIDAS signature levels (SES, AdES, QES) and sequential or parallel multi-signer workflows. Signing requests, signer records, and immutable audit entries are stored as OpenRegister objects, the document is locked during signing, and a strict status machine (DRAFT, PENDING, IN_PROGRESS, COMPLETED, DECLINED, EXPIRED, CANCELLED) governs the lifecycle while signers are notified through Nextcloud. This gives Filinq a legally meaningful, auditable signature process.

## Requirements

### Requirement: Signing request creation
The system SHALL allow authenticated users to create a signing request for a document. A signing request specifies the document (Nextcloud file ID), the signature level (SES, AdES, or QES), the signing mode (sequential or parallel), and an ordered list of signers. The signing request SHALL be stored as an OpenRegister object via ObjectService using the SigningRequest schema.

#### Scenario: Create a signing request for a single signer
- **WHEN** a user submits a POST to `/api/signing/requests` with a file ID, signature level "SES", mode "sequential", and one signer
- **THEN** a SigningRequest object is created in OpenRegister with status "PENDING"
- **AND** a SignerRecord object is created with status "PENDING"
- **AND** the document file is locked for editing via ILockManager
- **AND** a SigningAuditEntry is created recording the initiation
- @e2e exclude covered in part by tests/unit/Service/SigningServiceTest.php::testCreateRequestHappyPath (phpunit); the request is stored as PENDING for its initiator and one CREATED audit entry is written; the signer record, the file lock and the HTTP route are not asserted there

#### Scenario: Create a signing request with sequential multi-signer
- **WHEN** a user creates a signing request with signers [A, B, C] in sequential mode
- **THEN** every signer receives a Nextcloud notification that a document is waiting, at creation
- **AND** only signer A is mailed a signing link; signers B and C are mailed in turn, once the signer before them has signed
- **AND** signers B and C are refused while an earlier signer has not signed
- @e2e exclude covered by tests/unit/Service/Signing/SigningMailTest.php::testOnlyTheFirstSignerOfASequentialRequestIsMailedAtCreation (phpunit), tests/unit/Service/SigningServiceTest.php::testASequentialSignerCannotSignBeforeTheSignerBefore (phpunit) and tests/unit/Settings/SigningNotificationRulesTest.php::testANewSignerRecordTellsItsSignerADocumentWaits (phpunit); the mail goes to the first signer only, a later signer is refused until their turn, and the created-record rule notifies each signer record; the notification delivery itself is the rule's, not asserted here

#### Scenario: Create a signing request with parallel multi-signer
- **WHEN** a user creates a signing request with signers [A, B, C] in parallel mode
- **THEN** all three signers receive Nextcloud notifications simultaneously
- **AND** each signer can sign independently of the others
- @e2e exclude covered by tests/unit/Service/SigningServiceTest.php::testAParallelRequestStoresEverySignerOutsideAnEnvelope (phpunit), tests/unit/Settings/SigningNotificationRulesTest.php::testANewSignerRecordTellsItsSignerADocumentWaits (phpunit) and tests/unit/Service/SigningServiceTest.php::testAParallelSignerMaySignBeforeTheOthers (phpunit); a record per signer is created at once, the created-record rule notifies each signer, and a later signer may sign first; the notification delivery itself is the rule's, not asserted here

### Requirement: Signing request lifecycle management
The system SHALL enforce a strict status machine for signing requests: DRAFT -> PENDING -> IN_PROGRESS -> COMPLETED | DECLINED | EXPIRED | CANCELLED, where a PENDING request can also move straight to DECLINED. Invalid transitions SHALL be rejected with an error response.

#### Scenario: Sequential signing progresses through signers
- **WHEN** signer A signs in a sequential request with signers [A, B, C]
- **THEN** signer A's SignerRecord status changes to "SIGNED" with timestamp
- **AND** signer B receives a notification to sign
- **AND** the SigningRequest status changes to "IN_PROGRESS"
- **AND** a SigningAuditEntry records signer A's signature
- @e2e exclude covered in part by tests/unit/Service/SigningServiceTest.php::testAPartialSignatureMovesTheRequestInProgressAndStopsAtTheFirstUnsigned (phpunit); after a partial signature the request is IN_PROGRESS and not COMPLETED; the signer's timestamp, the notification to signer B and the audit entry are not asserted there

#### Scenario: All signers complete
- **WHEN** the last signer in a request signs the document
- **THEN** the SigningRequest status changes to "COMPLETED"
- **AND** the document file lock is released
- **AND** the signed PDF is stored as a new file version in Nextcloud
- @e2e exclude covered in part by tests/unit/Service/SigningServiceTest.php::testASingleSignerRequestStepsThroughInProgressToCompleted (phpunit) and tests/unit/Service/SigningServiceTest.php::testCompletingSignatureStoresArtifactAndSetsRef (phpunit); the request steps IN_PROGRESS then COMPLETED and the signed artifact is stored; the file lock release is not asserted there

#### Scenario: First signer declines before anybody signed
- **WHEN** the first signer declines a PENDING signing request that nobody has signed yet
- **THEN** the SignerRecord status changes to "DECLINED" with the reason
- **AND** the SigningRequest status changes to "DECLINED"
- @e2e exclude a server-side status check: the decline button is the same in both states, only the server answer changed; covered by PHPUnit (tests/unit/Service/SigningServiceTest.php::testFirstSignerCanDeclineAFreshPendingRequest, tests/unit/Service/SigningEnvelope/SigningEnvelopeServiceTest.php::testCancelCancelsOpenMembersOnly)

#### Scenario: Signer declines
- **WHEN** a signer declines a signing request with a reason
- **THEN** the SignerRecord status changes to "DECLINED" with the reason
- **AND** the SigningRequest status changes to "DECLINED"
- **AND** the request initiator receives a notification with the decline reason
- **AND** the document file lock is released
- @e2e exclude covered in part by tests/unit/Service/SigningServiceTest.php::testDeclineHappyPathFromInProgress (phpunit); the request becomes DECLINED with the reason and a DECLINED audit entry carries the reason; the signer record, the initiator notification and the lock release are not asserted there

#### Scenario: Signing request expires
- @e2e exclude a background job with no screen of its own — covered by PHPUnit (tests/unit/BackgroundJob/SigningExpirationJobTest.php::testRunExpiresOverdueRequest for the request status, ::testAnExpiredRequestExpiresItsPendingSigners for the pending signers, ::testAnExpiredRequestReleasesTheDocumentLock for the file lock)
- **WHEN** a signing request passes its deadline without all signatures
- **THEN** the SigningRequest status changes to "EXPIRED"
- **AND** all pending SignerRecords are marked "EXPIRED"
- **AND** the document file lock is released

#### Scenario: Initiator cancels a signing request

- **WHEN** the initiator sends a DELETE to `/api/signing/requests/{id}`
- **THEN** the SigningRequest status changes to "CANCELLED"
- **AND** all pending SignerRecords are marked "CANCELLED"
- **AND** a SigningAuditEntry records the cancellation

### Requirement: Signature levels

The system SHALL support three eIDAS signature levels. The signature level is specified per
signing request and determines the authentication and signing method used. At the **SES** level,
the native provider produces the signed artifact locally; at the **AdES** and **QES** levels the
signed artifact is produced by a configured external signing provider. A signature level whose
provider cannot currently produce a signed artifact SHALL fail loudly at signing time (see the
honest-completion gate) rather than mark a document signed without producing one.

#### Scenario: Simple Electronic Signature (SES)

<!-- @e2e exclude covered by tests/unit/Service/Signing/NativeSesRoundTripTest.php (phpunit) — the native provider's SES artifact embeds a /DocuDesk-Signature marker with a 64-hex mac; verifyDocument() reports it valid with the signer, timestamp and IP; rewriting signer, timestamp or IP, a content byte, or the secret fails verification -->

- WHEN the signature that completes a request is applied at level "SES"
- THEN the native provider produces a signed PDF that embeds a `/DocuDesk-Signature(...)` marker
  binding the signer's Nextcloud user identity, timestamp, and IP address
- AND the marker carries an HMAC (`mac`) over the document content-hash computed with the
  server-held `signing_verification_secret`
- AND `SigningVerificationService::verifyDocument()` reports the produced artifact as `valid: true`

#### Scenario: Advanced / Qualified Electronic Signature (AdES / QES) via external provider

@e2e exclude external system: needs the outside party's service, which a browser test cannot stand up

- WHEN a request is created at level "AdES" or "QES"
- THEN the signing method is delegated to the configured external signing provider (e.g. ValidSign)
- AND the signed artifact is the file the external provider returns
- AND if no external provider is configured — or the configured provider cannot yet return a
  signed artifact — the request fails the honest-completion gate rather than completing unsigned

#### Scenario: SES is the only locally-produced level
- WHEN level "AdES" or "QES" is requested with no external provider configured
- THEN the request MUST NOT complete with a native SES artifact as a silent substitute
- AND the requested level's unavailability is reported to the initiator
- @e2e exclude a server-side refusal; covered by PHPUnit `NativeSigningProviderTest::testProduceSignedArtifactRefusesUnsupportedLevel` (the native provider refuses AdES by name instead of producing an SES artifact)

### Requirement: Pluggable signing provider interface
The system SHALL define a SigningProviderInterface that all signing providers implement. The active provider is selected based on admin configuration. The interface SHALL define methods for: initiating a signing flow, checking signing status, downloading the signed document, and cancelling a signing flow.

#### Scenario: Native provider handles SES signing
- **WHEN** the signing provider is set to "native" and a SES signing request is created
- **THEN** NativeSigningProvider processes the signing locally without external API calls
- **AND** the signed PDF is returned directly
- @e2e exclude a server-side signing path; covered by PHPUnit `NativeSigningProviderTest::testProduceSignedArtifactPassesVerifier` (the signed PDF is produced locally and verifies)

#### Scenario: ValidSign provider handles external signing

@e2e exclude external system: needs the outside party's service, which a browser test cannot stand up

- **WHEN** the signing provider is set to "validsign" and a signing request is created
- **THEN** ValidSignProvider sends the document to ValidSign via OpenConnector
- **AND** the signer receives an email from ValidSign with a signing link
- **AND** upon completion, the signed document is retrieved and stored in Nextcloud

#### Scenario: Provider not configured
- **WHEN** no signing provider is set
- **THEN** the native provider signs, at SES only
- **WHEN** the signing provider is set to "libresign" while the LibreSign app is not enabled
- **THEN** the system fails closed with an error saying LibreSign is not enabled, and never falls back to a lower signature level
- **WHEN** the signing provider is "validsign" and no OpenConnector source is set
- **THEN** initiating a signing flow fails with an error saying the ValidSign provider is not configured
- @e2e exclude covered by tests/unit/Service/Signing/SigningProviderFactoryTest.php::testGetActiveProviderReturnsNativeByDefault and ::testActiveProviderIdentifierFailsClosedWithoutLibreSign (phpunit) and tests/unit/Service/Signing/ValidSignProviderTest.php::testInitiateSigningThrowsWhenNotConfigured (phpunit); a server-side provider choice with no screen of its own

### Requirement: Signing status tracking
The system SHALL provide a REST API endpoint to retrieve the current status of a signing request, including the status of each individual signer.

#### Scenario: View signing request status
- **WHEN** a user sends a GET to `/api/signing/requests/{id}`
- **THEN** the response includes: request status, document reference, signature level, list of signers with their individual status and timestamps, and any decline reasons

#### Scenario: List all signing requests
- **WHEN** a user sends a GET to `/api/signing/requests`
- **THEN** the response includes all signing requests the user has initiated or is a signer on
- **AND** each request includes summary status information

### Requirement: Bulk signing
The system SHALL allow users to sign multiple pending signing requests in a single authenticated session.

#### Scenario: Bulk sign multiple documents

<!-- @e2e exclude covered by tests/unit/Service/SigningServiceTest.php::testBulkSignSignsEachRequestAndAuditsEachOne (phpunit) — a server-side batch rule with no screen of its own; the test asserts every request is attempted in order as the acting user, each signed request writes its own SIGNED audit entry, and an inaccessible request or one with no signer record for the user answers a failure without stopping the rest, and goes red when the audit entry or the per-request result is lost -->
- **WHEN** a user sends a POST to `/api/signing/bulk` with an array of signing request IDs
- **THEN** each document is signed in sequence using the user's current authentication
- **AND** each individual signing creates its own SigningAuditEntry
- **AND** the response includes the result (success/failure) for each request

### Requirement: Signature verification
The system SHALL provide the ability to verify signatures embedded in PDF documents, including checking certificate validity, detecting document tampering, and displaying signature details.

#### Scenario: Verify a signed document
- **WHEN** a user sends a GET to `/api/signing/verify/{fileId}`
- **THEN** the response lists all signatures with: signer identity, timestamp, signature level, and validity status
- **AND** tampered documents show an "INVALID" status with details
- @e2e exclude a server-side verification; covered by PHPUnit `SigningVerificationServiceTest::testV2ArtifactVerifiesWhenGenuine` (signer, timestamp, level, valid) and `::testByteFlippedContentFailsVerification` (tampered bytes answer invalid)

### Requirement: Signing audit trail
The system SHALL maintain an immutable audit trail for all signing-related events. Audit entries SHALL be stored as OpenRegister objects and SHALL NOT be modifiable or deletable through the API. The retention period SHALL be minimum 10 years per Archiefwet 1995.

#### Scenario: Audit trail records signing events

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **WHEN** any signing action occurs (create, sign, decline, cancel, expire)
- **THEN** a SigningAuditEntry is created with: action type, actor identity, timestamp, IP address, signature level, provider used, and document reference

#### Scenario: Audit trail is immutable

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **WHEN** a user attempts to update or delete a SigningAuditEntry via the API
- **THEN** the request is rejected with a 403 Forbidden response

#### Scenario: Retrieve audit trail for a signing request

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **WHEN** a user sends a GET to `/api/signing/requests/{id}/audit`
- **THEN** the response includes all audit entries for that signing request in chronological order

### Requirement: Signing request data model
The system SHALL store signing data using three OpenRegister schemas defined in `filinq_register.json`.

#### Scenario: SigningRequest schema

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** a signing request is created
- **THEN** the object contains: id, documentFileId, documentName, initiatorUserId, signatureLevel (SES|AdES|QES), signingMode (sequential|parallel), status (DRAFT|PENDING|IN_PROGRESS|COMPLETED|DECLINED|EXPIRED|CANCELLED), provider (native|validsign|docusign|adobesign|libresign), deadline (ISO 8601), signerIds (array), createdAt, updatedAt

#### Scenario: SignerRecord schema

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** a signer record is created
- **THEN** the object contains: id, signingRequestId, userId, displayName, email, order (for sequential), status (PENDING|SIGNED|DECLINED|EXPIRED|CANCELLED), signedAt, declineReason, ipAddress, signatureData (base64)

#### Scenario: SigningAuditEntry schema

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** an audit entry is created
- **THEN** the object contains: id, signingRequestId, action (CREATED|SIGNED|DECLINED|CANCELLED|EXPIRED|COMPLETED|VIEWED), actorUserId, actorDisplayName, timestamp, ipAddress, signatureLevel, provider, metadata (JSON)

### Requirement: Signing REST API
The system SHALL expose signing functionality via REST API endpoints registered in `appinfo/routes.php`.

#### Scenario: API endpoints are registered

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- **WHEN** the Filinq app is loaded
- **THEN** the following routes are available:
  - POST `/api/signing/requests` (create signing request)
  - GET `/api/signing/requests` (list signing requests)
  - GET `/api/signing/requests/{id}` (get signing request details)
  - DELETE `/api/signing/requests/{id}` (cancel signing request)
  - POST `/api/signing/requests/{id}/sign` (sign a document)
  - POST `/api/signing/requests/{id}/decline` (decline a signing request)
  - POST `/api/signing/bulk` (bulk sign)
  - GET `/api/signing/verify/{fileId}` (verify signatures)
  - GET `/api/signing/requests/{id}/audit` (get audit trail)

### Requirement: Completion produces a verifiable signed artifact stored as a new file version

When the signature that transitions a signing request to COMPLETED is applied, the system SHALL
invoke the active signing provider (resolved via `SigningProviderFactory`) to produce the signed
document, and SHALL store that artifact as a **new Nextcloud file version of the original
document** (via the `files_versions` capability). The system SHALL NOT create the COMPLETED state
without a produced artifact. The stored artifact SHALL be verifiable: for a native SES request it
SHALL pass `SigningVerificationService::verifyDocument()`.

#### Scenario: All signers complete — a signed artifact is stored
- GIVEN a native SES request whose every signer has signed
- WHEN the request transitions to COMPLETED
- THEN the active provider produces the signed PDF
- AND it is stored as a new Nextcloud file version of the original document
- AND `SigningVerificationService::verifyDocument()` on that version returns `valid: true`
- AND a `SigningAuditEntry` records the completion
- @e2e exclude covered in part by tests/unit/Service/SigningServiceTest.php::testCompletingSignatureStoresArtifactAndSetsRef (phpunit) and tests/unit/Service/Signing/NativeSesRoundTripTest.php::testTheProducedSesArtifactVerifiesWithItsIdentityTimestampAndIp (phpunit); the signed bytes are stored as a new file version and a native SES artifact verifies valid; the audit entry is not asserted there

#### Scenario: The signed reference points at the artifact, not the original

<!-- @e2e exclude covered by tests/unit/Service/SigningServiceTest.php::testCompletingSignatureStoresArtifactAndSetsRef + tests/unit/Service/SigningServiceTest.php::testCompletingADelegatedRequestEmitsTheSignedConclusion (phpunit) — a service rule with no rendered surface; the tests assert signedDocumentRef is the stored artifact's reference (file id, signed marker and content hash), is not the unsigned documentFileId, and that the concluded event is emitted for a delegated request -->
- GIVEN a completed signing request
- WHEN the request's `signedDocumentRef` is read (and the cross-app `SigningConcludedEvent` is
  emitted for a delegated request)
- THEN `signedDocumentRef` references the stored signed artifact (file id + version)
- AND it is NOT the unsigned original `documentFileId`

### Requirement: Honest-completion gate when no artifact can be produced

The system SHALL fail the signing operation loudly and SHALL NOT transition the request to a state
that presents a signed document when no configured provider can produce a signed artifact for the
requested level — the native writer is unavailable, `signing_verification_secret` is unset, or the
external provider is unconfigured/stubbed. In that case `signedDocumentRef` SHALL be null or
explicitly flagged as unavailable, and SHALL never be set to the unsigned original.

#### Scenario: Native writer unavailable — request does not falsely complete
@e2e exclude backend guard — provider-availability failure is covered by PHPUnit on the signing service, no navigable UI surface
- GIVEN native signing is enabled but the SES artifact writer cannot run (e.g. `#304` unresolved
  or `signing_verification_secret` unset)
- WHEN a signer attempts the completing signature
- THEN the operation fails with a descriptive error
- AND the request is NOT marked COMPLETED with the original file as its `signedDocumentRef`

#### Scenario: Stubbed external provider does not mislabel the original
@e2e exclude backend guard — external-provider stub path is covered by PHPUnit, not a UI flow
- GIVEN a request at level "QES" routed to an external provider that cannot return a signed file
- WHEN completion is attempted
- THEN no signed artifact is recorded and `signedDocumentRef` is null/flagged
- AND the unsigned original is never presented as the signed document

### Requirement: Documented signing readiness reflects implementation reality

The documentation SHALL distinguish the shipped signing workflow + audit trail from signature
embedding until a provider produces a verifiable artifact. The `docs/GOVERNMENT-FEATURES.md` F-13
entry and the `docs/features.json` signing narrative SHALL NOT state or imply that signature
embedding / signed-artifact production is complete while it is not.

#### Scenario: Feature sheet does not overstate signing
@e2e exclude docs content — feature-sheet accuracy, not a navigable app surface
- GIVEN the SES artifact writer has not yet landed (`#304` open)
- WHEN `docs/GOVERNMENT-FEATURES.md` F-13 and `docs/features.json` are read
- THEN they present the signing workflow + audit trail as available and signature embedding as
  in progress — not a completed "legally meaningful signature process"

#### Scenario: Feature sheet is corrected when the artifact writer lands
@e2e exclude docs content — feature-sheet accuracy, not a navigable app surface
- GIVEN the SES artifact writer ships and produces verifiable artifacts
- WHEN the documentation is updated
- THEN F-13 may state signing (SES) as available, consistent with the verifier passing

### Requirement: Signed-artifact assertion binds signer identity cryptographically (REQ-DDSTR-001)
The native SES assertion MUST carry a version discriminator `v: 2` and a MAC computed as `HMAC-SHA256(secret, sha256(canonical-document) . "\n" . canonical-JSON-of-assertion-without-mac)`, where the canonical document is the artifact with every `/DocuDesk-Signature(...)` payload blanked (unchanged) and the canonical assertion JSON has sorted keys. The verifier MUST recompute the MAC over both parts, so the identity fields (`signer`, `timestamp`, `level`, `method`, `ip`) are tamper-evident: an artifact whose assertion payload is rewritten (e.g. signer name swapped) while keeping the original `mac` MUST verify with status `invalid`. Assertions without `v: 2` or without `mac` MUST report status `unverifiable` with reason `legacy-assertion-v1` and MUST NOT report `verified`. MAC comparison MUST use `hash_equals()`.

#### Scenario: Payload-rewritten artifact fails verification
- **GIVEN** a PDF signed by the native provider with assertion v2 (secret configured)
- **WHEN** the base64 assertion payload is rewritten to claim a different signer name, keeping the original `mac`, and the artifact is verified
- **THEN** the signature reports status `invalid`
- **AND** the document-level `isValid` is `false`
- @e2e exclude cryptographic mutation test — artifact byte surgery is not browser-drivable; covered by PHPUnit (tests/unit/Service/SigningVerificationServiceTest.php)

#### Scenario: Legacy v1 assertion is unverifiable, never valid
- **GIVEN** a PDF carrying a pre-rebuild assertion (no `v` field, MAC over content hash only)
- **WHEN** the artifact is verified
- **THEN** the signature reports status `unverifiable` with reason `legacy-assertion-v1`
- **AND** it is never reported `verified` or `valid: true`
- @e2e exclude legacy-artifact fixture path — covered by PHPUnit (tests/unit/Service/SigningVerificationServiceTest.php)

#### Scenario: Writer and verifier are symmetric on a genuine artifact
@e2e tests/e2e/spec-coverage/signing-trust-rebuild.spec.ts
- **GIVEN** the signing secret is configured and a request completes via the native provider
- **WHEN** the produced artifact is verified unmodified
- **THEN** the signature reports status `verified` with the completing signer's identity, timestamp and level

### Requirement: Provider and level honesty on the completion path (REQ-DDSTR-002)
The completion path MUST NOT silently substitute providers or levels. (1) Request creation MUST validate that the requested provider supports the requested signature level (via `SigningProviderInterface::supportsLevel()`) and reject an unsupported pair with HTTP 400 before any object is persisted. (2) `produceAndStoreSignedArtifact()` MUST resolve the request's named provider strictly — an unknown provider name MUST fail the completion loudly and MUST NOT fall back to `getActiveProvider()` or the native provider. (3) Every `produceSignedArtifact()` implementation MUST refuse a level it does not support by throwing. In all three cases the request MUST NOT transition to COMPLETED and `signedDocumentRef` MUST NOT be set.

#### Scenario: QES request cannot complete with a native SES artifact
- **GIVEN** a signing request at level "QES" whose provider field is "native"
- **WHEN** request creation is attempted
- **THEN** the API rejects it with HTTP 400 naming the unsupported level/provider pair
- **AND** no SigningRequest object is persisted
- @e2e exclude backend guard — covered by PHPUnit (tests/unit/Service/SigningServiceTest.php)

#### Scenario: Unknown provider fails completion loudly
- **GIVEN** a persisted request whose provider field names a provider that is not registered
- **WHEN** the final signer signs and completion is attempted
- **THEN** the operation fails with an error naming the unavailable provider
- **AND** the request stays IN_PROGRESS with no `signedDocumentRef`
- **AND** no fallback provider produces an artifact
- @e2e exclude backend guard — provider-registry fault injection is covered by PHPUnit (tests/unit/Service/SigningServiceTest.php)

#### Scenario: Provider refuses an unsupported level at production time
- **GIVEN** `NativeSigningProvider::produceSignedArtifact()` is invoked with context level "AdES"
- **WHEN** the artifact production runs
- **THEN** it throws rather than producing an SES-mechanism artifact labelled "AdES"
- @e2e exclude defence-in-depth provider guard — covered by PHPUnit (tests/unit/Service/Signing/NativeSigningProviderTest.php)

### Requirement: Every terminal transition passes the status machine (REQ-DDSTR-003)
`decline()` MUST validate the DECLINED transition via `isValidTransition()` before mutating any signer or request object, exactly as `cancelRequest()` already does. A signing request in a terminal state (COMPLETED, DECLINED, EXPIRED, CANCELLED) MUST reject any further transition, and the signer record MUST NOT be mutated when the request-level transition is rejected.

#### Scenario: Declining a completed request is rejected
- **GIVEN** a signing request with status COMPLETED and a signer record
- **WHEN** that signer calls POST `/api/signing/requests/{id}/decline`
- **THEN** the request is rejected with an error
- **AND** the stored request status remains COMPLETED
- **AND** the signer record's status is unchanged
- @e2e exclude backend guard — covered by PHPUnit (tests/unit/Service/SigningServiceTest.php)

#### Scenario: Decline from a signable state still works
- **GIVEN** a signing request with status IN_PROGRESS and a PENDING signer owned by the caller
- **WHEN** the signer declines with a reason
- **THEN** the signer record becomes DECLINED with the reason and the request becomes DECLINED
- **AND** a `docudesk.signing.DECLINED` audit entry is written
- @e2e exclude backend guard — covered by PHPUnit (tests/unit/Service/SigningServiceTest.php)

### Requirement: Session download never serves the unsigned original (REQ-DDSTR-004)
`NativeSigningProvider::downloadSignedDocument()` MUST return a path only when the persisted session has status `completed`, a non-empty `signedDocumentPath`, and `markerEmbedded === true`. In every other case it MUST throw. The fallback branch returning the session's original `documentPath` MUST be removed — the unsigned original MUST never be presented as the signed document through any code path (extends the existing honest-completion gate to the pluggable session seam).

#### Scenario: Completed session without an embedded marker refuses download
- **GIVEN** a persisted signing session with status `completed`, `markerEmbedded: false` and an empty `signedDocumentPath`
- **WHEN** `downloadSignedDocument()` is called for its externalId
- **THEN** it throws a descriptive error
- **AND** the original document path is never returned
- @e2e exclude pluggable-provider session seam has no native UI caller (per signing-via-or-approval-with-provider-plugins); covered by PHPUnit (tests/unit/Service/Signing/NativeSigningProviderTest.php)

### Requirement: Verification reports three honest states (REQ-DDSTR-005)
Each reported signature MUST carry `status` ∈ {`verified`, `invalid`, `unverifiable`} plus a machine-readable `reason`, with `valid` retained as the derived boolean `status === 'verified'` for response-shape compatibility. An embedded external signature (`/Type /Sig` without a Filinq marker) that Filinq cannot cryptographically validate MUST report `unverifiable` with reason `external-signature-unsupported` — not `invalid`. A Filinq v2 marker whose MAC fails MUST report `invalid`. The document-level response MUST add `verdict` ∈ {`verified`, `tampered`, `unverifiable`, `mixed`} while `isValid` keeps its strict meaning (at least one signature and all `verified`). No state may ever escalate to `verified` without a passing MAC.

#### Scenario: Externally signed PDF is unverifiable, not tampered
- **GIVEN** a PDF containing a genuine external CMS signature and no Filinq marker
- **WHEN** GET `/api/signing/verify/{fileId}` is called
- **THEN** the signature reports status `unverifiable` with reason `external-signature-unsupported`
- **AND** the document `verdict` is `unverifiable` and `isValid` is `false`
- @e2e exclude backend verification contract — covered by PHPUnit (tests/unit/Service/SigningVerificationServiceTest.php)

#### Scenario: Failing MAC is reported as tampering
- **GIVEN** a v2-signed PDF whose content bytes were modified after signing
- **WHEN** the document is verified
- **THEN** the signature reports status `invalid`
- **AND** the document `verdict` is `tampered`
- @e2e exclude artifact byte-flip mutation — covered by PHPUnit (tests/unit/Service/SigningVerificationServiceTest.php)

### Requirement: The decidesk delegation seam is preserved and exposes assurance (REQ-DDSTR-010)
The rebuild MUST preserve — or version without breaking — the `docudesk-signing` OpenConnector Source contract that decidesk drives from `EIDASSignatureService` (source slug `docudesk-signing`, `EIDASSignatureService::composeDocudeskSigningRequest()`). The request contract `POST /signing-requests` accepting `{documentId, signatories, signingLevel, returnTarget}` and returning `{id | signingRequestId, signingUrl}` MUST remain backward-compatible: no existing field may be removed, renamed, or have its type changed, and any new field MUST be additive. On completion, the callback the consumer maps to `resolveSignatureStage()` MUST include the resolved eIDAS **assurance level** (`low | substantial | high`) of the completed request so decidesk's `QesGuard` can gate on it. For a native SES completion the exposed assurance MUST be `low` (the SES level floor); a broker-authenticated value is populated into this same field by `signer-identity-rails` (REQ-DDSIR-007). The assurance level MUST be the only identity-strength signal exposed on the seam — no BSN, other national identifier, or raw token may appear in the seam payload (data minimisation carried from `signer-identity-rails`).

#### Scenario: Decidesk seam request/response shape is unchanged
- **GIVEN** decidesk posts `{documentId, signatories, signingLevel, returnTarget}` to the `docudesk-signing` source `/signing-requests` endpoint
- **WHEN** the signing request is created
- **THEN** the response carries `id` (or `signingRequestId`) and `signingUrl` with unchanged field names and types
- **AND** no previously present request or response field is removed or renamed
- @e2e exclude cross-app OpenConnector Source contract — decidesk drives it with no filinq UI surface; covered by PHPUnit (tests/unit/Controller/SigningControllerTest.php)

#### Scenario: Completion payload exposes the resolved assurance level
- **GIVEN** a signing request delegated from decidesk that completes via the native provider
- **WHEN** the completion callback the consumer maps to `resolveSignatureStage()` is emitted
- **THEN** it includes the resolved eIDAS assurance level, which is `low` for a native SES completion
- **AND** `QesGuard` can read the assurance without receiving any BSN or raw token
- @e2e exclude backend completion-payload contract — covered by PHPUnit (tests/unit/Event/SigningConcludedEventTest.php, tests/unit/Service/SigningServiceTest.php)

### Requirement: The signing folder gathers what is pending for one signer (REQ-SFC-01)

Filinq MUST offer a signing folder for the asking user: every signing
request carrying a pending signer record for that user, across every
record and every consuming app, in one list. The folder MUST be read at
the moment it is asked for and MUST NOT be stored. It MUST be ordered by
deadline first and age second, MUST page, and MUST be offered as a leaf
per ADR-066.

#### Scenario: Forty decisions on nine cases, one folder

- GIVEN a wethouder with pending signer records on forty documents across nine cases
- WHEN they open the signing folder
- THEN all forty are listed in one folder, ordered by deadline and then by age

#### Scenario: The folder holds nobody else's work

- GIVEN two signers with pending requests in the same instance
- WHEN each opens the folder
- THEN each sees only the documents carrying their own pending signer record

#### Scenario: A cancelled request leaves the folder at once

- GIVEN a document in the folder whose request is cancelled elsewhere
- WHEN the folder is opened again
- THEN the document is no longer in it, without anything having to rebuild a list

#### Scenario: A signed document leaves the folder

- GIVEN a document the signer has just signed
- WHEN the folder is read again
- THEN the document is gone and the count has dropped by one

### Requirement: Every entry carries the context needed to sign it (REQ-SFC-02)

Each folder entry MUST carry the record it belongs to as a semantic
reference, what the document is, who requested the signature, when it was
requested, and the deadline where one is declared. The record reference
MUST be a reference to the consuming app's object and MUST NOT be a copy
of its fields. The document MUST be readable from the folder without
leaving it.

#### Scenario: The signer knows what they are signing

- GIVEN a folder of forty entries
- WHEN the signer reads one
- THEN it names the case it belongs to, what the document is, who asked, when, and the deadline

#### Scenario: The document is readable in place

- GIVEN an entry in the folder
- WHEN the signer opens the document from it
- THEN the document is shown without navigating to the consuming app

#### Scenario: No case fields are copied into filinq

- GIVEN an entry whose record lives in a consuming app
- WHEN the entry is stored and read
- THEN it holds a reference to that object and none of its fields
- @e2e exclude data-model assertion; covered by PHPUnit on the folder projection

### Requirement: One pass signs many and keeps every per-document record (REQ-SFC-03)

Signing a folder selection MUST authenticate once and MUST produce, per
document, its own signature, artifact and audit trail, through the same
per-request path a single request takes, with the same signature level
floors and honest-completion gates. A refusal on one document MUST be
reported against that document and MUST NOT stop the others. The pass
MUST be resumable, and an interrupted pass MUST leave every document
either fully signed or untouched.

#### Scenario: Thirty-eight of forty

- GIVEN forty selected documents, two of which fail their completion gate
- WHEN the signer signs the folder
- THEN thirty-eight are signed with their own artifacts and audit entries, and the two failures are reported per document with their reasons

#### Scenario: The pass bypasses no gate

- GIVEN a document whose provider cannot produce a verifiable artifact
- WHEN it is signed through the folder
- THEN it reaches the same honest-completion outcome it would have reached as a single request
- @e2e exclude gate equivalence; covered by PHPUnit comparing the folder pass with the single-request path

#### Scenario: An interrupted pass leaves nothing half done

- GIVEN a pass interrupted after twelve of forty
- WHEN the folder is opened again
- THEN twelve are signed and twenty-eight are still pending, and no document is partly signed

### Requirement: A document outside the signer's mandate is not in the folder (REQ-SFC-04)

A consuming app MUST be able to declare, per record type it references,
which role or mandate may sign that type's documents. Filinq MUST store
the declaration against the type reference and MUST apply it when
building the folder, so a document outside the signer's mandate is absent
from it. A direct signing attempt on such a document MUST be refused,
naming the rule that refused it. Where no declaration exists, the folder
MUST show what the signer has a pending signer record for and nothing
more.

#### Scenario: A mandate keeps the folder honest

- GIVEN a case type declaring that only the portefeuillehouder signs its besluiten
- WHEN a beleidsmedewerker with a pending signer record opens the folder
- THEN that besluit is not in it

#### Scenario: The direct attempt is refused too

- GIVEN the same document and the same person
- WHEN they sign it directly through the API
- THEN the request is refused, naming the mandate rule
- @e2e exclude API enforcement; covered by PHPUnit on the action authorization path

#### Scenario: No declaration, no invented restriction

- GIVEN a record type with no mandate declaration
- WHEN the folder is built
- THEN it holds every document the signer has a pending signer record for

### Requirement: A pending signer is reminded until they sign (REQ-SCR-001)

Filinq MUST remind every signer whose record is still pending, on the interval the request declares, until that signer signs or declines or the request ends. Each reminder MUST name the document and the deadline.

Rows: `sig-reminders` (filinq matrix)

#### Scenario: A signer who has not signed gets a reminder

- GIVEN a request with a daily reminder and two signers, A pending and B signed
- WHEN the reminder job runs
- THEN A receives a reminder naming the document and the deadline
- AND B receives nothing
- @e2e exclude covered by tests/unit/Settings/SigningNotificationRulesTest.php::testTheDailyReminderReachesOnlyPendingSigners (phpunit) and tests/unit/Settings/SigningNotificationRulesTest.php::testTheReminderNamesTheDocumentAndTheDeadline (phpunit); the daily rule filters on PENDING records and names the document and the deadline; the job run itself belongs to OpenRegister

#### Scenario: A cancelled request stops reminding

<!-- @e2e exclude covered by tests/unit/Settings/SigningNotificationRulesTest.php::testTheDailyReminderReachesOnlyPendingSigners + tests/unit/Service/SigningServiceTest.php::testCancelRequestMarksPendingSignerRecordsCancelled (phpunit) — no rendered surface; OpenRegister sends the declared daily reminder to PENDING signer records only, and cancelling moves every pending signer record to CANCELLED -->

- GIVEN a request with a daily reminder that was cancelled yesterday
- WHEN the reminder job runs
- THEN no signer of that request receives a reminder

### Requirement: A signer is told a document waits, and the initiator is told it is complete (REQ-SCR-002)

Filinq MUST send a Nextcloud notification to a signer when a document starts waiting for their signature, and MUST send one to the initiator when the last signer has signed and the request is complete.

Rows: `sig-notify` (filinq matrix)

#### Scenario: The initiator hears the request is done

- GIVEN a request with signers A and B, where A has signed
- WHEN B signs
- THEN the initiator receives a notification that the request is complete
- AND the notification links to the signed document

<!-- @e2e exclude covered by tests/unit/Settings/SigningNotificationRulesTest.php::testTheInitiatorHearsAtOnceThatTheRequestIsComplete (phpunit) — a Nextcloud notification sent by OpenRegister; the test asserts the signingCompleted rule fires on the IN_PROGRESS to COMPLETED step only, goes to the request's initiatorUserId, names the document in its subject and opens the request, which holds the signed document. The step to COMPLETED is asserted for the acceptance path by tests/unit/Service/SigningServiceTest.php::testAnAcceptanceIsRecordedAndCompletesTheRequest; a two-signer run with a second signature completing the request has no test of its own, and the sending itself is OpenRegister's notification engine -->

#### Scenario: A signer hears a document waits

<!-- @e2e exclude covered by tests/unit/Settings/SigningNotificationRulesTest.php::testANewSignerRecordTellsItsSignerADocumentWaits + tests/unit/Service/SigningServiceTest.php::testAParallelRequestStoresEverySignerOutsideAnEnvelope (phpunit) — a Nextcloud notification sent by OpenRegister; the tests assert the created-rule notifies the record's userId outside an envelope, and a parallel request stores every signer's record at once, PENDING, outside an envelope -->

- GIVEN a parallel request for signer A
- WHEN the request is sent
- THEN A receives a notification that a document waits for their signature

### Requirement: A signer delegates signing authority for a period and for named document types (REQ-SCR-003)

A signer MUST be able to delegate signing authority to a named colleague, with a start date, an end date and the document types it covers. Inside that period the delegate MUST see the matching documents in their signing folder and MAY sign them. Outside the period, or for other types, filinq MUST refuse the delegate. The signed record MUST name the delegate and the person they signed for.

Rows: `sig-mandate` (filinq matrix)

#### Scenario: A delegate signs during the holiday

<!-- @e2e exclude covered by tests/unit/Service/Signing/SigningDelegationTest.php::testTheDelegateSeesAndSignsTheBesluitDuringTheHoliday and tests/unit/Service/Signing/SigningDelegationTest.php::testTheDelegateSignsTheSignersRecordDuringTheDelegation (phpunit) — no rendered surface here; the tests assert the colleague lists the wethouder's pending besluit on 5 July and signs it as the wethouder's signer record, and the result carries both names -->

- GIVEN a wethouder who delegated besluiten to a colleague from 1 to 14 July
- WHEN the colleague opens the signing folder on 5 July
- THEN the pending besluiten of the wethouder are listed
- AND a besluit the colleague signs records both names

#### Scenario: The delegation has ended

<!-- @e2e exclude covered by tests/unit/Service/Signing/SigningDelegationTest.php::testTheEndedDelegationRefusesTheDelegate and tests/unit/Service/Signing/SigningDelegationTest.php::testAnEndedDelegationIsRefusedBeforeTheRecordIsRead (phpunit) — no rendered surface here; the tests assert the besluit is gone from the folder on 15 July and the signature is refused naming the ended delegation, before any record is read -->

- GIVEN the same delegation
- WHEN the colleague tries to sign a besluit of the wethouder on 15 July
- THEN the signature is refused, naming the ended delegation

### Requirement: A signer can be verified with a code sent to their phone (REQ-SCR-004)

A signing request MUST be able to require a phone code. Filinq MUST then send a one-time code to the phone number recorded for the signer, and MUST accept the signature only after the right code is entered before it expires. A code MUST work once. The identity evidence MUST record that a phone code was used, and MUST NOT keep the code.

Rows: `sig-sms` (filinq matrix)

#### Scenario: The right code lets the signer sign

<!-- @e2e exclude covered by tests/unit/Service/SignerAuth/PhoneCodeProviderContractTest.php::testTheRightCodeIsAcceptedOnce (phpunit) — no rendered surface here; the test asserts the right code completes with evidence naming the phone code as the means, holding neither code nor number, and that it works only once -->

- GIVEN a request that requires a phone code for an outside signer
- WHEN the signer opens the request and enters the code they received by text message
- THEN the signature is accepted
- AND the evidence names the phone code as the means

#### Scenario: A wrong code stops the signature

<!-- @e2e exclude covered by tests/unit/Service/SignerAuth/PhoneCodeProviderContractTest.php::testAWrongCodeIsRefused (phpunit) — no rendered surface here; the test asserts a wrong code is refused and the right code is still accepted afterwards, until too many wrong attempts void it -->

- GIVEN the same request
- WHEN the signer enters a wrong code
- THEN the signature is refused and the request still waits for them

### Requirement: Signing Request Is A Mail Link Target

The `signingRequest` schema SHALL declare `configuration.linkedTypes` containing `"mail"`,
so that OR's `EmailService` offers signing requests as link targets in the NC Mail sidebar
and linked messages surface on the signing-request record. The linkage SHALL be link-only:
NC Mail owns compose/send, and linking a message SHALL NOT create, advance, or cancel any
signing state.

#### Scenario: A provider email is linked to its signing request

- GIVEN a signing request for "contract-2026-114.pdf" and a related message in NC Mail
- WHEN the user links the message to the signing request from the Mail sidebar
- THEN the message SHALL appear on the signing request's comms/leaf surface
- AND the signing request's `status`, `signerIds`, and `deadline` SHALL be unchanged
- @e2e exclude covered in part by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testLinkingAMailLeavesASigningRequestsStateAlone (phpunit); the schema hosts the mail leaf and no template writes its state; the leaf rendering in the Mail sidebar is not asserted

#### Scenario: Mail app absent

- GIVEN a host instance without NC Mail
- WHEN the signing-request detail surface renders
- THEN the mail leaf SHALL NOT be present and the page SHALL render without error

### Requirement: Signing Deadline Surfaces On The Calendar Leaf

The `signingRequest` schema SHALL declare `configuration.linkedTypes` containing
`"calendar"`, so the calendar leaf renders on the signing-request record and the request's
`deadline` is visible as its temporal anchor. The `signingRequest` object SHALL remain the
canonical store of the deadline; the leaf SHALL NOT introduce a second write path for it.

#### Scenario: An expiring request is visible as a deadline

- @e2e exclude a register declaration, not a screen: the calendar leaf is declared on the schema and the deadline is the record's own optional property — covered by PHPUnit (tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testASigningRequestShowsItsDeadlineOnTheCalendarLeafAndNeedsNone); the leaf's rendering belongs to the calendar app
- GIVEN a signing request with `deadline` 2026-09-01 and `status` "pending"
- WHEN the initiator opens the signing-request record
- THEN the calendar leaf SHALL be rendered with the request's deadline visible

#### Scenario: A request without a deadline renders no calendar entry

- @e2e exclude a register declaration, not a screen: a request may exist without a deadline, so the leaf has no entry to show and nothing to fail on — covered by PHPUnit (tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testASigningRequestShowsItsDeadlineOnTheCalendarLeafAndNeedsNone); the leaf's rendering belongs to the calendar app
- GIVEN a signing request with no `deadline` set
- WHEN its record surface renders
- THEN the calendar leaf SHALL render without an entry for that object and SHALL NOT error

### Requirement: Signers Bridge To NC Contacts Via The Contacts Leaf

The `signerRecord` schema SHALL declare `configuration.linkedTypes` containing
`"contacts"`, so the contacts leaf renders on the signer surface and a signer can be
linked to (or looked up as) an NC Contacts entry. This is an authenticated UI surface
under Filinq's normal access control; it SHALL NOT expose `signatureData` or
`ipAddress` through the leaf, and it SHALL NOT alter the MCP exclusion of `signerRecord`
declared by `filinq-mcp-adoption`.

#### Scenario: A signer is linked to a contact

- GIVEN a signer record with `displayName` "J. de Vries" and `email` set
- WHEN the caseworker uses the contacts leaf on the signer surface
- THEN the signer SHALL be linkable to the matching NC Contacts entry
- AND the leaf SHALL show contact identity fields only — never `signatureData` or `ipAddress`
- @e2e exclude covered in part by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testASignerRecordIsLinkableToAContactWithItsIdentityFields (phpunit); the schema hosts the contacts leaf, carries the identity fields and is off the agent surface; the leaf rendering is not asserted

#### Scenario: Contacts leaf does not widen the agent surface

- GIVEN the contacts leaf enabled on `signerRecord`
- WHEN an agent enumerates Filinq's MCP tool surface
- THEN no tool exposes `signerRecord` (the `filinq-mcp-adoption` exclusion still holds)

### Requirement: The turn mail says where to sign

The mail filinq sends a signer when it is their turn MUST tell them where to act. A signer with a Nextcloud account MUST get the absolute address of the signing request in Filinq. A signer without an account MUST NOT be sent into Filinq, which they cannot open; their mail MUST point them to the portal they were invited through. When the app that asked for the signature recorded that portal's address on the signer (`portalUrl`, an absolute http(s) address), the mail MUST carry it; any other value MUST NOT be mailed.

#### Scenario: A signer with an account gets the address of the request

- GIVEN a native sequential signing request whose first signer has signed
- AND the next signer is the Nextcloud user `bert`
- WHEN it becomes bert's turn
- THEN bert's mail carries the absolute address `/apps/filinq/signing/<request id>` on this instance
- @e2e exclude a mail body; covered by PHPUnit (tests/unit/Service/Signing/SigningMailTest.php)

#### Scenario: A signer without an account is not sent into Filinq

- GIVEN a native signing request whose first signer is known only by the address `a@x.nl`
- WHEN the request is created
- THEN the mail to `a@x.nl` does not name Filinq
- AND it says to sign or decline through the portal where they were invited
- @e2e exclude a mail body; covered by PHPUnit (tests/unit/Service/Signing/SigningMailTest.php)

#### Scenario: A signer without an account gets the portal address the initiating app recorded

- GIVEN pipelinq raises a signing request whose signer entry is `{email: "a@x.nl", portalUrl: "https://portaal.example.nl/klant/ondertekenen"}`
- WHEN the request is created
- THEN the signer record holds that `portalUrl`
- AND the mail to `a@x.nl` says to sign or decline it in the portal at that address
- @e2e exclude a mail body; covered by PHPUnit (SigningMailTest, PortalAddressTest) and the live mail check in tasks.md

#### Scenario: A portal address that is not http(s) is dropped

- GIVEN a signer entry whose `portalUrl` is `javascript:alert(1)`
- WHEN the request is created
- THEN the signer record holds no `portalUrl`
- AND the mail keeps the wording without an address
- @e2e exclude a mail body; covered by PHPUnit (PortalAddressTest, SigningMailTest)
