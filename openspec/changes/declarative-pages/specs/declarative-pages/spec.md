## ADDED Requirements

### Requirement: The Anonymization page is a manifest dashboard page

The page at `/anonymization` SHALL be declared in the manifest as a `type: "dashboard"` page
hosting the anonymization upload widget, and SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The Anonymization page loads
- **GIVEN** the page `Anonymization` on `/anonymization`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard page whose one widget is the registered `AnonymizationRecentWidget`
- **AND** the upload drop zone and the recent documents show under the page heading, as before
- **AND** `AnonymizationIndex` is no longer a routed `type: "custom"` page

### Requirement: The Organisation settings page is a manifest settings page

The page at `/organisation-settings` SHALL be declared in the manifest as a `type: "settings"` page
whose one section is the registered `OrganisationSettingsSection`, and SHALL NOT be a routed
`type: "custom"` page. The section SHALL keep saving through filinq's `api/organisation-settings`,
so only an admin of the active organisation or an instance admin can save.

#### Scenario: The Organisation settings page loads
- **GIVEN** the page `OrganisationSettings` on `/organisation-settings`
- **WHEN** it loads
- **THEN** the manifest declares it as a settings page with the heading and description in the page entry
- **AND** its one section is `OrganisationSettingsSection`, which shows the objection period, the anonymisation lists, the default huisstijl and the notes of the active organisation
- **AND** `OrganisationSettings` is no longer a routed `type: "custom"` page

#### Scenario: A member who may not save sees the settings read-only
- **GIVEN** a member of the active organisation who is not its admin
- **WHEN** the Organisation settings page loads
- **THEN** the fields are disabled, the read-only note shows and there is no Save button
- **AND** the page has no page-level save bar or save endpoint that could bypass the admin check
