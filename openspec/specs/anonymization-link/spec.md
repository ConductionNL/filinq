---
status: done
---

# anonymization-link Specification

## Purpose

Records the mapping between a source Nextcloud file and its anonymised counterpart through an `anonymizationLink` schema in the `filinq` register. Each successful run persists the source and anonymised file IDs, names, paths, output format, replacement count, and operator, with both file IDs made facetable so links can be looked up in either direction via the OpenRegister search API. This provides a queryable, idempotent record of which documents have been anonymised and into what.

## Requirements

### Requirement: AnonymizationLink Schema — Data Model (REQ-ALINK-01)

The `filinq` register SHALL contain an `anonymizationLink` schema that records the mapping between a source NC file and its anonymised counterpart. The schema SHALL declare full `required`, `properties`, and `hardValidation: true` per OR Adoption Decision 3 (document-register spec). `sourceFileId` and `anonymizedFileId` are required fields and SHALL be declared `facetable: true` to enable OR search API faceted filtering in both directions.

| Field | Type | Required | Facetable | Description |
|-------|------|----------|-----------|-------------|
| sourceFileId | integer | Yes | Yes | NC file ID of the original (unanonymised) document — idempotency key |
| sourceFileName | string | No | No | Filename of the source document |
| sourceFilePath | string | No | No | Full path of the source document within Nextcloud |
| anonymizedFileId | integer | Yes | Yes | NC file ID of the anonymised output — reverse-lookup key |
| anonymizedFileName | string | No | No | Filename of the anonymised output |
| anonymizedFilePath | string | No | No | Full path of the anonymised output within Nextcloud |
| outputFormat | string (enum: pdf/docx/odt/txt/html) | No | No | Output format used |
| status | string (enum: anonymized) | No | No | Outcome of the run. This change records only successful runs, so the value is always `anonymized`; failed runs are not persisted as link records. |
| replacementCount | integer | No | No | Number of entity replacements applied |
| runCount | integer | No | No | How many times this source file has been anonymised |
| anonymizedAt | string (date-time) | No | No | ISO 8601 timestamp of the anonymisation run |
| anonymizedBy | string (maxLength 64) | No | No | Nextcloud user ID of the operator who triggered the run |

#### Scenario: Schema passes strict validation

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** an `anonymizationLink` object is written without `sourceFileId`
- **THEN** OR's validator SHALL reject the write with a validation error
- **AND** no record SHALL be persisted

#### Scenario: Both ID fields are facetable

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** the `anonymizationLink` schema is imported via `SettingsInitializer`
- **THEN** both `sourceFileId` and `anonymizedFileId` SHALL have `"facetable": true` in the persisted schema
- **AND** an OR search with `sourceFileId = <value>` SHALL return matching records
- **AND** an OR search with `anonymizedFileId = <value>` SHALL return matching records

#### Scenario: Register version bump triggers re-import

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** `SettingsInitializer::initialize()` runs after the `anonymizationLink` schema is added
- **THEN** it SHALL detect `info.version "5.3.0" > stored "5.2.0"` via `version_compare`
- **AND** it SHALL call `ConfigurationService::importFromApp()` to persist the updated config
- **AND** the `anonymizationLink` schema SHALL be available in the `filinq` register

### Requirement: Idempotent UPSERT on Successful Anonymisation (REQ-ALINK-02)

After a successful anonymisation run (after `$resultInfo` is built), `AnonymizationService::anonymizeDocument` SHALL call a private method `recordAnonymizationLink` that performs an idempotent UPSERT keyed on `sourceFileId`.

- On **first run**: `searchObjects` finds no existing record → `saveObject` creates a new record with `runCount: 1`.
- On **subsequent run**: `searchObjects` finds an existing record → the `@self` is preserved and `saveObject` updates the record; `runCount` is incremented by 1, `anonymizedFileId`, `anonymizedFileName`, `anonymizedFilePath`, `anonymizedAt`, and `replacementCount` are overwritten with the new run's values.

The method SHALL use `OCA\OpenRegister\Service\ObjectService` retrieved via `getOpenRegisterService()`. The UPSERT SHALL be best-effort: any exception is caught, logged at `warning` level, and does NOT abort or modify the anonymisation HTTP response.

`recordAnonymizationLink` SHALL be invoked ONLY on the success path — i.e. only when an anonymised file was produced and `anonymizedFileId` is known. Runs that fail (whether they throw or return a failure-status result without throwing) SHALL NOT create or update a link record. Consequently every persisted record carries `status: "anonymized"` and a valid `anonymizedFileId`, which is why `anonymizedFileId` can remain `required` under `hardValidation: true`.

#### Scenario: First anonymisation creates a new link record

<!-- @e2e exclude covered by tests/unit/Service/AnonymizationLinkServiceTest.php::testRecordAnonymizationLinkCreatesNewRecord (phpunit) — a service rule with no rendered surface; the test asserts that with no existing record saveObject receives runCount 1 and sourceFileId 42 and the saved id comes back as anonymizationLinkId (the lookup goes through the slug-based search, not searchObjects with an array query) -->

- **GIVEN** no `anonymizationLink` record exists with `sourceFileId = 42`
- **WHEN** `anonymizeDocument` completes successfully for file 42
- **THEN** `recordAnonymizationLink` SHALL call `objectService->searchObjects` with `['@self' => ['register' => 'document', 'schema' => 'anonymizationLink'], 'sourceFileId' => 42]`
- **AND** finding no result it SHALL call `objectService->saveObject` with `runCount: 1` and `sourceFileId: 42`
- **AND** `$resultInfo` SHALL contain an `anonymizationLinkId` key with the saved object's id

#### Scenario: Re-anonymisation updates existing record and increments runCount

<!-- @e2e exclude covered by tests/unit/Service/AnonymizationLinkServiceTest.php::testRecordAnonymizationLinkUpdatesExistingRecord + tests/unit/Service/AnonymizationLinkServiceTest.php::testALinkOfAnotherFileIsNotUpdated (phpunit) — a service rule with no rendered surface; the tests assert the existing @self is kept, runCount goes 1 to 2 and anonymizedFileId, file name, path and replacementCount follow the new run -->

- **GIVEN** an `anonymizationLink` record exists for `sourceFileId = 42` with `runCount: 1`
- **WHEN** `anonymizeDocument` completes successfully for file 42 a second time
- **THEN** `recordAnonymizationLink` SHALL find the existing record via `searchObjects`
- **AND** it SHALL preserve the existing `@self` in the object passed to `saveObject`
- **AND** the saved record SHALL have `runCount: 2`
- **AND** `anonymizedFileId`, `anonymizedFileName`, `anonymizedFilePath`, `anonymizedAt`, `replacementCount` SHALL reflect the new run's values

#### Scenario: Link failure is non-fatal

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** `objectService->saveObject` throws an exception
- **WHEN** `anonymizeDocument` is called
- **THEN** the exception SHALL be caught inside `recordAnonymizationLink`
- **AND** a warning SHALL be logged
- **AND** the `anonymizeDocument` return value SHALL NOT contain an `anonymizationLinkId` key
- **AND** the HTTP response status and all other result fields SHALL be unchanged

#### Scenario: Link is NOT written at analysis time

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** `extractAndDetectEntities` is called for file 42
- **WHEN** it completes successfully
- **THEN** no `anonymizationLink` record SHALL be created or updated in OR
- **AND** `recordAnonymizationLink` SHALL NOT be called

#### Scenario: Link is NOT written for a failed run

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** an anonymisation run for file 42 fails (throws, or returns a failure-status result)
- **WHEN** `anonymizeDocument` handles that outcome
- **THEN** no `anonymizationLink` record SHALL be created or updated in OR
- **AND** `$resultInfo` SHALL NOT contain an `anonymizationLinkId` key

### Requirement: Bidirectional Lookup via OR Search API (REQ-ALINK-03)

The `anonymizationLink` schema SHALL support two query directions via OR's standard search API, enabled by the `facetable: true` declarations on `sourceFileId` and `anonymizedFileId`.

**Forward query** (source → anonymised): retrieve the anonymised file for a given source file.

```
GET /api/objects?register=filinq&schema=anonymizationLink&sourceFileId=<NC_FILE_ID>
```

**Reverse query** (anonymised → source): retrieve the source file for a given anonymised file.

```
GET /api/objects?register=filinq&schema=anonymizationLink&anonymizedFileId=<NC_FILE_ID>
```

#### Scenario: Forward lookup resolves anonymised file for a source

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** an `anonymizationLink` record exists with `sourceFileId: 42` and `anonymizedFileId: 99`
- **WHEN** the OR search API is queried with `register=filinq&schema=anonymizationLink&sourceFileId=42`
- **THEN** the response SHALL contain the link record
- **AND** `anonymizedFileId` SHALL equal `99`

#### Scenario: Reverse lookup resolves source for an anonymised file

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** an `anonymizationLink` record exists with `sourceFileId: 42` and `anonymizedFileId: 99`
- **WHEN** the OR search API is queried with `register=filinq&schema=anonymizationLink&anonymizedFileId=99`
- **THEN** the response SHALL contain the link record
- **AND** `sourceFileId` SHALL equal `42`

#### Scenario: Lookup returns empty when no link exists

<!-- @e2e exclude covered by tests/unit/Service/Redaction/AnonymizationLinkReaderTest.php::testALookupWithoutALinkIsEmptyAndQuiet (phpunit) — a register read with no rendered surface; the test asserts the search is filtered on sourceFileId 777 (and anonymizedFileId 777), answers no rows, and the reader returns no link without logging an error -->

- **GIVEN** no `anonymizationLink` record exists for `sourceFileId: 777`
- **WHEN** the OR search API is queried with `sourceFileId=777`
- **THEN** the response SHALL return an empty results array

### Requirement: Unit Test Coverage for UPSERT Logic (REQ-ALINK-04)

Per ADR-009, the `recordAnonymizationLink` logic SHALL have unit test coverage of at least 75%. Tests SHALL follow the `tests/unit/Service/` pattern and mock `OCA\OpenRegister\Service\ObjectService` using PHPUnit MockObject.

#### Scenario: Test covers the found→update path (runCount incremented)

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **WHEN** `searchObjects` mock returns an existing record with `runCount: 1`
- **THEN** the test SHALL assert that `saveObject` is called with an object containing `runCount: 2`
- **AND** the test SHALL assert that `anonymizedFileId` in the saved object reflects the new run

#### Scenario: Test covers the not-found→create path

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **WHEN** `searchObjects` mock returns an empty array
- **THEN** the test SHALL assert that `saveObject` is called with an object containing `runCount: 1`
- **AND** the test SHALL assert that `sourceFileId` in the saved object matches the input file ID

#### Scenario: Test covers the best-effort failure path

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **WHEN** `saveObject` mock throws a `RuntimeException`
- **THEN** the test SHALL assert that `anonymizeDocument` does NOT throw
- **AND** the test SHALL assert that the returned `$resultInfo` does NOT contain `anonymizationLinkId`

### Requirement: An erasure is a request about a person, with a ground (REQ-EPR-01)

Filinq MUST carry a `subjectErasureRequest` naming the subject by the
identifiers the instance holds, the legal ground, the requester and a
lifecycle with progress. The erasure MUST be declared as its own
`x-openregister-processing` activity with its purpose, legal ground, data
categories and retention.

#### Scenario: A request is a record, not a button

- GIVEN an operator acting on a data subject's erasure request
- WHEN they open the request
- THEN the subject, the ground and the requester are recorded before anything is previewed
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testTheRequestIsARecordBeforeAnythingIsLookedUp`

#### Scenario: The activity is declared

- GIVEN the register descriptor after this change
- WHEN the processing activity export is produced
- THEN subject erasure appears with its purpose, its ground and its retention
- @e2e exclude the export is a descriptor read; covered by the processing-activity PHPUnit test

### Requirement: Nothing is touched before a preview is read (REQ-EPR-02)

Filinq MUST produce a preview before any content is written, listing
every document the subject appears in, the occurrence count per document,
which documents carry a final current version, which are under an
obligation, and which cannot be processed and why. The preview MUST be
capped, and MUST state both the cap and the full count. Every occurrence
MUST be reviewable, and MUST be excludable with a reason before the job
runs.

#### Scenario: The operator sees the blast radius first

- GIVEN a subject appearing in eighty documents
- WHEN the preview is produced
- THEN each document is listed with its occurrence count, its version state and any obligation on it
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testThePreviewShowsTheBlastRadiusAndWritesNothing` and `tests/unit/Service/SubjectErasure/SubjectErasurePreviewTest.php::testEachDocumentIsListedWithWhatAnOperatorNeeds`

#### Scenario: A common surname is not erased wholesale

- GIVEN occurrences matched on a name that also belongs to somebody else
- WHEN the operator reviews the preview
- THEN they exclude those occurrences with a reason, and the job does not touch them
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testAnExcludedOccurrenceIsLeftAndNeedsAReason` and `tests/unit/Service/SubjectErasure/SubjectErasureDocumentStepTest.php::testExclusionsLeaveTheDocumentUntouchedAndUnaudited`

#### Scenario: The cap is stated, not hidden

- GIVEN a subject appearing in more documents than the preview cap
- WHEN the preview is produced
- THEN it states the cap and the full count
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasurePreviewTest.php::testACappedPreviewSaysSoAndSaysHowManyThereReallyAre` and `::testAShortPreviewIsNotReportedAsTruncated`

### Requirement: The records stay while the person goes (REQ-EPR-03)

The job MUST replace the subject's occurrences through the existing
anonymisation path, document by document, with progress on the request,
and MUST be resumable. Where a document's current version is final, the
job MUST write a new version referencing the one it supersedes, then
erase the superseded version's content while keeping its version record.
No document record MUST be deleted by the erasure.

#### Scenario: The zaak survives the erasure

- GIVEN a case whose documents name the subject
- WHEN the erasure runs
- THEN every document record still exists, and the subject's name is in none of their content
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testTheRecordsStayWhileThePersonGoes`

#### Scenario: A final besluit is superseded, not edited

- GIVEN a besluit whose current version is final
- WHEN the erasure reaches it
- THEN a new version carries the anonymised content, references the superseded one, and the superseded version record remains
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testAFinalBesluitIsSupersededNotEdited` and `tests/unit/Service/SubjectErasure/SubjectErasureDocumentStepTest.php::testAFinalVersionGetsANewVersion`

#### Scenario: A run that stops says where

- GIVEN a job interrupted halfway
- WHEN it is resumed
- THEN it continues from where it stopped and the request's progress reflects what completed
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testAStoppedRunSaysWhereAndResumes` and `tests/unit/Service/SubjectErasure/SubjectErasureJobTest.php::testItResumesAtTheLastDocumentRatherThanAfterIt`

### Requirement: An obligation refuses, and the refusal is a decision (REQ-EPR-04)

A document under a retention obligation, a publication prohibition or a
legal hold MUST NOT be erased. It MUST be listed with the obligation
named and the person who must decide. Any reversible-pseudonymisation
mapping entries for the subject MUST be destroyed, and the destruction
MUST be recorded.

#### Scenario: A legal hold wins

- GIVEN a document under a legal hold
- WHEN the erasure runs
- THEN the document is untouched and is listed with the hold named
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureRunTest.php::testALegalHoldWins` and `tests/unit/Service/SubjectErasure/SubjectErasureDocumentStepTest.php::testAHeldDocumentIsRefusedAndAudited`

#### Scenario: The way back is closed

- GIVEN a subject whose earlier pseudonymisation left an encrypted mapping
- WHEN the erasure runs
- THEN the mapping entries for that subject are destroyed and the destruction is recorded
- @e2e exclude mapping destruction; covered by PHPUnit against the mapping store

### Requirement: The act is certified (REQ-EPR-05)

Filinq MUST write an `erasureCertificate` recording which documents were
erased, how many occurrences each, when, by whom, on which ground, what
was refused and why, and which already-published copies need
republishing. The certificate MUST carry its own retention and MUST
outlive the erasure.

#### Scenario: The data subject can be told what happened

- GIVEN a completed erasure
- WHEN the certificate is read
- THEN it names the documents, the counts, the moment, the actor and the ground
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureCertifierTest.php::testTheCertificateNamesWhatWasErasedAndWhatWasRefused`

#### Scenario: The archivist can see the records stayed

- GIVEN the same certificate
- WHEN an archivist reads it
- THEN it shows that no document record was deleted, and which documents were refused and why
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureCertifierTest.php::testTheCertificateNamesWhatWasErasedAndWhatWasRefused` (no document record deleted, the refusals with their reasons) and `tests/unit/Service/SubjectErasure/SubjectErasureRulesTest.php::testTheCertificateCarriesTheRefusals`

#### Scenario: Published copies are named for republication

- GIVEN a subject appearing in two already-published documents
- WHEN the erasure completes
- THEN the certificate lists both as needing republication
- @e2e exclude an erasure job with no screen of its own; covered by PHPUnit `tests/unit/Service/SubjectErasure/SubjectErasureCertifierTest.php::testAnErasedDocumentStillPublishedNeedsRepublishing`
