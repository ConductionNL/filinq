---
status: in-progress
---

# folder-batch-analysis Specification

**Status**: in-progress
**Scope**: filinq
**OpenSpec changes**:
- [redaction-at-scale](../../changes/redaction-at-scale/) _(active)_ — single-run `FolderExtractionJob` replaced by chunked, cancellable coordinator work units; optional `recursive` dossier enumeration with relative paths (kind: code)

## Purpose
Creates anonymisation batches from the files already present in a Nextcloud folder, accepting either a folder ID or a folder path and enumerating the folder's direct file children. The batch stores both the rename-proof folder ID and a human-readable path snapshot, resolves multi-mount folder IDs by preferring a writable node, and processes the files through a background extraction job and entity-consolidation service subject to admin-configurable size limits. This lets operators run analysis and anonymisation over an existing document folder in one batch operation.

@e2e exclude Backend folder-batch API + FolderExtractionJob (QueuedJob) + EntityConsolidationService + file-system output placement; every scenario asserts an HTTP contract or background-job/service behaviour, not UI rendering. Covered by Newman (/api/anonymization/batch/* contracts) and PHPUnit (job + consolidation).

## Requirements

### Requirement: Folder batch initiation from existing Nextcloud folder
The system SHALL accept either a folder ID (`folderId`, integer) or a folder path (`folderPath`, string) via `POST /api/anonymization/batch/folder` and create a batch from the files already present in that Nextcloud folder. The request MUST provide exactly one of `folderId` or `folderPath` — requests providing neither or both SHALL be rejected with HTTP 400. When `folderId` is provided, the system SHALL resolve the node via `IRootFolder::getUserFolder($userId)->getById($folderId)` and, when multiple nodes are returned (same file ID surfacing through multiple mounts in the user's tree), prefer a node with write permission, falling back to the first readable node. When `folderPath` is provided, the system SHALL resolve the node via `$userFolder->get($folderPath)` (existing behavior). The system SHALL enumerate only direct children of the resolved folder (flat scan, no recursion). Only file nodes SHALL be included; subdirectories SHALL be skipped. The batch SHALL be created with the same state structure as upload-based batches, with each file starting at status "uploaded". The batch SHALL store both `folderId` (canonical, rename-proof) and `folderPath` (human-readable snapshot resolved at batch creation time) regardless of which input was provided. The endpoint SHALL return `batchId`, `folderId`, `folderPath`, `fileCount`, and `files` regardless of which input was provided. Maximum batch size limits (admin-configurable via `filinq_batch_max_files`) SHALL apply.

#### Scenario: Initiate folder analysis by folder path (existing behavior)
- **WHEN** an authenticated user calls `POST /api/anonymization/batch/folder` with `{ "folderPath": "/Documents/WOB-2024" }`
- **THEN** the system resolves the folder via `$userFolder->get("/Documents/WOB-2024")`
- **AND** enumerates all direct file children (skipping subdirectories)
- **AND** creates a batch with each file's fileId, fileName, and status "uploaded"
- **AND** stores both `folderId` (from the resolved node) and `folderPath: "/Documents/WOB-2024"` on the batch
- **AND** returns `{ batchId, folderId, folderPath: "/Documents/WOB-2024", fileCount: 5, files: [...] }`
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByPathHappyPath (phpunit); the batch comes back with its id, source type, folder id and path; the per-file entries and the HTTP route are not asserted there

#### Scenario: Initiate folder analysis by folder ID
- **WHEN** an authenticated user calls `POST /api/anonymization/batch/folder` with `{ "folderId": 12345 }`
- **THEN** the system resolves the folder via `$userFolder->getById(12345)`
- **AND** enumerates all direct file children (skipping subdirectories)
- **AND** creates a batch with each file's fileId, fileName, and status "uploaded"
- **AND** stores both `folderId: 12345` and `folderPath` (resolved snapshot, e.g. "/Documents/WOB-2024") on the batch
- **AND** returns `{ batchId, folderId: 12345, folderPath: "/Documents/WOB-2024", fileCount: 5, files: [...] }`
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdHappyPath (phpunit); the folder is resolved by id and the batch records the id and the path snapshot; the HTTP route is not asserted

#### Scenario: Folder ID resolves to multiple mounts — prefer writable
- **WHEN** a user provides `{ "folderId": 12345 }` and the ID resolves to two nodes: a read-only group folder mount and a writable share mount
- **THEN** the system selects the writable share mount
- **AND** the batch is created successfully
- **AND** the stored `folderPath` reflects the path of the writable mount
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdPrefersWritableMount (phpunit); the writable mount wins and its path is stored

#### Scenario: Folder ID resolves to a single read-only mount
- **WHEN** a user provides `{ "folderId": 12345 }` and the ID resolves to one read-only node
- **THEN** the system selects that node (falling back to readable when no writable node exists)
- **AND** the batch is created successfully
- **AND** the stored `folderPath` reflects the read-only mount's path
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdFallsBackToReadableWhenNoneWritable (phpunit); the read-only node is used and its path is stored

#### Scenario: Neither folderId nor folderPath provided
- **WHEN** a user calls `POST /api/anonymization/batch/folder` with an empty body or neither param
- **THEN** the system returns HTTP 400 with error "Either folderId or folderPath must be provided"
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchRejectsNeitherParam (phpunit); the service refuses with that message and code 400, the controller's HTTP mapping is not asserted

#### Scenario: Both folderId and folderPath provided
- **WHEN** a user calls `POST /api/anonymization/batch/folder` with `{ "folderId": 12345, "folderPath": "/Documents/WOB-2024" }`
- **THEN** the system returns HTTP 400 with error "Provide only one of folderId or folderPath"
- **AND** no batch is created
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchRejectsBothParams (phpunit); the service refuses with that message and nothing is created, the controller's HTTP mapping is not asserted

#### Scenario: Folder ID does not exist or is not accessible
- **WHEN** a user provides a `folderId` that does not resolve to any node in the user's tree (unknown ID, or ID belongs to another user's unshared folder)
- **THEN** the system returns HTTP 404 with error "Folder not found"
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdReturns404WhenIdNotResolvable (phpunit); code 404 with "Folder not found"

#### Scenario: Folder path does not exist
- **WHEN** a user provides a `folderPath` that does not exist in their Nextcloud files
- **THEN** the system returns HTTP 404 with error "Folder not found"
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testFolderPathNotFoundThrows404 (phpunit); code 404 is asserted, the message is not

#### Scenario: ID points to a file, not a folder
- **WHEN** a user provides a `folderId` that resolves to a file node instead of a folder
- **THEN** the system returns HTTP 400 with error "Path is not a folder"
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdReturns400WhenNodeIsFile (phpunit); code 400 with "Path is not a folder"

#### Scenario: Path points to a file, not a folder
- **WHEN** a user provides a `folderPath` that resolves to a file node instead of a folder
- **THEN** the system returns HTTP 400 with error "Path is not a folder"
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testFolderPathIsFileThrows400 (phpunit); code 400 is asserted for a path that resolves to a file

#### Scenario: Folder is empty (by ID)
- **WHEN** a user provides a `folderId` pointing to an empty folder (no files, only subdirectories or nothing)
- **THEN** the system returns HTTP 400 with error "No files found in folder"
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdReturns400WhenFolderEmpty (phpunit); code 400 with "No files found in folder"

#### Scenario: Folder is empty (by path)
- **WHEN** a user provides a `folderPath` pointing to an empty folder (no files, only subdirectories or nothing)
- **THEN** the system returns HTTP 400 with error "No files found in folder"
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testAnEmptyFolderIsRefused (phpunit); code 400 with "No files found in folder" and no batch created

#### Scenario: Folder exceeds maximum batch size (by ID)
- **WHEN** a folder resolved by `folderId` contains more files than the configured maximum (default 100)
- **THEN** the system returns HTTP 400 with error "Folder contains too many files (found: N, maximum: M)"
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testCreateFolderBatchByIdReturns400WhenTooManyFiles (phpunit); code 400 with a "too many files" message; the counts in the message are asserted by the by-path test

#### Scenario: Folder exceeds maximum batch size (by path)
- **WHEN** a folder resolved by `folderPath` contains more files than the configured maximum (default 100)
- **THEN** the system returns HTTP 400 with error "Folder contains too many files (found: N, maximum: M)"
- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testAFolderOverTheLimitIsRefusedWithBothCounts (phpunit); code 400 with "found: 2, maximum: 1" and no batch created

#### Scenario: Folder analysis requires authentication
- **WHEN** an unauthenticated request hits `POST /api/anonymization/batch/folder`
- **THEN** the system returns HTTP 401
- @e2e exclude covered in part by tests/unit/Service/FolderBatchServiceTest.php::testNoUserThrows401 (phpunit); the service refuses a caller without a session with code 401, the route's own authentication middleware is not asserted

### Requirement: Background extraction via QueuedJob
The system SHALL process folder-batch extraction in background work units under the `redaction-at-scale` coordinator (REQ-DDRAS-002), one file at a time, each through `AnonymizationService::extractAndDetectEntities()`. Each file's OR child object SHALL be updated (status "extracted" or "error") before the next file begins, and a pending cancellation (REQ-DDRAS-004) SHALL be honoured between files. When all files have been attempted, the batch status SHALL change to "review". A file failure SHALL NOT abort the batch.

#### Scenario: Background job processes 3 files sequentially
- **WHEN** a folder-batch work unit runs for a batch with 3 files
- **THEN** file 1 is extracted and its status updated to "extracted" before file 2 begins
- **AND** file 2 is extracted and its status updated before file 3 begins
- **AND** after all 3 files are processed, the batch status changes to "review"
- @e2e exclude covered in part by tests/unit/Service/BatchWorkUnitTest.php::testEachFileIsWrittenBeforeTheNextStarts (phpunit); with 3 files the extraction of each file sees the earlier ones already stored as "extracted" (0, 1, 2) and the batch is written after every file; the move to "review" at the end is asserted by testALargeBatchIsProcessedAcrossThreeUnits

#### Scenario: A work unit stops at its file or time budget
- **GIVEN** `filinq.batch.files_per_tick` and `filinq.batch.seconds_per_tick`
- **WHEN** a folder-batch work unit runs
- **THEN** it processes at most `files_per_tick` files and at most `seconds_per_tick` wall seconds, whichever limit is reached first
- **AND** the remaining files wait for a later work unit
- @e2e exclude moved out of the requirement text unchanged; covered by PHPUnit (tests/unit/BackgroundJob/BatchJobCoordinatorTest.php)

#### Scenario: One file fails during background extraction
- **WHEN** extraction fails for file 2 of 3
- **THEN** file 2's status is set to "error" with the error message
- **AND** file 3 is still processed normally: processing continues with the remaining files
- **AND** the batch status still transitions to "review" when all files have been attempted
- @e2e exclude covered in part by tests/unit/Service/BatchExtractionServiceTest.php::testExtractNextRecordsErrorOnExtractionFailure (phpunit); file 2 is set to "error" with its message and the next file stays "uploaded" and can still be extracted; the move to "review" after the last file is asserted by the extraction tests that finish a batch, not here

#### Scenario: Batch state reflects progress during extraction
- **WHEN** the background processing has completed 2 of 5 files
- **THEN** a poll of `GET /api/anonymization/batch/{batchId}/status` shows batchStatus "extracting", 2 files with status "extracted", and 3 files with status "uploaded"
- **AND** progress is reported as 40%
- @e2e exclude covered in part by tests/unit/Service/BatchProgressTest.php::testTheExtractPhaseCountsExtractedFiles (phpunit); a batch of 5 with 2 files done and 3 waiting reports 40 percent; the test counts one extracted and one failed file, and the status endpoint is not asserted

#### Scenario: Extraction spanning multiple work units (REQ-DDRAS-010)
- **GIVEN** a folder batch of 60 files and `files_per_tick = 25`
- **WHEN** the coordinator runs until the batch is done
- **THEN** extraction completes across three work units with per-file state persisted at each file boundary
- AND a cancellation requested between units stops the batch before the next unit starts
- @e2e exclude cron work-unit scheduling not drivable from UI; covered by PHPUnit (tests/unit/BackgroundJob/BatchJobCoordinatorTest.php)

### Requirement: Progressive entity consolidation during extraction
The system SHALL allow polling `GET /api/anonymization/batch/{batchId}/entities` while the batch status is "extracting" (not only "review"). The response SHALL include a `complete` boolean flag (`false` during extraction, `true` when status is "review") and a `filesProcessed` count. The consolidated entity list SHALL reflect all entities from files extracted so far, using the existing `EntityConsolidationService::consolidateEntities()` which already iterates only files with status "extracted". Entity deduplication across files SHALL use exact case-insensitive matching (existing behavior).

#### Scenario: Poll entities after 2 of 5 files extracted
- **WHEN** a user calls `GET /api/anonymization/batch/{batchId}/entities` while extraction is in progress (2 of 5 files done)
- **THEN** the response includes entities consolidated from the 2 extracted files
- **AND** `complete: false` and `filesProcessed: 2`
- @e2e exclude covered in part by tests/unit/Controller/BatchEntitiesPollTest.php::testPollingDuringExtractionIsPartial (phpunit); the response has `complete: false`, `filesProcessed` and the consolidated entity count; the test uses 3 files, not 2 of 5

#### Scenario: Same entity found in multiple files
- **WHEN** "Jan Jansen" is detected in file 1 (confidence 0.85) and file 2 (confidence 0.92)
- **THEN** the consolidated entity list shows one entry for "Jan Jansen" with `fileCount: 2` and `highestConfidence: 0.92`
- @e2e exclude covered in part by tests/unit/Service/EntityConsolidationServiceTest.php::testConsolidateEntitiesMergesAndSurvivesFailingHints (phpunit); one entry per entity with the file count added up and the highest confidence kept; the numbers differ from the scenario

#### Scenario: Poll entities after all files extracted
- **WHEN** all files have been extracted and batch status is "review"
- **THEN** the response includes the full consolidated entity list with `complete: true`
- @e2e exclude covered by tests/unit/Controller/BatchEntitiesPollTest.php::testPollingInReviewIsComplete (phpunit); a batch in "review" returns `complete: true` with the entity list

### Requirement: Anonymized output in source folder
A file anonymized on its own SHALL get its anonymized copy in the same folder as the source file, with the filename suffix `_anonymized` before the file extension (e.g., `report.docx` → `report_anonymized.docx`); this is OpenRegister's `DocumentProcessingHandler::anonymizeDocument()` placement. A folder anonymized from the Folder Analysis view SHALL put its copies where a batch run puts them: in the output subfolder of the source folder, as `batch-anonymization` requires (`<source-folder>/<subfolder>/`, default `anonymised`, with any trailing `_anonymized` dropped from the name). The folder flow anonymises file by file through the single-file endpoint and asks for this with `outputLayout: 'subfolder'`; the originals are never modified.

#### Scenario: Anonymize a file in its source folder
- **WHEN** a file `/Documents/WOB-2024/report.docx` is anonymized on its own
- **THEN** the anonymized copy is saved as `/Documents/WOB-2024/report_anonymized.docx`
- **AND** the original file is not modified

#### Scenario: Anonymize a folder of 3 files
- **WHEN** a folder containing `a.docx`, `b.pdf`, `c.docx` is anonymized from the Folder Analysis view
- **THEN** the folder still contains the 3 originals, unmodified
- **AND** its `anonymised/` subfolder contains `a.docx`, `b.pdf` and `c.docx`, the anonymized copies

### Requirement: Optional recursive folder enumeration (REQ-DDRAS-011)

`POST /api/anonymization/batch/folder` MUST accept an optional boolean
`recursive` parameter (default `false`, the existing flat scan). With
`recursive: true` the system MUST enumerate file nodes depth-first through
all subfolders of the resolved folder, skipping non-file nodes, and MUST
record each file's path relative to the batch root. The applicable batch size cap
(`redaction-at-scale` REQ-DDRAS-008) MUST be enforced against the total
recursive file count before any processing starts.

#### Scenario: Recursive dossier folder becomes one batch

- GIVEN a dossier folder `/Dossiers/Woo-2025-014` with 3 subfolders containing 480 files in total
- WHEN a folder batch is created with `recursive: true`
- THEN the batch contains all 480 files with their relative paths recorded, so the report and review views can show the dossier structure
- AND the batch is routed to the background path (above the synchronous cap)
- @e2e tests/e2e/spec-coverage/redaction-at-scale.spec.ts

#### Scenario: Default remains a flat scan

- GIVEN a folder with 5 direct files and a subfolder containing 10 more
- WHEN a folder batch is created without the `recursive` parameter
- THEN the batch contains only the 5 direct files (existing behaviour)
- @e2e exclude backwards-compatible enumeration contract; covered by PHPUnit (tests/unit/Service/FolderBatchServiceTest.php)

#### Scenario: Recursive count above the background cap is refused

- GIVEN a recursive enumeration totalling 1200 files and a background cap of 1000
- WHEN batch creation is attempted
- THEN the system returns HTTP 400 naming the configured maximum
- AND no batch is created
- @e2e exclude API limit contract; covered by PHPUnit + Newman batch contracts
