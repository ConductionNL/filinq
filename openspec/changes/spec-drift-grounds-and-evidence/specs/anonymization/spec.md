# Anonymization (delta)

## MODIFIED Requirements

### Requirement: The Woo Art. 5 grounds MUST come from the grounds resolver, not a seed in the register

The `dossier` register's `base` schema MUST ship no Woo Art. 5 seed objects. The 19 exception grounds (legend A–S) MUST be read through `GET /apps/filinq/api/grounds`, which answers from dossiq's list or its read-only snapshot, and the `base` schema keeps a tenant's own bases only.

#### Scenario: The grounds are read from the resolver, not seeded

- **WHEN** the Filinq register configuration is imported
- **THEN** no `base` seed object carries a Woo Art. 5 slug (`art-5-*`) or a former canonical ground slug
- **AND** the grounds endpoint answers with the list the resolver returns
