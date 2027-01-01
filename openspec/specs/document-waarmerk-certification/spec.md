# document-waarmerk-certification Specification

## Purpose

Certify processed/published documents with an organisation certificate — a
cryptographic **waarmerk** (eIDAS electronic-seal concept, Regulation
910/2014 Art. 3(25)/(27): attached by a legal person, distinct from a
personal signature). Covers sealing with a visible mark + QR, processing
certificates as data-minimised evidence artifacts grounded in the recorded
anonymization data, a public fail-closed verification surface, revocation,
and admin-side organisation-certificate management with ADR-064 key custody.

## Requirements

### Requirement: Organisation certificate is managed in admin settings with credentialRef key custody (REQ-DDWMK-001)

The app MUST provide an admin-settings section to configure the waarmerk
organisation certificate: upload/paste the X.509 certificate (PEM), display
its subject, fingerprint and expiry, and store a `credentialRef` to the
private key. Private key material MUST NEVER be stored in a register schema,
in plain app config or in logs (ADR-064); it MUST be resolved at seal time
only and held only in memory, as the scenarios state. Sealing with an
expired certificate MUST be refused.

#### Scenario: Key custody goes through one resolver

<!-- @e2e exclude covered by tests/unit/Service/Waarmerk/WaarmerkKeyResolverTest.php::testBrokerCustody, ::testLocalCustody, ::testUnresolvableKeyFailsClosedWithoutLoggingIt (phpunit) and tests/vitest/waarmerkLocalCustodyLabel.spec.js (vitest) — the resolver tests assert the key is resolved per seal through the broker by its credentialRef, or from local custody without asking the broker, and is never logged; the vitest asserts the admin settings label the interim mode 'Local custody (interim)' and warn that the key is stored in this Nextcloud whenever the broker is not chosen, and goes red when that label is changed -->

- GIVEN a configured organisation certificate
- WHEN a seal needs the private key
- THEN a custody resolver resolves it at seal time only and holds it only in memory
- AND without interim local custody configured, the resolver uses the fleet credential broker via the stored `credentialRef`
- AND an interim encrypted-at-rest local custody mode (Nextcloud `ICrypto`) MAY be offered behind the same resolver interface, and is then visibly labelled as local custody in the admin UI

#### Scenario: Admin configures the organisation certificate

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN a Nextcloud admin on the Filinq admin settings page
- WHEN they upload the organisation certificate PEM and set the private-key `credentialRef`
- THEN the panel shows the certificate subject, fingerprint, and expiry
- AND no private-key material appears in any register object, app-config value, or log line
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

#### Scenario: Unresolvable key fails sealing closed

- GIVEN a configured certificate whose `credentialRef` cannot be resolved
- WHEN a user attempts to seal a document
- THEN the request fails with a clear service-unavailable error naming key resolution
- AND no unsealed or partially sealed artifact is produced
- @e2e exclude broker-outage fault injection is not browser-drivable; covered by PHPUnit (tests/unit/Service/WaarmerkServiceTest.php)

### Requirement: A processed PDF can be sealed with a waarmerk (REQ-DDWMK-002)

The app MUST let an authenticated user with access to a processed/published
PDF apply a waarmerk via `POST /api/waarmerk/seal`: append a stamp page,
sign the sealed artifact's sha256 as a **detached CMS (PKCS#7)** structure
with the organisation certificate via OpenSSL, and store a `waarmerk` record
via OpenRegister (see the scenarios). Evidence fields MUST be write-once.
The UI and docs MUST NOT claim a qualified seal.

#### Scenario: What the stamp page and the record carry

<!-- @e2e exclude covered by tests/unit/Service/Waarmerk/WaarmerkStampComposerTest.php::testAppendsTheStampAsTheFinalPage + tests/unit/Service/WaarmerkServiceTest.php::testPrepareSealsTheArtifact + tests/unit/Service/WaarmerkServiceTest.php::testRecordStoresWriteOnce + tests/unit/Service/Waarmerk/WaarmerkStoreTest.php::testRevokeChangesOnlyTheRevocationFields + tests/unit/Service/Waarmerk/WaarmerkStoreTest.php::testRevokeRefusesEvidenceChangesAndUndo (phpunit) and tests/vitest/waarmerkOrganisationSeal.spec.js (vitest) — the composer test appends one page after two source pages and hands the stamp the organisation, sealedAt, verification code and URL with a QR rendered locally as an SVG data URI; the vitest asserts the stamp template prints the mark, those facts and the QR with the no-qualified-seal note, and that the seal dialog and admin settings call the waarmerk an organisation seal; the service test asserts documentHash is the sha256 of the sealed bytes, the CMS verifies against the fingerprint, and the record carries seal type, subject, a well-formed code, sealedAt, sealedBy and status active; the store tests refuse every change but the revocation fields. The hash covers the final bytes, which already carry the code, so there is no separate canonicalisation step -->

- GIVEN a document sealed with a waarmerk
- WHEN the sealed artifact and its record are read
- THEN the stamp page shows the waarmerk mark, organisation name, `sealedAt`, the verification code and a QR encoding the public verification URL, the QR generated locally with no external service
- AND the stamp page is appended as a final page and does not overlay or alter existing pages
- AND the sha256 is computed over the sealed artifact with the verification-code field canonicalised
- AND the `waarmerk` record (in the new `certification` register) carries the document references, `documentHash`, `sealType`, the CMS signature, certificate fingerprint and subject, a high-entropy `verificationCode`, `sealedAt`, `sealedBy` and `status: active`
- AND after creation only the revocation fields of REQ-DDWMK-005 may change
- AND the UI and documentation describe the waarmerk as an organisation seal (advanced level at most)

#### Scenario: WOO officer seals an anonymized PDF

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN an anonymized PDF the user can access
- WHEN they trigger "Waarmerk toevoegen" on the document
- THEN a sealed PDF is produced whose final page shows the waarmerk mark, organisation name, verification code, and QR
- AND a `waarmerk` object exists with `status: active`, the sha256 of the sealed artifact, and the detached CMS signature
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

#### Scenario: Evidence fields are write-once

- GIVEN an existing `waarmerk` record
- WHEN any API attempts to modify `documentHash`, `cmsSignature`, `verificationCode`, or `sealedAt`
- THEN the modification is rejected
- AND the stored evidence fields are byte-identical to their values at creation
- @e2e exclude immutability contract is an API/service invariant; covered by PHPUnit (tests/unit/Service/WaarmerkServiceTest.php)

### Requirement: Anonymization runs can be certified with a sealed processing certificate (REQ-DDWMK-003)

The app MUST generate an anonymization **processing certificate** as a PDF
evidence artifact from already-recorded data only, nothing re-derived from
document content: it attests the recorded run. It
MUST contain entity **types and counts only — never detected entity values
or document text** (AVG Art. 5(1)(c)), and MUST be sealed through
REQ-DDWMK-002 with `sealType: processing-certificate`, its `waarmerk` record
referencing the `anonymizationLinkId`.

#### Scenario: The certificate's recorded sources

<!-- @e2e exclude covered by tests/unit/Service/ProcessingCertificateServiceTest.php::testCertificateDataIsMinimised (phpunit) — the certificate data is a service rule with no rendered surface; the test asserts the link's file names, output format, replacement count, run count, time and user travel with the per-type counts and the detection backend, and that no mapping reference or entity value does -->

- GIVEN a completed anonymization run
- WHEN its processing certificate is generated
- THEN it reads, per AVG Art. 5(2) accountability, the `anonymizationLink` fields (source and anonymized file name/path, `outputFormat`, `replacementCount`, `runCount`, `anonymizedAt`, `anonymizedBy`), the per-entity-type detection/redaction counts of the run and the configured detection-backend identifier

#### Scenario: Processing certificate for an anonymization run

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN a completed anonymization with an `anonymizationLink` record
- WHEN the user requests an anonymization certificate for it
- THEN a sealed certificate PDF is produced stating what was detected/redacted per entity type (counts), when, by which backend, and by whom
- AND the certificate contains no entity values and no document text
- AND its `waarmerk` record carries `sealType: processing-certificate` and the `anonymizationLinkId`
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

### Requirement: A waarmerk is publicly verifiable, fail-closed (REQ-DDWMK-004)

The app MUST expose a public verification surface requiring no Nextcloud
account: `GET /verify/{code}` and `POST /api/waarmerk/verify` (`{code,
sha256}`); document bytes MUST never leave the verifier's machine. The server MUST compare the hash with the recorded
`documentHash` AND validate the stored CMS signature against the stored
certificate, returning exactly one of `valid`, `hash-mismatch`, `revoked`,
`unknown`, fail-closed.

#### Scenario: The page shows little and the endpoints resist probing

<!-- @e2e exclude covered by tests/unit/Service/WaarmerkServiceTest.php::testThePageAnswerCarriesStatusFactsOnly + tests/unit/Service/WaarmerkServiceTest.php::testBrokenCmsIsUnknownAndExpiryIsAnAdvisory + tests/unit/Service/WaarmerkServiceTest.php::testNoExistenceOracle + tests/unit/Controller/WaarmerkControllerTest.php::testVerifyThrottlesEveryNonValidAnswer (phpunit) + src/views/waarmerk/sha256.spec.js (vitest) — the page answer holds status facts only, a broken CMS or mismatch never reads valid, unknown and malformed codes answer alike, every non-valid answer is throttled, and the digest is computed client-side with WebCrypto -->

- GIVEN the public verification surface
- WHEN a visitor uses it
- THEN `GET /verify/{code}` shows status, organisation, seal timestamp and document name only, serves no document content and offers no file download
- AND the page computes the sha256 client-side (WebCrypto) from a locally selected file
- AND an unknown code, a broken CMS or a certificate mismatch never reports `valid`
- AND the public endpoints are rate-limited against brute force, verification codes are high-entropy and non-enumerable, and the response for a non-matching code is no existence oracle

#### Scenario: A seal outlives its certificate

<!-- @e2e exclude covered by tests/unit/Service/WaarmerkServiceTest.php::testBrokenCmsIsUnknownAndExpiryIsAnAdvisory (phpunit) — verification has no rendered step of its own; the test seals while the certificate is valid, moves the clock past its end and asserts status valid with certificateExpired true (and false before) -->

- GIVEN a document sealed while the certificate was valid
- WHEN it is verified after the certificate expired
- THEN the result is `valid` with a `certificateExpired: true` advisory

#### Scenario: Citizen verifies a sealed document via the QR

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN a citizen holding a sealed PDF and scanning its QR code
- WHEN they open the verification page and select their local copy of the file
- THEN the page computes the hash locally and reports `valid` with the organisation name and seal timestamp
- AND the file is not uploaded to the server
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

#### Scenario: Tampered document is detected

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN a sealed document whose bytes were modified after sealing
- WHEN it is verified against its waarmerk code
- THEN the result is `hash-mismatch`
- AND the result is never `valid`
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

#### Scenario: Unknown code yields no oracle

- GIVEN a syntactically plausible but non-existent verification code
- WHEN verification is attempted
- THEN the result is `unknown` with a response shape identical to other non-valid outcomes
- AND repeated attempts are rate-limited
- @e2e exclude timing/oracle parity and throttling assertions are not reliably browser-testable; covered by PHPUnit (tests/unit/Controller/WaarmerkControllerTest.php)

### Requirement: A waarmerk can be revoked and revocation dominates verification (REQ-DDWMK-005)

The app MUST allow revoking a waarmerk via `POST /api/waarmerk/{id}/revoke`
with a mandatory reason. Revocation MUST be restricted by an in-method
authorization guard to admins or the original sealer. Revocation sets only
`status: revoked`, `revokedAt`, `revokedBy`, `revocationReason`; every
other field stays immutable. Verification of a revoked waarmerk MUST return
`revoked` regardless of hash match and MUST NEVER return `valid`.
Revocation MUST be irreversible via the API.

#### Scenario: Revoked seal never verifies as valid

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN a waarmerk revoked with reason "document withdrawn after objection"
- WHEN the (unmodified) sealed document is verified with the correct code and hash
- THEN the result is `revoked`
- AND the human page shows the revocation date but not internal notes beyond the recorded reason
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

#### Scenario: Non-sealer non-admin cannot revoke

- GIVEN an authenticated user who is neither an admin nor the sealer of a waarmerk
- WHEN they call the revoke endpoint for it
- THEN the request is rejected with 403
- AND the waarmerk remains `active`
- @e2e exclude authorization-guard negative path; covered by PHPUnit (tests/unit/Controller/WaarmerkControllerTest.php)

### Requirement: A completed signing transaction yields one sealed evidence document (REQ-DDWMK-006)

When a signing request reaches a terminal state (all signed, declined or
cancelled), the app MUST be able to produce one evidence document (PDF/A)
for the whole transaction from the `signingRequest`, its `signerRecord`
objects and its `signingAuditEntry` trail, sealed as a waarmerk with
`sealType: signing-evidence` (REQ-DDWMK-002), with no document content
beyond the title and the checksums. The signing request page MUST offer it
as the board `filinq/FqSigningRequest` draws.

#### Scenario: What the evidence document holds, and where it is offered

<!-- @e2e exclude covered by tests/unit/Service/SigningEvidenceServiceTest.php::testDownloadOfACompletedRequest + ::testAnOpenRequestIsRefusedNamingTheOpenSigners + ::testCopyToDossier (phpunit) and src/views/signing/SigningEvidenceCard.spec.js (jest) — the service test asserts the evidence names the document, its sha256 before and after signing, each signer with name, method and assurance level, and every step with its actor and time, and that an open request is refused; the card spec asserts a finished request offers "Download evidence document (pdf)" and "Copy to dossier" and an open one offers neither -->

- GIVEN a signing request in a terminal state
- WHEN its evidence document is produced
- THEN it holds the document and its sha256 before and after signing, each signer with name, method and assurance level, and the moments each step happened (sent, opened, signed or declined)
- AND the signing request page offers "Bewijsdocument downloaden (pdf)" and "Kopie naar dossier"

#### Scenario: The sender downloads the evidence document

@e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts
- GIVEN a signing request that three signers have signed
- WHEN the sender chooses "Bewijsdocument downloaden (pdf)"
- THEN one PDF lists the three signers, their methods and the times of every step, with the checksums of the document
- AND the PDF carries a waarmerk whose verification returns `valid`
- @e2e tests/e2e/spec-coverage/document-waarmerk-certification.spec.ts

#### Scenario: An open request has no evidence document yet

- GIVEN a signing request where one signer has not signed
- WHEN the evidence document is requested through the API
- THEN the request is refused with 409, naming the open signers
- @e2e exclude negative API path; covered by PHPUnit (tests/unit/Service/SigningEvidenceServiceTest.php)
