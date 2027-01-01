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

### Requirement: The email ingestion page is manifest config

The EmailIngestion page SHALL be a manifest index page over `GET api/email-ingestion` and SHALL NOT be a routed custom page. It SHALL show the filed emails, the files that could not be filed and the emails still being received as tabs of one page, Filed, Not filed and Received, each asking the endpoint for its own status. The list SHALL carry a `conversion` field on every filed email (`converted` or `not-converted`) so the page can say Not converted. It SHALL offer no create, edit, copy or delete. A filed email without its PDF copy SHALL offer Convert again, which calls the convert route for that email; no other row SHALL offer it. A conversion that again makes no PDF copy SHALL answer 409, so the page says the email is still not converted instead of reporting success. Scan inboxes now SHALL call the scan route and reload the list. Both routes keep their admin check.

#### Scenario: Filed and not filed are tabs of one page
@e2e openspec/specs/email-ingestion/spec.md#status-page-shows-filed-and-failed-rows

- **GIVEN** a filed email and a file that could not be filed
- **WHEN** the admin opens Email ingestion and then the Not filed tab
- **THEN** the Filed tab asks `api/email-ingestion?status=filed` and shows the filed email, and the Not filed tab asks `status=failed` and shows the file with the reason in words

#### Scenario: A filed email without its PDF copy is converted again
@e2e openspec/specs/email-ingestion/spec.md#conversion-outage-still-captures-the-mail

- **GIVEN** a filed email without a PDF copy
- **WHEN** the admin chooses Convert again on its row
- **THEN** `api/email-ingestion/{uuid}/convert` is called and the row no longer reads Not converted, and when no PDF is made the route answers 409 and the page says it is still not converted

#### Scenario: Every old function is still reachable
@e2e exclude covered by vitest `tests/vitest/emailIngestionPage.spec.js`

- **GIVEN** the manifest
- **WHEN** the page's actions are read
- **THEN** Convert again and Scan inboxes now are declared with the same routes as before, and Convert again shows only on a filed email without its PDF copy
