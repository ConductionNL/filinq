# Entity publication policies, delta

## MODIFIED Requirements

### Requirement: Conflict resolution MUST be prohibition-wins, deterministically

When a detected entity matches BOTH a `publicationProhibition` rule and an active `scope: "entity"` `publicationConsent` record, the matcher MUST return the prohibition, and a consent request for the entity MUST be refused with `PolicyRejectedException` naming the prohibition, so no per-document record is stored. The matching standing consent MUST be recorded in audit logs but MUST NOT be named in the refusal. There MUST NOT be a configuration option to invert this rule.

#### Scenario: Prohibition match short-circuits

- **GIVEN** an entity matching a `publicationProhibition` rule with UUID `R-PROHIBIT-1`
- **WHEN** a consent request is created for the entity during publication preparation
- **THEN** the create is refused with `PolicyRejectedException` carrying the rule's UUID and name
- **AND** no `publicationConsent` record is created or updated

#### Scenario: Both surfaces match — prohibition wins

- **GIVEN** an entity matching prohibition `R-PROHIBIT-2` AND standing consent `R-STANDING-2`
- **WHEN** the policy matcher is asked about the entity
- **THEN** it returns the prohibition `R-PROHIBIT-2`, and a consent request is refused naming it

#### Scenario: Multiple prohibitions match — deterministic precedence

- **GIVEN** an entity matching two `publicationProhibition` rules `R-PROHIBIT-3` and `R-PROHIBIT-4`
- **WHEN** a consent request is created for the entity
- **THEN** the refusal names the rule with the lower UUID, `R-PROHIBIT-3`
