# document-register Specification (delta)

## ADDED Requirements

### Requirement: Document-register record schemas carry Archiefwet archive configuration (REQ-DDARE-020)

The document register MUST declare on its record schemas
`correspondence`, `generatedDocument` and `publicationRecord` an `archive`
block in the keys OpenRegister reads, so OR stamps `retention` metadata at
object creation. The `archive` key MUST survive
`ConfigurationService::importFromApp()`, pinned by a unit test; if the
import drops it an OpenRegister issue MUST be filed, the fallback being
manual configuration in OR's schema UI, never a Filinq-side retention
implementation.

#### Scenario: Imported record schemas expose archive configuration

- GIVEN a fresh install after `ConfigurationService::importFromApp()` runs
- WHEN the `correspondence` schema is loaded from OpenRegister
- THEN its `archive` configuration carries `enabled: true`, the `classification` `6.1` (VNG Selectielijst 2020) and `closureField: generatedAt`
- @e2e exclude boot-time register import with no UI surface — covered by PHPUnit import-pin tests (tests/unit/Settings/)

#### Scenario: New correspondence records are stamped

- GIVEN the imported `correspondence` schema with archive configuration
- WHEN a correspondence record is created
- THEN OpenRegister populates its `retention` block from the selectielijst entry the `classificatie` resolves to
- @e2e exclude backend stamping performed by OpenRegister — covered by PHPUnit on created objects

#### Scenario: Each record schema names its category and trigger field

- GIVEN the shipped `correspondence`, `generatedDocument` and `publicationRecord` schemas
- WHEN their `archive` blocks are inspected
- THEN each carries `enabled: true`, a selectielijst `classification` (a placeholder only until selectielijst-manager confirmation, REQ-DDARE-009) and an `afleidingswijze` with its trigger field
- AND the trigger field is `closureField: generatedAt` for `correspondence` and `generatedDocument`, and `bronEigenschap: publicatiedatum` for `publicationRecord`
- AND the keys used are the ones OpenRegister's schema import and calculator read
- @e2e exclude declarative schema configuration with no UI surface; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testTheRecordSchemasCarryAnArchiveBlock, tests/unit/Settings/RecordArchiveConfigurationTest.php::testOpenRegisterReadsTheseKeys)

## MODIFIED Requirements

### Requirement: Correspondence Schema — Full JSON Schema with Archival (REQ-DREG-01)

**Priority:** MUST

The `correspondence` schema tracks individual generated documents and
declares full JSON Schema validation. Its Archiefwet retention is managed
by OpenRegister's records-management stack via the schema's `archive`
configuration (REQ-DDARE-020), and destruction MUST happen exclusively
through an approved vernietigingslijst (REQ-DDARE-004). The schema MUST NOT
declare the `x-openregister-archival` auto-delete annotation
(REQ-DDARE-008).

#### Scenario: Correspondence record validates strictly

- **GIVEN** the correspondence schema has `hardValidation: true`
- **WHEN** a controller writes a record with an unknown field (e.g., `foo: "bar"`)
- **THEN** OR's validator SHALL reject the write with a validation error
- **AND** no record SHALL be persisted
- @e2e exclude backend validation behaviour — covered by PHPUnit (schema validation tests)

#### Scenario: Correspondence archival after 7 years

- **GIVEN** the correspondence schema's `archive` configuration classifies it under VNG Selectielijst 2020 category `6.1` (zakelijke correspondentie) with default term `P5Y`, and the schema declares no `x-openregister-archival` annotation
- **WHEN** OR's archival check runs
- **THEN** correspondence records whose term from the referenced selectielijst entry has passed SHALL be eligible for destruction only by being proposed on a vernietigingslijst
- **AND** OR's hourly annotation sweep SHALL NOT delete them, because that sweep destroys rows without vernietigingslijst approval
- @e2e exclude declarative schema configuration and OR-side destruction check; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testCorrespondenceKeepsItsTermWithoutTheSweep)

#### Scenario: Correspondence destruction requires an approved vernietigingslijst

- **GIVEN** correspondence records older than their retention term (`P5Y`, selectielijst 6.1)
- **WHEN** OpenRegister's destruction check runs
- **THEN** the expired records appear on a vernietigingslijst with status `in_review` instead of being deleted
- **AND** deletion happens only after archivist approval, producing a verklaring van vernietiging
- @e2e exclude destruction pipeline is OR-side — covered by PHPUnit fixture tests on the Archiefbeheer surface; archivist flow covered in tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Generated correspondence lifecycle

- **GIVEN** a correspondence record is created with status `generated`
- **WHEN** the record is queried
- **THEN** the status field SHALL equal `generated` (terminal success state)
- **AND** no further status transitions are expected for individual correspondence records
- @e2e exclude backend data-model property — covered by PHPUnit

### Requirement: Batch Correspondence Job Schema — Lifecycle-Backed Status (REQ-DREG-02)

**Priority:** MUST

The `batchCorrespondenceJob` schema replaces IAppConfig-based batch-job
tracking. Each batch dispatch creates an OR object; the job lifecycle
(pending → processing → success|error → completed) is declared via
`x-openregister-lifecycle`. As an operational log (not an
Archiefwet-controlled record class) it MUST keep annotation-driven cleanup
in the object shape OR HEAD validates, never the legacy bare-string
shape.

#### Scenario: BatchCorrespondenceJob creates an OR object on dispatch

- **GIVEN** `CorrespondenceService::dispatchBatchJob()` is invoked with > 10 recipients
- **WHEN** the job is queued
- **THEN** a `batchCorrespondenceJob` object SHALL be created in the `document` register with status `pending`
- **AND** the OR object UUID SHALL replace the current `$jobId` IAppConfig key
- @e2e exclude backend job dispatch — covered by PHPUnit

#### Scenario: Job lifecycle transitions replace inline status writes

- **GIVEN** `BatchCorrespondenceJob::run()` begins processing
- **WHEN** the job previously wrote `'status' => 'processing'` to IAppConfig
- **THEN** it SHALL invoke the lifecycle transition to `processing` instead
- **AND** the resulting object on the wire SHALL serialize `"status": "processing"` unchanged
- @e2e exclude backend lifecycle behaviour — covered by PHPUnit

#### Scenario: Batch job archival after 1 year

- **GIVEN** `x-openregister-archival` `{"retention": {"default": "P1Y"}}` is declared on batchCorrespondenceJob
- **WHEN** OR's archival job runs
- **THEN** batch job records older than 1 year SHALL be removed by auto-cleanup, without a vernietigingslijst
- **AND** this is allowed because batchCorrespondenceJob is a processing log, not an Archiefwet-controlled record class
- @e2e exclude backend annotation + sweep behaviour; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testEveryRemainingAnnotationHasTheObjectShape)

#### Scenario: Batch job auto-cleanup after 1 year uses the validated annotation shape

- **GIVEN** the `batchCorrespondenceJob` schema declares `x-openregister-archival` as `{"retention": {"default": "P1Y"}}`
- **WHEN** the schema is saved and OR's archival sweep runs
- **THEN** the annotation passes OR's `ArchivalAnnotationValidator`
- **AND** job records older than 1 year are deleted by the sweep with an audit-trail entry
- @e2e exclude backend annotation + sweep behaviour — covered by PHPUnit register-lint and OR's own sweep suite

#### Scenario: Batch completed notification fires on lifecycle transition

- **GIVEN** `x-openregister-notifications.batchCompleted` is keyed on `complete` transition
- **WHEN** the job transitions to `completed`
- **THEN** the notification SHALL fire automatically to the `initiatedBy` user
- **AND** no direct `notificationManager->notify()` call SHALL exist in `BatchCorrespondenceJob`
- @e2e exclude backend notification dialect — covered by PHPUnit

#### Scenario: Error count is a calculation, not an ad-hoc write

- **GIVEN** `batchCorrespondenceJob` carries `x-openregister-calculations.errorRate`
- **WHEN** the job finishes
- **THEN** the `errorRate` derived field SHALL be computed from `errorCount / recipientCount`
- **AND** service code SHALL NOT compute this value directly
- @e2e exclude backend calculation dialect — covered by PHPUnit

#### Scenario: A bare-string annotation is refused on schema save

- **GIVEN** a schema declaring `x-openregister-archival` with a legacy bare-string `retention` value
- **WHEN** the schema is saved to OpenRegister
- **THEN** OR's `ArchivalAnnotationValidator` SHALL refuse it with a 422
- **AND** the shipped `batchCorrespondenceJob` annotation SHALL therefore be `"x-openregister-archival": {"retention": {"default": "P1Y"}}`
- @e2e exclude OR-side save validation; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testEveryRemainingAnnotationHasTheObjectShape)
