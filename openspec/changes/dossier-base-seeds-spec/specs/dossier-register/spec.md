# Dossier register (delta)

## MODIFIED Requirements

### Requirement: Base schema holds a tenant's own legal bases

The system SHALL define a `base` schema with required `name` and `description` properties, stored under `components.schemas.base` in `filinq_register.json` with `slug: "base"` and `configuration.objectNameField: "name"`. The register SHALL ship no seeded `base` objects: the Woo Art. 5 grondslagen come from dossiq's list.

#### Scenario: The register ships no Woo base seed

- **WHEN** the seed objects of `filinq_register.json` are read for the `base` schema
- **THEN** none of them has a Woo Art. 5 slug

#### Scenario: The base schema requires a name and a description

- **WHEN** the `base` schema is read
- **THEN** `name` and `description` are required and declared

#### Scenario: Tenants can add their own bases

- **WHEN** a client posts a new `base` with a `name` and `description`
- **THEN** the object is created and is editable
