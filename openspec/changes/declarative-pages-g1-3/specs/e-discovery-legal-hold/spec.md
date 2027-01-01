## ADDED Requirements

### Requirement: The hold register is a declared index and detail page over the hold endpoint

The LegalHolds page on `/legal-holds` SHALL be a manifest index page over `GET api/legal-holds` and SHALL NOT be a routed custom page. It SHALL list each hold with its name, matter type, status, custodian and placement time, offer Active and Released tabs that send the status parameter and a matter-type select that sends the holdType parameter (the custodian is a column, not a filter), and open a hold on the LegalHoldDetail page at `/legal-holds/:id`, a manifest detail page over `GET api/legal-holds/{id}`. New legal hold SHALL post the case fields to `POST api/legal-holds`, and the record and dossier lists SHALL be accepted as text with one id per line. The detail page SHALL list the placement per record, and Retry, Add to hold and Release SHALL stay reachable from it as header actions on the retry, scope and release routes, with the same hold-authority check on the server. Add to hold and Release SHALL show on an active hold only, and Release SHALL require a reason.

#### Scenario: The register lists the holds the reader may see
@e2e exclude covered by vitest `tests/vitest/legalHolds.spec.js`, which asserts the page is an index over the hold endpoint with its create endpoint, status tabs and detail route

- **GIVEN** a reader with hold authority and two holds, one active and one released
- **WHEN** the reader opens `/legal-holds` and picks the Released tab
- **THEN** only the released hold is listed

#### Scenario: A hold is created from a text of record ids
@e2e exclude covered by phpunit `LegalHoldCaseShapeTest::testReferencesAreCleaned`, which asserts a text with one id per line is read as the list of ids

- **GIVEN** the New legal hold form with a name, a matter type, a reason and three document ids on separate lines
- **WHEN** the reader saves it
- **THEN** the hold is placed with those three records in scope

#### Scenario: Retry, Add to hold and Release stay reachable
@e2e exclude covered by vitest `tests/vitest/legalHolds.spec.js`, which asserts the three header actions, their routes, that Release asks for a reason and that Add to hold and Release show on an active hold only

- **GIVEN** an active hold with a record that failed to freeze
- **WHEN** the reader opens the hold
- **THEN** Retry, Add to hold and Release are offered, and a released hold offers none of the last two
