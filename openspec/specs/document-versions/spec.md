# document-versions Specification

## Purpose
Defines how Filinq handles the versions of a document. The document detail page lists the Nextcloud file versions and lets a user open, download, restore or compare one. A version can be made final: every write path then refuses to change it, a correction becomes a new version that supersedes it, a consuming app declares which record states make its documents final, and only an administrator can unfreeze one, with a permanent audit mark.

## Requirements

### Requirement: Document detail presents a Versies tab listing Nextcloud file versions

The system SHALL present a `Versies` tab on the `Document detail` surface that lists the Nextcloud
file versions of the document, newest first, each showing at least its timestamp, author, and
size, read via `OCA\Files_Versions\Versions\IVersionManager::getVersionsForFile`. The tab SHALL be
part of the ADR-001 detail tab family and SHALL NOT be a new top-level menu. When `files_versions`
is disabled on the instance the tab SHALL render an informative notice (the localised
`versions-unavailable` message) rather than an error, keeping the information architecture stable.

#### Scenario: Versions are listed newest-first on the detail tab
- GIVEN a document whose underlying Nextcloud file has three prior versions
- WHEN the user opens the `Document detail` `Versies` tab
- THEN the three versions are listed newest-first with timestamp, author, and size
- AND the current version is distinguished from the prior versions

#### Scenario: files_versions disabled shows a notice, not an error
- GIVEN the `files_versions` app is disabled on the instance
- WHEN the user opens the `Versies` tab
- THEN the tab renders an informative "file versions are not available on this instance" notice
- AND the tab remains present in the detail tab family
- @e2e exclude covered in part by tests/unit/Service/DocumentVersionServiceTest.php::testListVersionsGracefulWhenFilesVersionsDisabled (phpunit); the service answers 422 with the reason `versions-unavailable`; the notice text and the tab staying present are front-end behaviour no test here renders

### Requirement: A version can be opened or downloaded

The system SHALL allow a user with read access to the document to open or download any listed
version of the file.

#### Scenario: Download a prior version
- GIVEN the `Versies` tab lists a prior version
- WHEN the user selects "download" on that version row
- THEN the bytes of that specific version are returned to the user

### Requirement: A version can be restored

The system SHALL allow a user with write access to the document to restore a prior version via
`IVersionManager::rollback`. Before restoring, the current state SHALL be preserved as a new
version, and the user SHALL confirm the action. A user without write access SHALL NOT be able to
restore a version.

#### Scenario: Restore a prior version preserves the current state
- GIVEN a user with write access on the `Versies` tab
- WHEN they choose "restore" on a prior version and confirm
- THEN the current state is first saved as a new version
- AND the selected prior version becomes the current file content

#### Scenario: Restore requires write access
@e2e exclude authorization guard, not a UI path; covered by PHPUnit `DocumentVersionServiceTest::testRestoreRejectedForReadOnlyCaller` (a read-only caller is refused and nothing is restored)
- GIVEN a user with only read access to the document
- WHEN a restore is attempted for a version
- THEN the operation is rejected and the file content is unchanged

### Requirement: A version can be handed to the existing comparison flow

The system SHALL let the user compare a listed version with the current version (or with the
previous version) by handing the `fileId` + `versionTimestamp` pair to the existing
`DocumentComparisonService` / `ComparisonController` — reusing the shipped comparison engine, not a
new diff implementation. The compare action SHALL be offered only for text-extractable versions
(as `DocumentComparisonService` already gates), and hidden or disabled otherwise.

#### Scenario: Compare a version with the current document
- GIVEN a text-extractable document with a prior version listed on the `Versies` tab
- WHEN the user selects "compare with current" on that version
- THEN the existing comparison flow is invoked with the version's `fileId` + `versionTimestamp`
- AND a structured diff between the version and the current content is presented

#### Scenario: Compare is not offered for non-extractable versions
- GIVEN a version whose mime type is not text-extractable
- WHEN the version row is rendered
- THEN the "compare" action is hidden or disabled for that row (open/download/restore remain)

### Requirement: Version listing is served by a thin, authorized read endpoint

The system SHALL expose a read endpoint that lists a document's versions by delegating to
`IVersionManager`, guarded per-object so a user can only list versions of a document whose
underlying Nextcloud file they can read. The endpoint SHALL NOT introduce any Filinq-owned
version storage, and SHALL paginate large histories (limit/offset) consistent with Filinq's
other list endpoints.

#### Scenario: Listing is scoped to the caller's file permissions
@e2e exclude authorization guard, no distinct UI surface; covered by PHPUnit `DocumentVersionServiceTest::testListVersionsRejectsUnreadableDocument`
- GIVEN a document whose underlying file the caller cannot read
- WHEN the caller requests that document's version list
- THEN the request is rejected (no versions are disclosed)

#### Scenario: No Filinq-owned version storage is created
@e2e exclude architecture invariant — verified by code review / route + schema inspection, not a UI flow
- WHEN Filinq's schemas and routes are inspected
- THEN no Filinq-owned table, schema, or store persists file versions
- AND versions are read exclusively from Nextcloud `files_versions` via `IVersionManager`

### Requirement: Final is a declared lifecycle state (REQ-FDF-01)

A document version MUST carry a declared lifecycle with `draft` and a
`final` state. Reaching `final` MUST record who made it final,
when, and the reason or the act that did so, and MUST record the file's
checksum at that moment. `final` MUST have exactly one transition out,
`unfreeze` back to `draft`, and that transition MUST be authorised only
for the unfreeze right holders (the `filinq-final-document-admins` group;
OpenRegister always admits `admin`). It is the declared form of REQ-FDF-05
(decision 30 Nov 2026: a guarded transition, no OpenRegister change).

#### Scenario: A besluit becomes final

- GIVEN a draft besluit
- WHEN it is declared final
- THEN its version is `final`, naming the person, the moment, the reason and the file's checksum
- @e2e exclude lifecycle write with no screen of its own; covered by PHPUnit `tests/unit/Service/FinalDocumentServiceTest.php::testFinalisingRecordsWhoWhenWhyAndTheChecksum`

#### Scenario: There is no way back

- GIVEN a final version
- WHEN a caller without the unfreeze right attempts a transition to `draft` through the objects API
- THEN it is refused
- @e2e exclude lifecycle enforcement; covered by PHPUnit `FinalDocumentSchemaTest::testTheOnlyWayOutOfFinalIsTheGuardedUnfreeze` (the lifecycle's only transition out of `final` is the guarded unfreeze) and `FinalDocumentUnfreezeServiceTest::testUnfreezingNeedsTheNamedRight`

### Requirement: Every write path refuses a final version (REQ-FDF-02)

Filinq MUST refuse content changes, meaning-changing metadata changes and
file replacement on a final version, in the service layer every write
path resolves through. The refusal MUST name the version, its state, who
made it final and when. The refusal MUST hold for the API, both editors,
the batch correspondence path, the merge and the anonymisation output.

#### Scenario: The editor refuses, and explains

- GIVEN a final besluit
- WHEN a handler opens it in the editor and tries to save a change
- THEN the save is refused, naming who made it final and when
- @e2e exclude the refusal is the shared service guard both editors call; covered by PHPUnit `tests/unit/Service/FinalDocumentWritePathsTest.php::testBothEditorsRefuseThroughTheSharedGuard` and `tests/unit/Service/FinalDocumentServiceTest.php::testAFinalVersionRefusesAWriteAndSaysWhoFrozeIt`

#### Scenario: The API refuses too

- GIVEN the same document
- WHEN a caller replaces the file through the API
- THEN the request is refused with the same reason
- @e2e exclude multi-path enforcement; covered by PHPUnit `FinalDocumentWritePathsTest::testTheApiRefusesARestoreOfAFinalDocument`, `::testTheMergeAndTheBatchPathRefuseToStoreOverAFinalDocument`, `::testTheAnonymisationOutputRefusesToAppendToAFinalDocument`, `::testTheSigningPathRefusesToWriteOverAFinalDocument` and `FinalDocumentServiceTest::testAFinalVersionRefusesAWriteAndSaysWhoFrozeIt` (the shared reason names who froze it and when)

#### Scenario: A file changed outside the product is reported

- GIVEN a final version whose file is changed on the storage
- WHEN the checksum is next verified
- THEN the mismatch is reported against the version
- @e2e exclude checksum verification with no screen of its own; covered by PHPUnit `tests/unit/Service/FinalDocumentServiceTest.php::testAFileChangedOnTheStorageIsReported` and `::testAnUntouchedFinalFileReportsNoMismatch`

### Requirement: A correction supersedes, it does not overwrite (REQ-FDF-03)

Correcting a final document MUST create a new version referencing the one
it supersedes. The superseded version MUST stay readable and MUST stay
`final`. A reader of either version MUST be able to see the chain.

#### Scenario: A corrected besluit keeps its predecessor

- GIVEN a final besluit with an error
- WHEN a handler issues a correction
- THEN a new version exists referencing the old one, and the old one is still readable and still final
- @e2e exclude correction chain with no screen of its own; covered by PHPUnit `tests/unit/Service/FinalDocumentCorrectionServiceTest.php::testACorrectionSupersedesTheFinalVersion`, `::testTheSupersededVersionStaysFinalAndIsNeverOverwritten` and `::testAReaderOfEitherEndSeesTheChain`

### Requirement: The consuming app declares what makes a document final (REQ-FDF-04)

Filinq MUST store, per record type reference a consuming app declares,
which states make that type's documents final, and MUST apply it when the
state changes. Filinq MUST NOT define the record type vocabulary itself.

#### Scenario: The decision freezes the besluit

- GIVEN a case type declaring that the "besluit genomen" status makes its besluit final
- WHEN the case reaches that status
- THEN the besluit's current version becomes final, naming the transition as the reason
- @e2e exclude state-driven freeze with no screen of its own; covered by PHPUnit `tests/unit/Service/DocumentFinalityRuleServiceTest.php::testTheDeclaredStatusFreezesTheBesluit`

#### Scenario: No declaration, no automatic freeze

- GIVEN a record type with no declaration
- WHEN its state changes
- THEN no document is frozen automatically
- @e2e exclude state-driven freeze with no screen of its own; covered by PHPUnit `tests/unit/Service/DocumentFinalityRuleServiceTest.php::testNoDeclarationMeansNoAutomaticFreeze` and `::testAnUndeclaredStateFreezesNothing`

### Requirement: An administrator may unfreeze, and it is recorded forever (REQ-FDF-05)

An administrator MUST be able to unfreeze a final version. Doing so MUST
write an audit entry naming the person, the moment and the reason, and
MUST mark the document permanently as having been unfrozen. The mark MUST
NOT be removable.

#### Scenario: An unfreeze leaves a scar

- GIVEN a final document an administrator unfreezes with a reason
- WHEN anybody opens it afterwards
- THEN the document shows that it was unfrozen, by whom, when and why

#### Scenario: The mark cannot be cleared

- GIVEN an unfrozen document
- WHEN an administrator attempts to remove the mark
- THEN the attempt is refused
- @e2e exclude immutability of the mark; covered by PHPUnit `FinalDocumentUnfreezeServiceTest::testTheMarkCannotBeCleared`

<!-- Added by whole-collection-integrity-scan (openspec/changes/archive/2026-11-20-whole-collection-integrity-scan). -->

### Requirement: A scan finds missing, changed and orphaned files across the collection (REQ-DIS-01)

Filinq SHALL offer an integrity scan over all its records. The scan SHALL report a record whose file id no longer resolves as `missing`, a final document whose file no longer matches its frozen checksum as `changed`, and an anonymised copy whose source document is gone as `orphaned`. Each finding SHALL name the record, the file id and the kind. The scan SHALL only read: it SHALL NOT delete, move or change any file or record other than its own result. Each run SHALL be stored as an `integrityScan` object with its start time, end time, the number of records checked, the count per kind and the findings.

#### Scenario: A file of a final document was changed on storage

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** a final document whose file was edited outside filinq
- **WHEN** the integrity scan runs
- **THEN** the run lists that document as `changed` and the file is left as it is
- @e2e exclude background scan with no screen of its own; covered by PHPUnit `tests/unit/Service/IntegrityScanServiceTest.php::testEachKindIsFoundAndNamesItsRecord` (changed) and `::testTheScanWritesNothingButItsRun` (the file is left as it is)

#### Scenario: A dossier member was deleted

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** a dossier that lists a file which was deleted from storage
- **WHEN** the integrity scan runs
- **THEN** the run lists the dossier and the file id as `missing`
- @e2e exclude background scan with no screen of its own; covered by PHPUnit `tests/unit/Service/IntegrityScanServiceTest.php::testEachKindIsFoundAndNamesItsRecord` (missing)

#### Scenario: An anonymised copy lost its source

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** an anonymised copy whose source document was deleted
- **WHEN** the integrity scan runs
- **THEN** the run lists the copy as `orphaned`
- @e2e exclude background scan with no screen of its own; covered by PHPUnit `tests/unit/Service/IntegrityScanServiceTest.php::testEachKindIsFoundAndNamesItsRecord` (orphaned)

#### Scenario: A clean collection

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** a collection where every record resolves and every checksum matches
- **WHEN** the integrity scan runs
- **THEN** the run is stored with all three counts at zero
- @e2e exclude background scan with no screen of its own; covered by PHPUnit `tests/unit/Service/IntegrityScanServiceTest.php::testACleanCollectionIsStoredWithZeroCounts`

### Requirement: The scan runs nightly and on demand, and administrators see the result (REQ-DIS-02)

The scan SHALL run nightly as a background job and SHALL be startable by an administrator with `occ filinq:integrity:scan` and with "Nu controleren" in the "Integriteitscontrole" section of the admin page. Starting a scan from the page SHALL be refused for a non-administrator. The section SHALL show the last run's time and its count per kind, and each finding SHALL link to its record. A run with at least one `missing` or `changed` finding SHALL send one Nextcloud notification to the administrators.

#### Scenario: The administrator reads the last result

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** a nightly run that found two missing files
- **WHEN** an administrator opens the Integriteitscontrole section
- **THEN** it shows the time of that run, "2 ontbrekend" and a link per finding

#### Scenario: Only administrators start a scan

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** a signed-in user who is not an administrator
- **WHEN** that user posts to the start-scan endpoint
- **THEN** the answer is 403 and no scan runs
- @e2e exclude authorization guard on an endpoint, no distinct screen; covered by PHPUnit `tests/unit/Controller/SettingsControllerIntegrityScanTest.php::testANonAdministratorCannotStartAScan`

#### Scenario: A run with findings notifies once

@e2e tests/e2e/spec-coverage/whole-collection-integrity-scan.spec.ts
- **GIVEN** a run that finds three changed files
- **WHEN** the run ends
- **THEN** each administrator gets one notification for the run
- @e2e exclude background job notification with no screen of its own; covered by PHPUnit `tests/unit/BackgroundJob/IntegrityScanJobTest.php::testARunWithFindingsNotifiesEachAdministratorOnce`
