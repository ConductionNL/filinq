---
status: done
---

# grondslag-proposal Specification

## Purpose
Proposes a legal basis (grondslag) for each detected entity from an instance-wide mapping of entity type to grondslag, configured on the Filinq admin settings page. The selectable entity types come from the anonymisation backend through OpenRegister, with a curated list as fallback; detection fills only relations whose bases are still empty.

## Requirements

### Requirement: Entity-type to grondslag mapping configuration
The system SHALL persist an instance-global mapping from entity type to grondslag, stored as a JSON object in Filinq app configuration under the key `filinq.grondslagen.entity_type_bases`. Each property key is an entity type identifier (e.g. `PERSON`, `BSN`); each value is an array of `base` (grondslag) slugs containing zero or more entries. The mapping SHALL be readable and writable through the Filinq settings service.

#### Scenario: Save an entity-type mapping

<!-- @e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testASavedMappingIsReadBackOnTheNextRead (phpunit) — the stored value has no screen of its own; the test saves a PERSON and a LOCATION mapping through updateSettings, asserts the exact JSON stored under filinq.grondslagen.entity_type_bases, and reads the same mapping back through LegalBasisProposalService::getMapping -->

- **GIVEN** an administrator on the Filinq settings page
- **WHEN** they map `PERSON` to the base `uitvoering-publiekrechtelijke-taak` and save
- **THEN** `filinq.grondslagen.entity_type_bases` contains `{"PERSON":["uitvoering-publiekrechtelijke-taak"]}`
- **AND** the value is returned on the next settings read

#### Scenario: Multiple bases for one type

<!-- @e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testTheAnonymisationSectionIsStored + tests/unit/Service/LegalBasisProposalServiceTest.php::testAStoredMappingReadsBackWithOrderAndWithoutUnconfiguredTypes (phpunit) — the stored value is app config behind the settings route; the tests assert the posted object is kept as JSON and two BSN bases read back as an array in their selected order -->

- **WHEN** an administrator selects two bases for `BSN`
- **THEN** the mapping value for `BSN` is an array containing both base slugs
- **AND** the order selected is preserved

#### Scenario: Unconfigured type has no entry

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testAStoredMappingReadsBackWithOrderAndWithoutUnconfiguredTypes (phpunit) — the test asserts the read mapping has no EMAIL key and reading EMAIL yields [] -->

- **WHEN** no base has been configured for `EMAIL`
- **THEN** the mapping contains no `EMAIL` key
- **AND** reading the mapping for `EMAIL` yields an empty result

### Requirement: Grondslag selector in admin settings
The Filinq admin settings panel SHALL present, for each available entity type, a control to select zero or more `base` records as the proposed grondslag for that type. The list of selectable `base` records SHALL be loaded from the `base` register so that operator-added bases appear automatically. The control SHALL allow multiple selections, defaulting to a single selection. Saving the selector SHALL persist to the entity-type mapping configuration.

#### Scenario: Available bases include operator-added ones

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testGetAvailableBasesIncludesOperatorAddedBase and testAnOperatorAddedBaseCanBeChosenAsTheProposal (phpunit) — the selector's data source, no screen asserted here; the tests assert an operator-added base record is listed among the available bases and, mapped to an entity type, is pre-filled on that type's relations -->

- **GIVEN** a municipality has added a custom `base` record `gemeentelijke-verordening`
- **WHEN** the administrator opens the grondslag selector for any entity type
- **THEN** `gemeentelijke-verordening` appears among the selectable bases
- **AND** it can be chosen as the proposed grondslag for that type

#### Scenario: Selection persists to the mapping

<!-- @e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testASavedMappingIsReadBackOnTheNextRead (phpunit) — the stored value has no screen of its own; the test saves a PERSON and a LOCATION mapping through updateSettings, asserts the exact JSON stored under filinq.grondslagen.entity_type_bases, and reads the same mapping back through LegalBasisProposalService::getMapping -->

- **WHEN** the administrator selects a base for `LOCATION` and saves the settings
- **THEN** the entity-type mapping configuration reflects the `LOCATION` selection

### Requirement: Selectable entity types from a curated list
The set of entity types offered in the selector SHALL come from a curated list maintained within Filinq, seeded from the entity types the configured anonymiser backend is known to emit. The list SHALL be available without contacting the backend. (Sourcing the list live from the backend is a planned enhancement, dependent on the backend exposing a supported-types endpoint; see design.md.)

#### Scenario: Selector lists the curated entity types

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testGetSelectableEntityTypesReturnsCuratedList (phpunit) — a service rule with no rendered surface; the test asserts PERSON, EMAIL, BSN, LOCATION and KENTEKEN are listed by a service built without any anonymiser backend or container -->
- **WHEN** the administrator opens the grondslag settings
- **THEN** the curated entity types (e.g. PERSON, LOCATION, ORGANIZATION, EMAIL, BSN) are listed for mapping
- **AND** rendering the list requires no call to the anonymiser backend

#### Scenario: Detected type absent from the curated list

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testUncuratedAndEmptyMappedTypesGetNoFallback (phpunit) — detection-time logic with no rendered surface; the test asserts a type outside getSelectableEntityTypes gets no update and its bases stay empty -->

- **GIVEN** a detected entity whose type is not present in the curated list
- **WHEN** its relation is created
- **THEN** no mapping exists for that type
- **AND** its `bases` is left empty per the unmapped-type rule

### Requirement: Proposed grondslag pre-filled at detection time
When entities are detected and their `EntityRelation` records are created or normalized, the system SHALL populate each relation's `bases` from the entity-type mapping for that entity's type, but ONLY when the relation's `bases` is empty. The system SHALL NOT modify a relation whose `bases` already contains one or more entries.

#### Scenario: Empty bases is pre-filled from the mapping

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testApplyProposalsFillsEmptyBases (phpunit) — the test asserts a PERSON relation with empty bases is updated once with the mapped bases -->

- **GIVEN** `PERSON` is mapped to `uitvoering-publiekrechtelijke-taak`
- **AND** a detected `PERSON` entity's relation has empty `bases`
- **WHEN** the entity relation is created at detection time
- **THEN** its `bases` is set to `[uitvoering-publiekrechtelijke-taak]`

#### Scenario: Operator-assigned bases are not clobbered

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testApplyProposalsSkipsNonEmptyBases (phpunit) — the test asserts a relation that already has bases is never updated -->

- **GIVEN** a detected entity's relation already has a non-empty `bases` (assigned by the operator)
- **WHEN** detection runs again over the same entity
- **THEN** its `bases` is left unchanged

#### Scenario: All mapped bases are applied

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testAllMappedBasesAreApplied (phpunit) — the test asserts a BSN relation receives both mapped bases in mapping order -->

- **GIVEN** `BSN` is mapped to two bases
- **AND** a detected `BSN` entity's relation has empty `bases`
- **WHEN** the relation is created at detection time
- **THEN** its `bases` contains both mapped bases

### Requirement: Unmapped entity types leave bases empty
When a detected entity's type has no entry in the mapping, or maps to an empty array, the system SHALL leave that relation's `bases` empty and SHALL NOT apply any default or catch-all grondslag.

#### Scenario: No mapping leaves the relation empty

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testUncuratedAndEmptyMappedTypesGetNoFallback + ::testApplyProposalsSkipsUnmappedType (phpunit) — the tests assert an IBAN relation (mapped to [] or unmapped) is never updated and keeps empty bases, with no fallback -->

- **GIVEN** no base is configured for `IBAN`
- **WHEN** a `IBAN` entity is detected and its relation created
- **THEN** the relation's `bases` is empty
- **AND** no fallback grondslag is applied

### Requirement: No retroactive re-proposal
Changing the entity-type mapping SHALL NOT alter `bases` on existing entity relations. A subsequent analysis run SHALL re-propose only onto relations whose `bases` are empty; relations that already have `bases` SHALL remain unchanged.

#### Scenario: Mapping change does not touch existing relations

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testApplyProposalsDoesNotRefreshFilledRelationAfterMappingChange (phpunit) — the test asserts a relation filled under an earlier mapping keeps old-basis after the mapping changes -->

- **GIVEN** a relation whose `bases` was pre-filled under an earlier mapping
- **WHEN** the administrator changes the mapping for that entity type
- **THEN** the existing relation's `bases` is unchanged

#### Scenario: Re-analysis only fills empty relations

<!-- @e2e exclude covered by tests/unit/Service/LegalBasisProposalServiceTest.php::testReAnalysisOnlyFillsTheEmptyRelation (phpunit) — the test asserts a re-run fills only the empty relation and leaves the operator-assigned one unchanged -->

- **GIVEN** one relation with empty `bases` and one with operator-assigned `bases`
- **WHEN** analysis is re-run with a mapping configured for that type
- **THEN** the empty relation receives the proposed bases
- **AND** the operator-assigned relation is unchanged

### Requirement: Proposed bases reuse the existing grondslag record
Proposed bases SHALL be stored in the same `EntityRelation.bases` field used for operator-assigned grondslag, so the existing grondslagen summary renders them without modification. The system SHALL NOT record or expose a distinction between system-proposed and operator-confirmed bases.

#### Scenario: Proposed bases appear in the grondslagen summary
- **GIVEN** a relation whose `bases` was pre-filled at detection time
- **WHEN** the grondslagen summary is generated for the document
- **THEN** the proposed bases are listed identically to manually assigned bases
- **AND** no "proposed" versus "confirmed" indicator is shown
- @e2e exclude covered by tests/unit/Service/LegalBasesSummaryServiceTest.php::testAProposedBasisIsListedLikeAnAssignedOne (phpunit); the summary reads one `bases` list per entity, so a proposed basis gets the same row keys and label text as an assigned one and no row carries a proposed or confirmed marker; the rendered PDF is not asserted there
