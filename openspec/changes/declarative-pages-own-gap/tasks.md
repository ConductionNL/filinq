# Tasks

- [x] 1.1 `EntitySearch`: declare as an index page over the endpoint source, with a detail page and the `EntityOccurrences` section
- [x] 1.2 Delete the `EntitySearch` component; registry and tests follow
- [x] 2.1 Let nc-vue's endpoint source fill `{fileId}` in its url from the page's address (ConductionNL/nextcloud-vue#3847, into `development`)
- [x] 2.2 `Versions`: declare as an index page over the endpoint source, with restore, download and compare as row actions and `DocumentFinalActions` in the actions slot
- [x] 2.2a The version list gives each row `fileId`, `downloadTimestamp`, `restorable` and `comparable`
- [x] 2.2b The version list gives each row `modifiedAt` and `sizeLabel`
- [x] 2.3 Delete `VersionsView` and its CSS; update `document-versions` spec
- [x] 2.4 Bump `@conduction/nextcloud-vue` to a release that carries ConductionNL/nextcloud-vue#3847, then check the page on a stack
- [x] 3.1 Screenshots of both converted pages in the PR
- [x] 2.5 Entity search sends no request until a value, type or category is chosen: the API refuses an empty search (400, by design: every search is logged), so the page opens on an error state today. Needs an endpoint-source option in nc-vue (the story's "search page source" gap, ConductionNL/nextcloud-vue#3907), then the manifest uses it. The manifest sets `requiresInput: true` now; 2.313.0-dev.51 carries it and the page opens on the prompt to type a value
