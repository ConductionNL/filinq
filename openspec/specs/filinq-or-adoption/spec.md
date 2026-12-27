---
status: done
---

# Capability — filinq-or-adoption

@e2e exclude Backend OR-abstraction adoption: lifecycle/archival/calculation/notification schema annotations, OR object persistence, manifest version pin, OCR admin-config and Accept-Language wiring have no navigable UI assertion. Covered by PHPUnit: tests/unit/Architecture/OrAdoptionDeclarationsTest.php (lifecycle states and roles, retention per category, the batch rate calculations, the signing notification, the batch object), tests/unit/Middleware/LanguageNegotiationMiddlewareTest.php (Accept-Language), tests/unit/Architecture/SigningAuditStorageTest.php (retention declared on the signing schemas), tests/unit/Service/Signing/NativeSigningProviderSessionTest.php and tests/unit/Service/SigningServiceTest.php (signing states), tests/unit/Service/OpenRegisterAvailabilityServiceTest.php (the manifest version pin) and tests/unit/Service/OcrServiceTest.php (OCR languages).

## Purpose

Filinq adopts OpenRegister's shared abstractions instead of bespoke per-app plumbing: lifecycle, archival, calculation and notification annotations on its schemas, OR object persistence and background jobs, a manifest version pin, admin-config for tenant-tunable values, and Accept-Language negotiation. Filinq-specific value-add (NLP and PII detection) is retained.

This spec was rewritten on 27 Dec 2026 to describe what ships. The scenarios it dropped, and why, are listed under "Not shipped" at the end.

## Requirements

### Requirement: Lifecycle annotation backs filinq status fields

Filinq schemas that carry a `status` field SHALL declare an `x-openregister-lifecycle` annotation with the field, its initial state, its states and its transitions. OpenRegister enforces the graph on save, so a transition the graph does not allow is refused. A transition MAY declare `requiresRole`. The on-wire status value is the state name.

#### Scenario: Batch correspondence job declares its states

- **GIVEN** the `batchCorrespondenceJob` schema in `lib/Settings/filinq_register.json`
- **WHEN** its `x-openregister-lifecycle` is read
- **THEN** it SHALL declare the field `status`, the initial state `pending` and the states `pending`, `processing`, `success`, `error` and `completed`
- **AND** `BatchCorrespondenceJob` SHALL write `processing` and `completed` as the run's progress and `success` or `error` per recipient, as the same state names.

#### Scenario: Signing request declares its states

- **GIVEN** the `signingRequest` schema
- **WHEN** its `x-openregister-lifecycle` is read
- **THEN** it SHALL declare the states `DRAFT`, `PENDING`, `IN_PROGRESS`, `COMPLETED`, `DECLINED`, `EXPIRED` and `CANCELLED`
- **AND** `signingSession` SHALL declare `pending`, `in_progress`, `completed`, `cancelled` and `expired`
- **AND** `NativeSigningProvider::initiate()` and `ValidSignProvider::initiate()` SHALL create the signing session with the status `pending`.

#### Scenario: A transition may require a role

- **GIVEN** a transition declares `requiresRole` in the lifecycle annotation (today `batchCorrespondenceJob` and `caseSystemDelivery`)
- **WHEN** a user without that role attempts the transition
- **THEN** OpenRegister SHALL refuse the save
- **AND** no status change SHALL reach the database.

### Requirement: Archival annotation declares retention per schema

Filinq schemas that store records with a legal retention period SHALL declare `x-openregister-archival` with an ISO-8601 duration under `default`. The signing schemas (`signingRequest`, `signerRecord` and `signingAuditEntry`) keep their records for ten years under the Archiefwet 1995.

#### Scenario: Signing retention is machine-readable

- **GIVEN** the signing schemas
- **WHEN** their `x-openregister-archival` is read
- **THEN** `signingRequest`, `signerRecord` and `signingAuditEntry` SHALL each declare `P10Y`
- **AND** `SigningAuditService` SHALL route signing audit events through OpenRegister's audit trail and name the ten-year rule in its class docblock.

#### Scenario: Retention varies by category

- **GIVEN** the schemas that declare `x-openregister-archival`
- **WHEN** an auditor reads their durations
- **THEN** the durations SHALL differ by record category, for example `P1Y` for `batchCorrespondenceJob`, `P5Y` for `subjectErasureRequest`, `P7Y` for `anonymizationLink` and `P10Y` for the signing schemas.

### Requirement: Calculation annotation backs computed fields

Computed values SHALL be declared as `x-openregister-calculations` expressions on their schema, not written by service classes. Today these are `errorRate` and `successRate` on `batchCorrespondenceJob`, `validationStatus` and `validationFindings` on `generatedDocument` and `diwooMissing` on `publicationRecord`.

#### Scenario: Batch rates are calculations

- **GIVEN** the `batchCorrespondenceJob` schema
- **WHEN** its `x-openregister-calculations` is read
- **THEN** `errorRate` SHALL be the error count over the recipient count, and 0 when there are no recipients
- **AND** `successRate` SHALL be declared the same way.

### Requirement: Notification annotation backs signing alerts

Signing and batch notifications SHALL be declared as `x-openregister-notifications` entries on their schema. The `signingRequest` schema declares `signingCompleted`, a scheduled trigger that filters on the status `COMPLETED` and notifies the initiator through the Nextcloud notification channel. Other notifications (legal hold and the integrity scan) are sent by their own service classes.

#### Scenario: Signing completion is announced from the schema

- **GIVEN** the `signingRequest` schema declares `signingCompleted` with the filter `status: COMPLETED`
- **WHEN** the trigger runs
- **THEN** the initiator named by `initiatorUserId` SHALL be notified
- **AND** no notification call SHALL exist in `lib/Service/Signing/`.

### Requirement: Anonymization batches keep no state in a cache

The anonymization batch SHALL be stored as an `anonymizationBatch` object in OpenRegister, with its status, totals and documents as properties.

#### Scenario: Batch state is an object, not a cache entry

- **GIVEN** a batch anonymization run
- **WHEN** its progress is stored
- **THEN** it SHALL be written to the `anonymizationBatch` object
- **AND** no batch state SHALL be stored through `ICache`.

### Requirement: Tenant-tunable values are admin-config

Tenant-tunable values SHALL be read from admin-config with the hardcoded default as fallback.

#### Scenario: OCR languages come from settings

- **GIVEN** an admin has set the OCR languages in the settings
- **WHEN** `OcrService` runs Tesseract
- **THEN** Tesseract SHALL be invoked with the configured languages
- **AND** without a setting it SHALL use the default `nld+eng`, held in `OcrService::DEFAULT_LANGUAGES`.

### Requirement: filinq declares its manifest and OpenRegister version pin

Filinq SHALL ship `openspec/manifest.yaml` declaring `dependencies.openregister.minVersion`. `OpenRegisterAvailabilityService` reads it and falls back to `FALLBACK_MIN_OPENREGISTER_VERSION` when the manifest cannot be read.

#### Scenario: The manifest pin is the source of the minimum version

- **GIVEN** `openspec/manifest.yaml` declares `dependencies.openregister.minVersion`
- **WHEN** `OpenRegisterAvailabilityService` resolves the minimum version
- **THEN** it SHALL use the manifest value
- **AND** it SHALL use `FALLBACK_MIN_OPENREGISTER_VERSION` only when the manifest gives none.

### Requirement: The API respects Accept-Language

Filinq SHALL negotiate the response language with `LanguageNegotiationMiddleware`, which replays OpenRegister's rules: query override, then the `Accept-Language` header.

#### Scenario: API respects Accept-Language

- **GIVEN** a client sends `Accept-Language: nl-NL` to a filinq read endpoint
- **WHEN** the response includes a translatable field
- **THEN** the field SHALL return the Dutch translation.

## Not shipped

These scenarios of the earlier version describe behaviour filinq does not have. They are removed, not proven:

- **Lifecycle transition calls.** No service calls a lifecycle `transitionTo`; services write the status and OpenRegister enforces the graph on save. The old "BatchCorrespondenceJob lifecycle transition" and "Signing-request pending state" scenarios said otherwise, and the signing request states are the seven listed above, not `pending, signed, rejected, expired`.
- **Strict schemas.** No filinq schema declares `additionalProperties: false`, so "Report schema validates strictly" is dropped.
- **Anonymization confidence.** No `anonymization_confidence` calculation exists on any schema.
- **Sign-request notification on a transition.** The notification is a scheduled trigger, not keyed on a `pending → signed` transition.
- **OR File Attachments for anonymization input** and **per-file child objects for batches.** `AnonymizationService` and `anonymizationBatch` do not use OR file attachments or per-file child lifecycles.
- **Tenant scope from a composable.** The frontend reads no `useTenantContext()`.
- **Constants removed.** `OcrService::DEFAULT_LANGUAGES` and the minimum version constants still exist, as scenarios above now say.
