# filinq-mcp-surface Specification

## Purpose
Defines what an AI agent can reach in Filinq through OpenRegister's MCP server. Eight schemas expose read-only search and get tools, one curated tool generates correspondence, and nothing else is agent-callable: no derived write verbs, no signing, no bulk correspondence, and no document content or citizen data. The surface is declared in the register and on attributed service methods, so OpenRegister derives it and Filinq ships no tool provider of its own.

## Requirements

### Requirement: Filinq declares a curated read-only MCP schema allowlist
Filinq MUST expose exactly eight schemas to MCP via `configuration.x-openregister-mcp` in
`lib/Settings/filinq_register.json` — `template`, `huisstijl`, `correspondence`,
`generatedDocument`, `batchCorrespondenceJob`, `signingRequest`, `dossier`, `base` — each
with `enabled: true` and the `search` and `get` verbs only. Every one of the sixteen
declared verb configs MUST carry `scope: "read"`, `readOnlyHint: true`, and an agent-facing
`description`. No other Filinq schema may carry an `x-openregister-mcp` block.

#### Scenario: The eight allowlisted schemas expose derived read tools
- **WHEN** OpenRegister derives its tool surface from Filinq's register
- **THEN** exactly sixteen derived tools exist — `filinq.{schema}.search` and
  `filinq.{schema}.get` for each of the eight allowlisted schemas
- **AND** each tool reports `readOnlyHint: true` and `scope: read`

@e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testTheEightAllowlistedSchemasGiveSixteenReadTools (phpunit)

#### Scenario: A non-allowlisted schema exposes no tool
- **WHEN** an agent lists the Filinq tool surface
- **THEN** no tool exists for `templateVersion`, `signerRecord`, `signingAuditEntry`,
  `signingSession`, `publicationConsent`, `publicationProhibition`, `anonymizationLink`,
  `financialExtraction`, `glAccountBooking`, or `glAccountMappingRule`

@e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testANonAllowlistedSchemaExposesNoTool (phpunit)

### Requirement: No Filinq schema exposes a derived write verb
The `create`, `update` and `delete` verbs MUST NOT be enabled on any Filinq schema.
Templates and huisstijl are governance artefacts that define the organisation's official
letterhead and legal boilerplate; `correspondence`, `generatedDocument` and
`batchCorrespondenceJob` are audit records of what was produced; `signingRequest` is the
legal spine of a signature process; `dossier` and `base` are the Woo legal-basis
administration. An agent mutating any of them changes a record whose integrity is the
point of keeping it.

#### Scenario: An agent cannot create, update or delete a Filinq object
- **WHEN** an agent enumerates Filinq's derived tools
- **THEN** no tool name ends in `.create`, `.update` or `.delete`

@e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testNoDerivedToolWrites (phpunit)

#### Scenario: A template cannot be rewritten by an agent

<!-- @e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testNoDerivedToolWrites (phpunit) — the register declaration has no rendered surface; the test asserts no derived tool ends in create, update or delete -->
- **WHEN** an agent attempts to modify the `content` of a `template` object
- **THEN** no MCP tool exists to do so, and the agent MUST report that template authoring
  is a human action in the Filinq UI

### Requirement: Search filters name only real schema properties
Every `filters` list declared on a `search` verb MUST name properties that exist on that
schema, because OpenRegister's `McpAnnotationValidator` rejects a schema whose declared
filter is not a real property — a bad filter fails the whole register import, not just the
tool. The declared filters MUST be: `template` → `category`, `namespace`, `format`;
`huisstijl` → `name`; `correspondence` → `status`, `templateId`, `caseReference`,
`recipientType`; `generatedDocument` → `status`, `templateId`, `zaakId`, `format`;
`batchCorrespondenceJob` → `status`, `templateId`, `initiatedBy`; `signingRequest` →
`status`, `signatureLevel`, `provider`, `initiatorUserId`; `dossier` → `name`; `base` →
`name`.

#### Scenario: The register imports cleanly
- **WHEN** `filinq_register.json` is imported into OpenRegister
- **THEN** `McpAnnotationValidator` returns zero errors
- **AND** no `mcp-unknown-filter`, `mcp-unknown-verb`, `mcp-unknown-key` or
  `mcp-bad-scope` error is raised

@e2e exclude covered by tests/unit/Settings/McpRegisterImportTest.php::testTheRegisterImportsCleanly and ::testTheValidatorRefusesWhatTheScenarioNames (phpunit) — the import check is OpenRegister's annotation validator (a verbatim test copy in tests/stubs/OpenRegister/Mcp when OpenRegister is absent); every annotated schema returns zero errors, the second test proves the four named error kinds are raised for a broken annotation, and the first goes red when a filter names no property

#### Scenario: Every declared filter resolves to a property
- **WHEN** each declared `search.filters` entry is cross-checked against its schema's
  `properties` map
- **THEN** every entry is present in that map

@e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testEveryDeclaredFilterIsAProperty (phpunit)

### Requirement: Filinq exposes one curated document-generation tool
`CorrespondenceService::generateIntoFiles()` MUST carry `#[McpTool(name: 'generateCorrespondence', scope: 'create', readOnlyHint: false, destructiveHint: false, idempotentHint: false)]`, save the letter in the invoking user's Files and answer its `fileId`, never the rendered bytes. `FilinqScannableServices` MUST include `CorrespondenceService::class`. It MUST stay Filinq's sole curated generation tool; every other curated tool MUST honour this spec's refusals with complete, honest hints.

#### Scenario: The generation tool is discovered

<!-- @e2e exclude covered by tests/unit/Mcp/McpCuratedSurfaceTest.php::testTheGenerationToolIsDiscoveredWithItsHints (phpunit) — reading FilinqScannableServices as OpenRegister's scanner does, generateCorrespondence is registered with scope create, readOnlyHint false, destructiveHint false, idempotentHint false -->

- **WHEN** OpenRegister scans Filinq's `IMcpScannableServices` implementation
- **THEN** the tool `filinq.generateCorrespondence` is registered
- **AND** it reports `scope: create`, `readOnlyHint: false`, `destructiveHint: false`,
  `idempotentHint: false`

#### Scenario: Generation is additive, never destructive

<!-- @e2e exclude covered by tests/unit/Service/CorrespondenceServiceTest.php::testTheSameAgentCallTwiceWritesTwoNewFilesAndTwoNewEntries (phpunit) — the tool has no rendered surface; the test asserts every correspondence write is a new entry without an id and that no object is ever deleted -->
- **WHEN** `generateCorrespondence` runs
- **THEN** it creates a new file and a new `correspondence` register entry
- **AND** it MUST NOT modify or delete any pre-existing object, so `destructiveHint: false`
  is accurate

#### Scenario: Generation is not idempotent

<!-- @e2e exclude covered by tests/unit/Service/CorrespondenceServiceTest.php::testTheSameAgentCallTwiceWritesTwoNewFilesAndTwoNewEntries (phpunit) — the tool has no rendered surface; the test calls generateIntoFiles twice with identical arguments and asserts two stored files with different file ids and two correspondence entries -->
- **WHEN** `generateCorrespondence` is invoked twice with identical arguments
- **THEN** two files and two `correspondence` entries are produced, so
  `idempotentHint: false` is accurate and Hermiq MUST treat a repeat call as a new write

#### Scenario: The generated letter can be sent for signing
- **GIVEN** a signed-in user's agent granted `generateCorrespondence`
- **WHEN** it generates a letter as PDF
- **THEN** the letter is saved in that user's `DocuDesk` folder and the answer carries its `fileId`, `path`, `format` and `correspondenceId`, and no rendered bytes
- **AND** that `fileId` is accepted by `filinq.startSigningRequest` as `documentFileId`
- @e2e exclude agent-runtime invocation; covered by PHPUnit (tests/unit/Service/CorrespondenceServiceTest.php) and the live walkthrough in hermiq-ai-tooling 4.2

#### Scenario: No signed-in user, no letter
- **GIVEN** a call without a signed-in user
- **WHEN** `generateCorrespondence` is invoked
- **THEN** it refuses with code 401 before anything is generated or saved
- @e2e exclude sessionless MCP call; covered by PHPUnit (tests/unit/Service/CorrespondenceServiceTest.php)

### Requirement: The generation tool neither sends nor signs
`generateCorrespondence` MUST produce a document and log it, and MUST NOT dispatch it to a
recipient by any channel and MUST NOT apply, request, or advance any signature. Producing a
draft on official letterhead is recoverable; sending it to a citizen or signing it is not.

#### Scenario: No dispatch

<!-- @e2e exclude covered by tests/unit/Service/CorrespondenceServiceTest.php::testTheLetterServiceHasNoWayToSendOrToSign + tests/unit/Service/CorrespondenceServiceTest.php::testAnAgentLetterIsSavedInFilesAndAnsweredByFileId (phpunit) — the tool has no rendered surface; the tests assert the letter service holds and resolves no mailer or notification collaborator, and that the rendered body is stored in the caller's Files and logged -->
- **WHEN** an agent generates correspondence with `format: "email"`
- **THEN** the rendered email body is saved in the caller's Files and logged (agent-letter-lands-in-files)
- **AND** no message is sent to the recipient

#### Scenario: No signature side effect

<!-- @e2e exclude covered by tests/unit/Service/CorrespondenceServiceTest.php::testTheLetterServiceHasNoWayToSendOrToSign (phpunit) — the tool has no rendered surface; the test asserts the letter service holds and resolves no signing collaborator, so no signingRequest, signerRecord, signingSession or signingAuditEntry can be written by it -->
- **WHEN** an agent generates correspondence from a template that is normally signed
- **THEN** no `signingRequest`, `signerRecord`, `signingSession` or `signingAuditEntry`
  object is created

### Requirement: Signing is never agent-writable

Filinq MUST NOT add `#[McpTool]` to `SigningService::sign()`, `decline()`, `bulkSign()` or `cancelRequest()`,
`SigningVerificationService`, `SigningAuditService`, or
`SigningProviderInterface` and its implementations, and `signingRequest` MUST
NOT enable a derived write verb. `signerRecord`, `signingSession` and
`signingAuditEntry` MUST NOT be exposed, not even for reading. The sole agent
entry into signing is the approval-gated `filinq.startSigningRequest`.

#### Scenario: No signing tool exists

- **WHEN** an agent enumerates Filinq's tool surface
- **THEN** no tool signs: none applies, advances, declines, cancels, or verifies a signature
- @e2e exclude registry-shape contract; covered by the MCP surface probe (tests/integration/Mcp/McpSurfaceTest.php)

#### Scenario: Only initiation exists, and only gated

- **WHEN** an agent enumerates Filinq's tool surface
- **THEN** `startSigningRequest` is the only signing-domain tool
- **AND** it is approval-required
- @e2e exclude registry-shape contract; covered by the MCP surface probe (tests/integration/Mcp/McpSurfaceTest.php) and the no-signing-service reachability test (DocumentAgentServiceTest::testNoSigningServiceIsReachableByAnAgent, extended)

#### Scenario: Signature material is unreadable

- **WHEN** an agent tries to read a signer's `signatureData` or `ipAddress`
- **THEN** no MCP tool exposes `signerRecord`, `signingSession` or `signingAuditEntry`

@e2e exclude covered by tests/unit/Mcp/McpCuratedSurfaceTest.php::testNoCuratedToolExposesSignatureMaterial and tests/unit/Settings/McpReadDialectTest.php::testANonAllowlistedSchemaExposesNoTool (phpunit)

#### Scenario: Signing status is still answerable

<!-- @e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testSigningStatusIsAnswerableFromProcessMetadata (phpunit) — the register declaration has no rendered surface; the test asserts status, signatureLevel, provider and deadline are properties of the searchable signingRequest and that signer records and sessions have no tool -->

- **WHEN** a user asks an agent whether a document has been signed yet
- **THEN** `filinq.signingRequest.search` answers from `status`, `signatureLevel`,
  `provider` and `deadline` — the process metadata — without any signature material

### Requirement: Bulk correspondence is never agent-triggerable
`CorrespondenceService::generateBatch()` MUST NOT carry `#[McpTool]`, and
`batchCorrespondenceJob` MUST remain read-only. A mail-merge over a recipient list is a
bulk personal-data operation; an agent-triggerable one is a mass-mailing and exfiltration
primitive with a single tool call.

#### Scenario: No batch tool
- **WHEN** an agent enumerates Filinq's tool surface
- **THEN** no tool generates correspondence for more than one recipient per call

@e2e exclude covered by tests/unit/Mcp/McpCuratedSurfaceTest.php::testNoCuratedToolGeneratesInBatch and tests/unit/Settings/McpReadDialectTest.php::testNoDerivedToolWrites (phpunit)

#### Scenario: Batch progress is still readable

<!-- @e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testBatchProgressIsReadableFromTheJobCounts (phpunit) — the register declaration has no rendered surface; the test asserts the batch job schema carries status and the three counts and has search and get tools -->
- **WHEN** a user asks whether a mail-merge finished
- **THEN** `filinq.batchCorrespondenceJob.search` answers from `status`,
  `recipientCount`, `completedCount` and `errorCount`

### Requirement: Document content and citizen data are not reachable through the MCP surface
The MCP surface MUST NOT expose the content of a produced document or a citizen's personal
data. `correspondence` and `generatedDocument` hold only references (`templateId`,
`dataRefs`, `zaakId`, `status`) and MUST remain so. The schemas that do hold content or
citizen data MUST stay OFF: `templateVersion` (historical template bodies),
`financialExtraction` (`fields` — the extracted contents of a third party's invoice),
`publicationConsent` (`contactEmail`, `contactAddress`, `entityText`, `objectionReason` —
citizen contact details and their reasons for objecting to publication),
`publicationProhibition` (named individuals plus the legal reason they may not be
published — a list whose enumeration is itself a safety risk) and `anonymizationLink`
(maps a redacted document back to its un-anonymised source path — a re-identification
primitive that would undo the redaction it records).

#### Scenario: A search cannot return document content

<!-- @e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testAProducedDocumentSchemaCarriesNoRenderedBytes (phpunit) — the register declaration has no rendered surface; the test asserts neither produced-document schema has a content, body, binary or bytes property -->
- **WHEN** an agent searches `correspondence` or `generatedDocument`
- **THEN** the results carry references and status only, never rendered document bytes

#### Scenario: Redaction cannot be reversed through MCP

<!-- @e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testNoToolSchemaCarriesTheSourceFilePathOfAnOriginal (phpunit) — the register declaration has no rendered surface; the test asserts no tool schema has sourceFilePath and anonymizationLink, which does, has no tool -->
- **WHEN** an agent holds the id of an anonymised file
- **THEN** no MCP tool returns the `sourceFilePath` of the un-anonymised original

#### Scenario: The prohibition list cannot be enumerated

<!-- @e2e exclude covered by tests/unit/Settings/McpReadDialectTest.php::testANonAllowlistedSchemaExposesNoTool (phpunit) — the register declaration has no rendered surface; the test asserts publicationProhibition declares no MCP tool -->
- **WHEN** an agent asks which individuals are barred from publication
- **THEN** no MCP tool exposes `publicationProhibition`, and the agent MUST refer the user
  to the Filinq UI, where the access is authorised and audited

### Requirement: Two curated tools act on existing documents
Filinq MUST expose exactly two further curated `#[McpTool]` methods via the
`IMcpScannableServices` path: `filinq.convertDocumentToPdf`, which MUST produce a new
file and MUST NOT mutate its input; and `filinq.editDocument`, which by default
modifies the source file in place under the guards this change requires, and which
MUST also support a mode that writes a sibling file and leaves the source
untouched. No further curated tool is added by this change.

#### Scenario: The extended curated surface is enumerated

<!-- @e2e exclude covered by tests/unit/Mcp/McpCuratedSurfaceTest.php::testTheExtendedCuratedSurfaceIsEnumerated (phpunit) — reading FilinqScannableServices as the scanner does, the three curated tools are present and no tool name ends in .create, .update or .delete -->
- **WHEN** an agent lists Filinq's tool surface
- **THEN** `filinq.convertDocumentToPdf` and `filinq.editDocument` MUST be present
  in addition to `filinq.generateCorrespondence`
- **AND** the derived schema surface MUST be unchanged — still sixteen read-only
  tools, and no tool name ending in `.create`, `.update` or `.delete`

#### Scenario: A conversion is invoked

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceTest.php::testConversionReportsTheBackendThatClaimedIt (phpunit) — the agent tool has no screen; the test asserts the conversion answers a new file id beside the source and that the source file is never written, moved or deleted -->

- **WHEN** the conversion tool completes
- **THEN** a new file MUST exist
- **AND** the input file MUST be unchanged

#### Scenario: An edit is invoked in the default mode
- @e2e exclude no rendered surface; covered by PHPUnit `tests/unit/Service/Editing/EditSessionServiceTest.php::testTheDefaultModeWritesTheEditIntoTheSourceThroughTheNode` (with no output mode the edit is written into the source file through the node's own write and no sibling is created); the restorable prior version is kept by Nextcloud's versions app on that write and is not asserted here
- **WHEN** the editing tool completes in its default mode
- **THEN** the source file MUST contain the edit
- **AND** a restorable prior version of that file MUST exist

### Requirement: Both curated tools declare honest ADR-063 descriptor hints
`filinq.convertDocumentToPdf` MUST declare `scope: "create"`, `readOnlyHint: false`,
`destructiveHint: false`. `filinq.editDocument` MUST declare `scope: "update"`,
`readOnlyHint: false`, and **`destructiveHint: true`**, because it modifies a
user's existing file in place. Both MUST declare `idempotentHint: false` and an
agent-facing `description`. The hints MUST describe what the tool does, not what
would be convenient for grant resolution.

#### Scenario: A curated tool is classified for grants

<!-- @e2e exclude covered by tests/unit/Mcp/McpCuratedSurfaceTest.php::testBothDocumentToolsDeclareHonestWriteHints (phpunit) — the tool descriptors declare readOnlyHint false and a non-read scope, so a grant resolver classifies both as write; the default-deny resolution itself lives in Hermiq -->
- **WHEN** Hermiq's grant resolver classifies either tool
- **THEN** it MUST resolve as write
- **AND** it MUST be default-denied in the absence of an explicit exact-id grant

#### Scenario: The tool appears in the agent oversight surface
- **WHEN** the per-agent tool catalogue is requested
- **THEN** both tool ids MUST appear with their write classification
- **AND** an operator MUST be able to grant or withhold each one individually
- @e2e exclude the catalogue and the grant screen belong to the agent platform; filinq's part is two separately named tools with honest write hints, covered by PHPUnit `tests/unit/Mcp/McpCuratedSurfaceTest.php::testTheExtendedCuratedSurfaceIsEnumerated` and `::testBothDocumentToolsDeclareHonestWriteHints`

### Requirement: Signing and batch mail-merge remain unexposed
This change MUST NOT add an `#[McpTool]` attribute to any signing service, and
MUST NOT expose the batch correspondence path. The refusals declared by
`filinq-mcp-adoption` are extended, never relaxed.

#### Scenario: The curated surface is audited for refused capabilities

<!-- @e2e exclude covered by tests/unit/Mcp/McpCuratedSurfaceTest.php::testSigningIsUnexposedApartFromStartSigningRequest and tests/unit/Mcp/McpCuratedSurfaceTest.php::testNoCuratedToolGeneratesInBatch (phpunit) — the audit enumerates the attribute through reflection, no screen involved -->
- **WHEN** the set of `#[McpTool]`-annotated methods is enumerated
- **THEN** the only signing method that carries the attribute is `SigningService::startSigningRequest`, which starts a request and never signs, declines or cancels
- **AND** no `decline`, `bulkSign` or `cancelRequest` method, no class under `Service/Signing/` and no batch generation method carries the attribute

#### Scenario: An agent asks to edit a document awaiting signature

<!-- @e2e exclude covered by tests/unit/Service/Editing/EditSessionServiceTest.php::testADocumentUnderSignatureIsRefusedBeforeAnythingIsTouched and tests/unit/Service/Editing/DocumentGuardTest.php::testALiveSigningRequestRefusesAndNamesTheStatus (phpunit) — the agent tool has no screen; the tests assert the agent edit path refuses a file under a live signing request with a message naming the signing request and its status, before any lock or write -->

- **WHEN** an edit targets a file in an active signature process
- **THEN** the tool MUST refuse
- **AND** the agent MUST report that editing a document under signature is not available

### Requirement: An approval-gated signing-request initiation tool exists (REQ-DDHAT-001)

`SigningService::startSigningRequest()`, which runs `createRequest()` unchanged
and adds only the `mcp` attribution of REQ-DDHAT-003, MUST carry
`#[McpTool(name: 'startSigningRequest', scope: 'create', readOnlyHint: false,
destructiveHint: false, idempotentHint: false)]`, and `FilinqScannableServices`
MUST include `SigningService::class`. The tool MUST be approval-required in
Hermiq's human-approval gate. Filinq MUST NOT implement a grant or approval
mechanism of its own.

#### Scenario: Generate-and-send-for-signing is one governed conversation

- GIVEN an agent asked to "generate the contract from the template and send it for signing"
- WHEN it chains `filinq.generateCorrespondence` and `filinq.startSigningRequest`
- THEN the signing request is created only after a human approves the resolved request in the gate
- AND the created request carries the approved document, signers, and signature level unchanged
- @e2e exclude agent-runtime tool invocation (approval gate lives in hermiq); covered by PHPUnit (tests/unit/Service/SigningServiceTest.php) + the MCP surface probe (tests/integration/Mcp/McpSurfaceTest.php)

#### Scenario: No approval, no request

- GIVEN an agent granted `startSigningRequest` whose approval is rejected or times out
- WHEN the gate resolves without an approval
- THEN no `signingRequest` object exists and no signer has been notified
- @e2e exclude gate-refusal contract enforced in hermiq; covered by the hermiq human-approval-gate suite + the MCP surface probe

#### Scenario: The tool's hints are complete and honest

- GIVEN the registered tool `filinq.startSigningRequest`
- WHEN its annotation is inspected
- THEN it reports `scope: create`, `readOnlyHint: false`, `destructiveHint: false`, `idempotentHint: false`
- AND Hermiq classifies it as a write requiring approval
- @e2e exclude registry-shape contract; covered by the MCP surface probe (tests/integration/Mcp/McpSurfaceTest.php)

### Requirement: An approval-gated consent-decision tool exists (REQ-DDHAT-002)

`ConsentUpdateHandler::updateConsentStatus()` MUST carry
`#[McpTool(name: 'recordConsentDecision', scope: 'update', readOnlyHint: false,
destructiveHint: false, idempotentHint: true)]`, MUST be approval-required as in
REQ-DDHAT-001, and MUST enforce the in-app consent flow's transition rules. Its
result MUST carry status fields only, never citizen data, and no search, list
or get over `publicationConsent` is added.

#### Scenario: A withdrawal is recorded with human approval

- GIVEN a caseworker telling the agent an objector withdrew, naming the consent record
- WHEN `filinq.recordConsentDecision` runs after gate approval
- THEN the record's `consentStatus` reflects the approved transition
- AND the tool result contains no contact details, entity text, or objection reason
- @e2e exclude agent-runtime invocation; covered by PHPUnit (tests/unit/Service/ConsentUpdateHandlerTest.php) + the MCP surface probe

#### Scenario: The keyhole is not a window

- GIVEN an agent granted `recordConsentDecision`
- WHEN it enumerates the Filinq tool surface
- THEN no tool searches, lists, or gets `publicationConsent` objects
- AND an invalid or inaccessible consent id yields a not-found result identical in shape to a nonexistent id
- @e2e exclude access-contract; covered by PHPUnit mirroring the ConsentCrudService IDOR pattern

#### Scenario: Invalid transitions are refused

- GIVEN a consent record in a state from which the requested transition is invalid
- WHEN the tool is invoked with that transition
- THEN the invocation fails with the same validation error as the in-app flow
- AND the record is unchanged
- @e2e exclude validation contract; covered by PHPUnit (consent transition tests)

### Requirement: Agent-initiated writes are attributable (REQ-DDHAT-003)

Every invocation of `startSigningRequest` and `recordConsentDecision` MUST leave an
attributable record distinguishing agent initiation from manual action: the persisted
signing request and the consent update MUST carry an `mcp` attribution with the invoking
principal, alongside the human approver recorded by the gate. Reads stay ungated and
unchanged.

#### Scenario: An agent-started signing request is attributable

- GIVEN a signing request created through the tool
- WHEN its audit records are inspected
- THEN the initiation is attributed `mcp` with the invoking principal
- AND the approving human is identifiable through the gate's record
- @e2e exclude audit-attribution contract; covered by PHPUnit (signing audit tests)

### Requirement: All other standing refusals remain binding (REQ-DDHAT-004)

Beyond the narrowed signing refusal, every refusal declared by
`filinq-mcp-adoption` and restated by `mcp-generation-tools` MUST hold across
the extended surface: no batch or multi-recipient tool, no derived
`create`/`update`/`delete` verb on any schema, no protected schema exposed
through a new tool's parameters or results, and no entity values or citizen
contact data in any tool result.

#### Scenario: The extended surface stays within the refusal lines

- GIVEN the full Filinq tool surface after this change
- WHEN it is enumerated
- THEN it is exactly the derived read tools plus the curated tools (`generateCorrespondence`, `readDocument`, `editDocument`, `convertDocumentToPdf`, `getDocumentStatus`, `anonymizeDocument`, `startSigningRequest`, `recordConsentDecision`)
- AND no tool name ends in `.create`, `.update` or `.delete`
- AND no tool result carries citizen contact data, entity values, or signature material
- @e2e exclude registry-shape contract; covered by the MCP surface probe (tests/integration/Mcp/McpSurfaceTest.php)
