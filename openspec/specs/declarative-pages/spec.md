# declarative-pages Specification

## Purpose
Filinq pages that the shared page types and widgets already express are manifest config, not routed `type: "custom"` pages: the Anonymization page, the Organisation settings page and the Dashboard. Archived from `openspec/changes/archive/2026-12-30-declarative-pages` (story ConductionNL/filinq#3431).

## Requirements
### Requirement: The Anonymization page is a manifest dashboard page

The page at `/anonymization` SHALL be declared in the manifest as a `type: "dashboard"` page
hosting the anonymization upload widget, and SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The Anonymization page loads
- **GIVEN** the page `Anonymization` on `/anonymization`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard page whose one widget is the registered `AnonymizationRecentWidget`
- **AND** the upload drop zone and the recent documents show under the page heading, as before
- **AND** `AnonymizationIndex` is no longer a routed `type: "custom"` page
- @e2e exclude covered in part by tests/vitest/anonymizationPage.spec.js (vitest): the manifest declares the page as a dashboard page whose one widget is AnonymizationRecentWidget and AnonymizationIndex is not routed; tests/vitest/anonymizationWidgetEverySurface.spec.js shows that widget mounts the upload drop zone; that the recent documents list renders is not asserted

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
- @e2e exclude covered in part by tests/vitest/organisationSettingsPage.spec.js::the Organisation settings page (vitest): a settings page with the heading and description in its entry and one section, OrganisationSettingsSection, and no routed custom page; what the section shows is asserted in src/views/organisation/OrganisationSettingsSection.spec.js (jest)

#### Scenario: A member who may not save sees the settings read-only
- **GIVEN** a member of the active organisation who is not its admin
- **WHEN** the Organisation settings page loads
- **THEN** the fields are disabled, the read-only note shows and there is no Save button
- **AND** the page has no page-level save bar or save endpoint that could bypass the admin check
- @e2e exclude covered by src/views/organisation/OrganisationSettingsSection.spec.js::a member sees the settings read-only, with no save button (jest) and tests/vitest/organisationSettingsPage.spec.js::saves only from the section, never through a page-level endpoint (vitest): the fields are disabled, the read-only note shows and no Save button renders, and the page declares no save bar or save endpoint

### Requirement: The Dashboard is a manifest dashboard page

The page at `/` SHALL be declared in the manifest as a `type: "dashboard"` page whose consent KPI
tiles are shared `stat` widgets, whose pending list is a shared `object-table` widget and whose one
custom cell is the registered `DashboardAnonymizationWidget`. `DashboardIndex` SHALL NOT be a routed
`type: "custom"` page. The counts and the list SHALL come from OpenRegister's read rule on the
`publicationConsent` schema, so each reader counts and sees only the consents they may read.

#### Scenario: The Dashboard loads
- **GIVEN** the page `Dashboard` on `/`
- **WHEN** it loads
- **THEN** four stat tiles show the total, pending, approved and objected consents, and each opens the consent overview
- **AND** the pending list shows at most ten pending consents, each opening its consent detail page, or "No pending consents"
- **AND** the quick anonymisation cell shows the upload drop zone
- **AND** `DashboardIndex` is no longer a routed `type: "custom"` page
- @e2e exclude covered in part by tests/vitest/dashboardPage.spec.js::the Dashboard page (vitest): four stat tiles count the total, pending, approved and objected consents and open the consent overview, the pending list holds at most ten and opens ConsentDetail, and the quick anonymisation cell is mounted from the registry; the rendered upload drop zone is not asserted here

#### Scenario: Only an admin sees the anonymiser backend warning
- **GIVEN** the anonymiser backend reports a warning
- **WHEN** the Dashboard loads for an admin
- **THEN** the warning shows above the quick upload, and dismissing it hides it
- **AND** a user who is not an admin does not see it
- @e2e exclude covered by tests/vitest/dashboardPage.spec.js::shows the warning only to an admin, ::hides the warning once it is dismissed and ::renders the warning above the upload widget, gated on isAdmin (vitest): the warning shows above the upload for an admin only and dismissing it hides it
