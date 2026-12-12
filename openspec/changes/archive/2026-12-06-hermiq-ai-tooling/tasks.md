# Tasks — hermiq-ai-tooling

## 1. The signing-request initiation tool (code)

- [x] 1.1 Add `#[McpTool(name: 'startSigningRequest', scope: 'create', readOnlyHint:
  false, destructiveHint: false, idempotentHint: false)]` to
  `SigningService::createRequest()`; logic and signature unchanged.
- [x] 1.2 Append `SigningService::class` to
  `FilinqScannableServices::getScannableServiceClasses()`, updating the class docblock
  that currently documents "nothing under `Service/Signing/`, no `SigningService`" to
  state the narrowed boundary (initiation gated, the act never).
- [x] 1.3 Extend `DocumentAgentServiceTest::testNoSigningServiceIsReachableByAnAgent` to
  assert exactly one signing-domain method carries `#[McpTool]` and that it is
  `createRequest()` — `sign()`, `decline()`, `bulkSign()`, `cancelRequest()`,
  `SigningVerificationService`, `SigningAuditService`, and everything under
  `Service/Signing/` stay attribute-free.

## 2. The consent-decision tool (code)

- [x] 2.1 Add `#[McpTool(name: 'recordConsentDecision', scope: 'update', readOnlyHint:
  false, destructiveHint: false, idempotentHint: true)]` to the consent status-update
  path (`ConsentUpdateHandler::updateConsentStatus()`), reusing the in-app transition
  validation unchanged.
- [x] 2.2 Strip the tool's result to status fields — assert by unit test that
  `contactEmail`, `contactAddress`, `entityText`, and `objectionReason` never appear in
  a tool result, and that an inaccessible id yields a not-found identical in shape to a
  nonexistent id.
- [x] 2.3 Append the consent service class to `FilinqScannableServices`.
  - Built as a guarded tool method, as `anonymizeViaAgent()` is for the anonymisation intake:
    `ConsentUpdateHandler::updateConsentStatus()` runs with RBAC off, and the access check
    (consent officer, the record exists) lives in `ConsentController::update()`, so putting the
    attribute on the handler would have let an agent past that check. The tool is
    `ConsentDecisionAgent::recordConsentDecision(consentId, consentStatus, evidence)`. It checks the
    principal is a consent officer (the officer groups are shared through `ConsentOfficers`), reads the
    record, and calls the same `ConsentCrudService::updateConsentStatus()` the controller calls, so the
    transition validation and the standing-consent check are unchanged. It answers status fields only.
    PHPUnit `ConsentDecisionAgentTest` (status fields only, one not-found shape, the rule's refusal, the
    hints, exactly one consent tool).

## 3. Attribution and governance wiring

- [x] 3.1 Record `mcp` attribution with the invoking principal on agent-initiated signing
  requests and consent updates (mirror the anonymisation-intake attribution contract).
  - Consent half: each status event an agent writes carries `via: mcp` beside `by` (the
    invoking principal), threaded from the tool through `ConsentCrudService`, `ConsentService` and
    `ConsentStatusChange` to `ConsentStatusEvents`, and not settable through the HTTP API
    (`publicationConsent` 1.6.0, register 8.55.0; `ConsentUpdateFlowTest::testAnAgentsStatusEventSaysItCameViaMcp`).
    The decision is also logged with `triggeredBy: mcp` and the uid, as the anonymisation intake does.
  - Signing half: `createRequest()` cannot tell an agent's call from the form's, so the tool moved
    to a separate entry point, `SigningService::startSigningRequest()`, which runs the same creation
    (one private `persistRequest()`, every check unchanged) and marks the request `initiatedVia: mcp`
    and its CREATED audit entry `extra.via: mcp` beside the actor (the invoking principal).
    `createRequest()` keeps its signature and carries no attribute; the request data cannot set the
    attribution (`signingRequest` 1.12.0, register 8.56.0;
    `SigningServiceTest::testAnAgentStartedRequestIsAttributedToMcp`,
    `::testTheRequestDataCannotClaimMcpAttribution`). 1.1 and 1.3 now pin `startSigningRequest()`
    as the one signing tool, and the spec delta names it.
- [x] 3.2 Verify in Hermiq's tool-governance grant editor that both tools classify as
  approval-required writes (hint-driven; no Filinq-side gate code), and that an
  ungranted agent does not see them.
  - Run live 30 Nov 2026 (sandbox: Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main 43db8a43,
    filinq development eb84bbb0, Hermiq development a3b0413; no filinq-side gate code involved).
    HOLDS: both tools classify from their hints alone. Hermiq's tool catalog
    (`GET /api/agents/{id}/tool-catalog`, the grant editor's source) lists `filinq.startSigningRequest`
    and `filinq.recordConsentDecision` with `scope: write`, `destructiveHint: true`, `reach: external`.
    For an agent with the default grants (`hermiq.searchTools`, `listAvailableTools`,
    `requestToolAccess`) both show `granted: false` and `requiresExplicitGrant: true`, and the
    resolved set the model is offered holds 3 tools, neither of them: an ungranted agent does not
    see them. After `PUT /tool-grants` with both ids: `granted: true`, `requiresExplicitGrant: false`,
    resolved set 5. In the grant editor (agent page, Tool grants, filter "filinq") the consent tool
    sits under consentDecision/UPDATE with the DEL (write/destructive) badge, ticked once granted.
    DOES NOT HOLD: "approval-required" once granted. Hermiq sends a call through the approval gate
    only while the tool is NOT granted (`FacadeToolInvoker::requiresApprovalGate()` returns false for
    a granted id). A granted call meets a person only when the organisation's guardrail policy
    classifies the tool `confirm`. The default policy (`GuardrailPolicyService::fallbackPolicy()`)
    has an empty `toolPolicy`, so it classifies everything `auto`. So under the defaults, an agent
    granted `startSigningRequest` creates the request and notifies the signers without a human
    approval, against REQ-DDHAT-001 and the scenario "No approval, no request". Left unticked;
    QUESTION queued for Ruben (where the per-call approval for a granted filinq write comes from).
  - Resolved 30 Nov 2026 (FINISH-ORDER.md DECISIONS 07:41Z, option a): Hermiq now asks a person
    for every granted tool that is a write AND reaches external, unless its grant entry carries
    `#noapproval` (hermiq#2164, on Hermiq development as acaa44b; `FacadeToolInvoker::classifyTool()`
    answers `confirm` when the organisation's policy does not classify the tool, spec
    `human-approval-gate` REQ-APEXT-001). Both filinq tools are catalogued `scope: write`,
    `reach: external` (live run above), so under the default policy a granted
    `startSigningRequest` or `recordConsentDecision` call meets one human approval, and filinq still
    carries no gate code of its own. The live chat walkthrough of that approval is 4.2.

## 4. Verify

- [x] 4.1 MCP surface probe: the surface is exactly the derived read tools plus the eight
  curated tools; no tool name ends in `.create`/`.update`/`.delete`; no tool exposes
  `publicationConsent`, `signerRecord`, `signingSession`, or `signingAuditEntry`.
  - Verified live 2026-11-30 (sandbox: Nextcloud 34.0.6, sqlite, Redis as distributed cache so MCP
    sessions persist, OpenRegister main 12774b4c, filinq development 3c85396, seeded with
    `tests/e2e/ci-seed.sh`): `tests/integration/Mcp/McpSurfaceTest.php` against the live
    `/api/mcp` endpoint, OK (6 tests, 179 assertions). `tools/list` answers 38 tools: 7 OpenRegister
    core tools, the 16 derived read tools (`_search`/`_get` on template, correspondence,
    generatedDocument, huisstijl, signingRequest, base, dossier, batchCorrespondenceJob) and 15
    curated tools, exactly the `#[McpTool]` attributes in lib/. Besides the eight named here, the other
    seven come from later changes (readSpreadsheet, editSpreadsheet, readPresentation,
    editPresentation on `DocumentAgentService`; addDocumentChart from document-chart-embedding;
    readDocumentMetadata and setDocumentMetadata from document-rich-editing). No tool name ends in a
    create/update/delete verb, and no tool's input schema or description names publicationConsent,
    signerRecord, signingSession, signingAuditEntry, publicationProhibition, anonymizationLink or
    financialExtraction. (`generatedDocument_search` has a `templateVersion` integer property, the
    version number, not the templateVersion schema.)
- [x] 4.2 Live chat walkthrough on the dev instance: "generate the contract from the
  template and send it for signing" completes with exactly one human approval; rejecting
  the approval leaves no `signingRequest` object and no notification.
  - Blocked 5 Dec 2026 (app lane filinq): a chat walkthrough needs Hermiq with a configured language model, which the sandbox lanes do not have.
  - 6 Dec 2026 (helper-filinq-1), live on NC34 + PG16 with Hermiq on a local Qwen2.5-7B: the walkthrough stops at generation. (a) Fixed here: an agent's `generateCorrespondence` call carried no `options.userId`, so the correspondence row had no `generatedBy` and was refused (not-null), and an agent could name another user there; `generate()` now records the signed-in user and keeps `options.userId` only for sessionless callers (`CorrespondenceServiceTest::testAnAgentCallRecordsTheSignedInUserAsGenerator`, `::testOptionsCannotClaimAnotherGenerator`, `::testASessionlessCallerKeepsItsUserId`). (b) Open: the tool answers the rendered bytes, which do not JSON-encode for PDF/DOCX (the agent gets `false`), and it writes nothing to Files, so `startSigningRequest` has no `documentFileId` to take; built as change `agent-letter-lands-in-files`.
  - Done 6 Dec 2026 (helper-filinq-1), same stack, with `agent-letter-lands-in-files` (generation saves the letter in Files and answers its fileId, reach `instance`; startSigningRequest reads the request in the tool's own words). Agent granted `filinq.generateCorrespondence` + `filinq.startSigningRequest`, no `#noapproval`. "Genereer het contract met template ... en stuur het ter ondertekening naar Jan de Vries": `filinq_generateCorrespondence` ran without approval (fileId 142 in DocuDesk), `filinq.startSigningRequest` with documentFileId 142 stopped at `awaiting_approval`: one approval in the run. Approved: the retried call (`invoked_after_approval`) created signingRequest 3577c097 (documentFileId 142, `initiatedVia: mcp`, PENDING) and mailed the signer (the send itself failed for want of SMTP in the sandbox). Rejected (approval f2e7ac25 denied, file 140): no signingRequest for the file (only the two seeded requests), no notification, no mail attempt. Seen: the 7B model invented a different fileId on one retry; Hermiq held it as a new approval, because an approval covers only the exact arguments.
- [x] 4.3 Scoped `composer check:strict` clean on touched files; zero new PHPUnit
  failures vs a self-measured baseline.
  - phpstan, psalm, phpmd and phpcs (two `@spec` class warnings already on development) on the touched
    lib files; PHPUnit 6695 -> 6701, 0 failures.
- [x] 4.4 CHANGELOG entry.

## Acceptance criteria

- `startSigningRequest` and `recordConsentDecision` are discoverable, approval-gated,
  attributable writes; the signing act and every other standing refusal remain
  agent-unreachable.
- The modified "Signing is never agent-writable" requirement matches the shipped code and
  is asserted by the extended reachability test, not by a one-off grep.
