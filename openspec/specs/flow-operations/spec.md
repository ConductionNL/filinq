# flow-operations Specification

## Purpose

Filinq's Nextcloud Flow integration: four file operations (anonymise
document, run OCR, convert to PDF/A, run validation checks) registered
with the platform workflow engine so admins and users automate document
processing on native Flow triggers ("File created", "Tag assigned", ...)
without code. Operations are thin asynchronous shells over existing
Filinq engines — they inherit every gate (prohibition gate, human
review checked gate, OCR admin settings) and can bypass none. Every run
is recorded as a `flowOperationRun` processing-log object; failures
notify the file owner via Nextcloud notifications. All processing stays
local.

## Requirements

### Requirement: Four Flow operations are registered with the workflow engine (REQ-DDFLO-001)

The system MUST register four file operations (Anonymise document, Run OCR,
Convert to PDF/A, Run validation checks) on
`OCP\WorkflowEngine\Events\RegisterOperationsEvent`, each an
`ISpecificOperation` on the file entity in `SCOPE_ADMIN` and `SCOPE_USER`
with a translated name, description and icon, configurable in the Flow
settings UI. `validateOperation()` MUST refuse a malformed configuration.

#### Scenario: Admin builds a rule from a Filinq operation

- GIVEN a Nextcloud instance with Filinq enabled
- WHEN an admin opens Settings → Flow
- THEN all four Filinq operations are offered as rule operations with name, description and icon
- AND a rule "when File created and folder is /Inkomend, then Run OCR" can be saved
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Malformed operation config is rejected at save time

- GIVEN an admin configuring the Run validation checks operation
- WHEN the rule is saved with a `documentType` value that is not a known profile key
- THEN `validateOperation()` throws and the engine refuses to store the rule
- @e2e exclude rule-save validation contract; covered by PHPUnit (tests/unit/Flow/OperationValidationTest.php)

#### Scenario: Each operation is a file operation in both scopes

- GIVEN the workflow engine dispatches `RegisterOperationsEvent`
- WHEN Filinq's listener handles it
- THEN `registerOperation()` is called for each of the four operations
- AND each implements `OCP\WorkflowEngine\ISpecificOperation` bound to the file entity, is available in `SCOPE_ADMIN` and `SCOPE_USER`, and gives a translated display name, description and icon
- AND its Flow rule-builder registration is an operator script loaded via `LoadSettingsScriptsEvent`
- AND `validateOperation()` refuses a malformed configuration with `UnexpectedValueException`, so the rule cannot be saved
- @e2e exclude registration contract; covered by PHPUnit (tests/unit/Flow/RegisterFlowOperationsListenerTest.php, tests/unit/Flow/OperationValidationTest.php::testEveryOperationIsAFileOperationInTheAdminAndThePersonalScope)

### Requirement: Operations execute asynchronously via queued jobs (REQ-DDFLO-002)

`onEvent()` MUST only match, record a `queued` `flowOperationRun` and enqueue
one `FlowOperationJob` per matched file; document processing MUST NOT run in
the triggering request. Folders and non-file entities MUST be ignored, and a
pair `{operation, fileId}` with a run `queued` or `running` MUST NOT be
enqueued twice. The job MUST run in the file owner's context, with the
delegated service's own checks unchanged.

#### Scenario: Upload returns before processing runs

@e2e tests/e2e/spec-coverage/flow-operations.spec.ts
- GIVEN a rule "File created in /Inkomend → Run OCR" and a scanned PDF uploaded there
- WHEN the upload request completes
- THEN a `flowOperationRun` exists in status `queued` for the file
- AND OCR has not yet run; it completes on the next cron execution
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Duplicate trigger does not double-process

- GIVEN a queued OCR run for file 812006
- WHEN a second matching event fires for the same file before the job runs
- THEN no second `flowOperationRun` is created for `{ocr, 812006}`
- @e2e exclude dedupe contract on the enqueue path; covered by PHPUnit (tests/unit/Flow/FlowOperationJobTest.php)

#### Scenario: Matching goes through the rule matcher and folders are ignored

- GIVEN a Flow event on a folder, or on an entity that is not a file
- WHEN `onEvent()` asks `IRuleMatcher::getMatchingOperations()` for the matching rules
- THEN no `flowOperationRun` is created and no `FlowOperationJob` (QueuedJob) is enqueued
- @e2e exclude trigger contract; covered by PHPUnit (tests/unit/Flow/FlowOperationTriggerTest.php::testFoldersAndUnmatchedEventsAreIgnored)

#### Scenario: The job runs as the file owner

- GIVEN a queued run for a file owned by `w.devries`
- WHEN `FlowOperationJob` executes it
- THEN the operation runs in `w.devries`'s context, and the delegated service's own access and policy checks apply unchanged
- AND a missing owner or file fails the run
- @e2e exclude execution-context contract; covered by PHPUnit (tests/unit/Flow/FlowOperationJobTest.php::testAMissingOwnerFailsTheRun, ::testAMissingFileFailsTheRun)

### Requirement: Operation outputs never re-trigger flows (REQ-DDFLO-003)

Files produced by a Filinq Flow operation MUST NOT re-enter Filinq
Flow processing (e.g. the PDF/A artifact): before enqueueing, `onEvent()`
MUST check the candidate fileId against the `producedFileId` values
recorded on `flowOperationRun` objects and skip matches with a run in
status `skipped`, reason `own_output`. A conversion loop (output triggers
"File created" triggers conversion) MUST be impossible.

#### Scenario: PDF/A output does not loop

- GIVEN a rule "File created in /Archief → Convert to PDF/A"
- WHEN a conversion writes `besluit.pdfa.pdf` into /Archief
- THEN the new file's create event yields a run in status `skipped` with reason `own_output`
- AND no second conversion is enqueued
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

### Requirement: Anonymise operation is intake-only and honours every gate (REQ-DDFLO-004)

The Anonymise document operation MUST run the anonymisation intake pipeline so
the document enters the human review queue, and MUST NOT mark it reviewed,
pass overrides, or export or publish redacted output the checked gate has not
cleared. A `ProhibitionGateException` MUST fail the run with the gate reason
recorded. `resultSummary` MUST carry entity counts per type only, never
detected values.

#### Scenario: Tagged document enters review, not export

@e2e tests/e2e/spec-coverage/flow-operations.spec.ts
- GIVEN a rule "Tag assigned `woo-verzoek` → Anonymise document" and a document containing a name and a BSN
- WHEN the tag is assigned and the job runs
- THEN detection completes and the document appears in the anonymisation review queue with its detected entities
- AND no anonymised export exists and the document is not marked reviewed
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Prohibition gate failure is recorded, not bypassed

- GIVEN a document whose entities match an active publication prohibition
- WHEN the anonymise operation's commit path would run
- THEN the run ends `failed` with the prohibition-gate reason in `errorMessage`
- AND no override is applied
- @e2e exclude gate pass-through contract; covered by PHPUnit (tests/unit/Flow/AnonymizeDocumentOperationTest.php)

#### Scenario: Run summary contains no entity values

- GIVEN a completed anonymise run that detected the entity "J. de Vries"
- WHEN the `flowOperationRun` object is read
- THEN `resultSummary` reports counts per entity type (e.g. PERSON: 1)
- AND the string "J. de Vries" appears nowhere on the run object
- @e2e exclude data-minimisation shape contract; covered by PHPUnit (tests/unit/Flow/AnonymizeDocumentOperationTest.php)

#### Scenario: Intake runs the full detection, and commit waits for the checked gate

- GIVEN an anonymise run for a file
- WHEN the job runs
- THEN it calls `AnonymizationService::extractAndDetectEntities()`, including its grondslag proposals and policy matching
- AND it creates or updates no `documentReview` object and passes no `acknowledgedOverrides`
- AND anonymise-commit runs only when the `anonymization-review-workbench` checked gate permits it for that file; a gate that cannot be asked fails closed
- @e2e exclude gate pass-through contract; covered by PHPUnit (tests/unit/Flow/AnonymizeDocumentOperationTest.php::testIntakeCountsPerTypeAndHoldsNoEntityValue, ::testAnUnaskableGateFailsClosed)

### Requirement: Run OCR operation delegates to the OCR trigger surface (REQ-DDFLO-005)

The Run OCR operation MUST delegate to `OcrService::processFile()` under the
same admin settings as every other OCR surface (`ocr-trigger-surface`
REQ-DDOCR-006), failing flagged when OCR cannot run and skipping a file that
needs no OCR. A completed run MUST persist the `ocrResult` with
`triggeredBy: "flow"`; `resultSummary` MUST carry confidence and text length,
never the recovered text.

#### Scenario: Scan dropped in a watched folder is OCR'd

@e2e tests/e2e/spec-coverage/flow-operations.spec.ts
- GIVEN OCR enabled, Tesseract installed, and a rule "File created in /Inkomend → Run OCR"
- WHEN a scanned PDF lands in /Inkomend and cron runs
- THEN the run succeeds, the file's `ocrResult` records `triggeredBy: "flow"` with a confidence score
- AND the file listing shows `ocrProcessed: true`
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Disabled OCR fails flagged, never silent

- GIVEN the admin has disabled OCR and an OCR rule still exists
- WHEN a matching file arrives
- THEN the run ends `failed` with reason `ocr_disabled`
- AND the file owner receives the failure notification
- @e2e exclude admin-toggle degradation; covered by PHPUnit (tests/unit/Flow/RunOcrOperationTest.php)

#### Scenario: Missing Tesseract fails flagged and a non-candidate is skipped

- GIVEN OCR enabled and a matching file
- WHEN the job runs without Tesseract available, or on a file whose MIME is no OCR candidate (`needsOcr()` false)
- THEN without Tesseract the run ends `failed` with reason `tesseract_unavailable`
- AND a non-candidate file's run ends `skipped`
- @e2e exclude degradation contract; covered by PHPUnit (tests/unit/Flow/RunOcrOperationTest.php::testMissingTesseractFailsFlagged, ::testANonCandidateIsSkipped)

#### Scenario: A recognised scan records its result without its text

- GIVEN a scan OCR recognises
- WHEN the run succeeds
- THEN the `ocrResult` object is persisted per REQ-DDOCR-005 with `triggeredBy: "flow"`
- AND `resultSummary` carries the confidence and the text length, and the recovered text appears nowhere on the run
- @e2e exclude data-minimisation contract; covered by PHPUnit (tests/unit/Flow/RunOcrOperationTest.php::testARecognisedScanSucceedsWithoutItsText)

### Requirement: Convert to PDF/A produces an additive artifact (REQ-DDFLO-006)

The Convert to PDF/A operation MUST produce a NEW PDF/A file through the
existing conversion services, as a uniquely named sibling of the source or in
the configured `targetFolder` inside the owner's folder tree. The source MUST
NOT be modified, replaced or deleted. The run MUST record the
`producedFileId`; an unconvertible source MUST fail the run with the reason
recorded.

#### Scenario: Decision letter is archived as PDF/A

- GIVEN a rule "Tag assigned `archiveren` → Convert to PDF/A" with target folder `Archief`
- WHEN a DOCX decision letter is tagged and the job runs
- THEN a PDF/A file exists in `Archief`, the run records its `producedFileId`
- AND the original DOCX is unchanged
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Encrypted PDF fails flagged

- GIVEN an encrypted PDF matching a PDF/A rule
- WHEN the job runs
- THEN the run ends `failed` with a conversion-refused reason
- AND the source file is untouched
- @e2e exclude conversion error contract; covered by PHPUnit (tests/unit/Flow/ConvertToPdfaOperationTest.php)

#### Scenario: The conversion services and the target folder

- GIVEN a PDF source, the operation converts it with `Pdfa3ConversionService::convertExistingPdf()` into a uniquely named sibling, never replacing an existing file of the same name
- AND GIVEN a convertible non-PDF source, it runs `PdfConversionService::convertToPdf()` first
- WHEN a `targetFolder` is configured, it is resolved within the owner's folder tree only; a target that climbs out of it, or is a file, fails the run
- THEN an unsupported MIME fails the run with the reason recorded
- @e2e exclude conversion contract; covered by PHPUnit (tests/unit/Flow/ConvertToPdfaOperationTest.php::testAPdfGetsASiblingPdfaCopy, ::testAPersonsSiblingPdfIsNeverReplaced, ::testAClimbingTargetIsRefusedAtRunTime, ::testATargetThatIsAFileFailsTheRun; tests/unit/Flow/OperationValidationTest.php::testTheTargetFolderCannotLeaveTheOwnersTree)

### Requirement: Run validation checks records profile findings (REQ-DDFLO-007)

The Run validation checks operation MUST call
`DocumentValidationService::validate()` with the operation-configured
document-type profile and record the findings and the aggregated verdict
in the run's `resultSummary`. An aggregate verdict of `error` MUST mark
the run `failed` (so the failure notification fires); `warning` MUST
leave the run `succeeded` with the findings attached.

#### Scenario: Upload with a disallowed format is flagged

@e2e tests/e2e/spec-coverage/flow-operations.spec.ts
- GIVEN a rule "File created in /Besluiten → Run validation checks (documentType: besluit)"
- WHEN a file whose format the `besluit` profile disallows is uploaded
- THEN the run ends `failed` with the format-not-allowed finding in `resultSummary`
- AND the file owner is notified
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Warning-level findings do not fail the run

- GIVEN a document that yields only warning-severity findings for its profile
- WHEN the validation job runs
- THEN the run ends `succeeded` and `resultSummary` carries the warnings
- @e2e exclude severity-aggregation contract; covered by PHPUnit (tests/unit/Flow/RunValidationOperationTest.php)

### Requirement: Every run is logged and failures notify the file owner (REQ-DDFLO-008)

Every triggered operation MUST persist a `flowOperationRun` processing-log
object with a lifecycle starting `queued` and log-rotation retention in the
OR-validated object shape. A run entering `failed` MUST notify the file owner
through a Nextcloud notification, never an external address. The system MUST
offer a Flow-runs listing showing recent runs with status, operation, file and
failure reason.

#### Scenario: Failed run notifies the owner

@e2e tests/e2e/spec-coverage/flow-operations.spec.ts
- GIVEN a failed OCR run for a file owned by `w.devries`
- WHEN notifications are delivered
- THEN `w.devries` receives a Nextcloud notification naming the file, the operation and the failure reason
- AND no external email address is notified
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: Runs listing shows the processing log

- GIVEN completed, failed and skipped runs exist
- WHEN a user opens the Flow-runs listing
- THEN each run shows operation, file name, status, timing and reason
- @e2e tests/e2e/spec-coverage/flow-operations.spec.ts

#### Scenario: The run schema holds the processing log

- GIVEN the shipped `flowOperationRun` schema
- WHEN it is read
- THEN it holds `operation`, `fileId`, `fileName`, `ownerUserId`, `status` (`queued|running|succeeded|failed|skipped`), `statusReason`, `triggerEvent`, `startedAt`, `finishedAt`, `resultSummary`, `producedFileId` and `errorMessage`
- AND its lifecycle is declared in `x-openregister-lifecycle` with initial state `queued`
- AND its retention is `x-openregister-archival` in the object shape `{"retention": {"default": "<ISO-8601>"}}`, never a bare string; it is an operational processing-log schema, the only class for which `x-openregister-archival` is permitted (`archiefwet-retention-engine` REQ-DDARE-008), and its term is the selectielijst value of REQ-DDFLO-010
- @e2e exclude declarative schema contract; covered by PHPUnit (tests/unit/Settings/FlowOperationRunSchemaTest.php::testTheRunCarriesTheProcessingLogFields, ::testTheLifecycleStartsQueuedAndEndsInATerminalState)

#### Scenario: The failure notice goes to the owner's Nextcloud account

- GIVEN the shipped `flowOperationRun` schema
- WHEN its notification rule is read
- THEN it is declared in the verified `x-openregister-notifications` dialect on entering `failed`, the documented status-condition approximation of the `filinq-notifications` capability
- AND its recipient is `{"kind": "field", "field": "ownerUserId"}`, a confirmed Nextcloud uid, never an external address
- @e2e exclude declarative notification contract; covered by PHPUnit (tests/unit/Settings/FlowOperationRunSchemaTest.php::testAFailedRunIsReportedToTheFileOwner)

### Requirement: Filinq is listed in the workflow app-store category (REQ-DDFLO-009)

`appinfo/info.xml` MUST declare the `workflow` app-store category in
addition to the existing `organization` category, so Filinq is
discoverable in the Flow/workflow category where the reference workflow
apps (workflow_ocr, workflow_pdf_converter) are found.

#### Scenario: Category is declared

- GIVEN the shipped `appinfo/info.xml`
- WHEN its category elements are read
- THEN both `organization` and `workflow` are present
- @e2e exclude static app-metadata declaration; covered by PHPUnit (tests/unit/AppInfo/InfoXmlTest.php)

### Requirement: Real selectielijst-approved retention on flowOperationRun is a production-enablement apply-blocker (REQ-DDFLO-010)

The `flowOperationRun` retention MUST be a selectielijst-approved value for
this processing log, not the `P1Y` authoring placeholder: the runs carry
`ownerUserId`, file names and entity counts, so their lifespan is a
records-appraisal decision. It is an apply-blocker like
`archiefwet-retention-engine` REQ-DDARE-009: a PHPUnit register-lint MUST fail
while `P1Y` remains.

#### Scenario: Placeholder retention blocks completion

- GIVEN `flowOperationRun` still declares the `P1Y` placeholder retention
- WHEN the change's apply/verify register-lint runs
- THEN it fails with a production-enablement error requiring a real selectielijst-approved retention value
- AND the change cannot be marked done until the approved value replaces the placeholder
- @e2e exclude apply-time enablement gate with no UI surface — covered by a PHPUnit register-lint test (tests/unit/Settings/)

#### Scenario: Approved retention satisfies the gate

- GIVEN `flowOperationRun` declares a real selectielijst-approved retention in the validated object shape
- WHEN the register-lint runs
- THEN no placeholder remains and the gate passes
- AND the shipped value is `{"retention": {"default": "P5Y"}}`, the term of VNG Selectielijst 2020 result 19.1 (gegevens verwerkt), named in the block's `category`
- @e2e exclude apply-time enablement gate — covered by the same PHPUnit register-lint test (tests/unit/Settings/FlowOperationRunSchemaTest.php::testRetentionIsTheSelectielijstTerm)

#### Scenario: The sibling processing logs are out of scope here

- GIVEN the processing-log schemas `entitySearchLog` and `classificationResult`
- WHEN this change is applied
- THEN their retention obligation stays with their own changes, `entity-search` and `inbound-auto-classification`
- @e2e exclude scope note with no runtime behaviour
