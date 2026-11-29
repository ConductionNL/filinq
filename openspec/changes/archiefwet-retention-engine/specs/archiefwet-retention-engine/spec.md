# archiefwet-retention-engine Specification (delta)

---
status: proposed
---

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

## ADDED Requirements

### Requirement: The register hosts selectielijst and disposal-workflow homes (REQ-DDARE-001)

The app MUST declare, in its one consolidated `filinq` register in
`lib/Settings/filinq_register.json` (the app declares exactly one register,
so there is no separate `archief` register), three schemas, all
`hardValidation: true`, stored as OpenRegister objects (ADR-001):
`selectielijstEntry` (`categorie` string unique, `omschrijving`,
`bewaartermijn` ISO-8601 duration string, `archiefnominatie` enum
`bewaren` | `vernietigen`, `bron`, `toelichting`, `selectielijstVersie`)
holding every field OpenRegister's `lookupSelectielijstEntry()` reads and its
selectielijst import writes, and accepting the further columns an imported
file carries; `destructionList` and `destructionCertificate` matching the shapes
OR's `DestructionService` writes (list: `status`, `createdAt`,
`objectCount`, `objects[]`, `approvals[]`, `rejections[]`; certificate:
`type`, `destructionDate`, `approvedBy[]`, per-schema and per-category
counts, `complianceStatement`, `immutable`). Because OpenRegister stores the
certificate of an executed list in its destruction-list schema,
`destructionList` MUST accept the certificate's shape as well. The register version MUST be
bumped so `ConfigurationService::importFromApp()` imports it on boot.
Seeded `selectielijstEntry` objects MUST, before this change is applied to
production, carry real VNG selectielijst-manager-approved category codes
(the apply-blocker in REQ-DDARE-009): placeholder `TODO-*` codes MAY be used
only during authoring and MUST NOT remain in the seed at apply time.

#### Scenario: Register import creates the archival schemas and seeds

- GIVEN a fresh Nextcloud instance with Filinq and OpenRegister installed
- WHEN the app boots and `ConfigurationService::importFromApp()` runs
- THEN the `filinq` register holds schemas `selectielijstEntry`, `destructionList` and `destructionCertificate`
- AND the seeded selectielijst entries are queryable via `ObjectService::searchObjects()` with `@self.register = filinq`
- AND at apply time no seeded `categorie` value is a `TODO-*` placeholder (see the apply-blocker in REQ-DDARE-009)
- @e2e exclude register import is a boot-time backend concern with no UI surface of its own — covered by PHPUnit register-import assertions (tests/unit/Settings/)

#### Scenario: Selectielijst entry field contract matches the OR reader

- GIVEN the shipped `selectielijstEntry` schema and OpenRegister's `lookupSelectielijstEntry()` field list (`categorie`, `archiefnominatie`, `bewaartermijn`, `bron`, `selectielijstVersie`)
- WHEN the schema's properties are compared against that list in the unit suite
- THEN every field the OR reader consumes exists on the schema with the documented type
- AND a drift (renamed or dropped field) breaks the unit suite instead of silently emptying lookups
- @e2e exclude declarative schema/consumer cross-check with no UI surface — covered by a PHPUnit drift-pin test (tests/unit/Settings/)

### Requirement: OR archival settings are wired through an explicit admin action (REQ-DDARE-002)

The Filinq admin settings MUST gain an Archiefbeheer section that displays
OpenRegister's current archival settings (via OR's
`GET /api/settings/archival`) and offers an explicit "Koppel
archiefregister" action that sets `selectielijstRegister`,
`selectielijstSchema`, `destructionListRegister`, `destructionListSchema`
and `archivalRegister` to the `filinq` register's and these schemas' identifiers (via OR's
`PUT /api/settings/archival`). The app MUST NOT rewrite these settings
silently (no repair step, no boot hook): when the settings already point at
a different register the panel MUST show the current owner and require the
admin action to rewire.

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
- @e2e exclude negative boot-time assertion (no write occurs) — covered by PHPUnit asserting the app registers no repair step or boot hook that writes OR archival settings

### Requirement: Record schemas carry retention categories computed by OpenRegister (REQ-DDARE-003)

Retention stamping and schedule computation MUST be fully delegated to
OpenRegister: record schemas declare an `archive` configuration (`enabled:
true`, `classificatie` referencing a selectielijst `categorie`, an
`afleidingswijze` of `afgehandeld`, `termijn` or `eigenschap` with its
trigger field) so that OR populates `retention.archiefnominatie`,
`retention.classificatie`, `retention.bewaartermijn` and
`retention.archiefactiedatum` at object creation and recalculates the date
when the trigger field changes. Filinq MUST NOT contain any retention
date arithmetic, eligibility scanning or destruction execution code
(ADR-022/ADR-011); its `RetentionSurfaceService` only reads retention state
for display and implements the propagation rule of REQ-DDARE-007.

#### Scenario: Record creation stamps selectielijst-driven retention

- GIVEN the `correspondence` schema carries `archive` config with a `classificatie` resolving to a seeded selectielijst entry (category `6.1`, `vernietigen`, `P5Y`)
- WHEN a correspondence record is created
- THEN its `retention` block carries `archiefnominatie: vernietigen`, the entry's `bewaartermijn`, the `classificatie` and a computed `archiefactiedatum`
- AND the values were computed by OpenRegister, not by Filinq code
- @e2e exclude backend stamping performed by OpenRegister on save — covered by PHPUnit integration-style tests on created objects (tests/unit/Service/RetentionSurfaceServiceTest.php)

#### Scenario: Trigger-event change recomputes the schedule

- GIVEN a record whose schema derives `archiefactiedatum` from a closure field
- WHEN the closure field value changes
- THEN OpenRegister recalculates `retention.archiefactiedatum` from the new trigger date plus the bewaartermijn
- AND no Filinq code writes the date
- @e2e exclude recalculation is OR-side save behaviour — covered by PHPUnit on a saved object with a changed trigger field

#### Scenario: No retention arithmetic in Filinq

- GIVEN the Filinq codebase at this change's completion
- WHEN `lib/` is inspected
- THEN no class computes archiefactiedatum, scans for destruction eligibility, executes destruction or generates certificates
- @e2e exclude static codebase property, enforced by review + a PHPUnit architecture test, not a browser flow

### Requirement: Vernietigingslijst review and approval surface (REQ-DDARE-004)

The app MUST provide an archivist-facing Archiefbeheer UI over
OpenRegister's destruction-workflow API: an index of vernietigingslijsten
(status, object count, created date), a detail view listing each proposed
object (title, schema, register, archiefactiedatum, selectielijst
category), full approval, partial approval with a mandatory per-object
exclusion reason, and rejection with a mandatory reason. All operations
MUST call OR's `/api/archival/destruction-lists*` endpoints directly from
the frontend; Filinq MUST NOT add pass-through controllers or a parallel
approval path, and MUST rely on OR's authorization (403 for
non-archivists) rather than UI hiding for access control.

#### Scenario: Archivist reviews and partially approves a vernietigingslijst

- GIVEN a destruction list with status `in_review` containing eligible records
- WHEN the archivist excludes one object with a reason and approves the remainder from the Archiefbeheer UI
- THEN OR's approve endpoint is called with `approve_partial`, the excluded UUID and its reason
- AND the list status shown in the UI reflects OR's response
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Rejection requires a reason

- GIVEN a destruction list with status `in_review`
- WHEN the archivist chooses reject without entering a reason
- THEN the UI blocks the submission until a reason is provided
- AND on submission OR's reject endpoint receives the reason
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: No Filinq pass-through controllers

- GIVEN the Filinq routes and controllers at this change's completion
- WHEN `appinfo/routes.php` and `lib/Controller/` are inspected
- THEN no Filinq endpoint proxies OR's destruction-list or certificate operations
- @e2e exclude static codebase property (redundant-controller gate) — enforced by review + gates, not a browser flow

### Requirement: Verklaring van vernietiging is listed and permanent (REQ-DDARE-005)

The Archiefbeheer UI MUST list destruction certificates from OR's
`GET /api/archival/certificates` (date, approvers, totals per schema and
per selectielijst category, compliance statement). The
`destructionCertificate` and `destructionList` schemas MUST carry `archive`
configuration with `defaultNominatie: bewaren` so that workflow artifacts
are permanent records and can never appear on a destruction list
themselves.

#### Scenario: Certificate appears after execution

- GIVEN an approved destruction list that OR has executed
- WHEN the archivist opens the certificates view
- THEN the verklaring van vernietiging is listed with its destruction date, approvers and object counts
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Workflow artifacts are bewaren records

- GIVEN the shipped `destructionList` and `destructionCertificate` schemas
- WHEN their `archive` configuration is inspected after import
- THEN both declare `defaultNominatie: bewaren`
- AND neither schema's objects are eligible for OR's destruction scan
- @e2e exclude declarative schema configuration — covered by PHPUnit register-import assertions

### Requirement: Transfer-to-archive state for permanent records (REQ-DDARE-006)

The app MUST surface records with `retention.archiefnominatie = bewaren`
whose `archiefactiedatum` has passed in the Archiefbeheer UI as awaiting
overbrenging. Marking a record as transferred MUST result in
`retention.archiefstatus = overgebracht`, after which OpenRegister rejects
updates with 409 `OBJECT_TRANSFERRED` and the Filinq UI presents the
record read-only with a transfer indicator. The actual e-depot packaging
and delivery are owned by the dependent `tmlo-mdto-metadata` change; for a
dossier as transfer unit, this engine defines the stamping semantics while
the dossier schema's own field additions are owned by the dossier
capability (sibling change — see design.md D4).

#### Scenario: Bewaren record past its actiedatum awaits overbrenging

- GIVEN a record with nominatie `bewaren` and an `archiefactiedatum` in the past
- WHEN the archivist opens the overbrenging view
- THEN the record is listed as awaiting transfer, never on a vernietigingslijst
- @e2e tests/e2e/workflows/archiefwet-retention.spec.ts

#### Scenario: Transferred record is read-only

- GIVEN a record with `retention.archiefstatus = overgebracht`
- WHEN a user attempts to edit it through the Filinq UI
- THEN the UI presents the record read-only with a transfer indicator
- AND a forced API write is rejected by OpenRegister with 409 `OBJECT_TRANSFERRED`
- @e2e exclude the 409 guard is OR-side — covered by PHPUnit asserting the surfaced read-only state; UI indicator covered in tests/e2e/workflows/archiefwet-retention.spec.ts

### Requirement: Destruction dates propagate to the publication pipeline with source precedence (REQ-DDARE-007)

`RetentionSurfaceService` MUST supply
`publicationRecord.destructionDate`/`destructionDateSource` (wave-1
`woo-publicatie-pipeline` fields, reused verbatim) using this precedence:
(1) a zaaksysteem-supplied vernietigingsdatum from the `zgw-document-bridge`
staging metadata wins, with the source system named in
`destructionDateSource`; (2) otherwise `retention.archiefactiedatum` of a
`vernietigen` record is used with `destructionDateSource` naming the
Archiefwet selectielijst category; (3) with neither, `destructionDate`
stays empty and publication is NOT blocked. Every propagation MUST append a
`destruction_date_propagated` entry to the wave-1 `publicationLogEntry`
trail, and downstream OpenCatalogi propagation keeps the wave-1 RET-003
`retentionNote` behaviour unchanged.

#### Scenario: Engine-computed date fills the publication record

- GIVEN a publication record for a document whose retention carries nominatie `vernietigen` and a computed `archiefactiedatum`
- WHEN the publication record is prepared for handoff
- THEN `destructionDate` equals the archiefactiedatum and `destructionDateSource` names the selectielijst category
- AND a `destruction_date_propagated` log entry is appended
- @e2e exclude backend propagation rule — covered by PHPUnit precedence-matrix tests (tests/unit/Service/RetentionSurfaceServiceTest.php)

#### Scenario: Zaaksysteem-supplied date takes precedence

- GIVEN a publication record for a bridge-staged document whose staging metadata carries a source-supplied vernietigingsdatum differing from the engine-computed date
- WHEN the publication record is prepared for handoff
- THEN `destructionDate` equals the zaaksysteem-supplied date and `destructionDateSource` names the source system
- @e2e exclude backend propagation rule — covered by PHPUnit precedence-matrix tests

#### Scenario: Absent date never blocks publication

- GIVEN a publication record for a document without retention metadata
- WHEN readiness is evaluated and handoff is attempted
- THEN the absence of a destruction date does not block the handoff
- AND `destructionDate` remains empty
- @e2e exclude backend propagation rule — covered by PHPUnit precedence-matrix tests

### Requirement: No auto-delete annotation on Archiefwet-controlled schemas (REQ-DDARE-008)

The app MUST NOT declare the `x-openregister-archival` annotation on any
schema whose objects are Archiefwet-controlled records (all schemas
carrying `archive` configuration with a selectielijst `classificatie`) —
that annotation is unusable for records because OR's
hourly sweep deletes annotated rows without any vernietigingslijst
approval (verified at OR HEAD). The annotation remains permitted only for
operational-log schemas, and any remaining annotation in
`filinq_register.json` MUST use the object shape OR HEAD validates
(`{"retention": {"default": "<ISO-8601>"}}`), never the legacy bare-string
shape.

#### Scenario: Record schemas carry no auto-delete annotation

- GIVEN the shipped `filinq_register.json` at this change's completion
- WHEN every schema with `archive.classificatie` is checked for `x-openregister-archival`
- THEN none declares the annotation
- @e2e exclude declarative register-content rule — covered by a PHPUnit register-lint test (tests/unit/Settings/)

#### Scenario: Remaining annotations use the validated object shape

- GIVEN the shipped `filinq_register.json`
- WHEN every `x-openregister-archival` occurrence is validated against OR's annotation shape (`retention` object with `default`)
- THEN each occurrence parses without validation errors
- AND no bare-string `retention` value remains
- @e2e exclude declarative register-content rule — covered by a PHPUnit register-lint test

### Requirement: Real selectielijst category numbers are a production-enablement apply-blocker (REQ-DDARE-009)

This change MUST NOT be applied to a production instance, and MUST NOT be
marked done, while any seeded `selectielijstEntry.categorie` remains a
`TODO-*` placeholder. Before apply, every seeded selectielijst category
number MUST be a real VNG selectielijst category code confirmed by the
responsible selectielijst-manager (records-appraisal sign-off), each paired
with its correct `archiefnominatie` (`bewaren`|`vernietigen`) and
`bewaartermijn`. A placeholder code is a production-enablement blocker, not a
cosmetic gap: OpenRegister computes real destruction dates from these
numbers (REQ-DDARE-003), so a placeholder or wrong code yields a wrong or
absent retention schedule and could drive an unlawful destruction or a
missed one. The apply/verify gate MUST fail while any `TODO-*` categorie is
present, and the failure MUST name the offending entries.

#### Scenario: Placeholder category codes block completion

- GIVEN the seed still contains a `selectielijstEntry` whose `categorie` starts with `TODO-`
- WHEN the change's apply/verify gate (seed-lint) runs
- THEN it fails with a production-enablement error naming the placeholder entries
- AND the change cannot be marked done until real selectielijst-manager-approved codes replace them
- @e2e exclude apply-time enablement gate with no UI surface — covered by a PHPUnit seed-lint test (tests/unit/Settings/) that fails on any `TODO-` categorie

#### Scenario: Real approved codes satisfy the gate

- GIVEN every seeded `selectielijstEntry` carries a real VNG selectielijst category code with its matching `archiefnominatie` and `bewaartermijn`
- WHEN the seed-lint gate runs
- THEN no placeholder remains and the gate passes
- @e2e exclude apply-time enablement gate — covered by the same PHPUnit seed-lint test
