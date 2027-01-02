---
status: in-progress
---

**Status**: in-progress
**Scope**: filinq
**OpenSpec changes**:
- [anonymization-review-workbench](../../changes/anonymization-review-workbench/) _(active)_ — consolidated-entities response gains `standingConsentMatch` (sibling of `prohibitionMatch`, pre-excluding matched entities) and the batch anonymize commit gains the per-document checked-gate precondition (kind: code)

## Purpose

<!--
  WHOLE-SPEC `@e2e exclude` REMOVED 2026-08-11 — IT WAS FALSE, AND IT SUPPRESSED
  ALL 23 SCENARIO ROWS IN THIS FILE (22 distinct refs; two requirements share
  the title "Apply confidence threshold", and duplicate titles collapse to one
  slug — ConductionNL/.github#354).

  The removed reason read:

    "entity review UI for batch anonymization is not yet shipped in the current
     Filinq release (v0.0.34) — batch entity consolidation endpoint and review
     table are unbuilt; covered by PHPUnit and API contract tests when
     implemented"

  It names a RELEASE VERSION and a STATE OF THE WORLD, which is the kind of
  waiver that rots. Both of its factual halves are false at 0.0.46, and each was
  falsifiable in one command:

  (a) THE CONSOLIDATED-ENTITIES ENDPOINT IS BUILT AND ANSWERS. Measured on a
      freshly seeded NC 34 rig, printing the status code every time:

        POST /api/anonymization/batch/folder        -> 200  (batchId, 3 files)
        POST /api/anonymization/batch/{id}/extract  -> 200  {"batchStatus":"review"}
        GET  /api/anonymization/batch/{id}/entities -> 200  2 entities, each
             carrying type / value / highestConfidence / fileCount / included
             AND the two later-added fields prohibitionMatch + suggestedBases.

      `appinfo/routes.php` has declared `batchAnonymization#batchEntities` at
      `api/anonymization/batch/{batchId}/entities` for as long as the waiver has
      existed.

  (b) THE REVIEW TABLE IS BUILT AND RENDERS. `src/views/anonymization/
      EntityReviewTable.vue` implements the summary bar, the search box, the
      type filter, Select/Deselect All Visible, sortable column headers and the
      per-row include checkbox; `FolderAnonymizationView.vue` renders it under
      `v-if="store.batchStatus === 'review'"` on the live `/folder-anonymization`
      route, which the folder-analysis flow reaches.

  Its escape clause — "covered by PHPUnit and API contract tests WHEN
  IMPLEMENTED" — was conditional on an event that has happened, and the
  condition was never revisited. And because gate-19 scores an `@e2e exclude` as
  POSITIVE coverage (ConductionNL/.github#345), these scenarios were not merely
  unenforced: they were counted as covered.

  `tests/e2e/workflows/entity-review.spec.ts` now covers 11 of them with real,
  asserting Playwright tests. The remaining scenarios are deliberately left
  UNCOVERED rather than re-excluded, and this file will therefore report gate-19
  findings until they are written. That is the number becoming honest, and the
  fix is a test, never a restored waiver. They need one of three fixtures this
  environment cannot produce: a SECOND entity type, an entity BELOW the
  confidence threshold (the regex-only backend emits CUSTOM_DICTIONARY at
  confidence 1.00 and nothing else), or a dossier-bound batch. A scenario-level
  exclusion naming that environment state would be a fresh instance of the exact
  defect this comment records.

  See ConductionNL/filinq#431.
-->

## Requirements

### Requirement: Consolidated entity list endpoint
The system SHALL provide `GET /api/anonymization/batch/{batchId}/entities` that returns all unique entities detected across all files in the batch. Entities SHALL be deduplicated by value (case-insensitive). Each entity SHALL include: type, value, highestConfidence (maximum confidence across all files), fileCount (number of files containing this entity), and included (boolean, pre-set based on active WOO profile). Uses OpenRegister's EntityRelationMapper for entity data.

#### Scenario: Retrieve consolidated entities for review
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities` is called for a batch in "review" status
- **THEN** the response includes a deduplicated entities array sorted by confidence descending
- **AND** each entity has type, value, highestConfidence, fileCount, and included fields
- **AND** entities matching the WOO anonymize profile have included=true
- **AND** entities matching the WOO keep profile have included=false

#### Scenario: Entities endpoint for non-review batch
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities` is called for a batch still in "extracting" status
- **THEN** the system returns HTTP 409 with error "Batch extraction is not yet complete"

### Requirement: Entity toggle in review
The system SHALL allow users to toggle individual entities on/off via the frontend entity review table. The frontend SHALL send the final reviewed entity list (with included=true entities only) to `POST /api/anonymization/batch/{batchId}/anonymize`. Entity toggling is a frontend-only concern — the backend receives the final list.

#### Scenario: User excludes an entity from anonymization
- **WHEN** a user unchecks "Gemeente Utrecht" (type: ORGANIZATION) in the entity review table
- **THEN** the entity's included flag is set to false in the frontend state
- **AND** when anonymization is triggered, "Gemeente Utrecht" is NOT included in the entities array sent to the backend

#### Scenario: User includes a previously excluded entity
- **WHEN** a user checks a previously unchecked entity
- **THEN** the entity's included flag is set to true
- **AND** it will be included in the anonymization request

### Requirement: Confidence threshold filter
The system SHALL support a configurable confidence threshold. The `GET /api/anonymization/batch/{batchId}/entities` endpoint SHALL accept an optional `minConfidence` query parameter (float 0.0-1.0, default 0.0). Entities below the threshold SHALL have included=false and SHALL be visually flagged as "low confidence" in the frontend. This supports GDPR Article 5(1)(d) accuracy principle — avoiding false-positive anonymization.

#### Scenario: Apply confidence threshold

<!-- @e2e exclude covered by tests/unit/Service/EntityConsolidationServiceTest.php::testConsolidateEntitiesMergesAndSurvivesFailingHints (phpunit) — no rendered surface here; the test asserts an entity below the minimum confidence is not included even though the WOO profile says anonymise, and the one above it is -->
- **WHEN** `GET /api/anonymization/batch/{batchId}/entities?minConfidence=0.7` is called
- **THEN** entities with highestConfidence >= 0.7 have included=true (subject to WOO profile)
- **AND** entities with highestConfidence < 0.7 have included=false regardless of WOO profile

#### Scenario: Default threshold includes all entities
- **WHEN** no minConfidence parameter is provided
- **THEN** all entities are evaluated against the WOO profile only (no confidence filtering)

### Requirement: Entity search and filter in UI
The frontend entity review table SHALL support text search (filtering entities by value substring) and type filter (dropdown to filter by entity type: PERSON, ORGANIZATION, EMAIL, PHONE, BSN, IBAN, ADDRESS, LOCATION, DATE, OTHER). Filters SHALL be combinable (search + type filter). The table SHALL show entity count matching the current filter.

#### Scenario: Search entities by value
- **WHEN** a user types "Utrecht" in the entity search box
- **THEN** only entities whose value contains "Utrecht" (case-insensitive) are shown
- **AND** the filtered count is displayed (e.g., "3 of 45 entities")

#### Scenario: Filter entities by type

<!-- @e2e exclude covered by tests/vitest/EntityReviewTableFilters.spec.js::shows only the entities of the chosen type (vitest) — the table logic is asserted without a browser; the test asserts choosing PERSON leaves only PERSON entities in the visible list -->
- **WHEN** a user selects "PERSON" from the type dropdown
- **THEN** only entities with type "PERSON" are shown
- **AND** the filtered count updates accordingly

#### Scenario: Combined search and type filter

<!-- @e2e exclude covered by tests/vitest/EntityReviewTableFilters.spec.js::combines the search text and the type, matching the value case-insensitively (vitest) — the table logic is asserted without a browser; the test asserts a search for Jan with the PERSON type leaves only PERSON values containing it -->
- **WHEN** a user searches "Jan" AND selects type "PERSON"
- **THEN** only PERSON entities whose value contains "Jan" are shown

### Requirement: Bulk entity actions
The frontend SHALL support "Select All Visible" and "Deselect All Visible" actions that toggle the included flag for all currently visible (filtered) entities. This enables efficient review of large entity lists.

#### Scenario: Select all visible entities
- **WHEN** a user has filtered to show only PERSON entities and clicks "Select All Visible"
- **THEN** all visible PERSON entities have included=true
- **AND** entities hidden by the filter are not affected

#### Scenario: Deselect all visible entities
- **WHEN** a user clicks "Deselect All Visible" with no filter active
- **THEN** all entities have included=false

### Requirement: Entity review UI layout
The frontend SHALL display the entity review as a table with columns: checkbox (included toggle), Type (badge), Value (text), Confidence (percentage), Files (count). The table SHALL be sortable by any column. Low-confidence entities (below threshold) SHALL have a visual indicator (warning icon). The review step SHALL show a summary bar: "X of Y entities selected for anonymization across Z files".

#### Scenario: Display entity review table
- **WHEN** a batch enters "review" status and the user views the entity review
- **THEN** a table is shown with all consolidated entities
- **AND** each row has a checkbox, type badge, value, confidence percentage, and file count
- **AND** a summary bar shows selected/total entity counts and file count

#### Scenario: Sort entities by confidence

<!-- @e2e exclude covered by tests/vitest/EntityReviewTableFilters.spec.js::sorts by confidence highest first, and the second click on the header reverses it (vitest) — the table logic is asserted without a browser; the test asserts the default order is highest confidence first and a click on the header reverses it -->
- **WHEN** a user clicks the "Confidence" column header
- **THEN** entities are sorted by confidence descending (highest first)
- **AND** clicking again sorts ascending

### Requirement: The consolidated-entities endpoint response MUST include `prohibitionMatch` per entity

The endpoint `GET /api/anonymization/batch/{batchId}/entities` (per the existing capability) MUST include a `prohibitionMatch` field on every entity entry. The field follows the same shape as defined in the `anonymization` delta:

- `null` — no prohibition rule matches the entity, OR
- `{ ruleId, ruleName, highConfidence }` — a prohibition rule matched.

The matcher consulted at this endpoint MUST be the same `PolicyMatchService` used by the extract endpoint and the gate. Confidence used for `highConfidence` SHOULD be the entity's `highestConfidence` across the batch (already exposed by the existing endpoint).

#### Scenario: Entity with no prohibition match returns null

- **GIVEN** a batch with an entity that no prohibition rule matches
- **WHEN** the consolidated-entities endpoint is called
- **THEN** the entity entry has `prohibitionMatch: null`

#### Scenario: High-confidence prohibition match is reported

- **GIVEN** a batch entity with `highestConfidence: 0.93` matching prohibition rule `R-X` (primaryName "Beschermde Getuige A")
- **WHEN** the endpoint is called
- **THEN** the entity entry has `prohibitionMatch: {ruleId: "R-X", ruleName: "Beschermde Getuige A", highConfidence: true}`

#### Scenario: Highest-confidence reading is used across the batch

<!-- @e2e exclude covered by tests/unit/Service/EntityConsolidationProhibitionTest.php::testTheHighestConfidenceAcrossTheFilesDecidesHighConfidence (phpunit) — no rendered surface; the test reads one entity at 0.78, 0.91 and 0.62 in three files against a 0.85 threshold and asserts highestConfidence 0.91, fileCount 3 and prohibitionMatch.highConfidence true -->

- **GIVEN** an entity detected in three files within a batch at confidences 0.62, 0.78, 0.91
- **AND** the entity matches a prohibition rule
- **AND** the configured threshold is 0.85
- **WHEN** the endpoint is called
- **THEN** `prohibitionMatch.highConfidence` is `true` (because the highest confidence — 0.91 — is above threshold)

### Requirement: The consolidated-entities endpoint response MUST include `suggestedBases[]` per entity

Each entity entry MUST include a `suggestedBases` field — an array of UUIDs auto-derived from the `bases[]` of the dossier the batch's files belong to. If a file does not belong to a dossier, or the dossier has empty `bases[]`, `suggestedBases` MUST be an empty array.

The field is a hint for the review UI's grondslag picker. The actual `bases[]` chosen by the operator is sent on the anonymise request and may differ from `suggestedBases`.

#### Scenario: Dossier-bound files inherit the dossier's bases

<!-- @e2e exclude covered by tests/unit/Service/BasesResolverServiceTest.php::testDossierBoundBatchReturnsDossierBases and tests/unit/Service/EntityConsolidationProhibitionTest.php::testSuggestedBasesAttachedToEachEntity (phpunit) — no rendered surface here; the tests assert the resolver returns the dossier's two bases for a dossier-bound batch and every consolidated entity carries them -->

- **GIVEN** a batch whose files all belong to a dossier with `bases: ["uuid-base-a", "uuid-base-b"]`
- **WHEN** the consolidated-entities endpoint is called
- **THEN** every entity entry has `suggestedBases: ["uuid-base-a", "uuid-base-b"]`

#### Scenario: Files not in a dossier yield empty suggestedBases

- **GIVEN** a batch whose files do not belong to any dossier
- **WHEN** the endpoint is called
- **THEN** every entity entry has `suggestedBases: []`

#### Scenario: Dossier with empty bases yields empty suggestedBases

<!-- @e2e exclude covered by tests/unit/Service/BasesResolverServiceTest.php::testEmptyDossierBasesReturnsEmptyArray (phpunit) — no rendered surface here; the test asserts a dossier with no bases resolves to an empty list -->

- **GIVEN** a batch whose files belong to a dossier with `bases: []` (e.g. a draft dossier)
- **WHEN** the endpoint is called
- **THEN** every entity entry has `suggestedBases: []`

#### Scenario: Files spread across dossiers — union of dossier bases

<!-- @e2e exclude covered by tests/unit/Service/BasesResolverServiceTest.php::testMultiDossierUnionIsDeduplicatedAndComplete (phpunit) — no rendered surface here; the test asserts two dossiers with overlapping bases resolve to the deduplicated union A, B, C -->

- **GIVEN** a batch whose files belong to two different dossiers, with bases `["A"]` and `["B", "C"]` respectively
- **WHEN** the endpoint is called
- **THEN** every entity entry has `suggestedBases: ["A", "B", "C"]` (union, deduplicated)

### Requirement: The change MUST be additive and non-breaking

Pre-change clients reading only the existing fields (type, value, highestConfidence, fileCount, included) MUST continue to work without modification.

#### Scenario: Pre-change client continues to work

- **GIVEN** a pre-change client reading the consolidated-entities response
- **WHEN** the client receives a response with new `prohibitionMatch` and `suggestedBases` fields
- **THEN** the client's existing code reading the unchanged fields works without modification
- **AND** the response is a strict superset of the pre-change shape

### Requirement: Consolidated entities carry `standingConsentMatch` (REQ-DDARW-010)

The endpoint `GET /api/anonymization/batch/{batchId}/entities` MUST include
a `standingConsentMatch` field on every entity entry, the standing-consent
sibling of `prohibitionMatch`: `null` when no active standing-consent rule
matches, else `{ ruleId, ruleName }`. It MUST come from the same
`PolicyMatchService::match()` pass that produces `prohibitionMatch`, and an
entity with a `standingConsentMatch` MUST be pre-set `included: false`. The
change MUST be additive.

#### Scenario: A pre-change client keeps working


- GIVEN a client that reads only the fields the endpoint returned before this change
- WHEN the consolidated-entities endpoint is called
- THEN every pre-change field is present and unchanged, so the client keeps working
- AND a standing-consent pre-exclusion overrides the WOO-profile pre-selection for that entity, mirroring the review pre-application
- @e2e exclude covered in part by tests/unit/Service/EntityConsolidationProhibitionTest.php::testPreChangeFieldsRemainIntact and tests/unit/Service/Review/StandingConsentMatchTest.php::testAStandingConsentMatchPreExcludesTheEntity (phpunit): the pre-change fields of an entity are present and unchanged beside the new ones, and a standing-consent match pre-excludes the entity; the overriding of the WOO-profile pre-selection is not asserted as such

#### Scenario: Standing-consent match pre-excludes a batch entity

- GIVEN an active standing consent for "Gemeente Voorbeeldstad" (ORGANIZATION)
- AND a batch in review status containing that entity with the WOO profile pre-selecting ORGANIZATION as keep
- WHEN the consolidated-entities endpoint is called
- THEN the entity entry has `standingConsentMatch: {ruleId, ruleName}` and `included: false`
- @e2e exclude batch API response-shape contract; covered by PHPUnit (tests/unit/Controller/BatchAnonymizationControllerTest.php) and Newman batch contracts

#### Scenario: No standing-consent rule matches

- GIVEN a batch entity that no standing-consent rule matches
- WHEN the endpoint is called
- THEN the entity entry has `standingConsentMatch: null`
- @e2e exclude batch API response-shape contract; covered by PHPUnit (tests/unit/Controller/BatchAnonymizationControllerTest.php)

#### Scenario: Prohibition wins over standing consent

- GIVEN a batch entity matched by both an active prohibition and an active standing consent
- WHEN the endpoint is called
- THEN `prohibitionMatch` is set and `standingConsentMatch` is `null`
- AND the entity is pre-set `included: true`
- @e2e exclude matcher precedence already unit-covered in PolicyMatchService; asserted by PHPUnit, not UI

### Requirement: Batch anonymize respects the per-document checked gate (REQ-DDARW-011)

`POST /api/anonymization/batch/{batchId}/anonymize` MUST evaluate the
per-document checked gate (`documentReview` objects, gate mode
`filinq.review.checked_gate`) for every non-error file in the batch before
anonymizing anything, in addition to (not instead of) the existing
prohibition gate. In `enforced` mode (default) a batch with an unchecked file
MUST be refused, committing no file; in `advisory` mode the endpoint MUST
proceed and include the `checkedGate` verdict in the response.

#### Scenario: Advisory mode proceeds with the verdict

- GIVEN gate mode `advisory` and a review-status batch with an unchecked file
- WHEN the batch anonymize endpoint is called
- THEN the batch is anonymized and the response includes the `checkedGate` verdict

#### Scenario: Batch with one unchecked file is refused atomically

- GIVEN gate mode `enforced` and a review-status batch of 3 files with 2 checked and 1 unchecked
- WHEN the batch anonymize endpoint is called with a reviewed entity list
- THEN the system returns HTTP 409 with `reason: "documents_not_reviewed"` and the unchecked file listed in an `uncheckedFiles` array (fileId + fileName)
- AND no file in the batch is anonymized
- @e2e exclude batch API gate contract; covered by PHPUnit (tests/unit/Controller/BatchAnonymizationControllerTest.php) and Newman batch contracts

#### Scenario: Fully checked batch proceeds

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN gate mode `enforced` and a review-status batch whose files are all checked
- WHEN the batch anonymize endpoint is called
- THEN anonymization proceeds exactly as before this change
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts
