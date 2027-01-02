# Office suite portability (delta)

## MODIFIED Requirements

### Requirement: A suite MUST NOT be claimed as supported until it has been run

#### Scenario: A document may not be its own evidence

- **GIVEN** a claim introduced by an ADR in this programme
- **WHEN** that same programme relies on the claim to justify a substitution
- **THEN** the reliance MUST be treated as unsupported, because the ADR is where the claim entered rather than a source corroborating it
- @e2e exclude a writing rule for the authors and reviewers of ADRs: no code or documentation structure reads an ADR's claims, so it is checked when an ADR is reviewed and nothing a test can assert
