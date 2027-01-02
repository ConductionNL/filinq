---
status: in-progress
---

# document-validation-checks Specification

**Status**: in-progress
**OpenSpec changes**:
- [pdfua-accessible-output](../../changes/pdfua-accessible-output/) _(active)_ — adds the accessibility check category (`pdf-not-tagged`, `pdf-language-missing`, `pdf-title-missing`, `pdfua-identifier-missing`; REQ-DDPUA-003) riding the existing profile/severity mechanism (kind: code)
- [verapdf-validation](../../changes/verapdf-validation/) _(active)_ — adds the validator-backed `archival` check category (`pdfa-conformance-failed`, `pdfa-font-not-embedded`, `archival-validator-unavailable`; REQ-DDVPV-005) and amends the shipped-defaults sentence of the profiles requirement (archival checks default `off`) (kind: code)

## Purpose
Runs a catalogue of document quality checks covering format allowlisting, extension/mime consistency, file integrity, PDF encryption, text-layer presence, and metadata completeness, returning structured findings keyed by a stable check ID and severity. It is a pure computation backend that reads document content and records but never writes fields, creates objects, or modifies files. This lets Filinq flag documents that are unreadable, scan-only, encrypted, or missing required metadata before further processing.

## Requirements

### Requirement: The check catalogue MUST cover format, integrity, encryption, text-layer, and metadata completeness

`DocumentValidationService` MUST implement these checks, each identified by a stable `checkId`:

@e2e exclude Check-catalogue computation (each check family, finding shape, no-content) — pure service logic. Covered by PHPUnit (DocumentValidationServiceTest).

- `format-not-allowed` — file mime type not in the profile's allowlist.
- `extension-mime-mismatch` — file extension does not match the sniffed mime type.
- `file-unreadable` — `DocumentTextExtractor` cannot parse the file (corruption or unsupported structure).
- `pdf-encrypted` — the PDF is encrypted/password-protected (and therefore cannot be anonymised).
- `text-layer-missing` — a page-bearing format yields on average fewer extracted characters per page than app config `filinq.validation.text_layer_min_chars_per_page` (default 32); the finding MUST carry `suggestedAction: "ocr"`.
- `metadata-incomplete` — a required metadata field per the profile is absent or empty on the document record; the finding MUST name the field.

The service is a pure computation backend: it MUST NOT write fields, create objects, or modify files.

#### Scenario: Encrypted PDF is detected

- **GIVEN** a profile where `pdf-encrypted` has severity `warning`
- **AND** an uploaded password-protected PDF
- **WHEN** validation runs
- **THEN** the findings contain `{checkId: "pdf-encrypted", severity: "warning"}`
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testEncryptedPdfDetected`

#### Scenario: Scan-only PDF triggers the text-layer check with OCR suggestion

- **GIVEN** a 10-page scanned PDF whose extraction yields 40 characters total
- **WHEN** validation runs
- **THEN** the findings contain `checkId: "text-layer-missing"` with `suggestedAction: "ocr"`
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testScanOnlyPdfTriggersTextLayerCheck`

#### Scenario: Missing required metadata names the field

- **GIVEN** a profile requiring `documentType` and `language`
- **AND** a document record with `language` empty
- **WHEN** validation runs
- **THEN** the findings contain `{checkId: "metadata-incomplete", field: "language"}`
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testMetadataIncompleteNamesField`

#### Scenario: Clean document passes all checks

- **GIVEN** a parseable, unencrypted PDF with a text layer, an allowed mime type, and complete metadata
- **WHEN** validation runs
- **THEN** the findings list is empty
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testCleanDocumentPasses`

#### Scenario: Findings never embed content

- **GIVEN** any finding produced by any check
- **WHEN** the finding is inspected
- **THEN** it contains only `checkId`, `severity`, a localised `message`, optional `field`, and optional `suggestedAction`
- **AND** it contains no extracted document text and no entity values
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testFindingsNeverEmbedContent`

### Requirement: Validation profiles MUST be configurable per document type with per-check severity

Profiles MUST live in app config `filinq.validation.profiles`: per
document type an allowed-mime list, required metadata fields, and a severity
per check from `off | warning | blocking`. Unknown document types MUST resolve
to the `default` profile. Shipped defaults MUST set every content and
metadata check to `warning` and every validator-backed `archival`-category
check to `off` (no blocking out of the box; validator-backed checks are an
explicit admin opt-in so instances without the validator binary see no
unavailable-validator noise). Profile reads happen at validation time so
config changes propagate without restart.

@e2e exclude Profile resolution, per-check severity, default fallback, off-skip — config-driven service logic. Covered by PHPUnit (DocumentValidationServiceTest).

#### Scenario: Default deployment never blocks

- **GIVEN** an instance where the admin has never edited validation settings
- **WHEN** any file is uploaded, however broken
- **THEN** intake proceeds (no 422 from validation)
- **AND** findings are recorded with severity `warning` at most
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testDefaultDeploymentNeverBlocks`

#### Scenario: Per-type profile resolution

- **GIVEN** a profile for document type `factuur` requiring field `invoiceNumber`
- **AND** a record of type `factuur` without `invoiceNumber`
- **WHEN** validation runs
- **THEN** `metadata-incomplete` fires for `invoiceNumber`
- **AND** records of other types are not checked against `invoiceNumber`
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testPerTypeProfileResolution`

#### Scenario: Unknown type falls back to the default profile

- **GIVEN** a record whose document type matches no configured profile
- **WHEN** validation runs
- **THEN** the `default` profile's checks apply
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testUnknownTypeFallsBackToDefault`

#### Scenario: A check set to off is skipped

- **GIVEN** a profile with `extension-mime-mismatch` set to `off`
- **AND** a file with a mismatching extension
- **WHEN** validation runs
- **THEN** no `extension-mime-mismatch` finding is produced
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testCheckOffIsSkipped`

#### Scenario: Shipped defaults leave archival checks off

- **GIVEN** an instance where the admin has never edited validation settings
- **WHEN** any PDF is validated
- **THEN** no `archival`-category finding of any kind is produced
- @e2e exclude default-profile resolution — covered by PHPUnit (tests/unit/Service/DocumentValidationServiceTest.php)

### Requirement: The verdict MUST be stored as an OR calculation, not an ad-hoc write

`validationStatus` and `validationFindings` SHALL be declared as `x-openregister-calculations` on the document/report schemas in `filinq_register.json`, with `DocumentValidationService` as the computation backend (same phasing as `metadata-enrichment` REQ-META-CAL: until OR's ADR-031 calculation runtime ships, the event-listener fallback dispatches the same service; the listener MUST NOT contain validation logic). `validationStatus` aggregates findings: any `blocking`-severity finding → `failed`; otherwise any `warning` finding → `warnings`; otherwise `passed`. Records never validated render as "not yet validated" (absent value); no backfill migration.

@e2e exclude Verdict aggregation + calculation/listener-fallback storage — backend wiring (x-openregister-calculations on generatedDocument + ValidationRunner). Covered by PHPUnit and the schema annotation; not browser-observable in isolation.

#### Scenario: Verdict aggregation

- **GIVEN** a validation run producing one `warning` finding and no blocking findings
- **WHEN** the verdict is computed
- **THEN** `validationStatus` is `warnings`
- **AND** `validationFindings` contains the finding
- @e2e exclude server-side check, no browser surface; covered by PHPUnit `DocumentValidationServiceTest::testVerdictAggregationWarnings`

#### Scenario: Verdict stored via calculation, not listener write

- **GIVEN** the OR calculation runtime is available and the annotations are declared
- **WHEN** a document object is created or updated
- **THEN** OR invokes `DocumentValidationService` and stores the verdict
- **AND** the event listener contains no `$object['validationStatus'] = ...` write

#### Scenario: Pre-existing records show not-yet-validated

- **GIVEN** a document record created before this capability landed
- **WHEN** it is listed without having been re-touched or validated on demand
- **THEN** its verdict renders as "not yet validated"

### Requirement: An on-demand validation endpoint MUST return findings without persisting

`POST /api/validation/validate` accepts `{fileId: int, documentType?: string}`, requires an authenticated user (`#[NoAdminRequired]`) and MUST resolve the file through the requesting user's folder (404 when not resolvable, without existence disclosure). It returns `{validationStatus, validationFindings[]}` computed against the resolved profile and MUST NOT create or modify any object, file, or stored verdict.

@e2e exclude On-demand endpoint contract (200 verdict, IDOR-safe 404, no persistence) — controller behaviour. Covered by PHPUnit (service) and the ValidationController; exercised via the My-documents Validate action e2e.

#### Scenario: Pre-intake check of a file

- **GIVEN** a readable file and an optional document type hint
- **WHEN** the endpoint is called
- **THEN** the response is HTTP 200 with the verdict and findings
- **AND** no OR object or stored field changes
- @e2e exclude controller contract; covered by PHPUnit `ValidationControllerTraceTest::testOwnFileIsValidated` (200 with the verdict and findings for the caller's own file)

#### Scenario: Inaccessible file yields 404

- **GIVEN** a file ID the requesting user cannot read
- **WHEN** the endpoint is called
- **THEN** the response is HTTP 404
- @e2e exclude controller contract; covered by PHPUnit `ValidationControllerTraceTest::testFileOutsideTheSessionUsersFolderIsNotFound` (another user's file id answers 404 and nothing is validated)

### Requirement: Blocking findings MUST gate intake with a structured 422; warnings MUST never block

Upload and extract paths (single-document, batch, and folder flows) MUST run validation. When a finding's profile severity is `blocking`, single-document intake MUST respond HTTP 422 with body `{error, validationFindings[]}` and not ingest the file; batch and folder flows MUST skip the failing file, record its findings on the batch report, and continue processing remaining files. Findings with severity `warning` MUST be included on the success response and MUST NOT alter the flow.

@e2e exclude DEFERRED — only the folder flow's gate wiring (FolderBatchService) is still to come; single-document and batch uploads run the gate, fail closed when the validation run itself fails, and skip the metadata check at intake, asserted by phpunit:Service\UploadValidationGateTest.

#### Scenario: Blocking check rejects a single upload

- **GIVEN** a profile with `pdf-encrypted` set to `blocking`
- **AND** an encrypted PDF is uploaded
- **WHEN** intake runs
- **THEN** the response is HTTP 422 listing the `pdf-encrypted` finding
- **AND** the file is not ingested into the pipeline
- @e2e exclude {an upload refusal or verdict with no screen of its own; asserted by phpunit:Service\UploadValidationGateTest::testABlockingFindingRefusesTheUploadAndRemovesTheFile (the stored file is removed and the refusal carries the findings; the 422 answer is asserted by phpunit:Controller\AnonymizationControllerContractTest::testUploadAnswers422WithTheBlockingFindings)}

#### Scenario: Batch skips a failing file and continues

- **GIVEN** a batch of three files where one trips a blocking check
- **WHEN** the batch processes
- **THEN** the two clean files complete normally
- **AND** the failing file is skipped with its findings recorded on the batch report
- @e2e exclude {an upload refusal or verdict with no screen of its own; asserted by phpunit:Service\UploadValidationGateTest::testABatchSkipsOnlyTheBlockedFile (the batch entry of the skipped file carries its findings)}

#### Scenario: Warnings ride along without blocking

- **GIVEN** a file producing only `warning` findings
- **WHEN** it is uploaded
- **THEN** intake succeeds
- **AND** the response includes the findings
- @e2e exclude {an upload refusal or verdict with no screen of its own; asserted by phpunit:Service\UploadValidationGateTest::testWarningsRideAlongWithoutBlocking (the upload result carries validationStatus and validationFindings)}

### Requirement: The UI MUST surface the verdict and findings

The document listing and detail views MUST show a verdict chip (`passed` / `warnings` / `failed` / `not yet validated`); the detail view MUST show a findings panel with localised messages. Findings carrying `suggestedAction: "ocr"` MUST link to the OCR flow (`ocr-document-scanning`). The admin settings page MUST provide the profile editor with per-check severity selectors and a summary banner when any blocking check is active. All strings use English i18n source keys with NL translations.

#### Scenario: Operator sees why a document failed

- **GIVEN** a document with `validationStatus: failed` due to `pdf-encrypted`
- **WHEN** the operator opens its detail view
- **THEN** a `failed` chip is shown
- **AND** the findings panel explains the encrypted-PDF finding in the user's language

#### Scenario: Scan-only document offers the OCR path

- **GIVEN** a document with a `text-layer-missing` finding
- **WHEN** its detail view renders
- **THEN** the finding links to the OCR flow for this document

#### Scenario: Admin sees that blocking is active

@e2e exclude DEFERRED with the admin profile-editor UI (tasks.md task 7) — the per-check severity selector + blocking-active banner ships in the admin-settings overhaul; the config key + severity semantics are built and tested server-side here.

- **GIVEN** at least one check in any profile set to `blocking`
- **WHEN** the admin opens Filinq validation settings
- **THEN** a summary banner states that blocking checks are active and names them

### Requirement: The check catalogue MUST include a validator-backed archival category (REQ-DDVPV-005)

`DocumentValidationService` MUST implement archival checks grouped under
finding category `archival` (sibling of `accessibility`; existing findings
keep their categories), riding the existing catalogue/profile/severity
mechanism:

- `pdfa-conformance-failed` — veraPDF reports the PDF non-compliant with
  its claimed (or the profile-requested) PDF/A flavour; finding params carry
  the flavour, the failed-rule count and the top rule references
  (`verapdf-validation` REQ-DDVPV-002).
- `pdfa-font-not-embedded` — veraPDF font rules fail; finding params name
  the fonts (REQ-DDVPV-003).
- `archival-validator-unavailable` — an archival check is enabled in the
  resolved profile but the validator is absent or disabled; an explicit
  "not validated" finding so absence is visible, never a silent skip.

The archival checks MUST run only for PDF files and only when the resolved
profile enables them (per-profile opt-in — validator invocations cost a JVM
start per document). Findings MUST carry rule references and font names only
— never document content. Aggregation (`validationStatus`) and the 422
blocking gate apply to archival findings exactly as to existing checks.

#### Scenario: Non-conformant PDF fires the archival finding

- GIVEN a profile with `pdfa-conformance-failed` at severity `warning`, an available validator, and a PDF claiming PDF/A-3b that violates ISO 19005-3 rules
- WHEN validation runs
- THEN the findings contain `{checkId: "pdfa-conformance-failed", category: "archival"}` with the flavour and failed-rule references in params
- @e2e tests/e2e/spec-coverage/verapdf-validation.spec.ts

#### Scenario: Missing validator is an explicit finding, not a silent skip

- GIVEN a profile enabling `pdfa-conformance-failed` and no veraPDF binary on the instance
- WHEN validation runs on a PDF
- THEN the findings contain `{checkId: "archival-validator-unavailable", category: "archival", severity: "warning"}`
- AND no `pdfa-conformance-failed` or `pdfa-font-not-embedded` finding is fabricated
- @e2e exclude degradation branch — covered by PHPUnit (tests/unit/Service/DocumentValidationServiceTest.php)

#### Scenario: Escalated conformance check gates intake

- GIVEN a profile with `pdfa-conformance-failed` set to `blocking` and a non-conformant PDF upload
- WHEN intake runs
- THEN the existing 422 gate rejects it listing the archival finding
- @e2e exclude gate reuse without modification — covered by PHPUnit (tests/unit/Service/DocumentValidationServiceTest.php)

### Requirement: The check catalogue MUST include an accessibility category (REQ-DDPUA-003)

`DocumentValidationService` MUST implement four additional checks, grouped
under a new optional finding key `category: "accessibility"` (existing
findings default to category `document`; the aggregation of
`validationStatus` is unchanged):

- `pdf-not-tagged` — the PDF carries no `/StructTreeRoot` reference, or its
  `/MarkInfo` lacks `/Marked true`.
- `pdf-language-missing` — the PDF catalog carries no `/Lang` entry.
- `pdf-title-missing` — neither XMP `dc:title` nor Info `/Title` has a
  non-empty value.
- `pdfua-identifier-missing` — the XMP metadata lacks a `pdfuaid:part`
  identifier; this finding MUST be suppressed when `pdf-not-tagged` already
  fired for the same document.

The checks MUST be heuristic byte-level scans in the style of the existing
`pdf-encrypted`/`text-layer-missing` checks (no new parsing dependency),
MUST apply only to PDF content, MUST ride the existing
`filinq.validation.profiles` per-check severity mechanism
(`off|warning|blocking`), MUST default to `warning` in every shipped
profile, and — like all findings — MUST never embed document content. The
service and its documentation MUST describe these as accessibility presence
heuristics, not certified PDF/UA (Matterhorn/veraPDF-grade) validation.

#### Scenario: Untagged PDF fires the accessibility findings

- GIVEN an untagged PDF generated via mPDF
- WHEN validation runs under a default profile
- THEN the findings contain `{checkId: "pdf-not-tagged", severity: "warning", category: "accessibility"}`
- AND no `pdfua-identifier-missing` finding is produced for it
- @e2e tests/e2e/spec-coverage/pdfua-accessible-output.spec.ts

#### Scenario: Tagged PDF without language fires only the language check

- GIVEN a tagged PDF fixture whose catalog lacks `/Lang`
- WHEN validation runs
- THEN the findings contain `pdf-language-missing`
- AND contain neither `pdf-not-tagged` nor a false `pdf-title-missing` when a title is present
- @e2e exclude fixture-permutation matrix; covered by PHPUnit (tests/unit/Service/Validation/AccessibilityChecksTest.php)

#### Scenario: Accessible fixture passes the accessibility category

- GIVEN the tagged PDF/UA fixture with `/StructTreeRoot`, `/Lang`, a title, and `pdfuaid:part`
- WHEN validation runs
- THEN no accessibility-category finding is produced
- @e2e exclude pure service computation; covered by PHPUnit (tests/unit/Service/Validation/AccessibilityChecksTest.php)

#### Scenario: Admin escalates an accessibility check to blocking

- GIVEN a profile setting `pdf-not-tagged` to `blocking`
- WHEN an untagged PDF is validated
- THEN `validationStatus` is `failed` via the existing aggregation
- AND the existing intake 422 gate applies without any new gating mechanism
- @e2e exclude severity-escalation config permutation; covered by PHPUnit (tests/unit/Service/Validation/AccessibilityChecksTest.php)

### Requirement: The check catalogue MUST include validator-backed PDF/UA accessibility checks (REQ-DDPUM-005)

`DocumentValidationService` MUST implement validator-backed accessibility
checks under the existing finding `category: "accessibility"`:
`pdfua-conformance-failed` (veraPDF finds the PDF non-compliant with
PDF/UA-1) and `accessibility-validator-unavailable` ("not validated").
They MUST run only for PDF files and only when the resolved profile enables
them, MUST default to `off` in every shipped profile, and MUST carry
checkpoint and clause references only, never document content.

#### Scenario: What the two checks carry, and what stays as it was

- GIVEN the validator-backed accessibility checks
- WHEN they produce findings
- THEN `pdfua-conformance-failed` params carry the flavour (`1` for PDF/UA-1, the report's `ua1` without its prefix), the failed-checkpoint count and the top Matterhorn clause/test references (REQ-DDPUM-001)
- AND `accessibility-validator-unavailable` fires when a validator-backed accessibility check is enabled in the resolved profile but the veraPDF binary is absent or disabled, with severity `warning`, non-escalatable, so absence is visible and never a silent skip
- AND the per-profile opt-in exists because each validator invocation costs a JVM start per document, and the off-by-default follows the profiles rule `verapdf-validation` already establishes
- AND they ride the existing catalogue/profile/severity mechanism, and aggregation (`validationStatus`) and the 422 blocking gate apply to these findings exactly as to existing checks
- AND the wave-1 heuristic accessibility checks (`pdf-not-tagged`, `pdf-language-missing`, `pdf-title-missing`, `pdfua-identifier-missing`) keep their ids and stay unchanged, the always-available floor

@e2e exclude a validator run needs veraPDF, so the unit level proves it with a fake validator: tests/unit/Service/Validation/PdfUaChecksTest.php testANonConformantPdfFiresTheFindingBesideTheHeuristics (flavour, failed-checkpoint count, Matterhorn references, heuristic findings beside it), testAMissingValidatorIsAnExplicitWarning (warning, never escalated, no silent skip), testShippedDefaultsLeaveTheValidatorChecksOff (opt-in, off by default) and testAHeuristicPassWithAValidatorFailIsAFail (aggregation and the blocking status the 422 gate reads); tests/unit/Service/Validation/AccessibilityChecksProbeTest.php testABarePdfFailsAllButThePdfUaCheckAsWarnings and testATaggedPdfWithoutIdentifierFailsOnlyThePdfUaCheck (the heuristic ids and results unchanged). The JVM-cost reason for the opt-in is a rationale, not behaviour.

#### Scenario: Non-conformant PDF fires the validator-backed accessibility finding

@e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts
- GIVEN a profile with `pdfua-conformance-failed` at severity `warning`, an available validator, and a PDF that passes the heuristics but fails Matterhorn checkpoints
- WHEN validation runs
- THEN the findings contain `{checkId: "pdfua-conformance-failed", category: "accessibility"}` with the flavour and failed-checkpoint references in params
- AND the heuristic accessibility findings for the same document are also present, unchanged
- @e2e tests/e2e/spec-coverage/pdfua-verapdf-matterhorn.spec.ts

#### Scenario: Missing validator is an explicit finding, not a silent skip (check catalogue MUST include validator-backed PDF/UA accessibility checks)

- GIVEN a profile enabling `pdfua-conformance-failed` and no veraPDF binary on the instance
- WHEN validation runs on a PDF
- THEN the findings contain `{checkId: "accessibility-validator-unavailable", category: "accessibility", severity: "warning"}`
- AND no `pdfua-conformance-failed` finding is fabricated
- @e2e exclude degradation branch — covered by PHPUnit (tests/unit/Service/DocumentValidationServiceTest.php)

#### Scenario: Shipped defaults leave validator-backed accessibility checks off

- GIVEN an instance where the admin has never edited validation settings
- WHEN any PDF is validated
- THEN no `pdfua-conformance-failed` or `accessibility-validator-unavailable` finding is produced
- AND only the wave-1 heuristic accessibility findings (if any) appear
- @e2e exclude default-profile resolution — covered by PHPUnit (tests/unit/Service/DocumentValidationServiceTest.php)

#### Scenario: Escalated conformance check gates intake (check catalogue MUST include validator-backed PDF/UA accessibility checks)

- GIVEN a profile with `pdfua-conformance-failed` set to `blocking`, an available validator, and a non-conformant PDF upload
- WHEN intake runs
- THEN the existing 422 gate rejects it listing the accessibility finding
- @e2e exclude gate reuse without modification — covered by PHPUnit (tests/unit/Service/DocumentValidationServiceTest.php)
