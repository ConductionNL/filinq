# pdfua-verapdf-matterhorn Specification

## Purpose

Upgrade the wave-1 heuristic accessibility surface to real PDF/UA-1
(Matterhorn Protocol) conformance validation, computed locally through the
veraPDF backend that `verapdf-validation` introduces (shared, not
duplicated). Produce a persisted, re-runnable accessibility conformance
report per document and honest remediation guidance, without regressing the
always-available heuristic floor. Statutory frame: Besluit digitale
toegankelijkheid overheid / EU Directive 2016/2102 / EN 301 549 → WCAG 2.1
AA; validated profile PDF/UA-1 (ISO 14289-1).

## Requirements

### Requirement: PDF/UA-1 conformance is validated through the shared veraPDF backend (REQ-DDPUM-001)

The app MUST validate PDF/UA-1 conformance through the veraPDF integration of
`verapdf-validation` (`VeraPdfService`), invoked with veraPDF's PDF/UA
(`ua1`) flavour, and MUST NOT introduce a second validator binary, probe,
config namespace or admin status row. Without the binary, PDF/UA validation MUST degrade honestly and
MUST NEVER fabricate a conformance verdict. The result MUST be
machine-readable, and a validator failure MUST NEVER be recorded or reported
as compliant.

#### Scenario: One validator, and an honest, machine-readable result

<!-- @e2e exclude covered by tests/unit/Service/VeraPdf/VeraPdfUaValidationTest.php::testAFailingDocumentIsUa1NonCompliantWithItsClauses and testWithoutTheValidatorThereIsNoVerdict and tests/unit/Service/VeraPdf/VeraPdfServiceTest.php::testARunPastTheBudgetIsAnErrorNotAPass (phpunit) — the ua1 verdict carries flavour, compliant and clause references, a missing validator gives no verdict, and a run past its budget is an error; the service is the same VeraPdfService the archival checks use -->

- GIVEN the veraPDF integration
- WHEN PDF/UA validation runs
- THEN it uses the SAME probed, admin-installed local CLI binary, the SAME `filinq.verapdf.*` app config, the SAME availability probe and admin-settings status row as `verapdf-validation`
- AND the result carries `flavour` (`ua1`), `compliant`, `failedChecks` (Matterhorn clause/test/checkpoint references only, never document content) and `validatorVersion`
- AND a validator timeout, crash or unparseable output raises a typed error
- AND document bytes never leave the instance
- AND when the binary is absent or disabled, the heuristic floor from `pdfua-accessible-output` remains, with an explicit "not validated" state

#### Scenario: Heuristically-tagged PDF fails real Matterhorn validation

@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN an available veraPDF binary and a PDF that carries `/StructTreeRoot`, `/Lang`, a title and `pdfuaid:part` but contains untagged real content and a figure without an alternative description
- WHEN PDF/UA validation runs
- THEN the result is `compliant: false` for flavour `ua1` with the failed Matterhorn checkpoints listed by clause reference
- @e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts

#### Scenario: Absent validator degrades to the heuristic floor honestly

- GIVEN no veraPDF binary on the instance
- WHEN PDF/UA conformance validation is requested
- THEN the response states the validator is unavailable and PDF/UA conformance was not validated
- AND no `compliant` value or conformance verdict is fabricated
- AND the wave-1 heuristic accessibility findings remain available
- @e2e exclude probe/degradation branch — covered by PHPUnit (tests/unit/Service/VeraPdf/VeraPdfServiceTest.php)

### Requirement: A persisted accessibility conformance report is stored per document and re-runnable (REQ-DDPUM-002)

`POST /api/validation/accessibility/{fileId}` MUST run PDF/UA validation for
a file resolved through the requesting user's folder and persist the result as an
`accessibilityConformanceReport` object via OpenRegister, keyed by `fileId`
(re-running updates the same object). This report MUST be SEPARATE from
`verapdf-validation`'s PDF/A `conformanceReport`, MUST hold checkpoint and
clause references only (AVG Art. 5(1)(c)), and the document detail view MUST
surface it.

#### Scenario: The report's fields and why it stands apart

<!-- @e2e exclude covered by tests/unit/Service/VeraPdf/AccessibilityConformanceServiceTest.php::testAReportCarriesTheAuditFieldsAndNoDocumentContent and tests/unit/Service/VeraPdf/AccessibilityConformanceReportRepositoryTest.php::testTheReportIsSearchedInItsOwnSchemaAndMatchedOnTheFile and tests/unit/Controller/AccessibilityConformanceControllerTest.php::testAFileTheCallerCannotOpenIs404AndNothingIsChecked (phpunit) and tests/vitest/accessibilityConformance.spec.js (vitest) — the report holds the audit fields and no document content, lives in its own schema apart from the PDF/A report, an unopenable file answers 404, and the state line and guidance render from the stored report -->

- GIVEN a stored `accessibilityConformanceReport`
- WHEN it is read
- THEN it carries `flavour` (`ua1`), `compliant`, `failedCheckCount`, `failedChecks` (a bounded list of `{clause, testNumber, checkpoint}` references), `validatorVersion`, `validatedAt` and `trigger` (`manual` | `validation` | `generation`), and no document content or personal data: it is accessibility-audit evidence
- AND it is separate from the PDF/A `conformanceReport` because a document may be PDF/A conformant yet PDF/UA non-conformant, and one shared object would let each run clobber the other
- AND the document detail view shows its flavour, verdict, failed checkpoints and guidance
- AND a file not resolvable through the requesting user's folder answers 404, without disclosing whether it exists

#### Scenario: Accessibility conformance report is stored and shown

@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN a readable PDF and an available validator
- WHEN the user runs the accessibility conformance check from the document detail view
- THEN an `accessibilityConformanceReport` exists for the file with verdict, flavour `ua1` and validator version
- AND the detail view shows the verdict with any failed checkpoints
- @e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts

#### Scenario: PDF/A and PDF/UA reports coexist without clobbering

- GIVEN a file with an existing `conformanceReport` (PDF/A, verapdf-validation)
- WHEN PDF/UA validation runs and persists its report
- THEN the `accessibilityConformanceReport` is written as a distinct object
- AND the existing PDF/A `conformanceReport` is unchanged
- @e2e exclude dual-report persistence — covered by PHPUnit (tests/unit/Service/VeraPdf/VeraPdfServiceTest.php)

#### Scenario: Inaccessible file yields 404

- GIVEN a fileId that does not resolve within the requesting user's folder
- WHEN the accessibility conformance endpoint is called
- THEN the response is HTTP 404 with a generic body
- @e2e exclude IDOR-safe resolution — covered by PHPUnit controller tests mirroring the ValidationController pattern

### Requirement: Remediation guidance is honest and never claims certification (REQ-DDPUM-003)

The accessibility conformance report and findings MUST attach remediation
guidance (i18n EN/NL) derived from the failure shape, as the scenarios
state; per-check failures MUST reference the Matterhorn clause/checkpoint.
The report and UI MUST describe a conformance verdict and MUST NOT claim
PDF/UA certification. The app MUST NOT auto-retag or otherwise
auto-remediate imported pages in v1.

#### Scenario: Guidance follows where the document came from

<!-- @e2e exclude covered by tests/unit/Service/VeraPdf/AccessibilityGuidanceTest.php (testATaggedDocumentFilinqWroteIsRegenerated, testAnImportedDocumentIsReauthoredEvenWhenTagged, testFilinqsUntaggedOutputIsReauthoredNotRegenerated, testPagesImportedIntoAFilinqDocumentAreReauthored) and tests/vitest/accessibilityConformance.spec.js (advises regenerating Filinq output and re-authoring imported pages) — the guidance is a function of the file's origin; the vitest asserts the texts, including the statement that Filinq does not retag imported pages -->

- GIVEN a failing document
- WHEN its guidance is attached
- THEN a document produced by Filinq's own tagged/accessible output path is advised to be regenerated through Filinq with the accessible output option
- AND an imported/uploaded PDF or an untagged-mPDF-path output is advised to be re-authored from an accessible source, with the honest statement that Filinq does not retag imported pages

#### Scenario: Imported PDF failing Matterhorn gets honest guidance

@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN a failed PDF/UA verdict on an uploaded PDF that Filinq did not generate
- WHEN the report renders
- THEN the guidance states Filinq does not retag imported pages and advises re-authoring from an accessible source
- AND the report does not claim the document is PDF/UA certified
- @e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts

#### Scenario: Filinq-generated artifact advises regeneration

<!-- @e2e exclude covered by tests/unit/Service/VeraPdf/AccessibilityGuidanceTest.php::testATaggedDocumentFilinqWroteIsRegenerated and tests/vitest/accessibilityConformance.spec.js (advises regenerating Filinq output and re-authoring imported pages) — a failing tagged Filinq document gets the regenerate-accessible advice and the text names the accessible output option -->

- GIVEN a PDF/UA failure on a document generated by Filinq's accessible output path
- WHEN the report renders
- THEN the guidance advises regenerating the document through Filinq with the accessible option

### Requirement: Validator verdict is the authoritative conformance, heuristics remain the floor (REQ-DDPUM-004)

The app MUST surface the PDF/UA (Matterhorn) validator verdict as the
authoritative accessibility conformance state whenever the veraPDF validator
is available and its accessibility checks are enabled in the resolved
profile. Otherwise the wave-1 heuristic findings MUST remain the signal,
presented as heuristic, never as a verdict. A heuristic
pass with a validator fail MUST surface as a fail. The heuristic floor MUST
NOT be removed or regressed.

#### Scenario: Heuristic and validator findings side by side

<!-- @e2e exclude covered by tests/unit/Service/VeraPdf/AccessibilityConformanceStateTest.php::testWithoutAReportAHeuristicPassOnlyLooksTagged and testWithoutAReportHeuristicFindingsAreHeuristicIssues (phpunit) and tests/vitest/accessibilityConformance.spec.js (vitest, 'labels where a finding comes from') — each finding is labelled heuristic or validator-backed and without a report a heuristic pass reads looks-tagged, never a verdict -->

- GIVEN heuristic and validator-backed accessibility findings on one document
- WHEN they are shown
- THEN both stay visible, each labelled with its source (heuristic vs validator-backed), consistent with how `verapdf-validation` distinguishes `archival` from heuristic findings
- AND without the validator, the wave-1 heuristic findings (`pdfua-accessible-output` REQ-DDPUA-003) read "looks tagged", not a conformance verdict

#### Scenario: Validator fail overrides a heuristic pass in the surfaced state

@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN a PDF whose heuristic accessibility checks all pass but whose veraPDF `ua1` verdict is non-compliant, with validator checks enabled
- WHEN the operator views the document's accessibility conformance
- THEN the surfaced conformance state is non-conformant (the validator verdict)
- AND both the passing heuristic findings and the failing validator findings are visible with their source labelled
- @e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts

#### Scenario: Without the validator, heuristics are labelled as heuristic

<!-- @e2e exclude covered by tests/unit/Service/VeraPdf/AccessibilityConformanceStateTest.php::testWithoutAReportAHeuristicPassOnlyLooksTagged and tests/vitest/accessibilityConformance.spec.js (state texts) — without a validator report a heuristic pass resolves to source heuristic, state looks-tagged, not validated, and the text says it looks tagged and is not a conformance verdict -->

- GIVEN no veraPDF binary and a PDF that passes the wave-1 heuristics
- WHEN the operator views its accessibility state
- THEN the state is presented as a heuristic "looks tagged" result, not a PDF/UA conformance verdict

### Requirement: Every PDF attached to an OpenRegister object is checked for PDF/UA (REQ-DDPUM-006)

Filinq SHALL listen to `NodeCreatedEvent` and `NodeWrittenEvent`, and for a
file with MIME type `application/pdf` under OpenRegister's `Open Registers`
root it SHALL add one `PdfUaAttachCheckJob` (a `QueuedJob`) with the file
id. The job
SHALL run the PDF/UA (`ua1`) check through `ConformanceService` with the
trigger `attach`, store the `accessibilityConformanceReport`, and set exactly
one of the PDF/UA system tags on the file, as the scenarios state.

#### Scenario: Exactly one PDF/UA tag per checked file

<!-- @e2e exclude covered by tests/unit/BackgroundJob/PdfUaAttachCheckJobTest.php::testTheTagsAreExclusive, tests/unit/BackgroundJob/PdfUaAttachCheckJobTest.php::testNoValidatorTagsNotChecked and tests/unit/EventListener/PdfUaAttachListenerTest.php::testTheListenerOnlyQueues (phpunit) — the tag job has no rendered surface; the tests assert a rerun leaves exactly one of the three tags, a missing validator tags niet-gecontroleerd, and the listener only queues the job without reading the file -->

- GIVEN a PDF whose attach check has run
- WHEN its system tags are read
- THEN it carries exactly one of `pdfua-conform`, `pdfua-niet-conform` or `pdfua-niet-gecontroleerd`, and the job removed the other two
- AND a check that did not produce a verdict tags `pdfua-niet-gecontroleerd`
- AND the listener neither read the file nor ran veraPDF on the request that created it

#### Scenario: a PDF attached to a publication in opencatalogi is checked
@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN veraPDF available, and an officer who attaches `besluit.pdf` to a publication in opencatalogi
- WHEN the background job has run
- THEN filinq holds an accessibility conformance report for that file with trigger `attach`, and the publication's file list in opencatalogi shows the label `pdfua-conform` or `pdfua-niet-conform`
- e2e: `tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts`

#### Scenario: the upload does no validation work
- GIVEN a PDF created under `Open Registers/`
- WHEN the listener handles the real `NodeCreatedEvent`
- THEN one `PdfUaAttachCheckJob` is added and `ConformanceService` is not called
- @e2e exclude a listener side effect; covered by PHPUnit `PdfUaAttachListenerTest::testTheListenerOnlyQueues`

#### Scenario: a file outside OpenRegister is left to the existing paths
- GIVEN a PDF created in a user's own Documents folder
- WHEN the listener handles the event
- THEN nothing is queued
- @e2e exclude a path filter; covered by PHPUnit `PdfUaAttachListenerTest::testAFileOutsideOpenRegisterIsIgnored`

#### Scenario: no validator means no claim
- GIVEN veraPDF not installed
- WHEN the job runs on an attached PDF
- THEN the file is tagged `pdfua-niet-gecontroleerd` and no compliant report is stored
- @e2e exclude a degradation path; covered by PHPUnit `PdfUaAttachCheckJobTest::testNoValidatorTagsNotChecked`

### Requirement: Publication readiness counts a PDF/UA verdict that did not pass (REQ-DDPUM-007)

`PublicationReadiness::evaluate()` SHALL add a readiness reason naming the
file for every PDF of the record whose latest accessibility conformance report
is not compliant or is missing. The reason SHALL be a warning while the
profile severity of `pdfua-conformance-failed` is below `blocking`, and SHALL
make the record not ready when it is `blocking`. A missing report SHALL count
as not passed.

#### Scenario: a failing PDF warns before hand-off

<!-- @e2e exclude covered by tests/unit/Service/Publication/PublicationReadinessTest.php::testAFailedPdfUaVerdictIsAReason (phpunit) — the readiness rule has no browser-only part; the test asserts readinessReasons names the failing file and its PDF/UA failure and that the record carries the warning gate while staying ready at the default severity -->
- GIVEN a Woo record whose PDF is tagged `pdfua-niet-conform` and the default severity
- WHEN readiness is evaluated
- THEN `readinessReasons` names the file and the PDF/UA failure, and the hand-off shows the warning

#### Scenario: an administrator makes it block
- GIVEN the profile severity of `pdfua-conformance-failed` set to `blocking`
- WHEN readiness is evaluated for a record with a failing or unchecked PDF
- THEN the record is not ready and cannot be handed off
- @e2e exclude a readiness computation; covered by PHPUnit `PublicationReadinessTest::testABlockingSeverityStopsTheHandOff`

### Requirement: A document filinq generated can be regenerated as PDF/UA, an imported one cannot (REQ-DDPUM-008)

For a PDF whose provenance says filinq generated it from a template, filinq
SHALL offer an action that regenerates it through the tagged output path,
validates the new copy with `ua1`, and stores it as a new version of the file
only when it is compliant. A copy that is not compliant SHALL be discarded and
the original kept, with the verdict shown. For any other PDF the action SHALL
NOT be offered, and REQ-DDPUM-003's guidance applies unchanged (decision D5).

#### Scenario: a generated decision letter becomes accessible
- GIVEN a decision letter filinq generated from a template, tagged `pdfua-niet-conform`
- WHEN the officer chooses to make it accessible
- THEN a new version is stored only after the `ua1` check passes, and the file is tagged `pdfua-conform`
- @e2e exclude needs the veraPDF binary; covered by PHPUnit `AccessibleRegenerationServiceTest::testACompliantCopyReplacesTheOriginal` and one live run recorded in the PR

#### Scenario: an imported PDF is never converted
@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN an uploaded PDF filinq did not generate, tagged `pdfua-niet-conform`
- WHEN the officer opens its conformance card
- THEN no regenerate action is offered, and the guidance says filinq does not retag imported pages
- e2e: `tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts`

#### Scenario: a regenerated copy that still fails is discarded
- GIVEN a regeneration whose new copy fails `ua1`
- WHEN the action completes
- THEN the original file and its version are unchanged and the failed verdict is shown
- @e2e exclude a failure path; covered by PHPUnit `AccessibleRegenerationServiceTest::testAFailingCopyIsDiscarded`
