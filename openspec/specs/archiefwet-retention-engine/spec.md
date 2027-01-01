# archiefwet-retention-engine Specification

## Purpose

Archiefwet 1995 retention for Filinq records, built entirely on
OpenRegister's records-management stack (verified at OR HEAD ebedbdd5a):
selectielijst master data with VNG waardering semantics
(bewaren/vernietigen + termijn), retention categories and schedule
computation delegated to OR (trigger event + term via afleidingswijze),
a vernietigingslijst review/approval workflow ending in a verklaring van
vernietiging, a transfer-to-archive (overbrenging) state for permanent
records, and destruction-date propagation into the wave-1 Woo publication
pipeline and zaaksysteem bridge. Filinq computes nothing itself and adds
no pass-through controllers; it ships master data, schema configuration,
UI surfaces and one propagation rule.

## Requirements

### Requirement: The register hosts selectielijst and disposal-workflow homes (REQ-DDARE-001)

The app MUST declare, in its one consolidated `filinq` register in
`lib/Settings/filinq_register.json` (no separate `archief` register), three
`hardValidation: true` schemas stored as OpenRegister objects (ADR-001):
`selectielijstEntry`, `destructionList` and `destructionCertificate`, and
MUST bump the register version so `ConfigurationService::importFromApp()`
imports them on boot. Seeded `selectielijstEntry` objects MUST carry real
approved category codes at apply time (REQ-DDARE-009).

#### Scenario: Register import creates the archival schemas and seeds

- GIVEN a fresh Nextcloud instance with Filinq and OpenRegister installed
- WHEN the app boots and `ConfigurationService::importFromApp()` runs
- THEN the `filinq` register holds schemas `selectielijstEntry`, `destructionList` and `destructionCertificate`
- AND the seeded selectielijst entries are queryable via `ObjectService::searchObjects()` with `@self.register = filinq`
- AND at apply time no seeded `categorie` value is a `TODO-*` placeholder (see the apply-blocker in REQ-DDARE-009)
- @e2e exclude register import is a boot-time backend concern with no UI surface of its own: covered by PHPUnit register-import assertions (tests/unit/Settings/)

#### Scenario: Selectielijst entry field contract matches the OR reader

- GIVEN the shipped `selectielijstEntry` schema and OpenRegister's `lookupSelectielijstEntry()` field list (`categorie`, `archiefnominatie`, `bewaartermijn`, `bron`, `selectielijstVersie`)
- WHEN the schema's properties are compared against that list in the unit suite
- THEN every field the OR reader consumes exists on the schema with the documented type
- AND a drift (renamed or dropped field) breaks the unit suite instead of silently emptying lookups
- @e2e exclude declarative schema/consumer cross-check with no UI surface: covered by a PHPUnit drift-pin test (tests/unit/Settings/)

#### Scenario: Selectielijst entry schema holds every field OpenRegister reads and its import writes

- GIVEN the shipped `selectielijstEntry` schema
- WHEN an entry is validated against it
- THEN it declares `categorie` (unique string), `omschrijving`, `bewaartermijn` (ISO-8601 duration string), `archiefnominatie` (enum `bewaren` | `vernietigen`), `bron`, `toelichting` and `selectielijstVersie`
- AND these cover every field OpenRegister's `lookupSelectielijstEntry()` reads and its selectielijst import writes
- AND a row carrying the further columns an imported file carries still validates
- @e2e exclude declarative schema contract with no UI surface; covered by PHPUnit (tests/unit/Settings/ArchiefRegisterSchemaTest.php::testTheSelectielijstEntryHoldsEveryFieldOpenRegisterReads, tests/unit/Settings/ArchiefRegisterSchemaTest.php::testAnImportedRowValidatesAndAProseTermDoesNot)

#### Scenario: Destruction list and certificate schemas match the shapes DestructionService writes

- GIVEN the shipped `destructionList` and `destructionCertificate` schemas
- WHEN objects in the shapes OpenRegister's `DestructionService` writes are validated against them
- THEN a list with `status`, `createdAt`, `objectCount`, `objects[]`, `approvals[]` and `rejections[]` validates against `destructionList`
- AND a certificate with `type`, `destructionDate`, `approvedBy[]`, per-schema and per-category counts, `complianceStatement` and `immutable` validates against `destructionCertificate`
- AND because OpenRegister stores the certificate of an executed list in its destruction-list schema, the certificate shape also validates against `destructionList`
- @e2e exclude declarative schema contract with no UI surface; covered by PHPUnit (tests/unit/Settings/ArchiefRegisterSchemaTest.php::testAListThroughItsLifeValidates, tests/unit/Settings/ArchiefRegisterSchemaTest.php::testTheCertificateValidatesInBothHomes)

#### Scenario: One hard-validated register with a bumped version

- GIVEN the shipped `filinq_register.json`
- WHEN its registers and the three archival schemas are inspected
- THEN there is no separate `archief` register and the `filinq` register lists all three schemas
- AND each of the three schemas declares `hardValidation: true`
- AND the register version is bumped so `ConfigurationService::importFromApp()` imports it on boot
- @e2e exclude declarative register content with no UI surface; covered by PHPUnit (tests/unit/Settings/ArchiefRegisterSchemaTest.php::testTheRegisterCarriesTheThreeSchemas)

#### Scenario: Placeholder category codes are allowed only during authoring

- GIVEN a seeded `selectielijstEntry` with a `TODO-*` `categorie`
- WHEN the change is still being authored
- THEN the placeholder MAY be present
- AND at apply time no `TODO-*` placeholder remains in the seed
- @e2e exclude apply-time seed rule with no UI surface; covered by PHPUnit (tests/unit/Settings/ArchiefRegisterSchemaTest.php::testNoShippedCategoryIsAPlaceholder)

### Requirement: OR archival settings are wired through an explicit admin action (REQ-DDARE-002)

The Filinq admin settings MUST gain an Archiefbeheer section that displays
OpenRegister's current archival settings (via OR's
`GET /api/settings/archival`) and offers an explicit "Koppel
archiefregister" action that points them at the `filinq` register and its
archival schemas (via OR's `PUT /api/settings/archival`). The app MUST NOT
rewrite these settings silently (no repair step, no boot hook).

#### Scenario: Admin wires the archival register

- GIVEN an admin on the Filinq Archiefbeheer settings section with OR archival settings unset
- WHEN they click "Koppel archiefregister" and confirm
- THEN OR's archival settings point at the `filinq` register and its `selectielijstEntry` and `destructionList` schemas
- AND the panel reflects the wired state
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Existing wiring is never silently overwritten

- GIVEN OR's `selectielijstRegister` already points at another register
- WHEN Filinq boots or the admin opens the panel without clicking the action
- THEN the settings are unchanged
- AND the panel shows which register currently owns the selectielijst wiring
- @e2e exclude negative boot-time assertion (no write occurs): covered by PHPUnit asserting the app registers no repair step or boot hook that writes OR archival settings

#### Scenario: Koppel archiefregister writes the five archival settings

- GIVEN the `filinq` register with its `selectielijstEntry` and `destructionList` schemas
- WHEN the admin runs "Koppel archiefregister"
- THEN `selectielijstRegister`, `selectielijstSchema`, `destructionListRegister`, `destructionListSchema` and `archivalRegister` are set to the `filinq` register's and these schemas' identifiers via `PUT /api/settings/archival`
- AND OpenRegister's other archival settings are sent back unchanged
- @e2e exclude request-shape detail of the wiring action; covered by vitest (tests/vitest/archivalWiring.spec.js)

#### Scenario: Wiring owned by another register requires the admin action

- GIVEN OR's archival settings already point at a different register
- WHEN the admin opens the Archiefbeheer panel
- THEN the panel shows the register that currently owns the wiring
- AND the settings change only when the admin runs the action to rewire
- AND no server code writes OR's archival settings
- @e2e exclude a settings panel state with no round trip to drive: covered by vitest (src/views/settings/ArchivalWiringSettings.spec.js::names the register that owns the wiring and leaves it until the admin acts, which asserts the panel names the owning register, offers the link action and sends no write) and by PHPUnit (tests/unit/Architecture/RetentionArchitectureTest.php::testNoServerCodeWritesTheArchivalSettings)

### Requirement: Record schemas carry retention categories computed by OpenRegister (REQ-DDARE-003)

Retention stamping and schedule computation MUST be fully delegated to
OpenRegister: record schemas declare an `archive` configuration so that OR
stamps `retention` metadata at creation and recalculates
`archiefactiedatum` when the trigger field changes. Filinq MUST NOT contain
retention date arithmetic, eligibility scanning or destruction execution
code (ADR-022/ADR-011); `RetentionSurfaceService` only reads retention
state for display and implements REQ-DDARE-007.

#### Scenario: Record creation stamps selectielijst-driven retention

- GIVEN the `correspondence` schema carries `archive` config with a `classificatie` resolving to a seeded selectielijst entry (category `6.1`, `vernietigen`, `P5Y`)
- WHEN a correspondence record is created
- THEN its `retention` block carries `archiefnominatie: vernietigen`, the entry's `bewaartermijn`, the `classificatie` and a computed `archiefactiedatum`
- AND the values were computed by OpenRegister, not by Filinq code
- @e2e exclude backend stamping performed by OpenRegister on save: covered by PHPUnit integration-style tests on created objects (tests/unit/Service/RetentionSurfaceServiceTest.php)

#### Scenario: Trigger-event change recomputes the schedule

- GIVEN a record whose schema derives `archiefactiedatum` from a closure field
- WHEN the closure field value changes
- THEN OpenRegister recalculates `retention.archiefactiedatum` from the new trigger date plus the bewaartermijn
- AND no Filinq code writes the date
- @e2e exclude recalculation is OR-side save behaviour: covered by PHPUnit on a saved object with a changed trigger field

#### Scenario: No retention arithmetic in Filinq

- GIVEN the Filinq codebase at this change's completion
- WHEN `lib/` is inspected
- THEN no class computes archiefactiedatum, scans for destruction eligibility, executes destruction or generates certificates
- @e2e exclude static codebase property, enforced by review + a PHPUnit architecture test, not a browser flow

#### Scenario: Archive configuration names the category, derivation method and trigger field

- GIVEN a record schema shipped by this change
- WHEN its `archive` configuration is inspected
- THEN it declares `enabled: true`, a `classificatie` referencing a selectielijst `categorie`, and an `afleidingswijze` of `afgehandeld`, `termijn` or `eigenschap` with its trigger field present on the schema
- AND from it OpenRegister populates `retention.archiefnominatie`, `retention.classificatie`, `retention.bewaartermijn` and `retention.archiefactiedatum`
- @e2e exclude declarative schema configuration with no UI surface; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testTheRecordSchemasCarryAnArchiveBlock)

#### Scenario: A document takes its category from its own retention class

- GIVEN the `document` schema's `archive` configuration names `classificationProperty: retentionClass` and no schema-wide category
- AND a document whose `retentionClass` is its type's selectielijst category (a `brief` carries `6.1`)
- WHEN the document is saved
- THEN OpenRegister stamps the retention of that selectielijst row, dated from `creationDate`, and refuses a `retentionClass` that matches no row
- AND a document without a `retentionClass` keeps the default `vernietigen` after `P10Y`, reached only through an approved vernietigingslijst, never the hourly sweep
- @e2e exclude declarative schema configuration with no UI surface; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testADocumentTakesItsCategoryFromItsRetentionClass)

### Requirement: Vernietigingslijst review and approval surface (REQ-DDARE-004)

The app MUST provide an archivist-facing Archiefbeheer UI over
OpenRegister's destruction-workflow API: an index of vernietigingslijsten,
a detail view of each proposed object, full approval, partial approval with
a mandatory per-object exclusion reason, and rejection with a mandatory
reason. All operations MUST call OR's `/api/archival/destruction-lists*`
endpoints directly from the frontend; Filinq MUST NOT add pass-through
controllers or a parallel approval path.

#### Scenario: Archivist reviews and partially approves a vernietigingslijst

@e2e tests/e2e/workflows/archiefwet-retention.spec.ts
- GIVEN a destruction list with status `in_review` containing eligible records
- WHEN the archivist excludes one object with a reason and approves the remainder from the Archiefbeheer UI
- THEN OR's approve endpoint is called with `approve_partial`, the excluded UUID and its reason
- AND the list status shown in the UI reflects OR's response
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Rejection requires a reason

@e2e tests/e2e/workflows/archiefwet-retention.spec.ts
- GIVEN a destruction list with status `in_review`
- WHEN the archivist chooses reject without entering a reason
- THEN the UI blocks the submission until a reason is provided
- AND on submission OR's reject endpoint receives the reason
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: No Filinq pass-through controllers

- GIVEN the Filinq routes and controllers at this change's completion
- WHEN `appinfo/routes.php` and `lib/Controller/` are inspected
- THEN no Filinq endpoint proxies OR's destruction-list or certificate operations
- @e2e exclude static codebase property (redundant-controller gate): enforced by review + gates, not a browser flow

#### Scenario: Index and detail views show the list and object columns

- GIVEN destruction lists returned by OR's destruction-lists endpoint
- WHEN the archivist opens the index and then a list's detail view
- THEN the index shows each list's status, object count and created date
- AND the detail view lists each proposed object with title, schema, register, archiefactiedatum and selectielijst category
- AND full approval is offered when no object is excluded
- @e2e exclude list and detail rendering over OpenRegister's destruction-list routes: covered by vitest (tests/vitest/destructionListIndexColumns.spec.js pins the index columns status, object count and created date; tests/vitest/destructionLists.spec.js::lists each proposed object with title, schema, register, action date and category pins the detail rows; src/views/destructionLists/DestructionListReview.spec.js::puts a kept record back so the list is approved in full pins full approval)

#### Scenario: Access control is OpenRegister's 403, not UI hiding

- GIVEN a user who is not an archivist
- WHEN they call a destruction-list operation from the Archiefbeheer UI
- THEN OpenRegister's 403 refusal is passed on to the user
- AND the UI does not rely on hiding controls for access control
- @e2e exclude the refusal is OpenRegister's and the UI only passes it on: covered by vitest (tests/vitest/destructionLists.spec.js::hands on OpenRegister's refusal of a non-archivist and src/views/destructionLists/DestructionListReview.spec.js::shows OpenRegister's refusal of a non-archivist as it comes, which assert the 403 and OpenRegister's message reach the user unchanged)

### Requirement: Verklaring van vernietiging is listed and permanent (REQ-DDARE-005)

The Archiefbeheer UI MUST list destruction certificates from OR's
`GET /api/archival/certificates` (date, approvers, totals per schema and
per selectielijst category, compliance statement). The
`destructionCertificate` and `destructionList` schemas MUST carry `archive`
configuration with `defaultNominatie: bewaren` so that workflow artifacts
are permanent records and can never appear on a destruction list
themselves.

#### Scenario: Certificate appears after execution

@e2e tests/e2e/workflows/archiefwet-retention.spec.ts
- GIVEN an approved destruction list that OR has executed
- WHEN the archivist opens the certificates view
- THEN the verklaring van vernietiging is listed with its destruction date, approvers and object counts
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Workflow artifacts are bewaren records

- GIVEN the shipped `destructionList` and `destructionCertificate` schemas
- WHEN their `archive` configuration is inspected after import
- THEN both declare `defaultNominatie: bewaren`
- AND neither schema's objects are eligible for OR's destruction scan
- @e2e exclude declarative schema configuration: covered by PHPUnit register-import assertions

### Requirement: Transfer-to-archive state for permanent records (REQ-DDARE-006)

The app MUST surface records with `retention.archiefnominatie = bewaren`
whose `archiefactiedatum` has passed in the Archiefbeheer UI as awaiting
overbrenging. Marking a record as transferred MUST result in
`retention.archiefstatus = overgebracht`, after which OpenRegister rejects
updates with 409 `OBJECT_TRANSFERRED` and the Filinq UI presents the
record read-only with a transfer indicator.

#### Scenario: Bewaren record past its actiedatum awaits overbrenging

@e2e tests/e2e/workflows/archiefwet-retention.spec.ts
- GIVEN a record with nominatie `bewaren` and an `archiefactiedatum` in the past
- WHEN the archivist opens the overbrenging view
- THEN the record is listed as awaiting transfer, never on a vernietigingslijst
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Transferred record is read-only

- GIVEN a record with `retention.archiefstatus = overgebracht`
- WHEN a user attempts to edit it through the Filinq UI
- THEN the UI presents the record read-only with a transfer indicator
- AND a forced API write is rejected by OpenRegister with 409 `OBJECT_TRANSFERRED`
- @e2e exclude the read-only state is page logic and the 409 is OpenRegister's own, outside this repository: covered by vitest (tests/vitest/dossierTransferred.spec.js, which asserts a transferred dossier says it is read only, starts no rename and switches every change off)

#### Scenario: E-depot delivery and dossier fields are owned by sibling changes

- GIVEN a record or dossier marked for overbrenging
- WHEN it is packaged and delivered to the e-depot
- THEN the packaging and delivery are performed by the dependent `tmlo-mdto-metadata` change, not by this engine
- AND for a dossier as transfer unit this engine defines the stamping semantics while the dossier schema's own field additions are owned by the dossier capability (sibling change; see design.md D4)
- @e2e exclude ownership boundary between changes; covered by PHPUnit (tests/unit/Service/MdtoTransferServiceTest.php::testAConfirmedTransferRunsThroughOpenRegisterAndAttachesTheSidecar, tests/unit/Service/MdtoTransferServiceTest.php::testADossierSidecarAggregatesTheMembersItLists)

### Requirement: Destruction dates propagate to the publication pipeline with source precedence (REQ-DDARE-007)

`RetentionSurfaceService` MUST supply
`publicationRecord.destructionDate`/`destructionDateSource` (wave-1
`woo-publicatie-pipeline` fields, reused verbatim) by source precedence: a
zaaksysteem-supplied date first, then the engine-computed
`retention.archiefactiedatum`, otherwise none, and an absent date MUST NOT
block publication. Every propagation MUST append a
`destruction_date_propagated` entry to the wave-1 `publicationLogEntry`
trail.

#### Scenario: Engine-computed date fills the publication record

- GIVEN a publication record for a document whose retention carries nominatie `vernietigen` and a computed `archiefactiedatum`
- WHEN the publication record is prepared for handoff
- THEN `destructionDate` equals the archiefactiedatum and `destructionDateSource` names the selectielijst category
- AND a `destruction_date_propagated` log entry is appended
- @e2e exclude backend propagation rule: covered by PHPUnit precedence-matrix tests (tests/unit/Service/RetentionSurfaceServiceTest.php)

#### Scenario: Zaaksysteem-supplied date takes precedence

- GIVEN a publication record for a bridge-staged document whose staging metadata carries a source-supplied vernietigingsdatum differing from the engine-computed date
- WHEN the publication record is prepared for handoff
- THEN `destructionDate` equals the zaaksysteem-supplied date and `destructionDateSource` names the source system
- @e2e exclude backend propagation rule: covered by PHPUnit precedence-matrix tests

#### Scenario: Absent date never blocks publication

- GIVEN a publication record for a document without retention metadata
- WHEN readiness is evaluated and handoff is attempted
- THEN the absence of a destruction date does not block the handoff
- AND `destructionDate` remains empty
- @e2e exclude backend propagation rule: covered by PHPUnit precedence-matrix tests

#### Scenario: The zaaksysteem date comes from the bridge staging metadata

- GIVEN a document staged by the `zgw-document-bridge` whose staging metadata carries a vernietigingsdatum
- WHEN the destruction date is resolved
- THEN that date is used and `destructionDateSource` names the source system
- @e2e exclude backend propagation rule; covered by PHPUnit (tests/unit/Service/RetentionSurfaceServiceTest.php::testTheBridgeDocumentHoldsTheSourceDate, tests/unit/Service/RetentionSurfaceServiceTest.php::testTheZaaksysteemDateTakesPrecedence)

#### Scenario: Only a vernietigen record yields an engine-computed date

- GIVEN a record without a zaaksysteem-supplied date
- WHEN its retention carries nominatie `bewaren`, or no `archiefactiedatum`
- THEN no engine-computed `destructionDate` is supplied
- AND when it carries `vernietigen` with an `archiefactiedatum`, that date is supplied with `destructionDateSource` naming the Archiefwet selectielijst category
- @e2e exclude backend propagation rule; covered by PHPUnit (tests/unit/Service/RetentionSurfaceServiceTest.php::testOnlyAVernietigenRecordWithADateGivesOne)

#### Scenario: OpenCatalogi propagation keeps the RET-003 retentionNote

- GIVEN a publication record with a propagated destruction date
- WHEN it is handed off to OpenCatalogi
- THEN the platform record carries the wave-1 RET-003 `retentionNote` behaviour unchanged
- @e2e exclude backend handoff mapping; covered by PHPUnit (tests/unit/Service/Publication/PublicationPipelineServiceTest.php::testADestructionDateReachesThePlatform)

### Requirement: No auto-delete annotation on Archiefwet-controlled schemas (REQ-DDARE-008)

The app MUST NOT declare the `x-openregister-archival` annotation on any
schema whose objects are Archiefwet-controlled records (all schemas
carrying `archive` configuration with a selectielijst `classificatie`),
because OR's hourly sweep deletes annotated rows without any
vernietigingslijst approval. The annotation remains permitted only for
operational-log schemas, and every remaining occurrence MUST use the object
shape OR HEAD validates, never the legacy bare-string shape.

#### Scenario: Record schemas carry no auto-delete annotation

- GIVEN the shipped `filinq_register.json` at this change's completion
- WHEN every schema with `archive.classificatie` is checked for `x-openregister-archival`
- THEN none declares the annotation
- @e2e exclude declarative register-content rule: covered by a PHPUnit register-lint test (tests/unit/Settings/)

#### Scenario: Remaining annotations use the validated object shape

- GIVEN the shipped `filinq_register.json`
- WHEN every `x-openregister-archival` occurrence is validated against OR's annotation shape (`retention` object with `default`)
- THEN each occurrence parses without validation errors
- AND no bare-string `retention` value remains
- @e2e exclude declarative register-content rule: covered by a PHPUnit register-lint test

#### Scenario: Operational-log annotations use the object shape OR HEAD validates

- GIVEN an operational-log schema in `filinq_register.json` that keeps `x-openregister-archival`
- WHEN the annotation is read
- THEN it has the shape `{"retention": {"default": "<ISO-8601>"}}` (e.g. `batchCorrespondenceJob` with `P1Y`)
- AND the reason record schemas carry no annotation is that OR's hourly sweep, as verified at OR HEAD, deletes annotated rows without vernietigingslijst approval
- @e2e exclude declarative register-content rule; covered by PHPUnit (tests/unit/Settings/RecordArchiveConfigurationTest.php::testEveryRemainingAnnotationHasTheObjectShape)

### Requirement: Real selectielijst category numbers are a production-enablement apply-blocker (REQ-DDARE-009)

This change MUST NOT be applied to a production instance, and MUST NOT be
marked done, while any seeded `selectielijstEntry.categorie` remains a
`TODO-*` placeholder. Before apply, every seeded category MUST be a real
VNG selectielijst code confirmed by the responsible selectielijst-manager,
paired with its correct `archiefnominatie` and `bewaartermijn`. The
apply/verify gate MUST fail while any `TODO-*` categorie is present, naming
the offending entries.

#### Scenario: Placeholder category codes block completion

- GIVEN the seed still contains a `selectielijstEntry` whose `categorie` starts with `TODO-`
- WHEN the change's apply/verify gate (seed-lint) runs
- THEN it fails with a production-enablement error naming the placeholder entries
- AND the change cannot be marked done until real selectielijst-manager-approved codes replace them
- @e2e exclude apply-time enablement gate with no UI surface: covered by a PHPUnit seed-lint test (tests/unit/Settings/) that fails on any `TODO-` categorie

#### Scenario: Real approved codes satisfy the gate

- GIVEN every seeded `selectielijstEntry` carries a real VNG selectielijst category code with its matching `archiefnominatie` and `bewaartermijn`
- WHEN the seed-lint gate runs
- THEN no placeholder remains and the gate passes
- @e2e exclude apply-time enablement gate: covered by the same PHPUnit seed-lint test

#### Scenario: A placeholder or wrong code is a production blocker, not a cosmetic gap

- GIVEN a record schema whose `archive` classification points at a seeded selectielijst row
- WHEN OpenRegister computes the record's destruction date from that row (REQ-DDARE-003)
- THEN the date follows that row's `archiefnominatie` and `bewaartermijn`
- AND therefore a placeholder or wrong code yields a wrong or absent retention schedule that could drive an unlawful or a missed destruction, so every category pointed at MUST be a shipped, real selectielijst row confirmed by the selectielijst-manager (records-appraisal sign-off)
- @e2e exclude apply-time seed consistency rule; covered by PHPUnit (tests/unit/Settings/ArchiefRegisterSchemaTest.php::testEveryCategoryPointedAtIsAShippedRow, tests/unit/Settings/RecordArchiveConfigurationTest.php::testTheCategoriesAreSelectielijstResults)
