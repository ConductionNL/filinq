## Purpose

filinq consumes OpenRegister's redaction guarantees and retires its own
copies, keeping its review workbench on top. Decision D2. Supports Woo rows
4.5, 4.27, 18.1, 18.2 and 18.3.

## MODIFIED Requirements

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
- GIVEN `anonymisation.requireReview` on and a document whose entities have been detected and not reviewed
- WHEN an operator asks for the anonymised output
- THEN OpenRegister refuses it, and filinq's message says the document must be checked first
- @e2e exclude covered by PHPUnit `DocumentAnonymizeRunnerEngineTest::testTheEngineRefusalComesBackAsFilinqs`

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

## ADDED Requirements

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
