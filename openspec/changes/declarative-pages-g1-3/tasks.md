## Tasks

- [x] Bump `@conduction/nextcloud-vue` to a release that carries the endpoint index and the api-call row action (dev.52 is already the pinned version).
- [x] `PrintJobs`: declare as index page entitySource endpoint (api/print/jobs) with download row action.
- [x] `LegalHolds`: declare as index page + create form modal; holds with records.
- [x] `SigningFolder`: declare as index page entitySource endpoint grouped by case.
- [x] `SigningRequestDetail`: declare as detail page entitySource endpoint with status/actions.
- [ ] `SignatureVerification`: declare as detail-style read-only page showing backend verdict.
- [x] Delete the components and CSS that are no longer used (PrintJobs), and update or remove their specs.
- [ ] Spec delta and tests for the remaining pages (legal holds done; rewrite e2e/workflows/e-discovery-legal-hold.spec.ts and delete the two hold dialogs with their specs).
