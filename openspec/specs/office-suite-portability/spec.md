---
status: in-progress
---

# office-suite-portability Specification

**OpenSpec changes**
- office-suite-portability

## Purpose

Defines how Filinq detects an office suite, what it refuses to assume about one,
and what is guaranteed to work with no suite present at all.

The governing decision is ADR-087: office-suite divergence is **brokered, not
driven**. Conversion goes through `IConversionManager`; format manipulation is
suite-independent in-package XML editing; editing sessions use WOPI and only WOPI;
and availability is capability-probed per instance, never assumed.

## Requirements

### Requirement: WOPI availability MUST be probed, never inferred from installation

Availability MUST be determined by a real `CheckFileInfo` whose response parses and
carries the fields WOPI requires. Anything less — connection refused, timeout,
non-2xx, unparseable body, missing `BaseFileName` or `Size` — MUST resolve absent.

Measured on `onlyoffice/documentserver` 2026-08-16 with WOPI at its shipped default:
container `healthy`, `/healthcheck` returning `true`, `/` returning 302, and
`/hosting/discovery` returning **404**. Every instinctive check says yes while WOPI
serves nothing.

#### Scenario: An installed suite with WOPI disabled resolves absent

<!-- @e2e exclude covered by tests/unit/Service/Office/OfficeSuiteCapabilityServiceTest.php::testWopiDisabledResolvesAbsent (phpunit) — the probe and scanner have no rendered surface; the test asserts the verdict is not available and the reason records the 404 probe failure -->

- **GIVEN** a running, healthy, reachable suite whose WOPI is disabled
- **WHEN** the capability is probed
- **THEN** it MUST resolve absent
- **AND** the reason MUST record the probe failure rather than claiming no suite is installed

#### Scenario: A genuine CheckFileInfo success resolves available

<!-- @e2e exclude covered by tests/unit/Service/Office/OfficeSuiteCapabilityServiceTest.php::testGenuineCheckFileInfoResolvesAvailable (phpunit) — the probe and scanner have no rendered surface; the test asserts a 200 with BaseFileName and Size resolves available -->

- **GIVEN** the endpoint returns 200 with `BaseFileName` and `Size`
- **WHEN** the capability is probed
- **THEN** it MUST resolve available

#### Scenario: A reachable endpoint returning a malformed body resolves absent

<!-- @e2e exclude covered by tests/unit/Service/Office/OfficeSuiteCapabilityServiceTest.php::testNonJsonBodyResolvesAbsent (phpunit) — the probe and scanner have no rendered surface; the test asserts a 200 with a non-JSON body resolves absent with a non-JSON reason -->

- **GIVEN** the WOPI endpoint answers `200 OK` with a body that is not valid JSON
- **WHEN** the capability is probed
- **THEN** the capability MUST resolve absent
- **AND** the system MUST NOT treat the 2xx status alone as success

#### Scenario: A 2xx body missing required fields resolves absent

<!-- @e2e exclude covered by tests/unit/Service/Office/OfficeSuiteCapabilityServiceTest.php::testMissingRequiredFieldResolvesAbsent (phpunit) — the probe and scanner have no rendered surface; the test asserts valid JSON without BaseFileName resolves absent and the reason names the field -->

- **GIVEN** the WOPI endpoint returns valid JSON lacking `BaseFileName`
- **WHEN** the capability is probed
- **THEN** the capability MUST resolve absent, because a `CheckFileInfo` response without the fields the protocol requires cannot support a session

#### Scenario: The probe never blocks the request that triggered it

<!-- @e2e exclude covered by tests/unit/Service/Office/OfficeSuiteCapabilityServiceTest.php::testTheProbeIsBoundedAndNeverRaises (phpunit) — the probe is a service rule with no rendered surface; the test asserts both the WOPI and the discovery probe carry a timeout and connect timeout of at most ten seconds, and resolve absent without raising when the endpoint does not answer -->

- **GIVEN** a WOPI endpoint that does not answer
- **WHEN** the capability is probed during a user-facing request
- **THEN** the probe MUST time out within a bounded interval and resolve absent
- **AND** MUST NOT propagate the failure as an error to the caller

### Requirement: No document capability may require a specific office suite

Every capability Filinq exposes over a document MUST be reachable through the
suite-independent path. No file under `lib/` or `src/` may reference a suite's app
id in executable code; the same identifier in a comment or in human-readable prose
is documentation, not a dependency.

#### Scenario: Reading and editing work with no office suite installed

<!-- @e2e exclude covered by tests/unit/Service/Editing/PackageCodecTest.php::testReadingYieldsTheVisibleTextOfEachParagraph and testReplacementKeepsTheParagraphsOwnFormatting (phpunit) — the in-package codec has no screen; the tests read a DOCX's paragraphs and replace one straight from the package bytes, with no office suite configured or reachable in the unit run -->

- **GIVEN** no office suite is installed
- **WHEN** a document is read and a paragraph edited
- **THEN** both MUST succeed through the in-package codec

#### Scenario: Prose naming a suite is not a dependency

<!-- @e2e exclude covered by tests/unit/Service/Office/SuiteIndependenceTest.php::testProseIsExemptButIdentifiersOnWordyLinesAreNot (phpunit) — the probe and scanner have no rendered surface; the test asserts a help text naming OnlyOffice and Collabora is not flagged while an identifier comparison is -->

- **GIVEN** a translated label listing which suites give the best conversion fidelity
- **WHEN** the conformance test runs
- **THEN** it MUST NOT flag that label, because a check that pressures the removal of true documentation is measuring the wrong thing

#### Scenario: A suite app id in executable code is rejected

<!-- @e2e exclude covered by tests/unit/Service/Office/SuiteIndependenceTest.php::testScannerDetectsAnIntroducedDependency (phpunit) — the probe and scanner have no rendered surface; the test asserts the executable line is flagged with its line number and the comment naming the same id is not -->

- **GIVEN** a source file under `lib/` or `src/` names a suite app id in executable code
- **WHEN** the conformance test runs
- **THEN** it MUST fail and name the file and line
- **AND** the same identifier inside a comment MUST NOT fail, because explaining why a suite is not depended upon is not a dependency

### Requirement: Anchor stability across a suite round-trip MUST be measured, not assumed

A test MUST round-trip a document through a real suite and assert which content-hash
anchors still resolve. It MUST first assert the suite genuinely rewrote
`word/document.xml`, because a same-format conversion can be a passthrough and a
comparison of a document with itself proves nothing.

When no suite is reachable the test MUST report **not run** and MUST NOT pass.

#### Scenario: A vacuous round-trip is rejected

<!-- @e2e exclude covered by tests/unit/Service/Office/AnchorRoundTripHarnessTest.php::testAPassthroughSuiteIsRejectedAsVacuous (phpunit) — a test-harness rule with no screen; it points AnchorRoundTripTest at a local passthrough suite that returns the document unchanged and asserts the run fails naming the round-trip vacuous, without reporting on anchors -->

- **GIVEN** the suite returned a package whose `word/document.xml` is byte-identical to the input
- **WHEN** the test runs
- **THEN** it MUST fail, naming the round-trip as vacuous, rather than reporting that anchors survived

#### Scenario: An absent suite yields "not run", never a pass

<!-- @e2e exclude covered by tests/unit/Service/Office/AnchorRoundTripHarnessTest.php::testAnAbsentSuiteIsReportedAsNotRun (phpunit) — a test-harness rule with no screen; it runs AnchorRoundTripTest in a child PHPUnit with no suite configured and asserts a skipped NOT MEASURED result, not a plain pass -->

- **GIVEN** no suite is reachable
- **WHEN** the test runs
- **THEN** it MUST report that the measurement did not run, distinguishably from a pass

#### Scenario: The round-trip is measured when a suite is present

<!-- @e2e exclude covered by tests/unit/Service/Office/AnchorRoundTripTest.php::testAnchorsSurviveASuiteReserialisation (phpunit) — a measurement against a reachable office suite, no rendered surface; the test converts a fixture docx to odt and back through the suite and asserts every content-hash anchor resolves identically, and that the suite really rewrote word/document.xml -->
- **GIVEN** an office suite is reachable and its WOPI probe resolves available
- **WHEN** a document is saved through that suite and re-read
- **THEN** the test MUST record, per paragraph, whether its content-hash anchor still resolves
- **AND** MUST fail if an anchor for unmodified content no longer resolves

### Requirement: Both supported suites MUST be reproducibly documented

The repository MUST document bring-up, connection and probe-based verification for
Collabora and ONLYOFFICE, MUST state ONLYOFFICE's WOPI-disabled
default, and MUST start neither suite by default.

#### Scenario: Neither suite starts by default

<!-- @e2e exclude covered by tests/unit/Service/Office/OfficeSuiteDefaultProfileTest.php::testNeitherSuiteStartsWithoutAProfile (phpunit) — a development-environment rule with no screen; the test parses docker-compose.yml (no office suite image) and docker-compose.office.yml (every onlyoffice, euro-office, collabora and libreoffice service carries a profile, so a plain up starts none) -->

- **GIVEN** the environment is started with no profile selected
- **WHEN** running containers are listed
- **THEN** neither office suite MUST be running

#### Scenario: A developer can bring up either suite from the documentation alone

- **GIVEN** a developer with the standard development environment
- **WHEN** they follow the setup document for either suite
- **THEN** they MUST reach a state where the capability probe resolves available
- **AND** the document MUST give them a command whose output distinguishes available from absent
- @e2e exclude documentation, no rendered surface; covered by PHPUnit `tests/unit/Docs/OfficeSuiteDocumentationTest.php::testEachSuiteCanBeBroughtUpAndVerifiedFromTheDocumentation` (each suite has a bring-up command, a verify command and a script that reports a missing container as absent)


### Requirement: A suite MUST NOT be claimed as supported until it has been run

A suite may be named as a portability *target* freely. It MUST NOT be described as
supported, verified, or tested unless that specific product has been started and
probed. A measurement taken against one suite MUST be attributed to the suite it was
taken against.

Two products being related — even correctly — does not transfer a measurement from
one to the other. Whether they are related is itself a claim that needs a source
outside the document making it.

Measured failure, 2026-08-16: the portability work ran
`onlyoffice/documentserver`, labelled it "Euro-Office / ONLYOFFICE" throughout its
documentation, compose file and pull-request text, and justified the substitution by
citing ADR-087 — which is where the "Euro-Office is an ONLYOFFICE fork" claim had
been introduced by the same programme days earlier. **At the time of that
publication Euro-Office had never been installed or run**, and the WOPI 404→200
flip, the anchor round-trip and the chart render published under its name were all
ONLYOFFICE results.

Later the same day Euro-Office WAS started and probed on its own image
(`ghcr.io/euro-office/documentserver`), with its own connector app and its own
verification run — recorded in `docs/office-suites/eurooffice.md`. That does not
retroactively support the earlier claims, and it does not transfer the ONLYOFFICE
anchor round-trip or chart-fidelity results, which remain unrepeated on
Euro-Office and are listed there as unverified. It is stated here because leaving
"never installed or run" standing after the product has been run would be the same
defect in the opposite direction: a document reporting something other than what
was measured.

#### Scenario: A measurement names the product it was taken on

- **GIVEN** a finding measured against a specific office suite image
- **WHEN** it is written into documentation or an ADR
- **THEN** it MUST name that image or product
- **AND** MUST NOT be attributed to a different suite believed to be related
- @e2e exclude documentation, no rendered surface; covered by PHPUnit `tests/unit/Docs/OfficeSuiteDocumentationTest.php::testEachSuitePageNamesTheImageItsMeasurementsWereTakenOn` (each suite page names the image the compose file starts for it and no other suite's image)


#### Scenario: An unexercised suite is listed as unexercised

- **GIVEN** a suite named as a portability target that has never been started
- **WHEN** the supported-suite status is documented
- **THEN** it MUST be recorded as not installed, not configured and not verified
- **AND** MUST NOT appear in a list of verified suites
- @e2e exclude documentation, no rendered surface; covered by PHPUnit `tests/unit/Docs/OfficeSuiteDocumentationTest.php::testOnlyASuiteWithItsOwnVerificationRunIsListedAsVerified` (a suite is in the verified column only when its own page records a dated verification run)

#### Scenario: A document may not be its own evidence

- **GIVEN** a claim introduced by an ADR in this programme
- **WHEN** that same programme relies on the claim to justify a substitution
- **THEN** the reliance MUST be treated as unsupported, because the ADR is where the claim entered rather than a source corroborating it
- @e2e exclude a writing rule for the authors and reviewers of ADRs: no code or documentation structure reads an ADR's claims, so it is checked when an ADR is reviewed and nothing a test can assert; its neighbouring scenarios are the ones a test reads (`tests/unit/Docs/OfficeSuiteDocumentationTest.php`)
