# consumer-schema-authorization-audit Specification

## Purpose
Every schema filinq owns carries an explicit authorisation decision: a declared cascade, or a recorded reason why anyone in the organisation may read it. A ratchet fails the day a schema arrives without one.

## Requirements

### Requirement: Every owned schema MUST carry an explicit authorisation decision

Every schema Filinq declares in `lib/Settings/filinq_register.json` MUST either
declare an `authorization` cascade, or carry a recorded justification for being
readable by any authenticated user in the organisation.

OpenRegister treats an **unconfigured** cascade as OPEN. `_rbac: true` means "apply
the cascade"; it does not mean "a cascade exists". With `authorization: null`,
applying the cascade permits everything — so absence of an opt-out is not presence of
a guard.

Measured 2026-08-16: **20 of 21** schemas had no cascade.

A schema added without a decision MUST fail a test. The count returning to 20 by
accretion is the failure mode this requirement exists to prevent, and it happens one
un-thought-about schema at a time.

#### Scenario: A new schema without an authorisation decision fails

<!-- @e2e exclude covered by tests/unit/Settings/SchemaAuthorizationCoverageTest.php::testEverySchemaDeclaresACascade + ::testEverySchemaHasARecordedJustification (phpunit) — a ratchet over the register file; the tests fail naming any schema without a cascade or without an entry in docs/authorization-decisions.md (checked by stripping template's cascade: red, naming template) -->

- **GIVEN** a schema added to the register with neither an `authorization` cascade nor a recorded justification
- **WHEN** the authorisation-coverage test runs
- **THEN** it MUST fail, naming the schema

#### Scenario: A justified open schema passes

<!-- @e2e exclude covered by tests/unit/Settings/SchemaAuthorizationCoverageTest.php::testEverySchemaDeclaresACascade + ::testEverySchemaHasARecordedJustification (phpunit) — an organisation-wide read cascade (e.g. template: read authenticated) recorded in docs/authorization-decisions.md passes both tests -->

- **GIVEN** a schema holding reference data legitimately readable across the organisation
- **AND** a recorded justification saying so
- **WHEN** the test runs
- **THEN** it MUST pass, because "open" is a decision the app is allowed to make deliberately

#### Scenario: The cascade change is deployable

<!-- @e2e exclude covered by tests/unit/Settings/SchemaAuthorizationCoverageTest.php::testRegisterVersionCoversTheCascade (phpunit) — the test fails when the register's info.version is below 7.9.0, the version the cascade landed in, so an existing install would keep its open schemas; it is a floor on the version, not a check that every later cascade edit bumped it -->

- **GIVEN** an `authorization` block added to a schema
- **WHEN** the register is imported
- **THEN** the register's `info.version` MUST have been bumped, or the import is skipped and the change never reaches a running instance

### Requirement: Authentication MUST NOT be presented as authorisation

A controller method reachable by any authenticated user, which acts on an object
identified by a request parameter, MUST verify that the caller may act on **that
object**. Returning `401` when no user is present is an authentication check and
satisfies nothing here.

`DocumentController::preview()` reads `templateId` from the request, returns `401`
when unauthenticated, and proceeds with no per-object check, against a schema with no
cascade.

This is the defect class that turned **0 gate-7 findings across 18 apps into 167 real
IDORs** once the gate stopped accepting a `401` as a guard.

#### Scenario: Another user's object is refused

- **GIVEN** an object belonging to user `alice`, under a schema with no authorisation cascade
- **AND** an authenticated user `bob` in the same organisation
- **WHEN** `bob` requests the endpoint with `alice`'s object id
- **THEN** the request MUST be refused
- **AND** the refusal MUST NOT reveal whether the id exists

- @e2e exclude refusal of a template read is server-side logic, not visible in a browser — covered by PHPUnit (tests/unit/Service/TemplateServiceReadRefusalTest.php::testARefusalAnswersLikeAnUnknownId)

#### Scenario: A 401 does not satisfy the requirement

<!-- @e2e exclude covered by tests/unit/Settings/SchemaAuthorizationCoverageTest.php::testEverySchemaDeclaresACascade (phpunit) — a ratchet over the register file: a schema whose only protection is a signed-in user has no cascade and the test fails naming it; there is no rendered surface -->

- **GIVEN** an endpoint whose only check is that a session user exists
- **WHEN** the authorisation test for that endpoint runs
- **THEN** it MUST fail, because every authenticated user in the organisation passes that check

### Requirement: A guard MUST be justified by a threat model, not by a gate

Each guard added under this change MUST record which actor it excludes and from
what. A guard written only to make a gate green MUST NOT be added.

`ConsentCrudService` already carries the evidence for why this matters: its comment
ends *"Do not delete either as 'redundant with OpenRegister RBAC' — measured, it is
not redundant."* Someone had already reasoned their way to deleting a real control
because they believed the data layer covered it. An unjustified guard is the same
control with the reasoning missing, and it will be deleted the same way.

#### Scenario: A guard records what it excludes

<!-- @e2e exclude covered by tests/unit/Settings/SchemaAuthorizationCoverageTest.php::testEverySchemaHasARecordedJustification + ::testRbacBypassesAreRecorded (phpunit) — the tests fail naming any cascade or _rbac bypass that has no reasoned entry in docs/authorization-decisions.md; it is a review rule with no rendered surface -->

- **GIVEN** a controller guard added under this change
- **WHEN** the code is reviewed
- **THEN** it MUST state which actor it refuses and why the data layer does not already refuse them

### Requirement: The exposure bound MUST be stated, not implied

Documentation of this finding MUST state that multitenancy remains enforced and that
the exposure is to authenticated users **within the same organisation**.

An unqualified "IDOR" reads as anonymous or cross-tenant and drives the wrong
priority; an unqualified "it's fine, RBAC covers it" is what produced this finding in
the first place. Both are wrong in the same way — they replace a measurement with a
summary.

#### Scenario: Cross-organisation access is still refused

- **GIVEN** an object in organisation A
- **AND** an authenticated user in organisation B
- **WHEN** the object is requested by id
- **THEN** the request MUST be refused by the multitenancy layer

### Requirement: Existing evidence rows are owned by the system

Every row of a schema that only Filinq's server writes (documentVersion,
publicationLogEntry, prohibitionOverrideAudit, signerRecord, signingSession,
signingRequest, anonymizationLink, sanitizationRecord, erasureCertificate,
legalHoldCase, subjectErasureRequest, publicationRecord, printJob) MUST be
owned by OpenRegister's system identity, including rows written before these
schemas became server-only, so the owner bypass cannot reopen one.

#### Scenario: a certificate written before the change

<!-- @e2e exclude covered by tests/unit/Repair/UnownEvidenceRecordsTest.php::testEvidenceTablesAreHandedToTheSystem + ::testOnlyServerOnlySchemasAreTouched (phpunit) — the repair step runs on upgrade; the tests assert the erasureCertificate rows' owner is set to the system identity (the owner bypass that would let the officer change them is OpenRegister's) -->

- GIVEN an `erasureCertificate` row whose owner is the officer who ran the erasure
- WHEN the app is upgraded
- THEN the row's owner is the system identity
- AND the officer can no longer change or delete it through the OpenRegister API

#### Scenario: a schema users still write

<!-- @e2e exclude covered by tests/unit/Repair/UnownEvidenceRecordsTest.php::testOnlyServerOnlySchemasAreTouched (phpunit) — the test asserts template and publicationConsent are not in the repair's schema list, so their rows keep their owner -->

- GIVEN a `template` row owned by the user who made it
- WHEN the app is upgraded
- THEN the row keeps its owner

#### Scenario: OpenRegister is not installed

<!-- @e2e exclude covered by tests/unit/Repair/UnownEvidenceRecordsTest.php::testWithoutOpenRegisterNothingChanges + tests/unit/Repair/UnownEvidenceRecordsEdgeTest.php::testAnUnreadableDatabaseChangesNothing (phpunit) — the tests assert no update runs and no exception escapes when OpenRegister's tables are absent or unreadable -->

- GIVEN OpenRegister's tables do not exist
- WHEN the repair step runs
- THEN it changes nothing and does not fail the upgrade
