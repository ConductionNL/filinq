## ADDED Requirements

### Requirement: The dossier list is a declared page over the dossier endpoint

The Dossiers page SHALL be a manifest index page that reads `GET api/dossiers`, and SHALL NOT be a routed custom page. Each row SHALL carry the dossier's status, document count, missing count, the labels of its legal bases as text (`basesText`) and the date it was last reviewed. Creating a dossier SHALL go through `POST api/dossiers`, which also creates the bound home folder, and the legal bases field of the form SHALL offer the objects of the `base` register.

#### Scenario: The list shows the aggregated row
@e2e exclude covered by PHPUnit `DossierManagementServiceTest::testIndexReportsMissingSeparately` and `::testIndexJoinsTheBaseLabelsAsText` (the row's counts and `basesText`), jest `src/manifest.d/dossiersPage.spec.js` (the columns and the missing-count phrase) and Playwright `tests/e2e/spec-coverage/page-components.spec.ts` 'DossierIndex paints its grouping description at /dossiers' (the page renders with its Legal bases column)

- **GIVEN** a dossier with three documents, one of them no longer readable, and two legal bases
- **WHEN** the reader opens Dossiers
- **THEN** the row shows the status, 3 documents, "1 missing" and both legal basis labels

#### Scenario: A dossier is created from the list
@e2e exclude covered by jest `src/manifest.d/dossiersPage.spec.js` (the form posts name, description and bases to `POST api/dossiers`, bases from the base register) and PHPUnit `DossierManagementServiceTest::testCreateStoresTheDescriptionAndTheBasesAsAList` (what the endpoint stores); the save itself is the library's endpoint index

- **GIVEN** the reader opens the create form and fills in a name and picks two legal bases
- **WHEN** the reader saves
- **THEN** `POST api/dossiers` receives the name, description and bases, and the new dossier appears in the list

#### Scenario: A row opens the dossier
@e2e exclude covered by jest `src/manifest.d/dossiersPage.spec.js` (`rowRoute` is DossierDetail, a page the same fragment declares); opening the row is the library's index page

- **GIVEN** the list shows a dossier
- **WHEN** the reader clicks its row
- **THEN** the DossierDetail page for that dossier opens
