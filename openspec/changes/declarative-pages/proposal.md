# Pages the shared widgets already express are manifest config

Three routed `type: "custom"` pages (Dashboard, Anonymization, OrganisationSettings) become
manifest pages of the shared types, with the app's own components reduced to the widgets they
mount. This change is built page by page; the first page is Anonymization, which is now a
`type: "dashboard"` page whose one widget is the registered `AnonymizationRecentWidget`
(the upload drop zone with its recent documents). The old `AnonymizationIndex` page component
is deleted. The Dashboard and OrganisationSettings pages are still to do.

Story: ConductionNL/filinq#3431.
