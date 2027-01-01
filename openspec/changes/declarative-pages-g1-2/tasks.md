## Tasks

- [x] Bump `@conduction/nextcloud-vue` to a release that carries the endpoint index and the api-call row action.
- [x] `SharedLinks`: declare as index page entitySource endpoint (documentShare records) with revoke action.
- [x] `Dossiers`: declare as index page entitySource endpoint with create.
- [ ] `DossierDetail`: declare as detail page: CnDetailPage with tabs (Legal bases, Documents, Anonymisation runs, Publication) + CnNotesCard. Done: the page is a detail page over `GET api/dossiers/{id}` with a status pill, the body the DossierWorkspace section. Open: split the workspace into tabs once the child-list widgets exist.
- [ ] `ContractDetail`: declare as detail page entitySource endpoint with sections as tab widgets (Terms, Parties, Documents, Signing, Suggested terms). Done: the page is a detail page over the documentContract object, the body the ContractWorkspace section. Open: split the workspace into the tabs once the child-list widgets exist.
- [ ] `Publications`: declare as index page + detail page (list and :id) with checks as tab widgets.
- [x] Delete the components and CSS that are no longer used (SharedLinksIndex), and update or remove their specs.
- [ ] Spec delta and tests for the remaining pages.
