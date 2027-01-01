## ADDED Requirements

### Requirement: The classification suggestions page is manifest config

The ClassificationPending page SHALL be a manifest index page over `GET api/classification/pending` and SHALL NOT be a routed custom page. It SHALL list the suggestions the reader may open, offer no create, edit, copy or delete, and show the document, the suggested type, the sender and the dossier. Confirm and Reject SHALL call the confirm and reject routes for the row's file, which keep the rights check. Correct SHALL open a dialog that confirms the suggestion with only the fields the person changed.

#### Scenario: The page lists the waiting suggestions
@e2e openspec/specs/inbound-auto-classification/spec.md#an-inbound-invoice-is-typed-with-confidence

- **GIVEN** a document with a suggested type, sender and dossier
- **WHEN** the reader opens Classification suggestions
- **THEN** the row shows the file name, the type, the sender and the dossier

#### Scenario: Confirming sends no corrections
@e2e openspec/specs/inbound-auto-classification/spec.md#confirming-applies-canonical-metadata

- **GIVEN** a waiting suggestion
- **WHEN** the reader chooses Confirm on its row
- **THEN** `api/classification/{fileId}/confirm` is called with an empty body and the row leaves the list

#### Scenario: Correcting sends only what changed
@e2e openspec/specs/inbound-auto-classification/spec.md#correcting-records-the-corpus-row

- **GIVEN** a waiting suggestion of type invoice
- **WHEN** the reader chooses Correct, picks Decision and confirms
- **THEN** the confirm call carries only the changed document type

#### Scenario: Every old function is still reachable
@e2e exclude covered by vitest `tests/vitest/classificationPage.spec.js` and jest `src/dialogs/ClassificationCorrectDialog.spec.js`

- **GIVEN** the manifest
- **WHEN** the page's actions are read
- **THEN** Confirm, Correct, Reject and Confirm selected are declared with the same routes as before

### Requirement: The intake page is manifest config

The Intake page SHALL be a manifest index page over `GET api/intake/documents` and SHALL NOT be a routed custom page. Waiting, Taken off a record and Overdue SHALL be tabs of one page, each asking that route with its own `mode` (none, `detached`, `overdue`). Assign, Change deadline, Notes, Remove password and Fill fields from document SHALL open registered dialogs that call filinq's own routes, so assigning keeps its check on both the intake schema and the target record. Reject and Reject as duplicate SHALL call the reject route and SHALL ask for a reason first. Print separator sheets and Routing per record type SHALL be header actions. While nobody is in the group told about unreadable documents, the page SHALL show a warning.

#### Scenario: The three lists are tabs of one route
@e2e exclude covered by vitest `tests/vitest/intakePage.spec.js` and phpunit `IntakeControllerSignalsTest::testTheDetachedModeListsTheDocumentsTakenOffARecord`

- **GIVEN** documents waiting, taken off a record and overdue
- **WHEN** the clerk opens Intake and switches tabs
- **THEN** each tab asks `api/intake/documents` with its mode, and `mode=detached` answers the documents taken off a record

#### Scenario: Assigning offers to fill the record's fields
@e2e exclude covered by jest `src/dialogs/intake/IntakeRowDialogs.spec.js`

- **GIVEN** a waiting document and a record the clerk may write
- **WHEN** the clerk assigns it
- **THEN** the assign route is called, the list refreshes, and when field filling is available its suggestions open

#### Scenario: Rejecting asks for the reason
@e2e openspec/specs/document-intake-inbox/spec.md

- **GIVEN** a waiting document
- **WHEN** the clerk chooses Reject and gives no reason
- **THEN** Confirm stays disabled, and with a reason the reject route is called with it
