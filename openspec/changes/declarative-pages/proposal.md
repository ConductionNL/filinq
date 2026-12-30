# Pages the shared widgets already express are manifest config

Three routed `type: "custom"` pages (Dashboard, Anonymization, OrganisationSettings) become
manifest pages of the shared types, with the app's own components reduced to the widgets they
mount. This change is built page by page; the first page is Anonymization, which is now a
`type: "dashboard"` page whose one widget is the registered `AnonymizationRecentWidget`
(the upload drop zone with its recent documents). The old `AnonymizationIndex` page component
is deleted. The second is OrganisationSettings, now a `type: "settings"` page whose one section is
the registered `OrganisationSettingsSection` (the old page body without its own header); the section
keeps saving through filinq's `api/organisation-settings` with its admin check, so the page declares no
save endpoint and no save bar. The third is the Dashboard, now a `type: "dashboard"` page: the consent KPIs are shared `stat`
widgets and the pending list a shared `object-table` widget over `publicationConsent`, and the one
custom cell is the registered `DashboardAnonymizationWidget` (the quick upload with the admin-only
anonymiser backend warning above it). `DashboardIndex` is deleted.

Story: ConductionNL/filinq#3431.
