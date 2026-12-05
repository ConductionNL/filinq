# Delta: admin-settings

## ADDED Requirements

### Requirement: An up-to-date instance does not re-read the register file on every request

When the stored configuration version is at least the shipped register's
version, the templateVersion register and schema are set, and the object type
bindings were provisioned for the shipped version, the boot SHALL NOT build the
settings service nor read the shipped register file. In every other case, and
when that check cannot be made, the boot SHALL initialize as before.

#### Scenario: A request to an up-to-date instance

- **GIVEN** an instance that imported and provisioned the shipped version
- **WHEN** any request boots filinq
- **THEN** `lib/Settings/filinq_register.json` is not read (its version comes from the local cache) and `SettingsService` is not built

#### Scenario: A new version is shipped

- **GIVEN** the app was updated and the shipped register's version is newer than the stored one
- **WHEN** the next request boots filinq
- **THEN** the settings are imported as before
