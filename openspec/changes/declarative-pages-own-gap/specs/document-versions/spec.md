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
