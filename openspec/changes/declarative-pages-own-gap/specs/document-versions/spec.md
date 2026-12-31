# Delta for document-versions

## ADDED Requirements

### Requirement: Each version row says which actions apply to it

The version list served by `GET api/documents/{fileId}/versions` SHALL give every row the facts its row actions need, so the Versions page can declare download, restore and compare as manifest row actions without page code: `fileId`, `downloadTimestamp` (0 for the current content, the version timestamp otherwise), `restorable` (true only for a prior version of a document that is not final) and `comparable` (true for every prior version). The restore route SHALL keep refusing a final document on its own; `restorable` only decides what the page offers.

#### Scenario: A prior version of an ordinary document can be restored and compared

- **GIVEN** a document that is not final, with its current content and two prior versions
- **WHEN** a reader lists its versions
- **THEN** the current row has `downloadTimestamp` 0, `restorable` false and `comparable` false
- **AND** each prior row has its own timestamp as `downloadTimestamp`, `restorable` true and `comparable` true
- **AND** every row carries the document's `fileId`

#### Scenario: A final document offers no restore

- **GIVEN** a document that is final
- **WHEN** a reader lists its versions
- **THEN** no row is `restorable`
- **AND** every prior row is still `comparable`

### Requirement: Each version row carries its date and size for the list

Every row of the version list SHALL also carry `modifiedAt`, its timestamp as an ISO 8601 date and time in UTC, and `sizeLabel`, its size in B, KB or MB with one decimal, so the declared page shows when and how large without a custom view.

#### Scenario: A row says when it was written and how large it is

- **GIVEN** a document whose current content is 1234 bytes and a prior version of 20 bytes
- **WHEN** a reader lists its versions
- **THEN** the current row's `sizeLabel` is `1.2 KB` and the prior row's is `20 B`
- **AND** each row's `modifiedAt` is its timestamp as an ISO 8601 date and time

### Requirement: The Versions page is manifest config

The Versions page (`/versions?fileId=`) SHALL be a `type: "index"` manifest page over the endpoint source, reading `GET api/documents/{fileId}/versions` with the file id from its address. It SHALL show the columns When, Author, Size and Current, and offer Download on every row, Restore (behind a confirmation dialog) only on a `restorable` row and Compare with current only on a `comparable` row. The final-document notes and the finalise, correct and unfreeze controls SHALL be the `DocumentFinalActions` widget in the page's actions slot. No routed `type: "custom"` page and no `VersionsView` component SHALL remain.

#### Scenario: Restore is offered only where it applies

- **GIVEN** the Versions page of a document that is not final, with its current content and a prior version
- **WHEN** the reader opens the row actions
- **THEN** the current row offers Download and neither Restore nor Compare with current
- **AND** the prior row offers Download, Restore and Compare with current

#### Scenario: Restoring asks first

- **GIVEN** a prior version on the Versions page
- **WHEN** the reader picks Restore
- **THEN** a dialog says the current state is saved as a new version first
- **AND** only its confirm button posts the restore, after which the list reads again
