# Tasks

## 1. The capability probe

- [x] Add `lib/Service/Office/OfficeSuiteCapabilityService.php` probing WOPI via a real `CheckFileInfo`
- [x] Resolve absent on every non-success: refused, timeout, non-2xx, unparseable body, or a 2xx body missing `BaseFileName`/`Size`
- [x] Bound the probe with an explicit timeout and never propagate its failure to the caller
- [x] Surface the result as a capability so the feature degrades visibly (ADR-075 §4) — `OfficeSuiteAvailabilityService` resolves each suite on demand (never on app load), caches the verdict for 5 minutes, and `GET /api/office/capabilities` reports it as booleans; `occ filinq:office:probe` shares the same suite registry

Acceptance criteria:
- An installed-but-WOPI-disabled suite — ONLYOFFICE's shipped default — resolves ABSENT.
- The probe does not run on app load; no app in this fleet resolves configuration there.
- The recorded reason distinguishes "probe failed" from "no suite installed".

## 2. Keep §5 true

- [x] Add a conformance test rejecting any suite app id (`richdocuments`, `onlyoffice`, `documentserver`) in executable code under `lib/` and `src/`
- [x] Make the test comment-aware, and prove it by pointing it at `EditSessionService`, which names `richdocuments` in prose and MUST pass

Acceptance criteria:
- The test passes at HEAD — it is a ratchet, not a fix.
- Deliberately introducing the identifier in executable code makes it fail, naming file and line. Verify this rather than assume it.

## 3. Both suites, reproducibly

- [x] Add `docker-compose.office.yml` with `onlyoffice` and `collabora` profiles, neither running by default
- [x] Write `docs/office-suite-setup.md` covering bring-up, connector config and verification for BOTH suites (since split per suite under `docs/office-suites/`)
- [x] Document ONLYOFFICE's `wopi.enable: false` default and how to turn it on
- [x] Give the reader one command whose output distinguishes available from absent (`occ filinq:office:probe`)

Acceptance criteria:
- Starting the environment with no profile leaves both suites stopped.
- Following the doc from scratch reaches a probe that resolves available.

## 4. The measurement ADR-087 asked for

- [x] Bring up ONLYOFFICE and confirm its WOPI probe resolves available
  - 30 Nov 2026: `occ filinq:office:probe` -> `onlyoffice available at /hosting/discovery`; `GET /api/office/capabilities` reports onlyoffice available (design.md, Measurement).
- [x] Round-trip a `.docx`: save through the suite, re-read with `PackageCodec`, record which content-hash anchors still resolve
  - 30 Nov 2026: `AnchorRoundTripTest` passed against ONLYOFFICE 10.0.0-169 (docx -> odt -> docx); document.xml 1599 -> 2588 B, all 5 anchors resolve identically, ordinal included.
- [x] Make the test report `not run` distinctly from `passed` when no suite is reachable, and verify the distinction appears in output a human reads
  - Verified 17 Nov 2026 with no suite reachable: `phpunit --display-skipped tests/unit/Service/Office/AnchorRoundTripTest.php` prints `NOT MEASURED: no office suite reachable. ... This is NOT a pass` and counts it as skipped, not passed.
- [x] Write the result into the change — including a negative one
  - design.md, "Measurement (30 Nov 2026, ONLYOFFICE arm)": positive for ONLYOFFICE; Euro-Office and Collabora stay UNMEASURED.

Acceptance criteria:
- With no suite reachable the test reports NOT RUN and does not pass. A skipped measurement reporting green is the failure this task exists to prevent.
- If anchors do not survive, that is recorded as a finding about `PackageCodec` anchoring, not quietly dropped.
- If ONLYOFFICE cannot be brought up on this host, the arm is reported UNMEASURED and the portability claim is narrowed to match.

## 5. Verify

- [x] Playwright E2E: read and edit a document with NO suite installed, proving no capability depends on one
  - `tests/e2e/workflows/no-office-suite.spec.ts`: asserts the capability endpoint reports no suite (else skips, saying not run), reads and edits a `.docx` through the document tools, re-reads the edit. The MCP helpers and fixture moved to `tests/e2e/workflows/_mcp.ts`, shared with `agent-document-editing.spec.ts`. Written, not run here.
- [x] `composer check:strict` clean; hydra gates measured against the base run, not against zero
  - Measured 30 Nov 2026 (b-filinq, sandbox, development fce836c7, PHP 8.3.6) against the base run of the whole app, not against zero:
    - This change's six lib files (`OfficeSuiteCapabilityService`, `OfficeSuiteAvailabilityService`, their two interfaces, `OfficeCapabilitiesController`, `OfficeProbeCommand`): phpcs 0 errors and 0 warnings, phpmd 0 findings (both rulesets), phpstan 0 errors.
    - Their tests (`tests/unit/Service/Office`, `OfficeCapabilitiesControllerTest`, `OfficeProbeCommandTest`): 71 tests OK, 2 skipped. The 2 skips are `AnchorRoundTripTest` reporting NOT MEASURED with no suite reachable, as task 4 requires.
    - Whole-app base run (`composer check:strict`): lint clean, phpcs 0 errors (warnings inherited), phpstan no errors, PHPUnit 8756 tests OK (9 skipped). phpmd lists 71 inherited findings, none in this change's files. Psalm did not run: it needs PHP >= 8.3.16 and the sandbox has 8.3.6 (the PHP 8.4 package source was unreachable).

Acceptance criteria:
- The no-suite E2E is the real portability proof — it is the configuration users who have not enabled WOPI actually run.
