## ADDED Requirements

### Requirement: The dossier list is a declared page over the dossier endpoint

The Dossiers page SHALL be a manifest index page that reads `GET api/dossiers`, and SHALL NOT be a routed custom page. Each row SHALL carry the dossier's status, document count, missing count, the labels of its legal bases as text (`basesText`) and the date it was last reviewed. Creating a dossier SHALL go through `POST api/dossiers`, which also creates the bound home folder, and the legal bases field of the form SHALL offer the objects of the `base` register.

#### Scenario: The list shows the aggregated row

- **GIVEN** a dossier with three documents, one of them no longer readable, and two legal bases
- **WHEN** the reader opens Dossiers
- **THEN** the row shows the status, 3 documents, "1 missing" and both legal basis labels

#### Scenario: A dossier is created from the list

- **GIVEN** the reader opens the create form and fills in a name and picks two legal bases
- **WHEN** the reader saves
- **THEN** `POST api/dossiers` receives the name, description and bases, and the new dossier appears in the list

#### Scenario: A row opens the dossier

- **GIVEN** the list shows a dossier
- **WHEN** the reader clicks its row
- **THEN** the DossierDetail page for that dossier opens
