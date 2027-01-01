---
status: in-progress
or_adoption_change: docudesk-adopt-or-abstractions
---

# Batch Anonymization

**Status**: in-progress
**Scope**: filinq
**OpenSpec changes**:
- [docudesk-adopt-or-abstractions](../../changes/archive/2026-06-14-docudesk-adopt-or-abstractions/) _(implementing)_ — REQ-BANON-00: ICache batch state replaced by `batchAnonymizationJob` OR objects with per-file lifecycle children, scheduled via OR Background Jobs (kind: code)
- [redaction-at-scale](../../changes/redaction-at-scale/) _(active)_ — batch anonymize becomes a background operation above the synchronous cap (HTTP 202 + work-unit processing, cancel/resume, throughput report, sampling QA) (kind: code)

## Purpose

Provides batch anonymization of multiple files in a single operation. Per-file state is tracked as **child OR objects** with `x-openregister-lifecycle` annotations (`pending → processing → success | error`). The previous `ICache`-backed status tracking is replaced by OR Background Jobs and child-object lifecycle. Maximum batch size is admin-configurable via `IAppConfig` key `filinq.batch.max_files_per_run` (default: 100).

## OR Adoption decisions (from docudesk-adopt-or-abstractions)

- **Task 8** — `ICache`-backed per-file status tracking is replaced by per-file child OR objects. Each file in a batch is a child object of the `batchAnonymizationJob` schema with lifecycle states `pending → processing → success | error`. OR Background Jobs schedule and execute the batch; no custom cache TTL machinery is needed.
- **Task 11** — `BatchStateService::CACHE_TTL` (7200) and `DEFAULT_MAX_FILES` (100) are promoted to admin-config keys `filinq.batch.cache_ttl_seconds` and `filinq.batch.max_files_per_run`. `CACHE_PREFIX` is dropped after the ICache state machine is removed. Default values are preserved.
- **Decision 5** — Status strings on the wire stay the same (`pending`, `processing`, `success`, `error`). Lifecycle annotation maps these values; no renaming.

## Requirements

### Requirement: Batch Job Schema Backed by OR Lifecycle (REQ-BANON-00)

**Priority:** MUST

A `batchAnonymizationJob` schema MUST be declared with `x-openregister-lifecycle` (states: `pending → extracting → review → anonymizing → completed | error`). Each batch job is an OR object in the `filinq` register; per-file child objects carry their own lifecycle.

#### Scenario: Batch job creates an OR object on upload

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a user uploads 5 files to `POST /api/anonymization/batch/upload`
- **WHEN** the batch is created
- **THEN** a `batchAnonymizationJob` OR object SHALL be created with status `pending`
- **AND** each file SHALL produce a child `batchAnonymizationFile` OR object with status `pending`
- **AND** no batch state SHALL be stored in `ICache`

#### Scenario: Per-file lifecycle transitions replace cache writes

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** `BatchStateService::updateFileStatus()` previously wrote to ICache
- **WHEN** a file is extracted
- **THEN** the child object's lifecycle SHALL transition to `extracted` via `lifecycleService->transitionTo()`
- **AND** `BatchStateService::CACHE_PREFIX` SHALL no longer be read or written

#### Scenario: Batch status endpoint reads from OR

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- **GIVEN** `GET /api/anonymization/batch/{batchId}/status` is called
- **WHEN** the batch job OR object is fetched
- **THEN** the response includes `batchStatus` and per-file `status` from the OR child objects
- **AND** no ICache lookup is performed

#### Scenario: Max batch size from admin-config

- **GIVEN** admin has set `filinq.batch.max_files_per_run = 50`
- **WHEN** a user uploads 51 files
- **THEN** the system returns HTTP 400 "Batch size exceeds maximum of 50 files"
- **AND** the limit is read from `IAppConfig`, not from `BatchStateService::DEFAULT_MAX_FILES`
- @e2e exclude API-only upload limit with no screen of its own; asserted by PHPUnit tests/unit/Service/BatchStateServiceTest.php (testGetMaxFilesReturnsConfiguredValue, testGetMaxFilesFallsBackToTheLegacyKeyWhenTheCanonicalOneIsUnset) and tests/unit/Controller/BatchAnonymizationControllerContractTest.php (testBatchUploadRejectsOversizedBatch)

#### Scenario: Batch scheduling via OR Background Jobs

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a batch job object is created with status `pending`
- **WHEN** OR's Background Jobs scheduler runs
- **THEN** OR SHALL dispatch the batch anonymization job without filinq managing its own scheduling
- **AND** the job progress SHALL update the child object lifecycles

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| BANON-000 | `batchAnonymizationJob` schema declared with `x-openregister-lifecycle` | MUST | Implementing |
| BANON-001 | Per-file child objects carry `pending → processing → success | error` lifecycle | MUST | Implementing |
| BANON-002 | `BatchStateService` ICache reads/writes replaced by OR child-object lifecycle | MUST | Apply-phase |
| BANON-003 | `CACHE_PREFIX` constant removed after apply phase | MUST | Apply-phase |
| BANON-004 | `max_files_per_run` read from `IAppConfig filinq.batch.max_files_per_run` (default: 100) | MUST | Apply-phase |
| BANON-005 | OR Background Jobs schedule batch execution; filinq does not manage its own scheduler | MUST | Apply-phase |

### Requirement: Batch creation via multi-file upload
The system SHALL accept multiple files in a single upload request to `POST /api/anonymization/batch/upload` and return a batch ID. Each file SHALL be stored as an OR File Attachment. Batch state SHALL be persisted as OR child objects. The batch SHALL track each file's processing status via per-file lifecycle. Maximum batch size is admin-configurable via `filinq.batch.max_files_per_run` (default: 100).

#### Scenario: Upload multiple files as a batch
- **WHEN** an authenticated user uploads 5 PDF files to `POST /api/anonymization/batch/upload`
- **THEN** the system creates a batch with a unique batchId
- **AND** all 5 files are stored in the user's Filinq/ folder
- **AND** the response includes batchId, fileCount, and per-file details (fileId, fileName, status: "uploaded")
- **AND** batch state is stored in ICache with 2-hour TTL
- @e2e exclude API endpoint contract (multi-file upload body and response shape); asserted by PHPUnit tests/unit/Service/BatchUploadServiceTest.php (testProcessBatchUploadCreatesBatch) and tests/unit/Controller/BatchAnonymizationControllerContractTest.php (testBatchUploadReturnsBatchMetadata)

#### Scenario: Exceed maximum batch size
- **WHEN** a user uploads 101 files (exceeding default limit of 100)
- **THEN** the system returns HTTP 400 with error "Batch size exceeds maximum of 100 files"
- **AND** no files are stored
- @e2e exclude API-only refusal; asserted by PHPUnit tests/unit/Controller/BatchAnonymizationControllerContractTest.php (testBatchUploadRejectsOversizedBatch) and tests/unit/Service/BatchStateServiceTest.php (testGetMaxFilesReturnsDefault)

#### Scenario: Batch upload requires authentication

@e2e exclude API-only refusal answered by the Nextcloud framework for any non-public endpoint; covered by PHPUnit tests/unit/Controller/BatchAnonymizationControllerAnonymousAccessTest.php (testBatchUploadIsNotAPublicPage, testNoBatchEndpointIsAPublicPage)

- **WHEN** an unauthenticated request hits `POST /api/anonymization/batch/upload`
- **THEN** the system returns HTTP 401

### Requirement: Sequential batch extraction
The system SHALL extract text and detect entities for each file in a batch sequentially via `POST /api/anonymization/batch/{batchId}/extract`. Extraction SHALL process one file per API call (the next unprocessed file) using OpenRegister's TextExtractionService. After each file is extracted, its status SHALL update to "extracted" in the batch state. When all files are extracted, the batch status SHALL change to "review".

#### Scenario: Extract next file in batch

<!-- @e2e exclude covered by tests/unit/Service/BatchExtractionServiceTest.php::testExtractNextProcessesPendingFile (phpunit) — the extraction step is a server-side service answering a progress object, with the review screen only polling it; the test asserts the next uploaded file is extracted, saved as extracted with its entity count, and the answer carries fileId, fileName, entityCount and the filesExtracted over totalFiles progress; the detection itself is the anonymisation service's, mocked here, and goes red when each is changed -->
- **WHEN** `POST /api/anonymization/batch/{batchId}/extract` is called
- **THEN** the system extracts the next file with status "uploaded"
- **AND** entities are detected via OpenRegister EntityRelationMapper
- **AND** the file's status updates to "extracted" with its entity count
- **AND** the response includes fileId, fileName, entityCount, and overall batch progress (filesExtracted/totalFiles)

#### Scenario: All files already extracted

<!-- @e2e exclude covered by tests/unit/Service/BatchExtractionServiceTest.php::testExtractNextReturnsReviewWhenAllExtracted (phpunit) — the extraction step is a server-side service answering a progress object, with the review screen only polling it; the test asserts batchStatus review with the message 'All files extracted'; the HTTP 200 is the controller's, and goes red when each is changed -->
- **WHEN** `POST /api/anonymization/batch/{batchId}/extract` is called but all files have status "extracted"
- **THEN** the system returns HTTP 200 with batchStatus "review" and message "All files extracted"

#### Scenario: Extraction error on single file

<!-- @e2e exclude covered by tests/unit/Service/BatchExtractionServiceTest.php::testExtractNextRecordsErrorOnExtractionFailure (phpunit) — the extraction step is a server-side service answering a progress object, with the review screen only polling it; the test asserts the failed file is saved with status error and its message, the answer carries the error, and the next file is still uploaded and can be extracted, and goes red when each is changed -->
- **WHEN** extraction fails for one file in the batch
- **THEN** that file's status changes to "error" with the error message
- **AND** the batch continues — remaining files can still be extracted
- **AND** the response includes the error details for the failed file

### Requirement: Batch status endpoint
The system SHALL provide `GET /api/anonymization/batch/{batchId}/status` returning the current state of the batch: batchId, batchStatus (uploading/extracting/review/anonymizing/completed/error), files array with per-file status, total entity count, and overall progress percentage. Reading batch status SHALL reset the cache TTL, keeping the batch alive as long as it is being actively polled.

#### Scenario: Query batch status during extraction
<!-- @e2e exclude covered by tests/unit/Controller/BatchAnonymizationControllerContractTest.php::testBatchStatusReturnsAggregatedSnapshot (phpunit) — the status endpoint answers a computed snapshot that the review screen only polls; the test asserts batchStatus extracting, the files array and progress 50 for two of four files in a terminal state, and goes red when the progress is changed -->
- **WHEN** a user queries `GET /api/anonymization/batch/{batchId}/status` while extraction is in progress
- **THEN** the response includes batchStatus "extracting", files array showing each file's current status, and progress as a percentage of files extracted

#### Scenario: Query expired batch
- **WHEN** a user queries a batchId whose ICache entry has expired (TTL exceeded)
- **THEN** the system returns HTTP 404 with error "Batch not found or expired"
- @e2e exclude API-only refusal; asserted by PHPUnit tests/unit/Controller/BatchAnonymizationControllerContractTest.php (testBatchStatusReturnsNotFoundForUnknownBatch) and tests/unit/Service/BatchStateServiceTest.php (testGetBatchReturnsNullOnCacheMiss), and by Newman tests/integration/batch-lifecycle.postman_collection.json "report of an unknown batch (404)"

#### Scenario: TTL is reset on status poll

@e2e exclude cache keep-alive with no screen of its own; covered by PHPUnit tests/unit/Service/BatchStateServiceKeepAliveTest.php (testGetBatchResetsTtlOnRead)

- **WHEN** a user polls batch status at time T (within the 2-hour TTL window)
- **THEN** the cache TTL is reset to 2 hours from time T
- **AND** the batch remains accessible for another 2 hours of inactivity

### Requirement: Batch anonymization
The system SHALL anonymize all extracted files in a batch via `POST /api/anonymization/batch/{batchId}/anonymize`, with the reviewed `entities` array (entity values/types) in the body, applying it to each file through OpenRegister's FileService::anonymizeDocument() with one UUID pseudonym per entity value across all files of the batch (GDPR Article 4(5)). Batches above the synchronous cap (`filinq.batch.max_files_per_run`, default 100) SHALL NOT be anonymized in-request (see the scenarios).

#### Scenario: Anonymize batch with reviewed entities

<!-- @e2e exclude covered by tests/unit/Service/BatchAnonymizeServiceTest.php::testAMixedBatchStoresAndReportsEveryFileExactly (phpunit) — the test passes the reviewed entity list to every extracted file, stores status anonymized with replacementCount per file and ends the batch completed; the one-pseudonym-per-value rule is applied inside OpenRegister's FileService::anonymizeDocument(), outside this repository -->

- **WHEN** `POST /api/anonymization/batch/{batchId}/anonymize` is called with 10 selected entities
- **THEN** each extracted file in the batch is anonymized using the provided entity list
- **AND** each file's status updates to "anonymized" with replacementCount
- **AND** the same entity value receives the same UUID pseudonym across all files
- **AND** the batch status changes to "completed"

#### Scenario: Anonymize batch with empty entity list

<!-- @e2e exclude covered by tests/unit/Service/BatchRequestBodyGoldenTest.php::testAnEmptyEntityListIsRefusedWith400 (phpunit) — request validation below the UI; the test asserts status 400 and the exact error message, and goes red on any other message -->

- **WHEN** the entities array is empty
- **THEN** the system returns HTTP 400 with error "No entities provided for anonymization"

#### Scenario: Skip error files during batch anonymization

<!-- @e2e exclude covered by tests/unit/Service/BatchAnonymizeServiceTest.php::testAnonymizeBatchSkipsErrorFiles (phpunit) — a service rule that answers a list, with no screen of its own; the test asserts the error file is never anonymised and that skippedFiles is exactly its file id with the extraction reason, and goes red when the reason is lost -->
- **WHEN** a batch contains files with status "error" from extraction
- **THEN** those files are skipped during anonymization
- **AND** the response includes a skippedFiles array listing the skipped file IDs and reasons

#### Scenario: Large batch is enqueued instead of processed in-request (REQ-DDRAS-009)

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- **GIVEN** a review-status batch of 480 files (above the synchronous cap of 100)
- **WHEN** `POST /api/anonymization/batch/{batchId}/anonymize` is called with the reviewed entity list
- **THEN** the system returns HTTP 202 with the batch progress location
- **AND** the reviewed entity list is persisted on the batch job object and the batch transitions to `anonymizing`
- **AND** the files are anonymized in background work units (`redaction-at-scale` REQ-DDRAS-002) with the same per-file anonymization semantics and the same pseudonym consistency across the whole batch
- @e2e tests/e2e/spec-coverage/redaction-at-scale.spec.ts

#### Scenario: Small batch keeps the synchronous contract
- **GIVEN** a review-status batch of 20 files (at or below the synchronous cap)
- **WHEN** the anonymize endpoint is called
- **THEN** the files are anonymized in-request with the existing synchronous behaviour and the pre-change response shape is returned
- @e2e exclude backwards-compatible API contract; covered by PHPUnit (tests/unit/Controller/BatchAnonymizationControllerTest.php) and Newman batch contracts

### Requirement: Batch completion report
The system SHALL generate a CSV audit report via `GET /api/anonymization/batch/{batchId}/report` after batch completion. The report SHALL include: fileName, originalFileId, anonymizedFileId, entityCount, replacementCount, status, and timestamp. Entity values SHALL NOT be included in the report (GDPR data minimization, Recital 26). The response SHALL have Content-Type `text/csv` with a Content-Disposition header for download.

#### Scenario: Download batch report
- **WHEN** a user requests `GET /api/anonymization/batch/{batchId}/report` for a completed batch
- **THEN** the system returns a CSV file with headers: fileName, originalFileId, anonymizedFileId, entityCount, replacementCount, status, timestamp
- **AND** the Content-Disposition header suggests filename "anonymization-report-{batchId}.csv"
- @e2e exclude file download contract (CSV body and Content-Disposition); asserted by PHPUnit tests/unit/Controller/BatchAnonymizationControllerContractTest.php (testBatchReportReturnsCsvDownload) and tests/unit/Service/BatchReportServiceTest.php (testGenerateReportCsvHasHeaders, testGenerateReportReturnsCsvForCompletedBatch)

#### Scenario: Report for incomplete batch
- **WHEN** a user requests the report for a batch that is not yet completed
- **THEN** the system returns HTTP 409 with error "Batch is not yet completed"
- @e2e exclude API-only refusal; asserted by PHPUnit tests/unit/Service/BatchReportServiceTest.php (testGenerateReportThrowsForIncompleteBatch) and Newman tests/integration/batch-lifecycle.postman_collection.json "report of an unfinished batch"

### Requirement: WOO entity category profiles
The system SHALL support pre-configured entity category profiles stored in IAppConfig key `filinq_woo_entity_profiles`. The default WOO profile SHALL anonymize: PERSON, BSN, PHONE, EMAIL, IBAN, ADDRESS. The default WOO profile SHALL keep visible: ORGANIZATION, LOCATION, DATE. Profiles SHALL be retrievable via `GET /api/anonymization/profiles` and configurable by admins via `PUT /api/anonymization/profiles`. The entity review step SHALL pre-select entities based on the active profile.

#### Scenario: Retrieve default WOO profile

<!-- @e2e exclude covered by tests/unit/Service/WooProfileServiceTest.php::testGetProfileReturnsDefaultWhenNotConfigured (phpunit) — a service or controller rule behind an API route, with the review screen only reading its answer; the tests asserts the exact default anonymize and keep lists, and goes red when an entity type leaves the default -->
- **WHEN** `GET /api/anonymization/profiles` is called and no custom profile exists
- **THEN** the system returns the default WOO profile with anonymize=[PERSON, BSN, PHONE, EMAIL, IBAN, ADDRESS] and keep=[ORGANIZATION, LOCATION, DATE]

#### Scenario: Admin updates entity profile

<!-- @e2e exclude covered by tests/unit/Controller/BatchAnonymizationControllerUpdateProfilesTest.php::testSavesOnlyTheTwoListsAndConfirms, tests/unit/Service/WooProfileServiceTest.php::testSaveProfileCallsSetValueString and tests/unit/Service/WooProfileServiceTest.php::testGetProfileReturnsStoredProfile (phpunit) — a service or controller rule behind an API route, with the review screen only reading its answer; the tests assert the controller saves only the two lists and answers 200, the profile is written to IAppConfig under the profile key, and the stored profile is what is read back -->
- **WHEN** an admin calls `PUT /api/anonymization/profiles` with a modified profile
- **THEN** the profile is saved to IAppConfig
- **AND** subsequent batch reviews use the updated profile for pre-selection

#### Scenario: Non-admin cannot update profiles

<!-- @e2e exclude covered by tests/unit/Controller/BatchAnonymizationControllerProfileAuthTest.php::testUpdateProfilesIsAdminOnly and tests/unit/Controller/BatchAnonymizationControllerProfileAuthTest.php::testUpdateProfilesIsNotUserAccessible (phpunit) — a service or controller rule behind an API route, with the review screen only reading its answer; the tests assert the endpoint declares the Filinq admin setting and no user-accessible attribute, so Nextcloud answers 403 to a non-admin before the controller runs -->
- **WHEN** a non-admin user calls `PUT /api/anonymization/profiles`
- **THEN** the system returns HTTP 403

### Requirement: Batch entity consolidation with partial results
The system SHALL provide `GET /api/anonymization/batch/{batchId}/entities` returning consolidated entities. The endpoint SHALL be accessible when batch status is "extracting" OR "review" (previously only "review"). The response SHALL include a `complete` boolean (true only when batch status is "review") and `filesProcessed` count alongside the existing `entities` array and `entityCount`. The `minConfidence` query parameter SHALL continue to work as before.

#### Scenario: Poll entities during extraction (partial results)

<!-- @e2e exclude covered by tests/unit/Controller/BatchEntitiesPollTest.php::testPollingDuringExtractionIsPartial (phpunit) — no rendered surface here; the test asserts an extracting batch answers 200 with the consolidated entities, complete false and filesProcessed counting the extracted and failed files -->
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities` is called while batch status is "extracting"
- **THEN** the response includes entities consolidated from all files with status "extracted"
- **AND** `complete: false`
- **AND** `filesProcessed` reflects the number of extracted files

#### Scenario: Poll entities after extraction complete

<!-- @e2e exclude covered by tests/unit/Controller/BatchEntitiesPollTest.php::testPollingInReviewIsComplete (phpunit) — no rendered surface here; the test asserts a review batch answers the full list with complete true and filesProcessed -->
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities` is called when batch status is "review"
- **THEN** the response includes the full consolidated entity list
- **AND** `complete: true`
- **AND** `filesProcessed` equals the total file count (minus error files)

#### Scenario: Poll entities before extraction starts

<!-- @e2e exclude covered by tests/unit/Controller/BatchEntitiesPollTest.php::testPollingBeforeExtractionStartsIsAConflict (phpunit) — no rendered surface here; the test asserts an uploading or queued batch answers 409 with 'Extraction has not started' and consolidates nothing -->
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities` is called when batch status is "uploading" or "queued"
- **THEN** the system returns HTTP 409 with error "Extraction has not started"

#### Scenario: Apply minimum confidence filter on partial results

<!-- @e2e exclude covered by tests/unit/Controller/BatchEntitiesPollTest.php::testTheMinimumConfidenceIsAppliedAndProgressStaysPresent and tests/unit/Service/EntityConsolidationServiceTest.php::testConsolidateEntitiesMergesAndSurvivesFailingHints (phpunit) — no rendered surface here; the tests assert the 0.7 threshold reaches the consolidation, which marks lower-confidence entities not included, and complete and filesProcessed stay in the answer -->
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities?minConfidence=0.7` is called during extraction
- **THEN** only entities with highestConfidence >= 0.7 are included
- **AND** the `complete` and `filesProcessed` fields are still present

### Requirement: The batch anonymise endpoint MUST accept `outputFormat: "pdf-only"` and default to it

The batch anonymise endpoint MUST accept `outputFormat` value `"pdf-only"` in addition to `"pdf"` and `"preserve"`. `BatchAnonymizationController::VALID_OUTPUT_FORMATS` MUST be exactly `["pdf-only", "pdf", "preserve"]`. When `outputFormat` is omitted, the batch resolves the tenant default `filinq.anonymisation.default_output_format`, whose default value MUST be `"pdf-only"`. Any value outside the allowed set MUST be rejected with HTTP 400 citing the three allowed values.

#### Scenario: Batch default mode is pdf-only

<!-- @e2e exclude covered by tests/unit/Controller/BatchAnonymizationControllerTest.php::testABatchWithoutAnOutputFormatRunsAsPdfOnly (phpunit) and tests/unit/Service/BatchPdfOnlyCleanupTest.php::testEveryNativeIntermediateOfABatchIsDeleted (phpunit) — a request default with no screen; the controller test asserts a body without outputFormat reaches the batch service as pdf-only, the cleanup test asserts the converted PDF is returned and no native intermediate is kept, and each goes red when that is lost -->

- **GIVEN** a batch anonymise request with no `outputFormat`
- **AND** the tenant default resolves to `pdf-only`
- **WHEN** the batch processes non-PDF inputs
- **THEN** each resolved mode is `pdf-only`
- **AND** each converted output is a PDF/A-3b with no native intermediate left behind

#### Scenario: Batch rejects an invalid value

<!-- @e2e exclude covered by tests/unit/Controller/BatchAnonymizationControllerTest.php::testAnInvalidOutputFormatIsRefusedCitingTheAllowedValues (phpunit) — no rendered surface here; the test asserts outputFormat rtf answers 400, the body cites pdf-only, pdf and preserve, and the batch service never runs -->
- **GIVEN** a batch anonymise request with `outputFormat: "rtf"`
- **WHEN** the endpoint processes the request
- **THEN** the response is HTTP 400
- **AND** the body cites the allowed values: `"pdf-only"`, `"pdf"`, `"preserve"`

### Requirement: Batch `pdf-only` MUST apply per-file delete-after-convert semantics

When the resolved mode is `pdf-only`, every file in the batch that is converted MUST have its native-format intermediate deleted after a successful conversion, per the single-file `pdf-only` requirement. Per-file deletion MUST be best-effort: a cleanup failure for one file MUST NOT fail that file's outcome nor abort the rest of the batch. Already-converted files (and their deletions) are independent across the batch.

#### Scenario: Batch pdf-only deletes each native intermediate

<!-- @e2e exclude covered by tests/unit/Service/BatchPdfOnlyCleanupTest.php::testEveryNativeIntermediateOfABatchIsDeleted (phpunit) — a server-side cleanup rule with no screen; the test asserts each native intermediate is deleted exactly once, the PDF is never deleted and the PDF is what is returned, and goes red when the pdf-only branch is removed -->
- **GIVEN** a batch with DOCX and ODT inputs resolved to `pdf-only`
- **AND** conversion backends are available for both
- **WHEN** the batch completes
- **THEN** both files are written as PDF/A-3b
- **AND** neither native-format intermediate remains in Nextcloud Files
- **AND** each `anonymizationLink` relation points at its converted PDF

#### Scenario: One file's cleanup failure does not affect the others

<!-- @e2e exclude covered by tests/unit/Service/BatchPdfOnlyCleanupTest.php::testOneFilesCleanupFailureLeavesTheOthersUntouched (phpunit) — a server-side cleanup rule with no screen; the test asserts the failing file still returns its PDF, one warning names that file, and the next file is cleaned up, and goes red when the delete error is no longer swallowed -->
- **GIVEN** a batch resolved to `pdf-only` where one file's native-intermediate delete throws after a successful conversion
- **WHEN** the batch completes
- **THEN** the affected file still reports a successful outcome with its PDF metadata
- **AND** the delete failure is logged at warning level
- **AND** the remaining files are processed and cleaned up normally

### Requirement: WOO Profile Update Endpoint Declares An Explicit Auth Attribute

`BatchAnonymizationController::updateProfiles()` MUST carry an explicit auth
attribute matching its intended audience, routed as
`PUT api/anonymization/profiles` (`@NoAdminRequired` + `@NoCSRFRequired`, or
`#[AuthorizedAdminSetting(...)]`). It MUST NOT rely on Nextcloud's implicit
"no annotation = admin-only" default.

#### Scenario: The method declares an explicit attribute

- GIVEN `lib/Controller/BatchAnonymizationController.php`
- WHEN the docblock/attributes immediately preceding `updateProfiles()` are
  inspected
- THEN at least one of `@NoAdminRequired`, `@PublicPage`, `@NoCSRFRequired`,
  or `#[AuthorizedAdminSetting]` SHALL be present
- @e2e exclude source-level attribute check with no runtime surface; asserted by PHPUnit tests/unit/Controller/BatchAnonymizationControllerProfileAuthTest.php (testUpdateProfilesIsAdminOnly, testGetProfilesRemainsUserAccessible)

#### Scenario: Access level is consistent with the sibling read endpoint

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN `getProfiles()` is `@NoAdminRequired` (operator-level read access)
- WHEN `updateProfiles()`'s access level is decided
- THEN the write endpoint's access level SHALL be an explicit, documented
  decision (either matching operator-level read access, or explicitly
  narrowed to admin-only) — not an accidental default

### Requirement: An anonymisation profile is kept per document type (REQ-SCR-013)

An administrator MUST be able to save several anonymisation profiles, each naming which entity types are anonymised and which are kept, and to link a profile to a document type. A review of a document of that type MUST start from its profile. A document type without a profile MUST use the default profile.

Rows: `red-profiles` (filinq matrix)

#### Scenario: An invoice uses the invoice profile

<!-- @e2e exclude covered by tests/unit/Service/WooProfileTypeProfilesTest.php::testAnInvoiceUsesTheInvoiceProfile (phpunit) — a service or controller rule behind an API route, with the review screen only reading its answer; the tests asserts bank account numbers are anonymised, organisations are kept and other types are not added, which is the pre-selection the review reads -->

- GIVEN a profile for invoices that keeps organisations and anonymises bank account numbers
- WHEN a reviewer opens an invoice in review
- THEN organisations start unchecked and bank account numbers start checked

### Requirement: Batch / folder anonymisation MUST write outputs to a `<source-folder>/<subfolder>/` subfolder

After OpenRegister returns the anonymised file (which OR writes to `<source>/<base>_anonymized.<ext>` per its existing behaviour), the batch service MUST move the file to `<source>/<subfolder>/<cleanBase>.<ext>`, where:

- `<subfolder>` is the value of the configuration key `filinq.anonymisation.output_subfolder_name` (default: `anonymised`).
- `<cleanBase>` is the original source file's base name with any trailing `_anonymized` suffix stripped.

The subfolder MUST be created if it does not already exist. The move MUST be a single Nextcloud-API operation (preferably a same-filesystem rename, not a copy + delete).

#### Scenario: Single source file lands in the subfolder

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** a batch with a source file at `<dossier>/foo.pdf`
- **AND** the configured subfolder name is `anonymised` (default)
- **WHEN** the batch anonymise completes
- **THEN** the redacted file is at `<dossier>/anonymised/foo.pdf`
- **AND** no file at `<dossier>/foo_anonymized.pdf` is left behind
- **AND** the original `<dossier>/foo.pdf` is unchanged
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/BatchAnonymizeServiceOutputLayoutTest.php::testPostProcessMovePlacesFileAtExpectedPath` and `tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testOutputMovesIntoNewSubfolderWithCleanName`

#### Scenario: Multiple files all land in the subfolder

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** a batch with three source files (`foo.pdf`, `bar.docx`, `baz.txt`) at `<dossier>/`
- **WHEN** the batch anonymise completes (with Change A's PDF default in effect)
- **THEN** `<dossier>/anonymised/foo.pdf`, `<dossier>/anonymised/bar.pdf`, `<dossier>/anonymised/baz.pdf` exist
- **AND** the originals are unchanged at the dossier root
- **AND** no `_anonymized`-suffixed files exist anywhere

#### Scenario: Subfolder is created if it doesn't exist

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** a dossier folder that does NOT yet contain a `<subfolder>/` directory
- **WHEN** the first batch anonymise runs
- **THEN** the subfolder is created
- **AND** redacted files are written into it
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testOutputMovesIntoNewSubfolderWithCleanName`

### Requirement: Filenames inside the subfolder MUST drop the `_anonymized` suffix

The destination filename in the subfolder MUST be the source file's base name with any trailing `_anonymized` (case-sensitive) stripped. The extension is preserved. This handles both fresh runs (no suffix on source) and re-anonymisation runs against legacy-layout outputs.

#### Scenario: Fresh source filename copies cleanly

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** a source file `<dossier>/foo.pdf`
- **WHEN** the batch anonymise produces a redacted file
- **THEN** the redacted filename in the subfolder is `foo.pdf` (no suffix added)
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testAFreshFilenameIsKeptAsItIs` and `tests/unit/Service/Conversion/OutputLayoutResolverTest.php::testCleanFilenameIsUnchanged`

#### Scenario: Legacy `_anonymized`-suffixed source filename strips the suffix

<!-- @e2e exclude covered by tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testOutputMovesIntoNewSubfolderWithCleanName and tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testReAnonymisedLegacyOutputLosesEverySuffix and tests/unit/Service/Conversion/OutputLayoutResolverTest.php::testTrailingAnonymizedIsStripped (phpunit) — the output layout is a server-side file move with no screen of its own; the tests assert foo_anonymized.pdf lands as anonymised/foo.pdf and a double suffix is stripped to foo.pdf too, and go red when the strip pattern or the move changes -->

- **GIVEN** a source file `<dossier>/foo_anonymized.pdf` (left from a pre-change run)
- **WHEN** the batch anonymise produces a redacted file
- **THEN** the redacted filename in the subfolder is `foo.pdf` (suffix stripped, not `foo_anonymized.pdf` and not `foo_anonymized_anonymized.pdf`)

#### Scenario: `_anonymized` in the middle of a filename is preserved

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** a source file `<dossier>/foo_anonymized_v2.pdf` (suffix is not at the end)
- **WHEN** the batch anonymise runs
- **THEN** the redacted filename in the subfolder is `foo_anonymized_v2.pdf` (no part stripped — the regex matches `_anonymized` only at the end of the base name)
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testTheSuffixInTheMiddleOfAFilenameIsPreserved` and `tests/unit/Service/Conversion/OutputLayoutResolverTest.php::testMidNameAnonymizedIsPreserved`

### Requirement: When the subfolder already exists, files MUST be overwritten by destination filename

If `<source>/<subfolder>/` exists from a previous run, the new run MUST reuse it. Files in the subfolder whose name matches a destination MUST be overwritten. Files that don't correspond to any destination in the current run MUST be left untouched (no auto-cleanup).

#### Scenario: Re-run overwrites prior output

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** `<dossier>/anonymised/foo.pdf` from a prior batch run
- **AND** a current batch run that produces a new redacted version of `foo.pdf`
- **WHEN** the current batch completes
- **THEN** the file at `<dossier>/anonymised/foo.pdf` is the current run's output (overwritten)
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testExistingSubfolderIsReusedAndPreviousOutputReplaced`

#### Scenario: Stale files in the subfolder are not auto-removed

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** `<dossier>/anonymised/old-file.pdf` from a prior batch run
- **AND** a current batch run that does NOT include `old-file.pdf` in its source set
- **WHEN** the current batch completes
- **THEN** `<dossier>/anonymised/old-file.pdf` is unchanged
- **AND** no error or warning is raised — operators clean up manually if desired
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testAStaleFileInTheSubfolderIsLeftAlone`

### Requirement: The subfolder name MUST be tenant-configurable via `filinq.anonymisation.output_subfolder_name`

The configuration key `filinq.anonymisation.output_subfolder_name` MUST be readable via the standard `IAppConfig` pattern. Its default MUST be `anonymised`. The value MUST be validated as a single path segment: non-empty, lowercase letters / digits / hyphen / underscore only, no dots / slashes / spaces. Invalid values MUST be rejected at admin settings save time with a clear error.

#### Scenario: Default is `anonymised`

@e2e tests/e2e/workflows/folder-anonymisation-subfolder.spec.ts
- **GIVEN** a fresh Filinq install where `output_subfolder_name` is unset
- **WHEN** the batch anonymise reads the config
- **THEN** the resolved subfolder name is `anonymised`
- @e2e exclude file placement with no screen of its own; covered by PHPUnit `tests/unit/Service/Conversion/OutputLayoutResolverTest.php::testTheSubfolderDefaultsToAnonymised`

#### Scenario: Tenant can override to a different valid name

<!-- @e2e exclude covered by tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testAConfiguredSubfolderReceivesTheOutputAndLeavesTheOldOneAlone (phpunit) — file placement has no rendered surface; with output_subfolder_name set to redacted the output is moved to <source>/redacted/ and the older anonymised folder is never looked up, read or deleted -->

- **GIVEN** an admin sets `output_subfolder_name` to `redacted`
- **WHEN** the next batch anonymise runs
- **THEN** outputs land in `<source>/redacted/`
- **AND** any existing `<source>/anonymised/` folders from prior runs remain untouched

#### Scenario: Invalid value is rejected at save time

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- **WHEN** an admin attempts to set `output_subfolder_name` to `../traversal`
- **THEN** the admin settings save returns an error
- **AND** the config value is unchanged
- **AND** the validation error message identifies the disallowed character (`/` and the leading dot)

### Requirement: Single-file anonymisation MUST be unchanged

The per-document anonymise endpoint (single source file, not a batch / folder flow) MUST continue to write its output as `<file>_anonymized.<ext>` in the same parent folder as the source. The subfolder layout MUST NOT apply to single-file flows.

#### Scenario: Single-file anonymise stays in source folder with suffix

- **GIVEN** a single source file `<some-folder>/report.pdf`
- **WHEN** the operator triggers a single-file anonymise (not via batch)
- **THEN** the redacted file is at `<some-folder>/report_anonymized.pdf` (existing pre-change behaviour)
- **AND** no `<some-folder>/anonymised/` subfolder is created
- @e2e exclude file placement on the server with no screen of its own; asserted by PHPUnit tests/unit/Service/AnonymizeRequestSubfolderTest.php (testASingleFileCallLeavesTheCopyBesideTheSource)

### Requirement: The grondslagen summary destination MUST be `<source>/<subfolder>/grondslagen.pdf`

For dossier-level grondslagen summary generation (per the `anonymisation-grondslagen-summary` capability), the destination path MUST be `<source>/<subfolder>/grondslagen.pdf`, using the same configurable subfolder name as redacted files.

#### Scenario: Summary lands in the subfolder

<!-- @e2e exclude covered by tests/unit/Service/GrondslagenPdfWriterDossierSummaryTest.php::testSummaryRefreshesTheOneInTheExistingSubfolder and testSummaryLandsInANewSubfolder (phpunit) — file placement has no rendered surface; the summary is written as grondslagen.pdf inside the configured subfolder of the dossier (the folder holding the redacted files), never in the dossier root -->

- **GIVEN** a dossier with redacted files in `<dossier>/anonymised/`
- **WHEN** the per-dossier grondslagen summary is regenerated
- **THEN** the summary PDF is at `<dossier>/anonymised/grondslagen.pdf`
- **AND** it sits alongside the redacted files

### Requirement: The change MUST update `anonymizedFilePath` in API responses

The batch and per-file anonymise responses' `anonymizedFilePath` field MUST reflect the new destination (i.e. `<source>/<subfolder>/<cleanBase>.<ext>`). Pre-change clients that read this field MUST continue to work — they receive the new path automatically and follow it.

#### Scenario: Response reports the subfolder location

<!-- @e2e exclude covered by tests/unit/Service/BatchAnonymizeServiceOutputLayoutTest.php::testPostProcessMovePlacesFileAtExpectedPath (phpunit) — the output layout is a server-side file move with no screen of its own; the tests asserts the move target and that the saved file entry carries anonymizedFilePath <dossier>/anonymised/foo.pdf with no warning -->

- **GIVEN** a batch anonymise that successfully wrote to `<dossier>/anonymised/foo.pdf`
- **WHEN** the response is returned
- **THEN** the file's `anonymizedFilePath` field contains `<dossier>/anonymised/foo.pdf`
- **AND** clients reading this field can locate the file directly without computing the path themselves

### Requirement: Move-and-rename failures MUST NOT discard the anonymised file

If the post-process move (or rename) fails (filesystem error, locking conflict, target path exists with a permissions problem), the anonymised file MUST be preserved at OR's original output location (`<source>/<base>_anonymized.<ext>`) and the response MUST include a `warning` indicating the layout could not be applied. The anonymisation itself is treated as successful — the file exists; it's just at the legacy path.

#### Scenario: Filesystem error during move surfaces as a warning

<!-- @e2e exclude covered by tests/unit/Service/BatchAnonymizeServiceOutputLayoutTest.php::testMoveFailurePreservesFileAtLegacyPathWithWarning and tests/unit/Service/Conversion/OutputLayoutMoverTest.php::testFailedMoveKeepsLegacyPathWithWarning (phpunit) — the output layout is a server-side file move with no screen of its own; the tests assert a failed move keeps the file at the legacy path, counts it as anonymised and sets a warning with the MOVE_FAILED code and the cause, and go red when the warning is dropped; the HTTP status is the controller's and is not asserted -->

- **GIVEN** a batch anonymise where the post-process move fails (e.g. NC reports a quota error on the destination)
- **WHEN** the response is returned
- **THEN** the response is HTTP 200 (or HTTP 207 multi-status for batch)
- **AND** the file's `anonymizedFilePath` is the legacy path `<source>/<base>_anonymized.<ext>`
- **AND** a `warning` field on that file indicates the layout was not applied
