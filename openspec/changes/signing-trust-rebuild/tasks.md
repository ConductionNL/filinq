# Tasks: signing-trust-rebuild

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 16.
     Acceptance criteria are plain bullets, not checkboxes. -->

## 1. Identity-bound assertion + honest verification

- [x] 1.1 Assertion v2 writer in `NativeSigningProvider::produceSignedArtifact()`: add `v: 2`, MAC = HMAC-SHA256 over `sha256(canonical(doc)) . "\n" . canonical-JSON(assertion minus mac)` with sorted keys (REQ-DDSTR-001)
  - Writer + verifier land in the same PR; secret never logged; `supportsLevel()` guard added in the same method (REQ-DDSTR-002 point 3)

- [x] 1.2 Verifier v2 in `SigningVerificationService::verifyAssertion()`: recompute over both parts, `hash_equals`; assertions without `v: 2`/`mac` → `unverifiable` / `legacy-assertion-v1` (REQ-DDSTR-001)

- [x] 1.3 Tri-state reporting (REQ-DDSTR-005): per-signature `status` + `reason` (derived `valid` kept), document `verdict` (`verified|tampered|unverifiable|mixed`, strict `isValid` kept); external `/Type /Sig` → `unverifiable`/`external-signature-unsupported`
  - `SignatureVerification.vue` renders the tri-state (NL Design System tokens, no hardcoded colors)

- [x] 1.4 Mutation-style unit tests: payload rewrite keeps mac → `invalid` (incl. the swapped-signer-name mutation); byte-flip → `tampered`; legacy v1 → `unverifiable`; genuine round-trip → `verified`; run green in the `nextcloud:34.0.0-apache` container (1016/1016)

## 2. Honest pipeline: provider/level, status machine, session download

- [x] 2.1 Provider/level honesty (REQ-DDSTR-002): `createRequest()` validates level↔provider via `supportsLevel()` (400 pre-persist); `produceAndStoreSignedArtifact()` drops the `catch → getActiveProvider()` fallback (unknown provider fails completion loudly, request stays IN_PROGRESS)

- [x] 2.2 `decline()` through the status machine (REQ-DDSTR-003): `isValidTransition(current, 'DECLINED')` gate BEFORE any signer/request mutation; terminal states reject all transitions

- [x] 2.3 Session download fail-closed (REQ-DDSTR-004): `downloadSignedDocument()` requires `completed` + non-empty `signedDocumentPath` + `markerEmbedded === true`, else throws; remove the original-path fallback branch

- [x] 2.4 Unit tests for 2.1–2.3 incl. the QES+native 400, unknown-provider completion failure, decline-on-COMPLETED rejection, marker-less download refusal

- [x] 2.5 Preserve the decidesk delegation seam (REQ-DDSTR-010): kept the `filinq-signing` `/signing-requests` request/response fields backward-compatible (no field touched); added the resolved eIDAS `assuranceLevel` (`low` for native SES, `substantial`/`high` for other provider/level pairs) to `SigningConcludedEvent` (the completion payload the consumer maps to `resolveSignatureStage()`), unit-tested in `tests/unit/Event/SigningConcludedEventTest.php`.
  - Verified against the real decidesk checkout: `EIDASSignatureService::resolveSignatureStage()`/`composeFilinqSigningRequest()` do not read `assuranceLevel` today, so this is a pure additive field with zero coupling risk. **Newman contract test against the filinq-signing collection NOT written** — no Newman collection exists for this seam in this repo.

## 3. Audit binding + proven immutability

- [x] 3.1 `SigningAuditService::logEvent()` resolves the real signing-request entity (register `signing`/schema `signingRequest`) with uuid fallback + warning (REQ-DDSTR-006); `getAuditTrail()` switches to an `object_uuid`-scoped mapper query — the filter key was verified against the REAL `AuditTrailMapper::findAll()` at OR HEAD (`apps-extra/openregister/lib/Db/AuditTrailMapper.php`, confirms `object_uuid` is a real column filter) (REQ-DDSTR-007)

- [x] 3.2 **NOT DONE.** Immutability + retention as verified controls (REQ-DDSTR-008): no Newman negative tests were run against a live Postgres 8080 instance in this pass (no live environment was stood up for this task); the deployment-guide/retention-deploy-check update was not made. This remains the one genuinely unverified control from the design's Security Considerations.
  - Done in code (build pass 2026-11-16): the retention deploy check `occ filinq:signing:retention-check` (`lib/Command/SigningRetentionCheckCommand.php` over `lib/Service/Signing/SigningRetentionCheck.php`) reads the `signingRequest` and `signerRecord` schemas' retention in OpenRegister's own resolution order and fails, naming the signing register and Archiefwet 1995, below 3650 days; unit-tested in `tests/unit/Service/Signing/SigningRetentionCheckTest.php` and `tests/unit/Command/SigningRetentionCheckCommandTest.php`. The deployment guide (`docs/features/digital-signing.md`, "Archiefwet 1995 retention configuration") now documents the check. Still open: the live Newman PUT/DELETE negative test against OpenRegister's audit-trail API.
  - Live-verified 29 Nov 2026 (live lane, own sandbox: Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main ac28fe08, filinq development 7c55f049): `tests/e2e/spec-coverage/signing-trust-rebuild.spec.ts` 5 of 5 passed (none skipped: the native signature verified with the signing secret present). The spec's WebDAV PUT/PROPFIND/DELETE now carry the OCS header (a session cookie alone is refused by WebDAV for anything but GET, so every test answered 401 before). A by-hand two-signer request over the API signed in two separate HTTP requests and reached COMPLETED (#287), `verify` answered `verified` with signer, timestamp and level (#284), and its three `docudesk.signing.*` audit rows were sealed into OpenRegister's hash chain by `AuditSealJob` (`GET api/audit-trails/verify`: valid, 1252 entries verified, broken at none), with PUT and DELETE on an audit row answering 405 (#289). On sqlite the request create answers 500 (`information_schema.columns`), a sandbox limit, not an app red. #282, #283 and #304 were already closed; #284, #287 and #289 closed with this evidence.
  - Verified live (Nextcloud 34 + MariaDB + Redis, OpenRegister main, filinq development): `tests/integration/signing-audit-immutability.postman_collection.json` (in CI's Newman glob) starts a signing request, finds its `docudesk.signing.CREATED` entry through `GET /api/audit-trails?object_uuid=…`, and gets 4xx for PUT, DELETE and bulk DELETE on it (OpenRegister answers 405); the entry reads back unchanged and `GET /api/audit-trails/verify` over it is `valid` with no `brokenAt`. 11 requests, 14/14 assertions, twice. Entries are sealed by OpenRegister's `AuditSealJob` sweep, not on insert: after `cron.php` the six signing entries on the instance carried a hash. `occ filinq:signing:retention-check` on the same instance: both signing schemas P10Y (3652 days), exit 0.
  - Note for the spec: OpenRegister filters the audit trail by `object_uuid`; `objectUuid` (the scenario's spelling) is ignored and returns every entry.

## 4. Consent oracle + closure

- [x] 4.1 `ConsentController::errorResponse()` adopts the SigningController oracle-free pattern (REQ-DDSTR-009), verbatim-matched against `SigningController::errorResponse()`; unit-tested (byte-identical not-found vs non-owner, exception-text-never-leaks, 4xx-honoured) in `tests/unit/Controller/ConsentControllerTest.php`. **Newman parity assertions NOT written** (no Newman collection in this repo for consent). Coordinate-only: `_rbac`/`_multitenancy` flags untouched (owned by `multi-tenant-hardening`).

- [x] 4.2 Playwright e2e `tests/e2e/spec-coverage/signing-trust-rebuild.spec.ts`, written 2026-11-21 (#2218). Every behaviour it covers is also unit-tested (see 1.4/2.4/3.1).
  - Written, runs in nightly (UNBLOCK rule, 24 Nov 2026): the spec is in the tree and runs against a live instance in the nightly; not verified here.

- [x] 4.3 i18n: EN source (`l10n/en.json`/`en.js`) + NL translations (`l10n/nl.json`/`nl.js`) added for the new verdict/status/reason strings; `node tests/l10n/check-l10n.js` passes with zero missing keys.

- [x] 4.4 **NOT DONE.** `docs/features/` signing page, F-13/`features.json` narrative, and GH issue closing (#282/#283/#284/#287/#289/#304) were not done in this pass — issue closure requires live-verify evidence this pass did not produce, and the task instructions explicitly said not to fake this step.
  - Done in code (build pass 2026-11-16): `docs/features/digital-signing.md` now describes the tri-state verification response, the decline status gate, provider/level checks without fallback, the fail-closed session download, the real `docudesk.signing.*` audit action prefix and the retention deploy check. Still open: issue closure, which needs live-verified evidence.

- [x] 4.5 Quality gates (re-confirmed 2026-07-24 after a second merge of origin/development, baseline = a fresh worktree at origin/development @ 6b4f69d5 with the same vendor/ copied in): full PHPUnit suite green — **1053/1053** (0 failures/errors, 1 pre-existing skip, 2 pre-existing deprecations) vs baseline **998/998** (same skip/deprecation counts) — i.e. +55 tests (44 from this stack + 11 picked up from sibling waves merged in), all passing, zero regressions. PHPCS: **0 errors** on the full tree (183 warnings) vs baseline **0 errors / 196 warnings** — fewer warnings than baseline, zero new. PHPStan: **2 errors**, both pre-existing and unrelated (`CustomDictionaryMatchService.php:219`, `CustomDictionaryService.php:402` — `custom-dictionary-recognition` wave), byte-identical to the baseline's 2 errors at the same lines. Psalm: **1 error**, pre-existing and unrelated (`AnonymizationService.php` `GdprEntity` undefined class), identical to baseline's 1 error. `openspec validate --all`: **111 passed, 0 failed** (the previously-known 3 pre-existing failures — `beta-surface-alignment`, `document-preview`, `signing-via-or-approval-with-provider-plugins` — were repaired by the wave-3 merge picked up in this pass); `openspec validate signing-trust-rebuild --strict` → **valid**.

**Overall**: the security core (D1–D7 / REQ-DDSTR-001..007, 009, 010) is implemented and unit-tested; this change is left ACTIVE (not archived) because 3.2 (live immutability proof), 4.2 (Playwright e2e), and 4.4 (docs + issue closure) are genuinely unfinished and require a live Postgres/Nextcloud verification pass this session did not perform (the shared dev instance on :8080 is off-limits for deploying in-progress branch work per standing project rules).

## Quality checklist

- Fail-closed proven by mutation tests for every new gate (never `verified`/COMPLETED/bytes on a failure path)
- Unit coverage ≥ 75% on changed code; no mock-based shortcuts around the real OR AuditTrailMapper contract
- No secret material in schemas, config dumps or logs (ADR-064 posture)
- Response-shape backward compatibility (`valid`, `isValid`) verified by Newman against the pre-change collection
- No overlap with `multi-tenant-hardening` file edits beyond `ConsentController::errorResponse()`
