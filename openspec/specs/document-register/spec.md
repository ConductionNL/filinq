---
status: implementing
or_adoption_change: docudesk-adopt-or-abstractions
---

# Document Register

## Purpose

Defines the data model for the document-domain schemas that Filinq uses to store correspondence audit logs and huisstijl configuration. These schemas live in the consolidated `filinq` register — the former `document` register was folded into it, so `register=filinq` is the only correct binding. The `report`, `template`, and `entity` schemas originally present in `document_register.json` have been migrated to their authoritative homes: report objects are now OR File Attachments enriched with `x-openregister-calculations` annotations; the `template` schema is likewise carried by the `filinq` register. Three document-domain schemas remain active: `correspondence`, `huisstijl`, and `batchCorrespondenceJob`.

A document that arrives or leaves is registered: a direction, a
registration date, a unit, and a number from a sequence scoped to that
unit and that year. An outbound registration discharges the inbound one
it answers, and a number that never became a registration is accounted
for. Parity register row 4.26, rating `no`, entered under decision D1.

The register also holds a governed **document** object and a **documentType**
classification vocabulary, so documents are queryable OpenRegister objects with
business metadata, lifecycle-governed status, confidentiality, archival retention
and relations to cases and objects; the starter document types name their VNG
Selectielijst 2020 category (REQ-DREG-D02 to REQ-DREG-D05).

## OR Adoption decisions (from docudesk-adopt-or-abstractions)

- **Decision 3**: Schema validation is now mandatory. All document-domain schemas in the `filinq` register declare full `required`, `properties`, and `hardValidation: true`. The previous `properties: []` / `hardValidation: false` shape is removed.
- **Decision 2**: Archival annotation per schema. `correspondence` carries `x-openregister-archival.retention: P7Y` (Archiefwet selectielijst cat. 3.2). `batchCorrespondenceJob` carries `P1Y` (operational log, cat. 1.2).
- **Decision 1**: Lifecycle annotation backs all status fields. `batchCorrespondenceJob` declares `x-openregister-lifecycle` replacing the IAppConfig-backed status writes in `BatchCorrespondenceJob.php`. The wire status values (pending/processing/success/error/completed) are unchanged (Decision 5).

## Requirements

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
- @e2e exclude backend validation behaviour: covered by PHPUnit (schema validation tests)

#### Scenario: Correspondence archival after 7 years

- **GIVEN** the correspondence schema's `archive` configuration classifies it under VNG Selectielijst 2020 category `6.1` (zakelijke correspondentie) with default term `P5Y`, and the schema declares no `x-openregister-archival` annotation
- **WHEN** OR's archival check runs
- **THEN** correspondence records whose term from the referenced selectielijst entry has passed SHALL be eligible for destruction only by being proposed on a vernietigingslijst
- **AND** OR's hourly annotation sweep SHALL NOT delete them, because that sweep destroys rows without vernietigingslijst approval
- @e2e exclude declarative schema configuration and OR-side destruction check; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testCorrespondenceKeepsItsTermWithoutTheSweep)

#### Scenario: Correspondence destruction requires an approved vernietigingslijst

<!-- @e2e exclude covered by tests/unit/Settings/RecordArchiveConfigurationTest.php::testCorrespondenceKeepsItsTermWithoutTheSweep (phpunit) — the destruction check and the vernietigingslijst run in OpenRegister, so Filinq can prove only its configuration: the test asserts correspondence carries the P5Y term with nominatie vernietigen and no `x-openregister-archival` sweep annotation, which is what sends its expired records to a list instead of deleting them -->

- **GIVEN** correspondence records older than their retention term (`P5Y`, selectielijst 6.1)
- **WHEN** OpenRegister's destruction check runs
- **THEN** the expired records appear on a vernietigingslijst with status `in_review` instead of being deleted
- **AND** deletion happens only after archivist approval, producing a verklaring van vernietiging

#### Scenario: Generated correspondence lifecycle

- **GIVEN** a correspondence record is created with status `generated`
- **WHEN** the record is queried
- **THEN** the status field SHALL equal `generated` (terminal success state)
- **AND** no further status transitions are expected for individual correspondence records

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
- @e2e exclude backend job dispatch: covered by PHPUnit

#### Scenario: Job lifecycle transitions replace inline status writes

- **GIVEN** `BatchCorrespondenceJob::run()` begins processing
- **WHEN** the job previously wrote `'status' => 'processing'` to IAppConfig
- **THEN** it SHALL invoke the lifecycle transition to `processing` instead
- **AND** the resulting object on the wire SHALL serialize `"status": "processing"` unchanged
- @e2e exclude backend lifecycle behaviour: covered by PHPUnit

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
- @e2e exclude backend annotation + sweep behaviour: covered by PHPUnit register-lint and OR's own sweep suite

#### Scenario: Batch completed notification fires on lifecycle transition

- **GIVEN** `x-openregister-notifications.batchCompleted` is keyed on `complete` transition
- **WHEN** the job transitions to `completed`
- **THEN** the notification SHALL fire automatically to the `initiatedBy` user
- **AND** no direct `notificationManager->notify()` call SHALL exist in `BatchCorrespondenceJob`
- @e2e exclude backend notification dialect: covered by PHPUnit

#### Scenario: Error count is a calculation, not an ad-hoc write

- **GIVEN** `batchCorrespondenceJob` carries `x-openregister-calculations.errorRate`
- **WHEN** the job finishes
- **THEN** the `errorRate` derived field SHALL be computed from `errorCount / recipientCount`
- **AND** service code SHALL NOT compute this value directly
- @e2e exclude backend calculation dialect: covered by PHPUnit

#### Scenario: A bare-string annotation is refused on schema save

- **GIVEN** a schema declaring `x-openregister-archival` with a legacy bare-string `retention` value
- **WHEN** the schema is saved to OpenRegister
- **THEN** OR's `ArchivalAnnotationValidator` SHALL refuse it with a 422
- **AND** the shipped `batchCorrespondenceJob` annotation SHALL therefore be `"x-openregister-archival": {"retention": {"default": "P1Y"}}`
- @e2e exclude OR-side save validation; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testEveryRemainingAnnotationHasTheObjectShape)

### Requirement: Huisstijl Schema — Validation Enabled (REQ-DREG-03)

**Priority:** MUST

The `huisstijl` schema stores organisation house-style configuration. Validation MUST be enabled to prevent malformed logo data or colour codes from reaching PDF generation.

#### Scenario: Malformed huisstijl write is rejected

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- **GIVEN** the `huisstijl` schema declares `hardValidation: true`
- **WHEN** a controller writes a huisstijl record with an invalid colour code or unknown field
- **THEN** OR's validator SHALL reject the write
- **AND** no archival annotation applies because huisstijl is configuration, not a record

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DREG-020 | Huisstijl schema has `hardValidation: true` | MUST | Implementing |
| DREG-021 | No archival annotation — huisstijl is configuration, not a record | MUST | Implementing |

### Requirement: Report Schema Migrated to OR File Attachments (REQ-DREG-04)

**Priority:** MUST

The original `report` schema (previously in `document_register.json`) is replaced by OR File Attachment metadata. Calculated fields (anonymization-confidence, OCR-confidence, risk-score, entity-density, redaction-coverage) are declared via `x-openregister-calculations` on the file-attachment extension in `filinq_register.json`.

#### Scenario: Report data lives on OR file attachment

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** a document has been analysed
- **WHEN** analysis results are persisted
- **THEN** the results SHALL be stored as properties on the OR file attachment object
- **AND** the ad-hoc `properties: []` report schema SHALL no longer exist

#### Scenario: Risk level is a calculation, not an ad-hoc write

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** `x-openregister-calculations.riskLevel` is declared on the file-attachment extension
- **WHEN** entity detection completes
- **THEN** `riskLevel` SHALL be derived from the calculation expression (`entityCount → riskScore → riskLevel`)
- **AND** `AnonymizationService` SHALL NOT write `riskLevel` directly

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DREG-030 | Report data migrated to OR File Attachment properties | MUST | Apply-phase |
| DREG-031 | `x-openregister-calculations` declares `riskScore`, `riskLevel`, `anonymizationConfidence`, `entityDensity`, `redactionCoverage` | MUST | Implementing |
| DREG-032 | `document_register.json` with `properties: []` schemas removed after migration | MUST | Apply-phase |
| DREG-033 | OR file-attachment extension PR raised if schema is upstream | SHOULD | Apply-phase |

### Requirement: Multi-tenancy and i18n (P2) (REQ-DREG-05)

When the Phase 2 prerequisites ship, document-register reads SHALL be scoped to the current tenant via `useTenantContext()` and the API SHALL respect the `Accept-Language` header for translatable fields.

**Priority:** Should (Phase 2 — gated on nc-vue shipping multi-tenancy-context + OR shipping i18n-source-of-truth)

#### Scenario: Tenant scope from composable

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** nc-vue `multi-tenancy-context` composable is available
- **WHEN** a filinq frontend store needs the current tenant
- **THEN** it SHALL read from `useTenantContext()`, not from user/route state
- **AND** document-register reads SHALL be scoped to the current tenant

#### Scenario: i18n-aware reads on correspondence

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- **GIVEN** a client sends `Accept-Language: nl-NL`
- **WHEN** the response includes a translatable field declared in i18n-source-of-truth
- **THEN** the field SHALL return the Dutch translation

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DREG-040 | Tenant-scoped reads via `useTenantContext()` | SHOULD | P2-gated |
| DREG-041 | i18n-aware API respects `Accept-Language` header | SHOULD | P2-gated |

### Requirement: AnonymizationLink Schema in Document Register (REQ-DREG-ALINK-01)

The `filinq` register SHALL include the `anonymizationLink` schema. The schema SHALL declare full `required`, `properties`, and `hardValidation: true` per OR Adoption Decision 3. The schema SHALL carry `x-openregister-archival` with `retention: P7Y` aligned with the anonymisation audit-trail obligation under GDPR Art. 5(2) (accountability principle). The `x-openregister-archival.category` SHALL be shipped as an explicit placeholder (e.g. `"TODO: confirm Archiefwet 1995 selectielijst category with selectielijst manager"`) — the precise selectielijst classification is to be confirmed by the organisation's selectielijst manager before this change is archived.

#### Scenario: Schema present in document register after version bump

<!-- @e2e exclude covered by tests/unit/Settings/AnonymizationLinkSchemaTest.php::testTheLinkIsOnTheRegisterWithSevenYearsOfRetention (phpunit) — the import is OpenRegister's; the test asserts the shipped register lists anonymizationLink in the filinq register's schemas, which is what the import exposes -->

- **WHEN** `SettingsInitializer::initialize()` runs against a fresh installation with `info.version "5.3.0"`
- **THEN** the `filinq` register SHALL expose `anonymizationLink` in its `schemas` array
- **AND** `objectService->getSchemas(register: 'filinq')` SHALL include `anonymizationLink`

#### Scenario: AnonymizationLink archival after 7 years

<!-- @e2e exclude covered by tests/unit/Settings/AnonymizationLinkSchemaTest.php::testTheLinkIsOnTheRegisterWithSevenYearsOfRetention (phpunit) — the retention is a register declaration that OpenRegister's archival job acts on; the test asserts the anonymizationLink schema declares x-openregister-archival with a P7Y default retention and the destroy action, and is listed on the filinq register -->

- **GIVEN** `x-openregister-archival.retention: P7Y` is declared on the `anonymizationLink` schema
- **WHEN** OR's archival background job runs
- **THEN** `anonymizationLink` records older than 7 years SHALL be eligible for archival
- **AND** this traces to GDPR Art. 5(2) accountability (selectielijst category placeholder pending sign-off)

#### Scenario: Document register version is 5.3.0 after config update

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** the current stored `configuration_version` is `5.2.0`
- **WHEN** `SettingsInitializer::initialize()` detects `info.version "5.3.0"`
- **THEN** `version_compare("5.3.0", "5.2.0", ">")` SHALL return `true`
- **AND** `ConfigurationService::importFromApp()` SHALL be called once
- **AND** the stored `configuration_version` SHALL be updated to `5.3.0`

### Requirement: LegalHoldCase Schema in Document Register (REQ-DDEDL-020)

The document register MUST include the `legalHoldCase` schema with full
`required`, `properties` and `hardValidation: true` (OR Adoption
Decision 3): `name`, `holdType` (`litigation` | `audit` | `woo-appeal` |
`other`), `reason` (required), `caseReference`, `custodian`,
`scopeDocuments[]`, `scopeDossiers[]`, `status` (lifecycle
`active → released`, canonical `initial: active`), `placedBy`, `placedAt`,
`releasedBy`, `releasedAt`, `releaseReason`, `notifiedOwners[]`. The schema
MUST carry `archive` configuration with `defaultNominatie: bewaren` (hold
cases are permanent records) and MUST NOT declare `x-openregister-archival`
(a hold register must never be auto-deleted). The register version MUST be
bumped for boot import.

#### Scenario: Schema present after version bump

- GIVEN a fresh installation after `ConfigurationService::importFromApp()` runs
- WHEN the document register's schemas are listed via `objectService->getSchemas(register: 'document')`
- THEN `legalHoldCase` is included with `hardValidation: true` and the declared lifecycle
- @e2e exclude boot-time register import with no UI surface: covered by PHPUnit register-import assertions (tests/unit/Settings/)

#### Scenario: Hold cases are bewaren records

- GIVEN the shipped `legalHoldCase` schema definition
- WHEN its archive configuration and annotations are inspected after import
- THEN it declares `defaultNominatie: bewaren` and no `x-openregister-archival` annotation
- AND its objects are never eligible for OpenRegister's destruction scan
- @e2e exclude declarative register-content rule: covered by a PHPUnit register-lint test

### Requirement: Document Detail Renders Integration Leaf Tabs

The document/report detail surface SHALL render the contacts, activity, and shares integration
leaf tabs/widgets for the document object via the integration registry
(`IntegrationRegistry::getEnabled()`), when the corresponding NC apps / leaves are enabled. No
bespoke per-document sidebar-tab or widget system SHALL be introduced for these capabilities.

#### Scenario: Contacts, activity, and shares tabs appear on the document record

@e2e tests/e2e/workflows/document-detail-leaf-widgets.spec.ts

- GIVEN a document/report record open on its detail page
- AND NC Contacts, the activity leaf, and NC sharing are available
- WHEN the detail page renders
- THEN the contacts leaf tab (role-grouped person chips) SHALL be present
- AND the activity leaf tab/widget SHALL be present
- AND the shares leaf tab/widget SHALL be present
- AND all three SHALL be sourced from the integration registry, not from an app-local tab system

#### Scenario: A leaf is hidden when its app is absent

@e2e tests/e2e/workflows/document-detail-leaf-widgets.spec.ts

- GIVEN a document/report record whose host instance does not have NC Contacts installed
- WHEN the detail page renders
- THEN the contacts leaf tab SHALL NOT be present
- AND the page SHALL render the remaining enabled leaf tabs without error

#### Scenario: In-app document surfaces are untouched

@e2e exclude the app-owned anonymisation review surface only opens once a document has
been through a real detection run, which this suite cannot provision without a detector;
the leaf section is mounted BELOW that surface and touches none of its markup, which
`git diff` shows and no browser assertion would add to.

- GIVEN the document detail page with its app-owned `Anonimisatie`, `Redactie`, and
  `Handtekeningen` tabs
- WHEN the leaf tabs are added
- THEN the app-owned tabs SHALL remain present and unchanged
- AND no leaf SHALL replace Filinq's in-app PDF/letter, eIDAS signing, or anonymisation surfaces

### Requirement: Every file on a case is readable as one flat list (REQ-CDF-01)

Filinq MUST offer a list of every file on every document record of a
given object, carrying the record each file belongs to as a column. The
list MUST page and filter. It MUST be offered as a leaf per ADR-066 so a
consuming app places it beside, not instead of, the record view. That leaf
is `filinq-documents` (decision 128, Ruben, 9 Oct 2026): it renders the list
in plain markup, because the leaves bundle loads on other apps' pages and
carries no component library.

#### Scenario: The jurist finds the attachment

- GIVEN a case with twelve document records holding thirty files
- WHEN the handler opens the flat file list
- THEN all thirty files are listed, each naming the record it belongs to

#### Scenario: Both views stay available

- GIVEN a consuming app placing the record list and the flat list
- WHEN a user switches between them
- THEN both read the same document records and neither replaces the other

### Requirement: A domain folder is created and kept in step (REQ-CDF-02)

Filinq MUST create the file folder for a unit or case domain when the
domain is created, and MUST reconcile the folder's group access whenever
the domain's declared groups change. A nightly job MUST reconcile and MUST
report both the drift it corrected and the drift it could not. Every
correction MUST be in the nightly report and the log. A folder MUST be able to
be pinned out of reconciliation with a recorded reason.

#### Scenario: A new domain gets its folder

<!-- @e2e exclude covered by tests/unit/Service/DomainFolderServiceTest.php::testAMissingFolderIsMade and ::testAGroupAddedToTheDomainGainsAccess, and tests/unit/Service/DomainFolderReconcilerTest.php::testTheFolderIsMadeBeforeItsAccessIsReconciled (phpunit) — folder creation and group access are service rules on the Nextcloud folder API with no rendered surface; the tests assert the missing folder is made at the domain's path, each declared group is granted, and the folder is made before its access is reconciled -->

- GIVEN a new case domain with two groups
- WHEN it is created
- THEN its folder exists with those two groups' permissions

#### Scenario: A member leaves and the folder follows

<!-- @e2e exclude covered by tests/unit/Service/DomainFolderServiceTest.php::testAGroupRemovedFromTheDomainLosesAccess and tests/unit/Service/DomainFolderReconcilerTest.php::testReportsBothHalvesOfTheNight (phpunit) — group reconciliation is a service rule on the Nextcloud folder API with no rendered surface; the tests assert a group the domain no longer declares is revoked and named in the outcome, and that the night's report carries the correction -->

- GIVEN a domain whose declared groups no longer include a group that still has access to the folder
- WHEN the folder is reconciled
- THEN that group loses access, and the outcome names it as revoked

The reconciliation works on the groups a domain declares, not on individual
members: a member who leaves a declared group loses access through Nextcloud's
own group membership. Filinq writes no audit record of its own for a
correction; the nightly report and the log carry it.

#### Scenario: Drift that cannot be corrected is reported

- GIVEN a folder on a mount that refuses a permission change
- WHEN the nightly job runs
- THEN it reports the folder, the permission and the reason, and does not claim success
- @e2e exclude the nightly job's report; covered by PHPUnit with a mount stub that refuses

### Requirement: An upload obeys an administered policy (REQ-CDF-03)

Filinq MUST carry an `uploadPolicy` declaring allowed extensions, allowed
media types, a maximum size and whether an unknown type is refused. The
policy MUST be enforced server-side on every write path, including the
leaf, the API and the intake channels. The media type MUST be read from
the file's bytes and not from its name.

#### Scenario: An executable is refused


- GIVEN a policy allowing PDF, ODT and DOCX
- WHEN a user uploads an executable renamed to `bijlage.pdf`
- THEN the upload is refused, naming the detected type

#### Scenario: The same refusal on every path

- GIVEN the same policy
- WHEN the file arrives through the API and through an intake channel
- THEN both are refused with the same message
- @e2e exclude multi-path enforcement; covered by PHPUnit across the write paths

#### Scenario: Too large is too large

<!-- @e2e exclude covered by tests/unit/Service/UploadPolicyServiceTest.php::testAFileOverTheMaximumIsRefused and tests/unit/Service/FileUploadServiceUploadTest.php::testAPolicyRefusalStopsBeforeStorage (phpunit) — the ceiling is a service rule checked on the bytes before any storage call; the tests assert the refusal names the sizes and that no storage is touched, and the first goes red when the size check is removed -->

- GIVEN a policy with a maximum of 200 MB
- WHEN a 400 MB file is uploaded
- THEN it is refused before the bytes are stored

### Requirement: One document record serves several domains (REQ-CDF-04)

A document record MUST carry `domains[]` rather than one owning domain.
Access MUST be the union of what those domains allow, evaluated by
OpenRegister. Unlinking the last domain MUST keep the record, owned by
its creator.

#### Scenario: One advies, three zaaktypen

- GIVEN an advies linked to three case domains
- WHEN a handler in each domain opens it
- THEN all three read one record with one version history

#### Scenario: An unlinked document is not deleted

<!-- @e2e exclude covered by tests/unit/Service/DocumentUnlinkScenarioTest.php::testAnUnlinkedDocumentStaysAndIsInItsCreatorsList (phpunit) — unlinking is a service rule over the register; the test removes the only domain over a stateful register stub, asserts the record is still stored with its creator and is the one record in that creator's documents list, and goes red when the creator filter of the list is broken -->

- GIVEN a document record linked to one domain
- WHEN that link is removed
- THEN the record still exists, owned by its creator, and appears in their documents list

### Requirement: A person sees their own documents, and nothing rots (REQ-CDF-05)

Filinq MUST offer a list of the document records a person created. A
nightly job MUST remove upload fragments older than a declared age and
MUST log the count and the bytes removed.

#### Scenario: My documents

- GIVEN a user who created nine document records
- WHEN they open their documents list
- THEN those nine are listed as records, not as files in a folder

#### Scenario: The reaper reports

- GIVEN eleven upload fragments older than the declared age
- WHEN the nightly job runs
- THEN they are removed and the count and the bytes are logged
- @e2e exclude nightly job; covered by PHPUnit with seeded fragments

### Requirement: An external store is validated before it is used (REQ-CDF-06)

When the case folder lives on a storage Nextcloud mounts, filinq MUST
validate on setup that the mount supports what the upload policy and the
folder reconciliation need, and MUST name the parts it cannot enforce.
Desktop editing and resumable upload MUST be verified against the case
folder and MUST NOT be reimplemented in filinq.

#### Scenario: A mount that cannot do permissions

- GIVEN an external mount that does not support per-group permissions
- WHEN it is configured as the store for a domain
- THEN setup names the reconciliation requirement it cannot meet, before any document is stored
- @e2e exclude the validation is reached from the setup path, which needs a probe over a real mount; covered by PHPUnit on ExternalMountValidator with a probe that refuses and a probe that cannot answer

#### Scenario: Word on the desktop, through the sync client

<!-- @e2e exclude the Nextcloud desktop client provides this and filinq has no code for it: the client syncs the case folder, and the document record's version history is OpenRegister's. Nothing in filinq's lib/ or src/ handles a desktop save -->

- GIVEN a case document in the case folder
- WHEN a handler edits it in the desktop application and saves
- THEN the change syncs back to the case folder and the document record's version history records it

### Requirement: Each document type declares its required metadata as a register schema (REQ-DREG-06)

Each kind of document filinq stores MUST be a schema in the filinq register
(`lib/Settings/filinq_register.json`) that lists the metadata the kind must
carry in its `required` list and constrains each property's type and
format. OpenRegister MUST refuse an object that lacks a required property.
An administrator MUST be able to change a document type's metadata with
OpenRegister's schema editor; filinq MUST NOT carry a schema editor of its
own.

#### Scenario: A document without its required metadata is refused

- GIVEN the `correspondence` schema requires a recipient
- WHEN a correspondence object without a recipient is saved
- THEN OpenRegister refuses it and names the missing property
- @e2e exclude schema validation; covered by PHPUnit against the register import

#### Scenario: An administrator adds a metadata field

- GIVEN an administrator opens the filinq register in OpenRegister
- WHEN they add a required property to a document type's schema
- THEN new objects of that type must carry it
- @e2e exclude OpenRegister's schema editor is tested in OpenRegister

### Requirement: A file in an object's folder is read through the object that owns it

The flat file list and the case bundle MUST resolve a file in the reader's
own Files there, and a file in an OpenRegister object's folder only when the
reader may read the object that owns the file, as OpenRegister's object read
rule answers it. The file MUST NOT be opened before that check admits the
reader. A file neither in the reader's Files nor admitted by its object MUST be
left out of the list.

#### Scenario: A dossier's document on the case's list

<!-- @e2e exclude covered by tests/unit/Service/FlatFileListServiceTest.php::testAFileInTheFolderOfAReadableObjectIsListed (phpunit) — the flat list is a service read; the reader has no file in their own Files, the object's read rule admits them, and the test asserts the file is listed with the uuid of its document record -->

- GIVEN a case whose document record points at a file in a dossier's folder
- AND a reader who may read that dossier but has no share on the file
- WHEN the reader opens the case's flat file list
- THEN the file is listed, naming its record

#### Scenario: An object the reader may not read

<!-- @e2e exclude covered by tests/unit/Service/ReadableFileResolverTest.php::testAnObjectsFileTheReaderMayNotReadIsNeverOpened (phpunit) — the resolver both the flat list and the case bundle read files through is a service rule; the test asserts a file under an object the reader may not read resolves to null and is never opened, so both leave it out -->

- GIVEN a document record pointing at a file in the folder of an object the reader may not read
- WHEN the reader opens the flat file list or builds the case bundle
- THEN the file is left out
- AND the file is not opened

#### Scenario: Without OpenRegister

<!-- @e2e exclude covered by tests/unit/Service/ReadableFileResolverTest.php::testWithoutOpenRegisterTheReadersOwnFileIsStillListed and ::testWithoutOpenRegisterOnlyTheReadersOwnFilesCount (phpunit) — with OpenRegister unavailable the resolver the flat list reads through answers the reader's own file and leaves an object's file out unopened; the first goes red when the own-Files lookup is skipped -->

- GIVEN OpenRegister is not installed
- WHEN the reader opens the flat file list
- THEN only files in the reader's own Files are listed

### Requirement: The flat file list sorts on any column (REQ-SCR-005)

The flat list of every file on a case MUST let the user sort on each of its columns, ascending and descending, and MUST keep the chosen order while the user stays on the case.

Rows: `wk-case-list` (filinq matrix)

#### Scenario: Sorting by date

<!-- @e2e exclude covered by tests/vitest/documentRowSort.spec.js::sorts on date newest first, then oldest first when chosen again (vitest) — the sort logic is asserted without a browser; the test asserts choosing the date column puts the newest file first and choosing it again puts the oldest first -->

- GIVEN a case whose flat file list holds thirty files
- WHEN the handler sorts on the date column
- THEN the newest file is first
- AND sorting on it again puts the oldest first

### Requirement: My documents also lists what waits for me (REQ-SCR-006)

Beside the documents a person created, filinq MUST offer a list of the documents that wait for that person: a pending signature, an intake document assigned to them, and a document due for review that they own.

Rows: `wk-mine` (filinq matrix)

#### Scenario: Three kinds of waiting work

- GIVEN a user with one pending signature, one assigned intake document and one document due for review
- WHEN they open My documents and choose Waiting for me
- THEN all three are listed, each saying why it waits

### Requirement: Every action on a document is in its audit trail (REQ-SCR-007)

A document detail MUST show an audit trail of every action on the document, with the actor and the moment: registered, changed, new version, downloaded, shared, signed, anonymised, made final and published. The trail MUST be read from the OpenRegister audit trail, and filinq MUST NOT keep a second store.

Rows: `rec-audit` (filinq matrix)

#### Scenario: The trail of a besluit

<!-- @e2e exclude covered by tests/unit/Service/Audit/DocumentActionAuditTest.php::testTheTrailReadsInTimeOrder (phpunit) — the trail is a service read that the audit controller serves as it is; the test asserts a registered, signed and downloaded document's three actions come back in time order, each with its actor and moment -->

- GIVEN a besluit that was registered, signed and downloaded
- WHEN the handler opens its audit trail
- THEN the three actions are listed in time order, each with its actor and moment

### Requirement: MdtoSupplement Schema in Document Register (REQ-DDTMM-020)

The document register MUST include the `mdtoSupplement` schema with full
`required`, `properties` and `hardValidation: true` (OR Adoption Decision
3), holding the fields of REQ-DDTMM-002. It MUST NOT duplicate a
retention-owned core attribute, and MUST NOT carry the
`x-openregister-archival` annotation: a supplement lives as long as its
record and goes with it through the vernietigingslijst path, never by its
own sweep. The register version MUST be bumped.

#### Scenario: Schema present after version bump (mdtoSupplement Schema in Document Register)

- GIVEN a fresh installation after `ConfigurationService::importFromApp()` runs
- WHEN the document register's schemas are listed via `objectService->getSchemas(register: 'document')`
- THEN `mdtoSupplement` is included with `hardValidation: true`
- @e2e exclude boot-time register import with no UI surface: covered by PHPUnit register-import assertions (tests/unit/Settings/)

#### Scenario: Supplement carries no retention-owned attribute

- GIVEN the shipped `mdtoSupplement` schema definition
- WHEN its properties are checked against the retention-owned core attribute names
- THEN none of waardering/bewaartermijn/archiefactiedatum/archiefstatus/classificatie appears as a schema property
- AND the schema declares no `x-openregister-archival` annotation
- @e2e exclude declarative register-content rule: covered by a PHPUnit register-lint test

### Requirement: A registered document carries a direction, a unit and a number (REQ-DIO-01)

Filinq MUST offer a registration entry for a document, carrying the
direction (`inbound` or `outbound`, with no third value: a document that
never left the building is not registered here at all), the registration date,
the organisational unit, the document it registers, and a registration
number. The number MUST be rendered by OpenRegister's generated
identifier annotation from a sequence named for the unit, with the year
in the format and a yearly reset. Filinq MUST NOT implement a counter of
its own. The number MUST be refused on update once it is set.

#### Scenario: The first outgoing letter of the year

- GIVEN a unit with no registrations in the current year
- WHEN a handler registers an outgoing besluit for that unit
- THEN the entry carries direction `outbound`, the unit, today's date and the first number of the year for that unit

#### Scenario: Two units do not share a counter

<!-- @e2e exclude covered by tests/unit/Settings/DocumentRegistrationSchemaTest.php::testEachUnitHasItsOwnSeriesPerYear (phpunit) — the numbering is an OpenRegister sequence declaration with no UI surface; the test asserts the sequence is partitioned by unit, so each unit counts from its own first number -->

- GIVEN two units each registering a document on the same day
- WHEN both registrations are written
- THEN each carries the first number of its own sequence, and neither number appears in the other unit's series

#### Scenario: The number is set once

- GIVEN a registration entry with a number
- WHEN a caller updates the entry with a different number through the objects API
- THEN the update is refused and the stored number is unchanged
- @e2e exclude write guard on the objects API; covered by PHPUnit

#### Scenario: A new year starts a new series

<!-- @e2e exclude covered by tests/unit/Settings/DocumentRegistrationSchemaTest.php::testEachUnitHasItsOwnSeriesPerYear (phpunit) — the numbering is an OpenRegister sequence declaration with no UI surface; the test asserts the registration number is drawn from a sequence that resets each year, so the first document of a year restarts the position -->

- GIVEN a unit whose last registration was in the previous year
- WHEN the first document of the new year is registered
- THEN its number carries the new year and the sequence position starts again

#### Scenario: Registration refuses rather than numbering by hand

- GIVEN an instance whose register declares no generated identifier for the registration number
- WHEN a document is registered
- THEN the registration is refused, naming the missing sequence, and no entry is written
- @e2e exclude configuration failure path; covered by PHPUnit with an unannotated schema

### Requirement: An outbound registration discharges the inbound one it answers (REQ-DIO-02)

An outbound registration MUST be able to name an inbound registration it
answers. The inbound entry MUST then read as discharged, carrying the
date of the first discharge and every outbound number that answered it.
The discharge MUST be read from the link rather than written as a status
on the inbound entry. Filinq MUST offer the undischarged inbound entries
of a unit as a list, and MUST offer that list as a leaf per ADR-066.

#### Scenario: A reply discharges the request

- GIVEN a registered incoming aanvraag
- WHEN the outgoing besluit is registered naming that inbound registration
- THEN the inbound entry reads as discharged on today's date, naming the outbound number

#### Scenario: Two replies to one request

@e2e exclude covered by tests/unit/Service/PostRegisterReaderTest.php::testTwoRepliesAreBothListedAgainstTheRequest (phpunit)

- GIVEN an inbound entry already discharged by a herstelverzoek
- WHEN the decision is registered against the same inbound entry
- THEN both outbound numbers are listed against it and the discharge date is still the first one

#### Scenario: What is still open

<!-- @e2e exclude covered by tests/unit/Service/PostRegisterReaderTest.php::testTheOpenPostListHoldsTheUndischargedEntriesOldestFirst (phpunit) — the open post list is a service read with no rendered surface; the test asserts a unit's list holds exactly the undischarged inbound entries, oldest first, and drops the discharged one -->

- GIVEN a unit with inbound entries, some discharged and some not
- WHEN the open post list for that unit is read
- THEN it holds exactly the undischarged entries, oldest first

### Requirement: A number that never became a registration is accounted for (REQ-DIO-03)

When a sequence value is allocated and the registration it was allocated
for is not written, filinq MUST record the allocated number as withdrawn,
with the reason and the moment. A reader of a unit's series MUST find
every number in it, and a number carrying no document MUST say why. The
spec does not claim the sequence itself never skips: OpenRegister's
generator is gap tolerant and never reuses a value after a rollback.

#### Scenario: A failed registration leaves an explanation, not a hole

<!-- @e2e exclude covered by tests/unit/Service/PostRegisterReaderTest.php::testTheSeriesIsOrderedAndCarriesEveryWithdrawal (phpunit) — the series read is a service rule with no rendered surface; the test asserts a withdrawn allocation stays in the series with its reason and moment, and ::testAHalfRecordedWithdrawalIsReportedIncomplete asserts a withdrawal missing either is reported incomplete -->

- GIVEN a registration that takes a number and then fails on validation
- WHEN the unit's series is read
- THEN the allocated number is present as withdrawn, naming the reason and the moment

#### Scenario: The series reads end to end

<!-- @e2e exclude covered by tests/unit/Service/PostRegisterReaderTest.php::testTheSeriesIsOrderedAndCarriesEveryWithdrawal (phpunit) — the series read is a service rule with no rendered surface; the test asserts registrations and a withdrawn allocation come back ordered by number with the withdrawal and its reason on the withdrawn one, and that an unnumbered entry is not in the series -->

- GIVEN a unit with registrations and one withdrawn allocation
- WHEN the series is read from the first number to the last
- THEN no number is absent, and each is either a registration or a withdrawal with a reason

#### Scenario: A withdrawal is not reused

- GIVEN a withdrawn number
- WHEN the next document of that unit is registered
- THEN it takes the following number and never the withdrawn one
- @e2e exclude sequence behaviour; covered by PHPUnit against the generated identifier annotation

### Requirement: Correspondence Is A Mail Link Target With Create-From-Email

The `correspondence` schema SHALL declare `configuration.linkedTypes` containing `"mail"`
and a `configuration.mailObjectTemplate` field map, so that a produced letter's related
NC Mail traffic can be linked to the correspondence record, and an inbound case email can
create a correspondence record with the subject pre-filling `caseReference` context.
Every key in the `mailObjectTemplate` map SHALL name a real `correspondence` property.
Creation from email SHALL create the register record only — it SHALL NOT trigger
generation, rendering, or any send.

#### Scenario: Inbound case mail becomes a correspondence record

<!-- @e2e exclude covered by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testTheSixSchemasDeclareTheirLeaves, ::testEveryMailTemplateKeyIsAPropertyOfItsSchema and ::testNoMailTemplateAdvancesARecord (phpunit) — the create-from-email action itself is OpenRegister's leaf; this repository owns the declaration, and the tests assert that correspondence links mail, that every template key is a real correspondence property and that no template key sets status or generatedAt, so the action can only seed a record and never generate or send -->

- GIVEN an inbound email about case "Z-2026-114" in NC Mail
- WHEN the caseworker uses the create-from-email action targeting `correspondence`
- THEN a correspondence record SHALL be created with the mapped fields pre-filled
- AND no document SHALL be generated and no message SHALL be sent by the action

#### Scenario: Linking mail leaves the audit record intact

- GIVEN an existing correspondence record with `status` "generated"
- WHEN a related NC Mail message is linked to it from the Mail sidebar
- THEN the message SHALL appear on the record's leaf surface
- AND `status`, `templateId`, `generatedAt`, and `generatedBy` SHALL be unchanged
- @e2e exclude the leaves are configuration only and the linking itself is OpenRegister's Mail sidebar: covered by PHPUnit (tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testTheLeavesTouchNoAuditOrReviewField asserts a correspondence hosts the mail leaf and no create-from-email template maps a value onto status, templateId, generatedAt or generatedBy)

### Requirement: Pipeline File Outputs Surface Through The Files Leaf

The `generatedDocument` and `dossier` schemas SHALL declare
`configuration.linkedTypes` containing `"files"`, so the standard files leaf renders on
their detail surfaces and the pipeline's outputs (the `fileId`/`filePath` a generation
produced; a dossier's source and produced files) are reachable through the leaf rather
than through bespoke file widgets. The leaf SHALL be a linking/visibility surface: it
SHALL NOT become a second write path for `fileId`/`filePath`, and Filinq's in-app
generation, anonymisation, and signing pipeline surfaces SHALL remain untouched.

#### Scenario: A generated document's file is reachable from its record

- GIVEN a `generatedDocument` with `status` "completed" and a `fileId`
- WHEN the caseworker opens the record's detail surface
- THEN the files leaf SHALL be rendered with the produced file linked
- AND opening the file SHALL go through NC Files under normal file ACLs

#### Scenario: Dossier files are linked on the dossier record

- GIVEN a dossier with linked source documents
- WHEN the dossier detail surface renders
- THEN the files leaf SHALL be present and list the linked files
- AND the app-owned dossier surfaces SHALL remain present and unchanged

### Requirement: Dossier Follow-Ups Use The Deck Leaf

The `dossier` schema SHALL declare `configuration.linkedTypes` containing `"deck"`, so
dossier-level publication follow-up work is tracked as linked Deck cards through the leaf
instead of an app-local task system. Card state SHALL NOT drive any dossier field.

#### Scenario: Follow-up card on a dossier

- GIVEN a dossier awaiting its periodic `checkedOn` review
- WHEN a review card is created via the deck leaf
- THEN the card SHALL be linked to the dossier and visible on its leaf surface
- AND `bases` and `checkedOn` SHALL be unchanged until a human edits them in-app
- @e2e exclude the leaves are configuration only and the card is created by OpenRegister's deck leaf: covered by PHPUnit (tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testTheLeavesTouchNoAuditOrReviewField asserts a dossier hosts the deck leaf and nothing writes bases or checkedOn)

### Requirement: Leaf Declarations Are Configuration-Only And Import Cleanly

This delta SHALL change only `configuration` blocks (`linkedTypes`,
`mailObjectTemplate`) on the named schemas in `lib/Settings/filinq_register.json`
(with an `info.version` bump so existing installs re-import). No schema property, no
`required` list, and no other schema SHALL be touched, and the register SHALL import
into OpenRegister with zero configuration-validation errors.

#### Scenario: Register imports cleanly with the leaf declarations


- GIVEN the updated `filinq_register.json`
- WHEN it is imported into OpenRegister
- THEN `linkedTypes` and `mailObjectTemplate` validation SHALL pass with zero errors
- AND every schema not named by this delta SHALL be byte-identical to before

### Requirement: Governed document object schema (REQ-DREG-D01)

The document register MUST declare a `managedDocument` schema in
`lib/Settings/filinq_register.json` under `components.schemas`, aligned to the
VNG DRC *EnkelvoudigInformatieObject*, with `hardValidation: true` and
`configuration.objectNameField: "title"`.

The schema slug is `managedDocument`, not `document`: schema slugs are global
on a shared OpenRegister and `document` is declared by dossiq and opencatalogi
(the same holds for `managedDocumentType` and dossiq's `documentType`).

The schema MUST carry business metadata (`title` required, `identifier`,
`description`, `author`, `language`, `format`, `creationDate`, `receiptDate`,
`sendDate`), a `status` property governed by an `x-openregister-lifecycle`
state machine over the states `concept` → `in_bewerking` → `ter_vaststelling`
→ `definitief` → `gearchiveerd`, a `confidentiality` enum
(`openbaar`|`intern`|`vertrouwelijk`|`geheim`, default `intern`), a
`documentType` reference, a `retentionClass` reference, and relation arrays
`relatedCases` (`$ref: "case"`, `x-external-register: "procest"`) and
`relatedObjects`.

The schema MUST declare its retention in an `archive` block (default term
`P10Y`, default nomination `vernietigen`, counted from `creationDate`) that is
overridable per object via `retentionClass`. It MUST NOT carry an
`x-openregister-archival` annotation.

The document body MUST bind through OpenRegister's native `@self.folder` /
File Attachment contract; the change MUST NOT add a Filinq document upload
endpoint.

#### Scenario: Create and govern a document

<!-- @e2e exclude covered by tests/unit/Settings/DocumentRegisterSchemaTest.php::testTheDocumentFieldsFollowTheInformationObject, ::testTheLifecycleIsOneOpenRegisterAccepts and ::testRetentionIsDeclaredAndTypesAreUnique (phpunit) — the governance is register configuration that OpenRegister enforces, with no filinq surface; the tests assert the schema requires `title`, starts `status` at `concept` with every transition between enum states, and declares its retention in the `archive` block -->

- **GIVEN** the document register is imported with the `managedDocument` schema
- **WHEN** a client POSTs a document to `/api/objects/managedDocument` with `title`,
  `documentType` and `confidentiality`
- **THEN** the object is created with `status` at the lifecycle initial state
  and its name renders as `title`
- **AND** transitioning `status` follows the `x-openregister-lifecycle`
  machine (illegal transitions are rejected)
- **AND** the retention declared in the schema's `archive` block applies unless
  `retentionClass` overrides it.

### Requirement: Document type classification vocabulary (REQ-DREG-D02)

The document register MUST declare a `managedDocumentType` schema in
`filinq_register.json` under `components.schemas`, aligned to the VNG ZTC
*InformatieObjectType*, with `hardValidation: true`. It MUST carry `name`
(required, name field), `description`, `identifier` (unique business key),
`category`, `retentionPeriod` (ISO-8601 duration), `selectielijstCategory`
(Archiefwet 1995 reference), a default `confidentiality`, and an `active`
boolean (default true).

A `managedDocument.documentType` value MUST reference a `managedDocumentType` object by slug
or UUID; the reference is resolved at read time and is NOT enforced by an
internal JSON-Schema `$ref` at register-import.

#### Scenario: Classify a document by type

<!-- @e2e exclude covered by tests/unit/Settings/DocumentRegisterSchemaTest.php::testTheCanonicalTypesAreSeeded + tests/unit/Settings/DocumentRegisterSchemaTest.php::testTheSampleDocumentsAreClassifiedAndRelated (phpunit) — the type reference is register content with no UI surface; the tests assert each sample document names a seeded type and that type carries its retention period and selectielijst category -->

- **GIVEN** a seeded `managedDocumentType` `besluit` with `retentionPeriod: P7Y`
- **WHEN** a `managedDocument` is created with `documentType: "besluit"`
- **THEN** the reference resolves on read to the `besluit` type object
- **AND** the type's `retentionPeriod` and `selectielijstCategory` are
  available to consumers for retention decisions.

### Requirement: Seeded canonical document types and sample documents (REQ-DREG-D03)

The document register MUST seed, under `components.objects`, a canonical Dutch
government `managedDocumentType` starter set (at minimum `brief`, `besluit`, `rapport`,
`factuur`, `contract`, `notulen`, `beleidsstuk`), each with a realistic
`retentionPeriod`, and 3–5 realistic `managedDocument` objects that reference the
seeded types with distinct `status` and `confidentiality` values.

#### Scenario: Seed data present after import

<!-- @e2e exclude covered by tests/unit/Settings/DocumentRegisterSchemaTest.php::testTheCanonicalTypesAreSeeded + tests/unit/Settings/DocumentRegisterSchemaTest.php::testTheSampleDocumentsAreClassifiedAndRelated (phpunit) — boot-time register import with no UI surface; the tests assert the register file seeds the canonical document types and the sample documents that name them -->

- **GIVEN** a clean Filinq install or an upgrade
- **WHEN** `SettingsInitializer::initialize()` imports the register
- **THEN** the canonical `managedDocumentType` set and the sample `managedDocument` objects
  exist and are queryable via the generic object routes.

### Requirement: Selectielijst placeholders resolved before production (REQ-DREG-D04)

Any `selectielijstCategory` seeded as a `TODO-*` placeholder MUST be replaced
with a real VNG selectielijst category (records-appraisal sign-off) before the
change is applied/done. A seed-lint unit test MUST FAIL while any `TODO-`
category remains.

#### Scenario: Gate blocks placeholder categories

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** a seeded `managedDocumentType` still carries `selectielijstCategory:
  "TODO-brief"`
- **WHEN** the seed-lint test runs
- **THEN** it fails, blocking apply/done until real categories are supplied.

### Requirement: Idempotent register re-import on version bump (REQ-DREG-D05)

Adding the two schemas MUST include a bump of the `document` register's
`info.version` so `ConfigurationService::importFromApp()` re-imports the
configuration idempotently on upgrade. An import-roundtrip test MUST pin that
the imported `managedDocument` schema retains `hardValidation`, its
`x-openregister-lifecycle` block, its `x-openregister-archival` block, and
`configuration.objectNameField`. If the import path drops any key, an
OpenRegister issue MUST be filed rather than a Filinq-side workaround added.

#### Scenario: Upgrade re-imports without duplication

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** an existing install with the pre-change register
- **WHEN** the app upgrades to the bumped `info.version`
- **THEN** the two new schemas and their seeds are imported once (upsert by
  slug), with lifecycle/archival/config keys intact and no duplicate objects.

### Requirement: Documents relate to cases and objects (REQ-DREG-D06)

The `managedDocument` schema MUST support relating a document to one or more cases
(`relatedCases`) and arbitrary objects (`relatedObjects`) via string slug/UUID
arrays, enabling "attach this document to that case/object" and "list all
documents of type X" queries through OpenRegister's generic object search
without a bespoke Filinq endpoint.

#### Scenario: Attach a document to a case

- **GIVEN** a `managedDocument` object and a Procest `case`
- **WHEN** the document's `relatedCases` includes the case slug/UUID
- **THEN** a consumer can query documents by related case and resolve the
  reference at read time.
- @e2e exclude the document carries the reference and OpenRegister resolves it at read time: covered by PHPUnit (tests/unit/Settings/DocumentRegisterSchemaTest.php::testTheDocumentFieldsFollowTheInformationObject asserts managedDocument has relatedCases as a list of references into the procest register)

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
- @e2e exclude boot-time register import with no UI surface: covered by PHPUnit import-pin tests (tests/unit/Settings/)

#### Scenario: New correspondence records are stamped

- GIVEN the imported `correspondence` schema with archive configuration
- WHEN a correspondence record is created
- THEN OpenRegister populates its `retention` block from the selectielijst entry the `classificatie` resolves to
- @e2e exclude backend stamping performed by OpenRegister: covered by PHPUnit on created objects

#### Scenario: Each record schema names its category and trigger field

- GIVEN the shipped `correspondence`, `generatedDocument` and `publicationRecord` schemas
- WHEN their `archive` blocks are inspected
- THEN each carries `enabled: true`, a selectielijst `classification` (a placeholder only until selectielijst-manager confirmation, REQ-DDARE-009) and an `afleidingswijze` with its trigger field
- AND the trigger field is `closureField: generatedAt` for `correspondence` and `generatedDocument`, and `bronEigenschap: publicatiedatum` for `publicationRecord`
- AND the keys used are the ones OpenRegister's schema import and calculator read
- @e2e exclude declarative schema configuration with no UI surface; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testTheRecordSchemasCarryAnArchiveBlock, tests/unit/Settings/RecordArchiveConfigurationTest.php::testOpenRegisterReadsTheseKeys)

## Data Model

### batchCorrespondenceJob Schema Fields

| Field | Type | Required | Description | Lifecycle role |
|-------|------|----------|-------------|----------------|
| templateId | string (UUID) | Yes | Template used for generation | — |
| templateName | string | No | Template name (denormalised) | — |
| recipientCount | integer | Yes | Total recipients | — |
| completedCount | integer | No | Successfully generated | — |
| errorCount | integer | No | Failed generations | — |
| status | string (enum) | Yes | pending / processing / success / error / completed | `x-openregister-lifecycle` field |
| initiatedBy | string | Yes | Nextcloud user ID | Notification recipient |
| startedAt | datetime | No | When processing began | — |
| completedAt | datetime | No | When job finished | — |
| errorMessage | string | No | Fatal error if failed | — |

### correspondence Schema Fields (unchanged from current)

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| templateId | string (UUID) | Yes | Template used |
| templateName | string | No | Template name |
| recipientId | string (UUID) | Yes | Recipient object UUID |
| recipientType | string (enum) | No | PERSON / ORGANIZATION |
| caseReference | string (UUID) | No | Source case |
| generatedAt | datetime | Yes | Generation timestamp |
| format | string (enum) | Yes | pdf / docx / html / email |
| status | string (enum) | Yes | generated / failed |
| generatedBy | string | Yes | Nextcloud user ID |
| errorMessage | string | No | Error if failed |

## Dependencies

- **OpenRegister ObjectService**: CRUD on register objects
- **OpenRegister LifecycleService**: Transition API for batchCorrespondenceJob
- **filinq_register.json**: Source of truth for register/schema structure
- **BatchCorrespondenceJob.php**: Lifecycle transitions replace IAppConfig writes (apply phase)
- **CorrespondenceService.php**: Dispatch creates batchCorrespondenceJob OR object (apply phase)

## Migration path

1. This change adds the `batchCorrespondenceJob` schema to `filinq_register.json` and annotates `correspondence` with archival.
2. The apply phase wires `BatchCorrespondenceJob.php` and `CorrespondenceService.php` to create/transition OR objects instead of reading/writing IAppConfig.
3. The `document_register.json` file with its `properties: []` schemas is removed after the apply phase migrates report data to OR file attachments.
