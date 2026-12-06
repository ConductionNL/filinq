## MODIFIED Requirements

### Requirement: Filinq exposes one curated document-generation tool
`CorrespondenceService::generateIntoFiles()` MUST carry `#[McpTool(name: 'generateCorrespondence', scope: 'create', readOnlyHint: false, destructiveHint: false, idempotentHint: false)]`, save the letter in the invoking user's Files and answer its `fileId`, never the rendered bytes. `FilinqScannableServices` MUST include `CorrespondenceService::class`. It MUST stay Filinq's sole curated generation tool; every other curated tool MUST honour this spec's refusals with complete, honest hints.

#### Scenario: The generation tool is discovered
- **WHEN** OpenRegister scans Filinq's `IMcpScannableServices` implementation
- **THEN** the tool `filinq.generateCorrespondence` is registered
- **AND** it reports `scope: create`, `readOnlyHint: false`, `destructiveHint: false`,
  `idempotentHint: false`

#### Scenario: Generation is additive, never destructive
- **WHEN** `generateCorrespondence` runs
- **THEN** it creates a new file and a new `correspondence` register entry
- **AND** it MUST NOT modify or delete any pre-existing object, so `destructiveHint: false`
  is accurate

#### Scenario: Generation is not idempotent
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
