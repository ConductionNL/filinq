---
status: in-progress
---

# Admin Settings

**OpenSpec changes**
- multi-tenant-hardening

## Purpose

Provides configuration management for Filinq, including OpenRegister integration setup, GDPR consent period configuration, and metadata enrichment feature toggles. Settings are exposed both via the Nextcloud Admin Settings panel (under a dedicated Filinq section) and via a REST API. On application boot, Filinq automatically initializes its OpenRegister configuration by importing the register/schema definitions from `filinq_register.json`.

## Requirements

### Requirement: Nextcloud Admin Panel Integration (REQ-SET-01)

**Priority:** MUST

Filinq registers a dedicated section in the Nextcloud admin settings panel with its own icon, accessible only to administrators.

#### Scenario: Admin opens Filinq settings section
- GIVEN an administrator is logged into Nextcloud
- WHEN they navigate to Admin Settings
- THEN a "Filinq" section appears in the left navigation
- AND it uses the Filinq app icon (`app-dark.svg`)
- AND clicking it renders the Filinq settings page

#### Scenario: Non-admin cannot access settings
- GIVEN a regular user is logged into Nextcloud
- WHEN they navigate to Admin Settings
- THEN the Filinq section is not visible
- AND direct URL access to the settings page returns a 403 error

#### Scenario: Settings page renders Vue component
- GIVEN an administrator opens the Filinq settings section
- WHEN the settings page loads
- THEN the `Settings.vue` component is rendered via the `settings` entry point
- AND all configuration sections are displayed in NcSettingsSection blocks

#### Scenario: Settings section registration
@e2e exclude pure PHP class registration — verified by Nextcloud admin panel presence (covered by admin-opens-filinq-settings-section)
- GIVEN Filinq is installed and enabled
- WHEN Nextcloud loads admin sections
- THEN `OCA\Filinq\Settings\FilinqAdmin` (ISettings) provides the form template
- AND `OCA\Filinq\Sections\FilinqAdmin` (IIconSection) provides the section with icon

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-001 | Filinq has a dedicated admin section in the Nextcloud admin settings panel | MUST | Implemented |
| SET-002 | The admin section uses the Filinq app icon (`app-dark.svg`) | MUST | Implemented |
| SET-003 | The admin section is registered via `OCA\Filinq\Settings\FilinqAdmin` (ISettings) and `OCA\Filinq\Sections\FilinqAdmin` (IIconSection) -- two separate classes in different namespaces | MUST | Implemented |
| SET-004 | Settings are rendered using a Vue component (`Settings.vue`) via the `settings` entry point | MUST | Implemented |

### Requirement: OpenRegister Integration Configuration (REQ-SET-02)

**Priority:** MUST

Administrators can configure which OpenRegister register and schema to use for consent object storage, with validation and discovery of available registers.

#### Scenario: Configure consent register and schema
- GIVEN an administrator opens the Filinq admin settings
- AND OpenRegister is installed and enabled (>= v0.2.10)
- WHEN they select a register from the available registers dropdown
- AND select a schema from the schemas within that register
- AND click Save
- THEN the register and schema IDs are stored in IAppConfig as `publicationConsent_register` and `publicationConsent_schema`
- AND consent endpoints use the newly configured register/schema

#### Scenario: OpenRegister version check fails
@e2e exclude pure backend version-gate logic; tested by PHPUnit; no reproducible UI state in this env (OR meets version)
- GIVEN OpenRegister is installed but version is 0.2.9 (below minimum 0.2.10)
- WHEN the settings service checks OpenRegister availability
- THEN `isOpenRegisterInstalled()` returns false
- AND the settings page shows register configuration as unavailable

#### Scenario: OpenRegister not installed
- GIVEN OpenRegister is not installed
- WHEN an administrator opens Filinq admin settings
- THEN a warning NcNoteCard is displayed: "Open Registers is not installed"
- AND an "Install Open Registers" button is shown linking to the Nextcloud app store
- AND register/schema selectors are not displayed

#### Scenario: Schema listing excludes properties
@e2e exclude API response shape — backend serialization verified by PHPUnit; not observable in UI (properties column never rendered)
- GIVEN OpenRegister is installed with multiple registers containing schemas
- WHEN the settings page fetches available registers
- THEN each schema in the response excludes the `properties` field for cleaner display
- AND only essential schema metadata (id, name, slug) is included

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-010 | Check if OpenRegister is installed and meets minimum version requirement (>= 0.2.10) | MUST | Implemented |
| SET-011 | Check if OpenRegister is enabled for the current user | MUST | Implemented |
| SET-012 | Display a warning NcNoteCard when OpenRegister is not installed, with an install button | MUST | Implemented |
| SET-013 | List all available registers with their schemas for selection | MUST | Implemented |
| SET-014 | Configure the publicationConsent object type with a selected register and schema | MUST | Implemented |
| SET-015 | Store register/schema configuration as `publicationConsent_register`, `publicationConsent_schema`, `publicationConsent_source` in IAppConfig | MUST | Implemented |
| SET-016 | Schema listing excludes the `properties` field for cleaner API responses | MUST | Implemented |

### Requirement: Auto-Initialization on Boot (REQ-SET-03)

**Priority:** MUST

On application boot, Filinq automatically imports its register/schema definitions from a versioned JSON file, ensuring the required data structures exist in OpenRegister.

#### Scenario: First boot auto-initialization
@e2e exclude pure backend initialization flow — Application::boot() logic verified by PHPUnit; not observable in UI
- GIVEN Filinq is freshly installed
- AND OpenRegister is installed and enabled (>= v0.2.10)
- WHEN the app boots for the first time
- THEN `Application::boot()` calls `SettingsService::initialize()`
- AND the Filinq Register and PublicationConsent schema are auto-created from `filinq_register.json`
- AND the `configuration_version` is updated to the version in the JSON file

#### Scenario: First boot binds the object types to the app's register
@e2e exclude pure backend initialization — verified by PHPUnit (tests/unit/Service/ObjectTypeBindingProvisionerTest.php, tests/unit/Service/SettingsInitializerFlowTest.php::testBindingsAreProvisionedOncePerVersion)
- GIVEN Filinq's register has been imported and an object type has no `<type>_register` app-config key yet
- WHEN the app boots
- THEN `<type>_register`, `<type>_schema` and `<type>_source` are written from the schema of that slug in the `filinq` register
- AND a binding an administrator chose is never changed, and this runs once per configuration version (again on the next boot while the register is not found)

#### Scenario: Version-gated configuration import
@e2e exclude pure backend version-gate on initialization — verified by PHPUnit; not UI-observable
- GIVEN Filinq has been initialized with configuration_version "0.0.1"
- AND the `filinq_register.json` file has been updated to version "0.0.2"
- WHEN the app boots
- THEN the configuration is re-imported because the JSON version is higher
- AND `configuration_version` is updated to "0.0.2"

#### Scenario: Same version skips re-import
@e2e exclude pure backend idempotency guard — verified by PHPUnit; not UI-observable
- GIVEN Filinq has been initialized with configuration_version "0.0.1"
- AND the `filinq_register.json` file has version "0.0.1"
- WHEN the app boots
- THEN the configuration import is skipped (versions match)
- AND no unnecessary writes to OpenRegister occur

#### Scenario: Initialization failure does not crash app
@e2e exclude backend silent-fail behavior — verified by PHPUnit; not observable in UI without forced failure injection
- GIVEN Filinq is booting
- AND OpenRegister's ConfigurationService throws an exception during import
- WHEN Application::boot() calls initialize()
- THEN the error is logged
- AND the app continues to start normally (silent failure)
- AND the settings page still renders

#### Scenario: JSON file validation
@e2e exclude pure backend file-validation chain — verified by PHPUnit unit tests
- GIVEN the `filinq_register.json` file exists in `lib/Settings/`
- WHEN SettingsService reads the file during initialization
- THEN file existence, readability, JSON validity, and version presence are all validated
- AND descriptive RuntimeException messages are thrown for each validation failure

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-020 | On Application::boot(), automatically import configuration from `filinq_register.json` via ConfigurationService::importFromApp() | MUST | Implemented |
| SET-021 | Configuration import is version-gated: only runs if the JSON version is higher than the stored configuration_version | MUST | Implemented |
| SET-022 | Initialization failures are logged but do not prevent app startup (silent failure) | MUST | Implemented |
| SET-023 | The `filinq_register.json` file follows OpenAPI 3.0.0 format with `x-openregister` extensions | MUST | Implemented |

### Requirement: WOO Consent Period Configuration (REQ-SET-04)

**Priority:** MUST

Administrators can configure the publication objection period per WOO requirements, with validation ensuring compliance with the minimum 4-week objection period.

#### Scenario: Adjust objection period to 42 days
- GIVEN an administrator opens the Filinq admin settings
- WHEN they change the objection period to 42 days
- AND click Save All Settings
- THEN the `publication_objection_period_days` is updated to "42"
- AND new consent records will use a 42-day objection deadline

#### Scenario: Objection period below minimum
- GIVEN an administrator opens the Filinq admin settings
- WHEN they attempt to set the objection period to 14 days (below WOO minimum of 28)
- THEN the input accepts the value (1-365 range) but descriptive text warns about WOO 4-week minimum
- AND the administrator is informed this may violate WOO requirements

#### Scenario: Default objection period
@e2e exclude consent record creation is not UI-accessible (no POST /api/consents endpoint); backend default verified by PHPUnit
- GIVEN Filinq is freshly installed with no custom settings
- WHEN a consent record is created
- THEN the default objection period of 28 days (4 weeks) is used
- AND this satisfies the WOO minimum requirement

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-030 | Configure the publication objection period in days (default: 28) | MUST | Implemented |
| SET-031 | Objection period input accepts values from 1 to 365 | MUST | Implemented |
| SET-032 | Display descriptive text referencing WOO minimum 4-week requirement | MUST | Implemented |

### Requirement: Metadata Enrichment Feature Toggles (REQ-SET-05)

**Priority:** MUST

Administrators can independently toggle language detection, keyword extraction, and topic classification features on or off.

#### Scenario: Disable keyword extraction
- GIVEN an administrator opens the Filinq admin settings
- WHEN they toggle off keyword extraction
- AND click Save All Settings
- THEN `enable_keyword_extraction` is set to "0"
- AND the event listener skips keyword extraction on new/updated objects
- AND language detection and topic classification continue to run

#### Scenario: All enrichment features enabled by default
- GIVEN Filinq is freshly installed
- WHEN an administrator opens the settings page
- THEN all three toggles (language detection, keyword extraction, topic classification) are enabled
- AND each toggle uses an NcCheckboxRadioSwitch component with descriptive label

#### Scenario: Disable all enrichment features
@e2e exclude event-listener behavior is not observable in UI — backend side-effect verified by PHPUnit; UI part (saving toggles) covered by disable-keyword-extraction test
- GIVEN an administrator toggles off all three enrichment features
- AND clicks Save All Settings
- WHEN an ObjectCreatedEvent fires in OpenRegister
- THEN the event listener checks settings and finds all features disabled
- AND no metadata enrichment processing occurs

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-040 | Toggle language detection on/off (`enable_language_detection`, default: enabled) | MUST | Implemented |
| SET-041 | Toggle keyword extraction on/off (`enable_keyword_extraction`, default: enabled) | MUST | Implemented |
| SET-042 | Toggle topic classification on/off (`enable_topic_classification`, default: enabled) | MUST | Implemented |
| SET-043 | Toggles use NcCheckboxRadioSwitch components with descriptive labels | MUST | Implemented |

### Requirement: Settings REST API (REQ-SET-06)

**Priority:** MUST

Settings can be retrieved and updated programmatically via REST API endpoints.

#### Scenario: Retrieve all settings
@e2e exclude raw API response shape — SettingsController JSON structure verified by PHPUnit; UI displays parsed values (covered by other settings UI tests)
- GIVEN Filinq is configured with consent register and enrichment toggles
- WHEN GET /api/settings is called
- THEN the response includes objectTypes, openRegisters flag, availableRegisters, configuration object, and feature toggle values
- AND the response format matches the documented structure

#### Scenario: Update settings via API
@e2e exclude direct REST API call — backend IAppConfig update verified by PHPUnit; UI save flow covered by adjust-objection-period test
- GIVEN an authenticated administrator
- WHEN POST /api/settings is called with `{"publication_objection_period_days": "42"}`
- THEN the setting is updated in IAppConfig
- AND the response includes the updated value
- AND a log entry confirms the update

#### Scenario: Array values are JSON-encoded
@e2e exclude backend serialization detail — verified by PHPUnit; no UI surface for array settings
- GIVEN an authenticated administrator
- WHEN POST /api/settings is called with an array value `{"custom_list": ["a", "b"]}`
- THEN the array is JSON-encoded before storage in IAppConfig
- AND retrieving the setting returns the JSON string

#### Scenario: Empty keys are skipped
@e2e exclude backend input-sanitization — verified by PHPUnit; not observable via UI
- GIVEN an authenticated administrator
- WHEN POST /api/settings is called with `{"": "some_value"}`
- THEN the empty key is skipped with a warning log
- AND no error is returned

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-050 | Retrieve all settings via `GET /api/settings` | MUST | Implemented |
| SET-051 | Update settings via `POST /api/settings` | MUST | Implemented |
| SET-052 | Settings response includes: objectTypes, openRegisters flag, availableRegisters list, configuration object, and individual setting values | MUST | Implemented |
| SET-053 | Array/object values are JSON-encoded before storage in IAppConfig | MUST | Implemented |
| SET-054 | Empty keys are skipped with a warning log during update | MUST | Implemented |

### Requirement: SettingsService Public Helper Methods (REQ-SET-07)

**Priority:** MUST

SettingsService exposes reusable public methods for OpenRegister service resolution and availability checking, used by other Filinq services and controllers.

#### Scenario: ConsentController uses getObjectService
@e2e exclude internal DI wiring — SettingsService helper method verified by PHPUnit; no direct UI surface
- GIVEN ConsentController needs to query consent records
- WHEN it calls `$this->settingsService->getObjectService()`
- THEN the ObjectService is lazily resolved from the container
- AND the controller can query consent records directly

#### Scenario: OpenRegister not available throws RuntimeException
@e2e exclude backend exception propagation — verified by PHPUnit; no reproducible UI state in this env
- GIVEN OpenRegister is not installed
- WHEN any service calls `getObjectService()` or `getConfigurationService()`
- THEN a `\RuntimeException` is thrown with descriptive message
- AND the caller can handle the exception gracefully

#### Scenario: Initialize checks both installed and enabled
@e2e exclude backend initialization guards — verified by PHPUnit; not directly observable in UI
- GIVEN Filinq is booting
- WHEN `initialize()` is called
- THEN it first checks `isOpenRegisterInstalled()` for version >= 0.2.10
- AND then checks `isOpenRegisterEnabled()` for current user
- AND proceeds only if both return true

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-060 | `isOpenRegisterInstalled()` checks installation status and optional version minimum (default 0.2.10) | MUST | Implemented |
| SET-061 | `isOpenRegisterEnabled()` checks if OpenRegister is enabled for the current user | MUST | Implemented |
| SET-062 | `getObjectService()` provides public access to the OpenRegister ObjectService via lazy resolution | MUST | Implemented |
| SET-063 | `getConfigurationService()` provides public access to the OpenRegister ConfigurationService via lazy resolution | MUST | Implemented |
| SET-064 | Both service getters throw `\RuntimeException` when OpenRegister is not available | MUST | Implemented |

### Requirement: App Metadata and Compatibility (REQ-SET-08)

**Priority:** MUST

Filinq declares platform compatibility and app identity in its `appinfo/info.xml`. The declared
compatibility SHALL match what the manifest actually enforces at install time: PHP **8.3+** with
64-bit integer support, and Nextcloud **30 through 34**. PostgreSQL 10+ is the primary database,
with SQLite and MySQL 8.0+ also supported.

#### Scenario: Database compatibility verification
@e2e exclude app metadata in info.xml — platform compatibility verified at install time by Nextcloud; not UI-observable
- GIVEN Filinq is installed on a PostgreSQL 10+ server
- WHEN the app is enabled
- THEN the app functions correctly with PostgreSQL as the primary database
- AND SQLite and MySQL 8.0+ are also supported

#### Scenario: PHP version check
@e2e exclude app metadata in info.xml — PHP version gate enforced by Nextcloud at install time; not UI-testable
- GIVEN a server running PHP 8.2
- WHEN attempting to install Filinq
- THEN the installation fails because PHP 8.3+ with 64-bit integer support is required

#### Scenario: Nextcloud version compatibility
@e2e exclude app metadata in info.xml — NC version compatibility enforced by app marketplace; not UI-testable
- GIVEN Nextcloud version 29 is running
- WHEN attempting to enable Filinq
- THEN the app cannot be enabled because the minimum required version is Nextcloud 30
- AND the maximum supported version is Nextcloud 34

### Requirement: External Documentation URLs (REQ-SET-09)

**Priority:** MUST

Filinq references external documentation for users, administrators, and developers.

#### Scenario: User accesses documentation link
- GIVEN a user is on the Filinq settings page
- WHEN they click the documentation link
- THEN they are directed to `https://filinq.app`
- AND comprehensive user, admin, and developer documentation is available

#### Scenario: Roadmap access
@e2e exclude info.xml metadata link — not surfaced in the Settings.vue UI; verified by static analysis
- GIVEN a user wants to check the Filinq roadmap
- WHEN they access the roadmap URL from info.xml
- THEN they are directed to the GitHub Projects board
- AND can see planned features and current progress

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-073 | External docs are hosted at conduction.gitbook.io/filinq-nextcloud (in info.xml); Settings.vue uses `https://filinq.app` as doc-url | MUST | Implemented |
| SET-074 | All doc types (user, admin, developer) in info.xml use the same Gitbook URL | MUST | Implemented |
| SET-075 | Roadmap is tracked at GitHub Projects | MUST | Implemented |

### Requirement: Configuration File Resolution and Validation (REQ-SET-10)

**Priority:** MUST

SettingsService resolves and validates the configuration JSON file with a strict validation chain.

#### Scenario: Successful configuration file loading
@e2e exclude internal file resolution path — backend file-load logic verified by PHPUnit
- GIVEN the `filinq_register.json` file exists at `lib/Settings/filinq_register.json`
- WHEN SettingsService reads the file during initialization
- THEN the file is resolved via relative path `__DIR__.'/../Settings/filinq_register.json'`
- AND the JSON content is parsed and version is extracted

#### Scenario: Missing configuration file
@e2e exclude backend exception path — RuntimeException on missing file verified by PHPUnit
- GIVEN the `filinq_register.json` file is missing from `lib/Settings/`
- WHEN SettingsService attempts to load the file
- THEN a RuntimeException is thrown with "Configuration file not found" message
- AND the initialization fails gracefully without crashing the app

#### Scenario: Invalid JSON in configuration file
@e2e exclude backend exception path — RuntimeException on invalid JSON verified by PHPUnit
- GIVEN the `filinq_register.json` file contains invalid JSON
- WHEN SettingsService attempts to parse the file
- THEN a RuntimeException is thrown with "Invalid JSON" message
- AND the error includes details about the parse failure

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-076 | Settings file path is resolved relative to SettingsService via `__DIR__.'/../Settings/filinq_register.json'` | MUST | Implemented |
| SET-077 | File existence, readability, JSON validity, and version presence are all validated with descriptive RuntimeException messages | MUST | Implemented |

### Requirement: TypeError Catch Fallback for OpenRegister (REQ-SET-11)

**Priority:** MUST

Settings retrieval gracefully handles TypeErrors from OpenRegister internals to prevent crashes.

#### Scenario: OpenRegister throws TypeError during register listing
@e2e exclude backend catch-block behavior — TypeError recovery logic verified by PHPUnit; not reproducible in UI
- GIVEN OpenRegister has inconsistent data (e.g., null schema properties)
- WHEN `getAllSettings()` calls `RegisterService::findAll()`
- AND a TypeError is thrown internally
- THEN the error is caught and logged as a warning
- AND `availableRegisters` is set to an empty array
- AND the settings page remains functional

#### Scenario: OpenRegister throws generic Exception during register listing
@e2e exclude backend catch-block behavior — generic Exception recovery verified by PHPUnit; not reproducible in UI
- GIVEN OpenRegister's `findAll()` throws a generic Exception
- WHEN `getAllSettings()` processes the call
- THEN the error is caught and logged as a warning with different diagnostic message
- AND `availableRegisters` is set to an empty array
- AND the settings page remains functional

#### Scenario: Settings page resilient to OpenRegister failures
- GIVEN OpenRegister is installed but experiencing internal errors
- WHEN an administrator opens the Filinq settings page
- THEN the page loads successfully
- AND register selection dropdowns are empty but no error is shown to the user
- AND other settings (consent period, enrichment toggles) remain fully functional

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-078 | `getAllSettings()` catches `\TypeError` from OpenRegister internals and falls back to empty register list | MUST | Implemented |
| SET-079 | `getAllSettings()` catches generic `Exception` from `findAll()` and falls back to empty register list | MUST | Implemented |
| SET-080 | Both catch blocks log warnings with exception details (message, file, line) for diagnostics | MUST | Implemented |
| SET-081 | The settings page remains functional even when OpenRegister throws internal errors | MUST | Implemented |
- @e2e exclude covered in part by tests/unit/Service/SettingsServiceTest.php::testGetAllSettingsListsRegistersAndSurvivesADiscoveryFailure (phpunit); when register discovery fails the service returns an empty register list instead of raising; the page loading and the other settings staying functional are browser behaviour not asserted here

### Requirement: Signing provider configuration
The admin settings page SHALL include a "Digital Signing" section that allows administrators to configure the signing provider, provider-specific settings, default signature level, and request expiry period.

@e2e exclude Scenarios assert IAppConfig persistence of signing settings, not UI rendering (the admin settings page render is covered by the "Settings page renders Vue component" UI scenario). Persistence covered by PHPUnit (SettingsService / IAppConfig) and Newman (/api/settings).

#### Scenario: Configure native signing provider
- **WHEN** an administrator selects "Native (built-in)" as the signing provider
- **THEN** no additional configuration fields are shown
- **AND** the `signing_provider` setting is stored as "native" in IAppConfig

#### Scenario: Configure ValidSign provider
- **WHEN** an administrator selects "ValidSign" as the signing provider
- **THEN** configuration fields for OpenConnector source reference are shown
- **AND** the `signing_provider` is stored as "validsign"
- **AND** the `signing_provider_config` stores the OpenConnector source ID as JSON

#### Scenario: Configure default signature level
- **WHEN** an administrator selects a default signature level (SES, AdES, or QES)
- **THEN** the `signing_default_level` setting is stored in IAppConfig
- **AND** new signing requests default to this level unless overridden

#### Scenario: Configure signing request expiry
- **WHEN** an administrator sets the signing request expiry to 14 days
- **THEN** the `signing_request_expiry_days` setting is stored as "14" in IAppConfig
- **AND** new signing requests use this as the default deadline

### Requirement: Signing settings API
The existing settings API SHALL include signing configuration in its response and accept signing settings in updates.

@e2e exclude HTTP contract for GET/POST /api/settings signing fields — no browser surface. Covered by Newman (/api/settings) and PHPUnit (SettingsController).

#### Scenario: Settings response includes signing configuration
- **WHEN** a GET request is made to `/api/settings`
- **THEN** the response includes: `signing_provider`, `signing_default_level`, `signing_request_expiry_days`, and `signing_enabled` (boolean)

#### Scenario: Update signing settings
- **WHEN** a POST request is made to `/api/settings` with signing configuration fields
- **THEN** the signing settings are stored in IAppConfig
- **AND** the response confirms the updated values

### Requirement: Signing settings data model
The system SHALL store signing configuration using the following IAppConfig keys.

@e2e exclude IAppConfig key/default data-model contract — no browser surface. Covered by PHPUnit (settings defaults) and Newman (/api/settings response shape).

#### Scenario: Signing configuration keys
- **WHEN** signing settings are saved
- **THEN** the following keys are stored in IAppConfig:
  - `signing_provider` (string, default: "native") -- active signing provider
  - `signing_provider_config` (JSON string, default: "{}") -- provider-specific configuration
  - `signing_default_level` (string, default: "SES") -- default eIDAS signature level
  - `signing_request_expiry_days` (string, default: "30") -- default request expiry in days
  - `signing_enabled` (string boolean, default: "0") -- global signing feature toggle

### Requirement: Declared licence matches the repository licence (REQ-SET-10)

**Priority:** MUST

The licence declared in `appinfo/info.xml` (`<licence>`) SHALL equal the repository's actual
licence, **EUPL-1.2**, as the SPDX identifier, and SHALL agree with the bundled `LICENSE` (EUPL
v.1.2 text), `composer.json` (`"license"`), `publiccode.yml` (`license`) and the source files'
`SPDX-License-Identifier` headers. The feature sheet `docs/GOVERNMENT-FEATURES.md` SHALL state
the same licence. No source SHALL declare a licence (e.g. `agpl`) that contradicts `LICENSE`.

#### Scenario: Manifest licence agrees with the bundled LICENSE
@e2e exclude manifest metadata — licence declaration is validated at build/publish time, not a UI surface
- GIVEN the repository ships an EUPL v.1.2 `LICENSE` file and EUPL-1.2 in `composer.json`,
  `publiccode.yml`, and the source `SPDX-License-Identifier` headers
- WHEN `appinfo/info.xml` is inspected
- THEN its `<licence>` element reads `EUPL-1.2`
- AND no repository metadata file declares `agpl`

#### Scenario: Government feature sheet states the correct licence
@e2e exclude docs metadata — feature sheet content, not a navigable app surface
- GIVEN `docs/GOVERNMENT-FEATURES.md` documents Filinq for procurement
- WHEN the licence line and technical requirement T-02 are read
- THEN both state EUPL-1.2, matching the manifest and the bundled `LICENSE`

<!-- Added by redaction-four-eyes-setting (openspec/changes/archive/2026-11-20-redaction-four-eyes-setting). -->

### Requirement: The admin chooses when four eyes are required (REQ-SET-12)

The Anonymisation section of filinq's admin page SHALL offer the setting "Vier ogen bij anonimiseren" with three choices: "Alleen bij Woo-zaken" (`woo`), "Altijd" (`always`) and "Uit" (`off`). The value SHALL be stored as app config key `redaction_four_eyes`, SHALL default to `woo` when the key is unset, and SHALL be writable only by an administrator through the settings API. An unknown value SHALL be refused with 400 and the stored value SHALL stay as it was.

#### Scenario: A fresh install requires four eyes for Woo cases

- **GIVEN** an install where `redaction_four_eyes` was never set
- **WHEN** an administrator opens the Anonymisation section
- **THEN** "Alleen bij Woo-zaken" is selected
- @e2e exclude covered in part by tests/unit/Service/SettingsServiceTest.php::testTheFourEyesChoiceDefaultsToWoo (phpunit); the stored choice reads as `woo` when it was never set, and `always` and `off` read back as stored; that "Alleen bij Woo-zaken" is the selected option in the page is not asserted

#### Scenario: The administrator switches it off

- **GIVEN** the setting is `woo`
- **WHEN** an administrator picks "Uit" and saves
- **THEN** `redaction_four_eyes` is `off` and one officer may check and anonymise a Woo document
- @e2e exclude covered in part by tests/unit/Service/SettingsServiceTest.php::testTheFourEyesChoiceIsWritable (phpunit); saving `off` writes `redaction_four_eyes` as `off` once and the answer carries it; the officer's behaviour with the setting off belongs to the review-gate tests, not this one

#### Scenario: An unknown value is refused

- **GIVEN** the setting is `woo`
- **WHEN** an administrator posts `redaction_four_eyes` = `sometimes`
- **THEN** the answer is 400 and the setting stays `woo`
- @e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testAnUnknownFourEyesChoiceIsRefusedAndNothingIsWritten (phpunit); `sometimes` is refused with code 400 and the message "redaction_four_eyes must be one of woo, always, off." and nothing is written, so the setting stays as it was

### Requirement: Per-organisation settings are stored as organisationSettings objects (REQ-DDMTH-007)

Per-organisation setting overrides MUST be stored via OpenRegister as
`organisationSettings` objects: at most one per organisation, keyed by the
OR envelope organisation stamp (no organisation property, per REQ-DDMTH-001).
Every override property MUST be nullable (null: inherit the instance
default). Only an admin of that organisation
(`OrganisationService::isOrganisationAdmin()`) or an instance admin MAY write
one; other members MAY read it. Instance-global settings stay in IAppConfig.

#### Scenario: Organisation admin sets a per-organisation objection period

- GIVEN an organisation admin of organisation A opens the Filinq settings surface
- WHEN they set the organisation objection period to 42 days and save
- THEN an `organisationSettings` object for organisation A stores `consentPeriodDays: 42`
- AND the instance IAppConfig `publication_objection_period_days` is unchanged
- @e2e tests/e2e/spec-coverage/organisation-settings.spec.ts

#### Scenario: The organisationSettings schema carries the override properties

- GIVEN `lib/Settings/filinq_register.json`
- WHEN the `organisationSettings` schema in the `document` register is read (a new schema, added with an additive register version bump)
- THEN it carries `name` (string), `consentPeriodDays` (integer 1–365, nullable), `anonymizationProfile` (object with `anonymize[]` and `keepVisible[]` entity-category lists, nullable), `defaultHuisstijl` (string reference to a `huisstijl` object, nullable) and `notes` (string, nullable)
- @e2e exclude moved out of the requirement text unchanged; register content; no dedicated test yet

#### Scenario: Instance-global settings get no per-organisation variant

- GIVEN the OpenRegister wiring, the enrichment toggles and the signing provider configuration
- WHEN organisation settings are introduced
- THEN those settings remain in IAppConfig and gain no per-organisation variant in this change
- @e2e exclude moved out of the requirement text unchanged; no dedicated test yet

#### Scenario: Non-admin member cannot write organisation settings

- GIVEN a regular member of organisation A who is not an organisation admin
- WHEN they attempt to save a change to organisation A's `organisationSettings`
- THEN the write is rejected with 403
- AND the stored object is unchanged
- @e2e tests/e2e/spec-coverage/organisation-settings.spec.ts

### Requirement: Effective settings resolve organisation override, then instance default (REQ-DDMTH-008)

Filinq MUST resolve every per-organisation-capable setting in one order: the
caller's active organisation's `organisationSettings` value (when the object
exists and the property is non-null) → the instance IAppConfig default → the
code default. `SettingsService` MUST expose one effective-settings helper
implementing this order, and the consuming paths MUST read through it, as the
scenarios below state. Organisations without an override MUST behave exactly
as before this change.

#### Scenario: Consent deadline uses the organisation override

- GIVEN organisation A has `consentPeriodDays: 42` and the instance default is 28
- WHEN a consent record is created by a user with active organisation A
- THEN its objection deadline is 42 days out
- @e2e tests/e2e/spec-coverage/organisation-settings.spec.ts

#### Scenario: Organisation without an override inherits the instance default

- GIVEN organisation B has no `organisationSettings` object
- WHEN a consent record is created by a user with active organisation B
- THEN its objection deadline uses the instance default of 28 days
- AND the effective anonymization profile equals the instance profile
- @e2e tests/e2e/spec-coverage/organisation-settings.spec.ts

#### Scenario: The consuming paths read the effective value

- GIVEN the effective-settings helper
- WHEN a consent record is created, entities are pre-selected or a document is generated
- THEN the objection deadline is computed from the effective consent period, with the existing REQ-SET-04 semantics (including the WOO 4-week-minimum guidance) applied to the effective value
- AND entity pre-selection (`WooProfileService` / batch-anonymization profiles) uses the effective WOO anonymization profile
- AND document generation uses the effective default huisstijl (REQ-DDMTH-004)
- @e2e exclude moved out of the requirement text unchanged; covered by PHPUnit (tests/unit/Service/EffectiveSettingsTest.php::testTheConsumersReadTheOrganisationsValues)

#### Scenario: Effective anonymization profile drives entity pre-selection

- GIVEN organisation A's `anonymizationProfile` keeps `ORGANIZATION` visible but anonymizes `PERSON` and `BSN`
- WHEN a user in organisation A runs an anonymisation entity review
- THEN PERSON and BSN entities are pre-selected for anonymisation and ORGANIZATION entities are not
- @e2e tests/e2e/spec-coverage/organisation-settings.spec.ts

### Requirement: The admin page groups its sections in tabs (REQ-SET-13)

The filinq admin page MUST be one `CnAdminSettingsShell` with the board look and an underline tab strip (board FqSettings): General (with the version card), Detection and anonymisation, Documents, Signing, Archiving, Mail and Privacy. Only the open tab MUST be mounted, and the open tab MUST be the address fragment (`#<id>`); a fragment that names no tab MUST open General. The path under the title MUST name the open tab. Every tab holding fields saved together MUST show the Save All Settings button, and that button MUST save the whole page.

#### Scenario: A fragment opens its tab
@e2e tests/e2e/admin-settings-tabs.spec.ts
- GIVEN an administrator
- WHEN they open /settings/admin/filinq#signing
- THEN the Signing tab MUST be open with the Digital signing section
- AND the Data storage section of General MUST NOT be mounted

#### Scenario: Choosing a tab writes the fragment
@e2e tests/e2e/admin-settings-tabs.spec.ts
- GIVEN the admin page on General
- WHEN the administrator chooses the Mail tab
- THEN the address MUST end in #mail
- AND the path under the title MUST end in Mail

#### Scenario: An unknown fragment opens General
- GIVEN the address /settings/admin/filinq#nonsense
- WHEN the page opens
- THEN General MUST be open

### Requirement: An up-to-date instance does not re-read the register file on every request

When the stored configuration version is at least the shipped register's
version, the templateVersion register and schema are set, and the object type
bindings were provisioned for the shipped version, the boot SHALL NOT build the
settings service nor read the shipped register file. In every other case, and
when that check cannot be made, the boot SHALL initialize as before.

#### Scenario: A request to an up-to-date instance

<!-- @e2e exclude covered by tests/unit/AppInfo/InitializationGateTest.php::testAnUpToDateRequestIsAnsweredFromTheCacheWithoutDecodingTheFile (phpunit) — boot behaviour with no rendered surface; the test asserts an up-to-date instance is answered from the cached version without decoding the register file (the settings initializer is only built when the gate says not up to date) -->

- **GIVEN** an instance that imported and provisioned the shipped version
- **WHEN** any request boots filinq
- **THEN** `lib/Settings/filinq_register.json` is not read (its version comes from the local cache) and `SettingsService` is not built

#### Scenario: A new version is shipped

<!-- @e2e exclude covered by tests/unit/AppInfo/InitializationGateTest.php::testANewerShippedVersionIsNotUpToDate + tests/unit/Service/SettingsInitializerFlowTest.php::testImport (phpunit) — boot behaviour with no rendered surface; the tests assert a newer shipped version is not up to date and that the initializer then imports the settings and records the version -->

- **GIVEN** the app was updated and the shipped register's version is newer than the stored one
- **WHEN** the next request boots filinq
- **THEN** the settings are imported as before

## Data Model

### Settings Configuration Keys

| Key | Type | Default | Description |
|-----|------|---------|-------------|
| publicationConsent_register | string | "" | OpenRegister register ID for consent objects |
| publicationConsent_schema | string | "" | OpenRegister schema ID for consent objects |
| publicationConsent_source | string | "openregister" | Data source (always "openregister") |
| publication_objection_period_days | string (integer) | "28" | Objection period in days |
| enable_language_detection | string (boolean) | "1" | Enable language detection |
| enable_keyword_extraction | string (boolean) | "1" | Enable keyword extraction |
| enable_topic_classification | string (boolean) | "1" | Enable topic classification |
| configuration_version | string | "0.0.0" | Current configuration schema version |

### Settings API Response Structure

```json
{
  "objectTypes": ["publicationConsent", "template"],
  "openRegisters": true,
  "availableRegisters": [...],
  "configuration": {
    "publicationConsent_source": "openregister",
    "publicationConsent_schema": "...",
    "publicationConsent_register": "..."
  },
  "publication_objection_period_days": 28,
  "enable_language_detection": true,
  "enable_keyword_extraction": true,
  "enable_topic_classification": true
}
```

## User Interface

### Admin Settings Page (`Settings.vue`)

One `CnAdminSettingsShell` (board look, underline tab strip, the open tab in the fragment, one tab mounted at a time; board FqSettings, REQ-SET-13) with seven tabs:

1. **General** (`#general`): version card, Data storage (register and schema per object type), Confidentiality labels, Page layouts
2. **Detection and anonymisation** (`#detection`): anonymiser backend warning, Anonymisation, Entity types to detect, Entity detection provider, Legal basis per entity type, Consent settings (objection period), Model filling
3. **Documents** (`#documents`): OCR document scanning, PDF/A validation, Metadata enrichment, Integrity scan, Final documents by record state
4. **Signing** (`#signing`): Digital signing, Waarmerk, Apps that request signatures, Signer identity
5. **Archiving** (`#archiving`): Archiefbeheer, Woo refusal grounds, Case system, Case system sources
6. **Mail** (`#mail`): Email ingestion, Mail archive import, Document webhooks
7. **Privacy** (`#privacy`): Processing activity register (AVG Art. 30)

The Save All Settings button sits under General, Detection and anonymisation, Documents and Signing, and saves every setting of the page in one request.

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/settings` | Retrieve all settings |
| POST | `/api/settings` | Update settings |

## Dependencies

- **Nextcloud IAppConfig**: Key-value configuration storage
- **Nextcloud ISettings / IIconSection**: Admin panel integration
- **OpenRegister RegisterService**: Listing available registers with schemas (injected via constructor)
- **OpenRegister ConfigurationService**: Auto-import of register/schema definitions from JSON (resolved via container)
- **OpenRegister ObjectService**: Used by SettingsController for consent queries (resolved via container)
- **Nextcloud IAppManager**: Checking OpenRegister installation and enablement status
- **PSR ContainerInterface**: Lazy service resolution for OpenRegister services

### Current Implementation Status
- **Fully implemented** with file paths:
  - `lib/Service/SettingsService.php` -- core settings service with `initialize()`, `loadSettings()`, `getAllSettings()`, helper methods
  - `lib/Service/SettingsInitializer.php` -- initialization logic extracted from SettingsService
  - `lib/Service/RegisterDiscoveryService.php` -- register discovery and configuration loading
  - `lib/Controller/SettingsController.php` -- REST API controller for `GET /api/settings` and `POST /api/settings`
  - `lib/Settings/FilinqAdmin.php` -- Nextcloud admin settings panel (ISettings), renders `settings` template
  - `lib/Sections/FilinqAdmin.php` -- Nextcloud admin section icon (IIconSection), uses `app-dark.svg`
  - `lib/Settings/filinq_register.json` -- OpenAPI 3.0.0 register definition with `x-openregister` extensions
  - `src/views/settings/Settings.vue` -- Vue admin settings UI with consent period, enrichment toggles, register config
  - `src/settings.js` -- Webpack entry point for the admin settings page
  - `lib/AppInfo/Application.php` -- `boot()` calls `SettingsService::initialize()` for auto-import
  - `appinfo/routes.php` -- routes for `settings#index` (GET) and `settings#create` (POST)

### Standards & References
- **WOO (Wet open overheid)**: Referenced in the consent objection period setting (minimum 4-week period per WOO art. 4.4)
- **GDPR/AVG**: Consent management settings relate to GDPR data protection requirements
- **Nextcloud ISettings/IIconSection API**: Standard Nextcloud admin panel integration pattern
- **OpenAPI 3.0.0**: The `filinq_register.json` follows OpenAPI format with custom `x-openregister` extensions

### Requirement: OCR enable/disable toggle (REQ-SET-14)
The admin settings panel SHALL include a toggle to enable or disable OCR processing globally, stored as `ocr_enabled` in IAppConfig.

#### Scenario: OCR toggle displayed in admin settings
- **WHEN** an administrator opens the Filinq admin settings
- **THEN** the settings panel SHALL display an "OCR Document Scanning" section with an NcCheckboxRadioSwitch to enable/disable OCR

#### Scenario: OCR disabled via toggle
- **WHEN** an administrator disables the OCR toggle
- **THEN** the system SHALL skip all OCR processing regardless of file type, and the `ocr_enabled` config key SHALL be set to "0"

#### Scenario: OCR enabled by default
- **WHEN** the OCR settings have never been configured
- **THEN** the `ocr_enabled` setting SHALL default to "1" (enabled)

### Requirement: OCR language selection (REQ-SET-15)
The admin settings panel SHALL allow administrators to select which Tesseract language models to use for OCR processing.

#### Scenario: Language selection in admin settings
- **WHEN** an administrator opens the OCR settings section
- **THEN** the settings panel SHALL display checkboxes for available languages: Dutch (nld), English (eng), German (deu), French (fra)

#### Scenario: Language configuration stored
- **WHEN** an administrator selects Dutch and English
- **THEN** the `ocr_languages` config key SHALL be stored as "nld+eng" in IAppConfig

#### Scenario: Default language selection
- **WHEN** no language selection has been made
- **THEN** the system SHALL default to "nld+eng" (Dutch and English)

### Requirement: OCR DPI configuration (REQ-SET-16)
The admin settings panel SHALL allow administrators to configure the DPI used for PDF-to-image conversion during OCR.

#### Scenario: DPI input in admin settings
- **WHEN** an administrator opens the OCR settings section
- **THEN** the settings panel SHALL display a numeric input for DPI with a default value of 300

#### Scenario: DPI value range
- **WHEN** an administrator enters a DPI value
- **THEN** the input SHALL accept values between 72 and 600

#### Scenario: DPI stored in config
- **WHEN** an administrator sets DPI to 400
- **THEN** the `ocr_dpi` config key SHALL be stored as "400" in IAppConfig

### Requirement: Tesseract availability status (REQ-SET-17)
The admin settings panel SHALL display the Tesseract installation status so administrators can verify OCR is available.

#### Scenario: Tesseract installed
- **WHEN** the Tesseract binary is found on the system
- **THEN** the OCR settings section SHALL display a success indicator with the Tesseract version number

#### Scenario: Tesseract not installed
- **WHEN** the Tesseract binary is not found on the system
- **THEN** the OCR settings section SHALL display a warning NcNoteCard explaining that Tesseract must be installed for OCR to work
