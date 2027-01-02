# redaction-output-guarantee Specification

## Purpose
What leaves the building is checked by a person and cannot be read back.
Round 4 discovery cluster 57, four candidates, two of them `must` with a
documented passer only, admitted under decision D6. Consumed by dossiq,
which reviews the proposal. Since redaction-guarantees-from-the-engine
(decision D2) the guarantees are OpenRegister's, the engine every app redacts
through; filinq is the workbench on top of it.

## Requirements

### Requirement: The written copy cannot be read back (REQ-RWB-01)

filinq SHALL NOT verify a redacted copy itself: every redacted copy SHALL be
written by OpenRegister's `FileService::anonymizeDocument()`, and filinq SHALL
store its `verification` (REQ-RRS-001) on the file's `anonymizationLink`. A
missing `verification` SHALL be stored as `unverifiable`, and publication
readiness SHALL accept only `clean`. When the installed OpenRegister returns no
`verification`, filinq SHALL refuse to write a redacted copy and name the
OpenRegister release it needs.

#### Scenario: OpenRegister's verdict is the one filinq shows
- GIVEN OpenRegister returns `verification.verdict` `leaking` with route `incremental_update`
- WHEN filinq's batch anonymisation stores the run
- THEN the link reads `leaking` with that route, and the record is not ready for publication
- @e2e exclude needs a leaking fixture through the engine; covered by PHPUnit `EngineVerdictRecorderTest::testTheEngineVerdictIsStored` with OpenRegister's real response shape

#### Scenario: an older OpenRegister is refused, not worked around
- GIVEN an OpenRegister whose anonymise result has no `verification`
- WHEN a reviewer commits an anonymisation in filinq
- THEN no redacted copy is written, and the message names the OpenRegister release needed
- @e2e exclude needs an older OpenRegister; covered by PHPUnit `EngineCapabilityTest::testWithoutVerificationNothingIsWritten`

#### Scenario: No live text under the mark
- GIVEN a document with a name redacted
- WHEN the written copy's text is extracted
- THEN the name does not appear, and OpenRegister's verdict on the link reads `clean`
- @e2e exclude the engine writes and verifies the copy (REQ-RRS-001); filinq stores the verdict, covered by PHPUnit `EngineVerdictRecorderTest::testTheEngineVerdictIsStored`

#### Scenario: The thumbnail does not betray the page
- GIVEN a redacted PDF carrying an embedded preview
- WHEN the copy is written
- THEN the preview is absent or is regenerated from the redacted page, as OpenRegister's verification reports
- @e2e exclude the check reads the produced bytes in OpenRegister (REQ-RRS-001), covered there with fixtures per output mode

#### Scenario: An accessibility rewrite does not restore the text
- GIVEN the PDF/UA output mode
- WHEN a redacted document is produced through it
- THEN OpenRegister's verification of those bytes passes on every route, and filinq stores that verdict
- @e2e exclude verification of the produced bytes is OpenRegister's (REQ-RRS-001)

#### Scenario: A new output mode cannot pass by omission
- GIVEN an output mode for which OpenRegister returns no `verification`
- WHEN filinq stores the run
- THEN the link reads `unverifiable` and the record is not ready for publication
- @e2e exclude covered by PHPUnit `EngineVerdictRecorderTest::testAMissingVerificationIsUnverifiable` and `PublicationReadinessGoldenTest::testOnlyACleanEngineVerdictIsReady`

#### Scenario: filinq's own verifier is gone
- GIVEN the source tree
- WHEN the test suite runs
- THEN `EngineOnlyTest::testFilinqHasNoVerifierOfItsOwn` finds no `RedactionIrreversibilityVerifier` or `RedactionLeakRoute` class under `lib/`
- @e2e exclude a source scan; covered by PHPUnit

### Requirement: Nothing is written until a person has checked it (REQ-RWB-02)

filinq SHALL write every include or skip in the workbench as OpenRegister's
`decision` (`redact` or `release`) and "mark as reviewed" as OpenRegister's
review mark. OpenRegister SHALL be the only enforcement (REQ-RRS-002);
filinq's `documentReview` SHALL be the workbench's record, not a gate. filinq
SHALL surface OpenRegister's 409 refusal with its message on the single and
the batch path, and `filinq.review.checked_gate` SHALL show and link to
OpenRegister's `anonymisation.requireReview`.

#### Scenario: an unchecked document is refused by the engine, and filinq says why
@e2e tests/e2e/spec-coverage/redaction-guarantees-from-the-engine.spec.ts
- GIVEN `anonymisation.requireReview` on and a document with an undecided detection
- WHEN the reviewer starts a batch anonymisation in filinq
- THEN OpenRegister refuses with 409, filinq shows its message for that document, and no copy is written
- @e2e tests/e2e/spec-coverage/redaction-guarantees-from-the-engine.spec.ts

#### Scenario: marking reviewed in the workbench reaches the engine
- GIVEN every detection decided in the workbench
- WHEN the reviewer marks the document as reviewed
- THEN OpenRegister holds a review mark naming the reviewer for the current detection run
- @e2e exclude a cross-app write; covered by PHPUnit `WorkbenchEngineBridgeTest::testMarkReviewedPostsTheEngineMark`

#### Scenario: The screen path is gated
@e2e tests/e2e/workflows/redaction-gate.spec.ts
- GIVEN `anonymisation.requireReview` on and a document whose entities have been detected and not reviewed
- WHEN an operator asks for the anonymised output
- THEN OpenRegister refuses it, and filinq's message says the document must be checked first

#### Scenario: A batch of fifty-five thousand is gated too
- GIVEN a batch run over unreviewed documents
- WHEN the batch is started
- THEN OpenRegister refuses the unreviewed documents by the same rule, and the batch reports them per document
- @e2e exclude batch path; covered by PHPUnit `BatchAnonymizationControllerTest::testTheEngineRefusalIsShownPerDocument`

#### Scenario: Re-detecting clears the check
- GIVEN a document marked checked
- WHEN detection is re-run on it
- THEN OpenRegister's review mark no longer matches the current detection run, and output is refused again, saying why
- @e2e exclude the mark is fingerprinted to the detection run by OpenRegister (REQ-RRS-002); covered there

### Requirement: A publishable document is composed from redacted copies (REQ-RWB-03)

Filinq MUST be able to compose a document over the records a named saved
view returns, resolving each entry's redacted copy through its
`anonymizationLink`. It MUST NOT reference, link or embed an original. A
record in the view with no redacted copy MUST be reported as not ready
and the document MUST NOT be produced until it is ready or the record
leaves the view. The composed document MUST record the view, the count
and the moment.

#### Scenario: A Woo-publicatielijst composes itself

<!-- @e2e exclude covered by tests/unit/Service/Redaction/PublicationListComposerTest.php::testAPublicationListComposesItself (phpunit) — the composition is a service rule with no rendered surface; the test asserts a saved view of two published documents yields one list that links each document's redacted copy and records the view, the title, the count and the moment -->

- GIVEN a saved view of published Woo documents, each with a redacted copy
- WHEN the list is composed
- THEN one document is produced linking each redacted copy, and recording the view and the count

#### Scenario: An original is never referenced

@e2e tests/e2e/workflows/redaction-gate.spec.ts
- GIVEN a record whose original and redacted copy both exist
- WHEN the list is composed
- THEN the entry resolves through the `anonymizationLink` to the redacted copy, and the original appears nowhere

#### Scenario: A record that is not ready stops the list

@e2e tests/e2e/workflows/redaction-gate.spec.ts
- GIVEN a record in the view with no redacted copy
- WHEN the list is composed
- THEN the composition reports that record as not ready and produces nothing

### Requirement: A download can be gated on an accepted agreement (REQ-RWB-04)

Filinq MUST support a `downloadAgreement` carrying its text and its
version. When a file is gated, the agreement MUST be shown before the
download, and the acceptance MUST be recorded with the person, the moment
and the version. A new version MUST ask again. If the acceptance cannot
be written, the download MUST NOT be served.

#### Scenario: A reuse condition is accepted before the file arrives

@e2e tests/e2e/workflows/redaction-gate.spec.ts
- GIVEN a published document gated on a hergebruiksvoorwaarde
- WHEN a reader downloads it
- THEN they accept the agreement first and the acceptance is recorded with its version

#### Scenario: A new version asks again

@e2e tests/e2e/workflows/redaction-gate.spec.ts
- GIVEN a reader who accepted version 1
- WHEN the agreement is published as version 2 and they download again
- THEN they are asked again

#### Scenario: An unrecordable acceptance stops the download

- GIVEN a store that refuses the acceptance write
- WHEN a reader accepts
- THEN the file is not served and the reader is told the acceptance could not be recorded
- @e2e exclude failure path; covered by PHPUnit with a refusing store

### Requirement: A refused anonymise says what to do (REQ-RWB-05)

When the review gate refuses a write, the anonymise endpoint SHALL answer HTTP 409 with a translated message, the gate's reason under `reviewRequired` and the document id. It SHALL NOT answer 5xx for a refusal. For `never_checked` the Dutch message SHALL be "Controleer eerst de gevonden gegevens". No file SHALL be written.

#### Scenario: Nobody checked the document
- GIVEN a document whose detection run has no review mark
- WHEN an operator asks for the anonymised copy
- THEN the answer is 409 with `reviewRequired: never_checked` and "Controleer eerst de gevonden gegevens", and no file is written
- @e2e exclude pinned by `AnonymizationControllerReviewGateTest::testAnUncheckedDocumentIsAConflictNotAServerError`; the live gate needs a detector and OpenRegister

#### Scenario: The findings changed after the check
- GIVEN a mark recorded over an earlier set of findings
- WHEN anonymise is asked for with the current findings
- THEN the answer is 409 with `reviewRequired: checked_an_older_run`
- @e2e exclude pinned by `AnonymizationControllerReviewGateTest::testAMarkOverOtherFindingsIsAConflictToo` (phpunit): a mark over other findings answers 409 with the gate's reason under `reviewRequired` and the re-check instruction; the live gate needs a detector and OpenRegister. Drift: the code's reason word is `stale-mark`, not `checked_an_older_run`

### Requirement: The screens record the check before they anonymise (REQ-RWB-06)

The review screens SHALL offer the reviewer an explicit action to mark the findings as checked, and SHALL record the mark only from that action, never on their own. The mark SHALL be recorded over exactly the entities the anonymise call sends. The anonymise action SHALL stay unavailable until the findings on screen are checked, and changing the selection after the check SHALL ask for a new one. Recording a mark SHALL require that the caller can open the file.

#### Scenario: Check, then anonymise
- GIVEN a document with detected entities on the review screen
- WHEN the reviewer marks it as checked and then anonymises
- THEN the mark and the anonymise request carry the same entities and the copy is written
- @e2e exclude pinned by the store spec `records the check over exactly the entities the anonymise call sends`

#### Scenario: A file the caller cannot open

<!-- @e2e exclude covered by tests/unit/Controller/RedactionOutputControllerTest.php::testAFileTheCallerCannotOpenIsNotMarked (phpunit) — the route answers 404 for a file outside the caller's reach and the mark is never written -->

- GIVEN a file outside the caller's reach
- WHEN they post a review mark for it
- THEN the answer is 404 and nothing is recorded

### Requirement: A folder or dossier run writes only checked files (REQ-RWB-07)

A folder or dossier anonymise SHALL send only the files whose findings a person checked, and SHALL list by name the files it left alone because nobody checked them.

#### Scenario: Some files are not checked

<!-- @e2e exclude covered by tests/vitest/folderAnonymizeRun.spec.js::anonymises only the checked files, with the summary (vitest, golden folderAnonymizeRun-checked-files-with-summary.json) — the run logic is asserted without a browser; the golden records anonymise requests for the two checked files only and the unchecked file listed under skippedUnreviewed -->
- GIVEN a folder with one checked and one unchecked file
- WHEN the folder is anonymised
- THEN only the checked file is sent and the unchecked file is listed as still needing a check

### Requirement: My documents shows who checked a file (REQ-RWB-08)

My documents SHALL show per file whether a review mark exists, and on hover who checked it and when. The status SHALL be read in one call per page, and SHALL leave out files the caller cannot open.

#### Scenario: A page of documents
<!-- @e2e exclude covered by tests/vitest/myDocumentsReviewStatus.spec.js::says Gecontroleerd on the checked row and Niet gecontroleerd on the other (vitest: the page's status column reads the marks in one call and labels each row) -->
- GIVEN a page with one checked and one unchecked file
- WHEN the list renders
- THEN the first row says Gecontroleerd and the second Niet gecontroleerd

<!-- Added by redaction-four-eyes-setting (openspec/changes/archive/2026-11-20-redaction-four-eyes-setting). -->

### Requirement: The person who anonymises differs from the person who checked (REQ-RWB-09)

When the four-eyes setting applies to a run, filinq SHALL refuse to write a redacted copy if the acting user of the run is the user named in the document's review mark (`checkedBy`). The setting applies to every run when it is `always`, to Woo runs only when it is `woo`, and to no run when it is `off`. A run is a Woo run when its caller passes `wooCase: true` or when it runs with scope `dossier`. The comparison SHALL be enforced in the service, next to the review gate of REQ-RWB-02, so the API, the batch path, the folder job and cross-app callers are all covered. A refusal SHALL answer 409 with reason `same_person` and a message that asks for a colleague to anonymise. A run whose acting user is empty SHALL be refused with reason `anonymiser_unknown` while the setting applies.

#### Scenario: One officer checks and anonymises a Woo document

@e2e tests/e2e/spec-coverage/redaction-four-eyes-setting.spec.ts
- **GIVEN** the setting is `woo` and Fenna marked the findings of a document in a Woo case as checked
- **WHEN** Fenna asks to anonymise that document
- **THEN** the answer is 409 with reason `same_person` and no redacted copy is written

#### Scenario: A colleague anonymises after the check

@e2e tests/e2e/spec-coverage/redaction-four-eyes-setting.spec.ts
- **GIVEN** the setting is `woo` and Fenna marked the findings of a document in a Woo case as checked
- **WHEN** Daan asks to anonymise that document
- **THEN** the redacted copy is written

#### Scenario: Outside a Woo case one officer may do both

@e2e tests/e2e/spec-coverage/redaction-four-eyes-setting.spec.ts
- **GIVEN** the setting is `woo` and Fenna checked a document that is not in a Woo case
- **WHEN** Fenna asks to anonymise it
- **THEN** the redacted copy is written

#### Scenario: Always means every document

@e2e tests/e2e/spec-coverage/redaction-four-eyes-setting.spec.ts
- **GIVEN** the setting is `always` and Fenna checked a document that is not in a Woo case
- **WHEN** Fenna asks to anonymise it
- **THEN** the answer is 409 with reason `same_person`

#### Scenario: A batch run skips the documents its starter checked

- **GIVEN** the setting is `woo`, a dossier run started by Fenna, and two documents of which Fenna checked one and Daan the other
- **WHEN** the batch runs
- **THEN** only the document Daan checked is written, and the other is reported with reason `same_person`
- @e2e exclude batch path; covered by PHPUnit on the batch service

#### Scenario: A run without a name is refused

- **GIVEN** the setting is `always` and a run with no acting user
- **WHEN** the run reaches the review gate
- **THEN** the answer is 409 with reason `anonymiser_unknown` and nothing is written
- @e2e exclude no screen starts a run without a user; covered by PHPUnit on the gate

### Requirement: Term lists and the Woo profile live in the engine (REQ-RWB-10)

A repair step SHALL move every filinq prohibition and standing consent that is
a term rule into OpenRegister's always-redact and never-redact lists, keeping
its scope, and SHALL report every rule it cannot express there; such a rule
SHALL stay in filinq and stay enforced. `PolicyMatchService` SHALL then read
OpenRegister's lists for term rules, and `WooProfileService` SHALL read the Woo
profile created once as an OpenRegister named policy profile. The repair SHALL
be idempotent.

#### Scenario: an always-redact term moves to the engine
- GIVEN a filinq prohibition "always redact Demostad Vastgoed BV" for the organisation
- WHEN the repair runs and opencatalogi then redacts a document naming it
- THEN OpenRegister's always-redact list holds the term, and opencatalogi's redaction removes it too
- @e2e exclude a cross-app path; covered by PHPUnit `MovePoliciesToTheEngineTest::testAnOrganisationTermIsMoved` and an OpenRegister-side test in its own change

#### Scenario: a rule the engine cannot hold stays and is reported
- GIVEN a filinq rule the engine's list cannot express
- WHEN the repair runs
- THEN the rule stays in filinq, is still applied, and the report names it
- @e2e exclude a repair step; covered by PHPUnit `MovePoliciesToTheEngineTest::testAnInexpressibleRuleStays`

### Requirement: A redaction certificate names what was removed and on which ground (REQ-SCR-012)

For each anonymised document filinq MUST be able to produce a certificate that lists, per entity type, how many values were removed and the legal ground recorded for them, with the moment, the backend and the person who checked it. The certificate MUST NOT contain the removed values.

Rows: `red-certificate` (filinq matrix)

#### Scenario: The certificate of a Woo document

- GIVEN a document in which three names were removed on the ground of privacy
- WHEN the handler requests its certificate
- THEN the certificate lists the type person, the count three and the ground
- AND none of the three names appears in it

### Requirement: Values the engine still finds make the copy leaking (REQ-RWB-11)

When OpenRegister's anonymise result lists residual entities (values it still
found in the written copy), filinq SHALL store the verdict `leaking` with a
`residual_values` finding carrying their count and never a value, whatever
`verification.verdict` says, so publication readiness refuses the copy.

#### Scenario: A clean verdict with residuals is not published
- GIVEN OpenRegister answers `verification.verdict` `clean` and two residual entities for the copy it wrote
- WHEN filinq records the run
- THEN the link reads `leaking` with finding `residual_values` count 2, `mayBePublished` is false, and no value appears in the verdict
- @e2e exclude needs an engine that misses a text layer; covered by PHPUnit `EngineVerdictRecorderTest::testValuesTheEngineStillFindsMakeTheCopyLeaking` and the live run in the proposal

#### Scenario: No residuals keep the engine's verdict
- GIVEN OpenRegister answers `clean` and no residual entities
- WHEN filinq records the run
- THEN the link reads `clean`
- @e2e exclude covered by `EngineVerdictRecorderTest::testValuesTheEngineStillFindsMakeTheCopyLeaking` (phpunit): with residualCount 0 the clean verdict stays clean and `mayBePublished` stays true
