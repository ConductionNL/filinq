## MODIFIED Requirements

### Requirement: Consent UI (REQ-CONS-10)

The consent detail page is a manifest detail page over the consent controller, not a routed custom page.

#### Scenario: The consent detail is declared in the manifest
- **GIVEN** the page `ConsentDetail` on `/consent/:id`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with `entitySource: endpoint` over `GET api/consents/{id}`, and `ConsentDetail` is no longer a routed `type: "custom"` page
- **AND** its body is the registered `ConsentDetailBody` section
- @e2e exclude covered by tests/vitest/consentDetailPage.spec.js 'is a detail page over the consent controller, no longer a custom page' and 'mounts the ConsentDetailBody section with the record id' (vitest)

#### Scenario: Every function of the old page is still reachable
- **GIVEN** the converted `ConsentDetail` page
- **WHEN** an operator opens a consent record
- **THEN** the body still offers the anonymisation switch, the consent, notification and publication-decision form with its evidence field, the status history, notes and Save Changes, through the same consent store and controller and with the same rights check
- @e2e exclude covered in part by tests/vitest/consentDetailPage.spec.js 'still offers every function of the old page from the body' (vitest) and tests/e2e/workflows/consent-workflow.spec.ts 'operator advances notification status manually via ConsentDetail' (playwright)

#### Scenario: An unknown record shows the shared not-found state
- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
- @e2e exclude covered in part by tests/e2e/spec-coverage/page-components.spec.ts 'ConsentDetail is a shared detail page at /consent/<absent-id>' (playwright, not run in this session)

## ADDED Requirements

### Requirement: The Consent page is a manifest index page with key figures

The Consent page MUST be a manifest index page over `GET /apps/filinq/api/consents/overview`, not a routed custom page. The endpoint MUST answer the caller's own per-document consent records under `results` and the four key figures (total, pending, approved, objected) under `stats`, with the same owner scoping as the consent list.

#### Scenario: The Consent page is declared in the manifest
- **GIVEN** the page `Consent` on `/consent`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with `entitySource: endpoint` over `/apps/filinq/api/consents/overview`, a summary of `stats.total`, `stats.pending`, `stats.approved` and `stats.objected`, and a row click to `ConsentDetail`, and `ConsentIndex` is no longer a routed `type: "custom"` page
- @e2e exclude covered by tests/vitest/consentPage.spec.js (vitest reads the effective manifest: the URL, rowsPath, the four summary paths and the row route)

#### Scenario: The overview keeps only per-document records
- **GIVEN** consent records of scope `document`, of scope `entity`, and one with no scope
- **WHEN** the caller reads `GET /apps/filinq/api/consents/overview`
- **THEN** `results` holds the `document` and the unscoped records, and the records of scope `entity` are in neither `results` nor `stats`
- @e2e exclude covered by tests/unit/Controller/ConsentOverviewControllerTest.php testKeepsOnlyDocumentRecords (a server-side rule, no browser flow)

#### Scenario: The key figures count each status
- **GIVEN** records with the statuses pending, consent given, objection received, no response and anonymized
- **WHEN** the caller reads the overview
- **THEN** `stats` holds the total of all rows and one count each for pending, approved (`consent_given`) and objected (`objection_received`)
- @e2e exclude covered by tests/unit/Controller/ConsentOverviewControllerTest.php testCountsEachStatusOnItsOwn (a server-side count, no browser flow)

#### Scenario: A record the entity policy pre-empted is marked
- **GIVEN** a record with a `policyMatch`
- **WHEN** the caller reads the overview
- **THEN** its row carries `policyFlag: "policy"`, which the Policy column shows beside the entity, and other rows carry an empty `policyFlag`
- @e2e exclude covered by tests/unit/Controller/ConsentOverviewControllerTest.php testMarksPolicyPreEmptedRecords (a server-side field, no browser flow)

#### Scenario: The overview is scoped to the caller
- **GIVEN** a caller who is not an administrator or an officer
- **WHEN** they read the overview
- **THEN** only their own records are listed, as on `GET /apps/filinq/api/consents`, and a caller who is not signed in is refused with 401
- @e2e exclude covered by tests/unit/Controller/ConsentOverviewControllerTest.php (scoping, 401 and 400 refusals; no browser flow)
