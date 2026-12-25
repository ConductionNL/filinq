# image-redaction Specification

## Purpose

Detect PII inside image content — image files, scanned-PDF pages, images
embedded in PDFs — through OpenRegister's anonymisation backend chain, review
the detected regions in the wave-1 review workbench, and redact by
irreversibly burning pixels. Adds `SIGNATURE` (handwritten signature) to the
entity taxonomy as a reviewable, maskable entity type. The engine (detection
and per-image burn) lives OpenRegister-side; Filinq owns image acquisition,
container reassembly, review surfacing and honest degradation.

## Requirements

### Requirement: Image PII detection runs through the OpenRegister image seam (REQ-DDIMR-001)

Image content MUST be sent for entity detection through OpenRegister's image
seam on the anonymisation backend chain, which returns taxonomy-typed entities
with per-page boxes normalised to [0..1]. Filinq MUST send image files,
scanned-PDF page rasters and images embedded in born-digital PDFs. An embedded
image that cannot be decoded MUST flag that file `imageDetectionSkipped`
reason `embedded_images_unsupported`. Filinq MUST NOT run its own detection
engine or send image content anywhere else.

#### Scenario: Scanned page yields image entities with boxes

- GIVEN an image-capable backend configured in OpenRegister and a scanned Demostad letter containing a printed BSN
- WHEN extraction runs for the anonymisation flow
- THEN the consolidated entity list contains the BSN entity with `origin: "image"` and at least one normalised bounding box carrying the page number
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

#### Scenario: Image file is submitted as-is

- GIVEN a PNG photo of an identity document uploaded to the anonymisation flow
- WHEN extraction runs
- THEN the file bytes are submitted to the OpenRegister image seam without rasterisation
- AND detected entities carry boxes without a page number
- @e2e exclude backend submission plumbing — covered by PHPUnit (tests/unit/Service/Review/ImageRedactionServiceTest.php)

#### Scenario: Born-digital PDF with an embedded image is reached

- GIVEN a born-digital PDF whose page carries a photo as an image XObject (no scanned page raster) and a printed BSN inside that photo
- WHEN extraction runs with an image-capable backend
- THEN the embedded image is extracted and submitted to the OpenRegister seam
- AND the BSN entity is returned with `origin: "image"` and a bounding box referencing that page
- @e2e exclude embedded-XObject extraction path — covered by PHPUnit (tests/unit/Service/Review/ImageRedactionServiceTest.php)

#### Scenario: Undecodable embedded image flags the file honestly

- GIVEN a born-digital PDF whose embedded image XObject cannot be decoded
- WHEN extraction runs
- THEN that file carries `imageDetectionSkipped` with reason `embedded_images_unsupported`
- AND the review workbench shows the image-not-scanned warning for the document
- @e2e exclude degradation-reason branch — covered by PHPUnit (tests/unit/Service/Review/ImageRedactionServiceTest.php)

### Requirement: Missing image capability degrades fail-flagged, never fail-silent (REQ-DDIMR-002)

When no image-capable backend is available, extraction MUST mark the file
`imageDetectionSkipped` with a machine-readable reason, and the review UI MUST
warn that image content was not scanned. The file MUST NOT be reported as
reviewed-clean on text-only detection. An anonymise run over unscanned or
unburnable image regions MUST set `imageRedactionPending: true` on the
`anonymizationLink` record.

#### Scenario: Seam absent flags the scan instead of passing it

- GIVEN an OpenRegister version without the image seam and a scanned PDF in the anonymisation flow
- WHEN extraction runs
- THEN the extract response carries `imageDetectionSkipped` with reason `backend_unavailable`
- AND the review workbench shows the image-not-scanned warning for the document
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

#### Scenario: Anonymise with pending image regions is marked, not silently clean

- GIVEN a scanned file whose image detection was skipped
- WHEN the operator commits anonymisation anyway
- THEN the run's `anonymizationLink` records `imageRedactionPending: true`
- AND the result listing shows the pending-image warning instead of an unqualified success state
- @e2e exclude flag persistence and listing derivation — covered by PHPUnit (tests/unit/Service/AnonymizationServiceTest.php)

### Requirement: Handwritten signatures are detected as entity type SIGNATURE (REQ-DDIMR-003)

Handwritten signatures MUST be modelled as entity type `SIGNATURE` in the shared
entity taxonomy, detected by an image-capable backend that declares
`supportsSignatures`, and reviewed like any other entity. Filinq MUST NOT
implement signature detection itself. When the configured backend does not
declare `supportsSignatures`, the review UI MUST state that signature detection
is unavailable; an empty result MUST NOT imply "no signatures".

#### Scenario: Signature block is detected, reviewed and maskable

- GIVEN a signature-capable image backend and a scanned letter with a handwritten signature
- WHEN extraction and review run
- THEN the entity list contains a `SIGNATURE` entity with `origin: "image"` and a bounding box
- AND the reviewer can accept it for redaction like any other entity
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

#### Scenario: No signature-capable backend is stated honestly

- GIVEN an image backend with `supportsSignatures: false`
- WHEN the review workbench renders a scanned document
- THEN it shows that signature detection is not available on this instance
- AND no `SIGNATURE` rows are fabricated
- @e2e exclude covered by PHPUnit `ImageRedactionServiceTest::testNoSignatureRowIsFabricatedWhenNoDetectorRan` (no SIGNATURE row, objectDetection not-run) and jest `src/services/imageRedaction.spec.js` (imageExtractionWarning says signature detection is not available)

### Requirement: Redaction burns pixels irreversibly (REQ-DDIMR-004)

An accepted image-region redaction MUST paint the region opaque and replace the
original image or page raster in the output, so the source pixels are absent.
It MUST NOT be an annotation, overlay or optional-content layer over intact
image data. Text-layer and chunk text covering a burned region MUST be removed
in the same commit. The output MUST be verified to hold neither the original
image stream nor overlay constructs; a failed check MUST fail the run.

#### Scenario: Burned region is unrecoverable in the output

- GIVEN an accepted BSN region on a scanned page
- WHEN anonymisation commits
- THEN the output page raster shows an opaque block over the region
- AND the output file does not contain the original page-image stream
- AND extracting text from the output yields no BSN value for that region
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

#### Scenario: Overlay-style output is rejected by verification

- GIVEN a burn result that still references the original image stream under an opaque rectangle
- WHEN the irreversibility verification runs
- THEN the anonymise run fails with a structured error naming the verification failure
- AND no output file is reported as anonymised
- @e2e exclude structural verification guard — covered by PHPUnit (tests/unit/Service/Review/ImageRedactionServiceTest.php)

### Requirement: Image regions review through the existing workbench model (REQ-DDIMR-005)

Image-origin detections MUST appear as rows in the workbench's one consolidated
entity decision model, with `origin: "image"` and their boxes, and MUST render
as positioned overlays on the preview panes. Decisions, grounds, prohibition
and standing-consent pre-application, and the per-document checked gate MUST
apply to them unchanged. An overlay that fails to render MUST NOT hide the
entity from review.

#### Scenario: Region overlay and table row are the same decision

- GIVEN a reviewed scan with a detected image-origin PERSON entity
- WHEN the reviewer rejects the entity in the table
- THEN the preview overlay for that region reflects the rejected state
- AND committing anonymisation does not burn that region
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

#### Scenario: Checked gate covers image entities

- GIVEN a document with image-origin detections and no valid `documentReview`
- WHEN anonymise-commit is attempted with the checked gate enforced
- THEN the commit is rejected exactly as for text-origin entities (HTTP 409)
- @e2e exclude gate reuse without modification — covered by PHPUnit (tests/unit/Service/AnonymizationServiceTest.php)

### Requirement: Burn runs are honestly reported (REQ-DDIMR-006)

Every anonymise run MUST record on its `anonymizationLink` the image regions
burned (`burnedRegionCount`) and whether image redaction is pending
(`imageRedactionPending`), and file listings and the processing-certificate
run evidence MUST show them. Counts MUST derive from performed burns, never
from requested regions. No stored field or report SHALL contain region pixel
content or entity values.

#### Scenario: Burn count reflects performed burns only

- GIVEN three accepted regions of which one fails to burn
- WHEN the run completes
- THEN the run fails or records `burnedRegionCount: 2` with `imageRedactionPending: true` per the failure contract
- AND the count is never reported as 3
- @e2e exclude count derivation and failure accounting — covered by PHPUnit (tests/unit/Service/Review/ImageRedactionServiceTest.php)

#### Scenario: Listings surface the image-redaction state

- GIVEN a completed run with burned regions
- WHEN the operator opens the file listing
- THEN the document shows its burned-region count alongside the replacement count
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

### Requirement: A page, a page range or a whole document is redacted in one action (REQ-DDIMR-009)

One workbench action SHALL create a scope decision: `scope` (`page`,
`pageRange`, `document`), `fromPage` and `toPage`, and at least one ground in
`bases`. On commit each page in scope SHALL go to OpenRegister's image seam as
one full-page region with a notice naming the ground. A `document` decision
SHALL write no redacted output and SHALL set `withheld: true` and the grounds
on its `anonymizationLink`. A page outside the document, `fromPage` after
`toPage`, or no ground SHALL be refused.

#### Scenario: pages 3 to 5 are withheld in one action
- GIVEN a 7-page PDF in the workbench
- WHEN the reviewer chooses "redact pages", enters 3 to 5, picks ground 5.1.2.e and commits
- THEN the output has 7 pages, pages 3 to 5 are uniform fill with a notice naming the ground, extracting text from them yields nothing, and pages 1, 2, 6 and 7 are unchanged
- @e2e tests/e2e/spec-coverage/image-redaction.spec.ts

#### Scenario: a whole document is withheld, not blacked out
- GIVEN a document the reviewer withholds in full on ground 5.1.1.c
- WHEN the anonymisation commits
- THEN no redacted file exists for it, the link records `withheld: true` with ground 5.1.1.c, and the publication readiness lists it as not for publication
- @e2e exclude a server-side outcome; covered by PHPUnit `ScopeRedactionServiceTest::testAWholeDocumentIsWithheldWithoutOutput`

#### Scenario: the seam is missing
- GIVEN an OpenRegister without the image seam
- WHEN a page scope is committed
- THEN the commit is refused with the reason, and no output is written
- @e2e exclude an app-version path; covered by PHPUnit `ScopeRedactionServiceTest::testPageScopesNeedTheSeam`

#### Scenario: a range that does not fit is refused
- GIVEN a 4-page document
- WHEN the reviewer enters pages 3 to 6
- THEN the decision is refused naming the page count
- @e2e exclude a server-side refusal; covered by PHPUnit `ScopeRedactionServiceTest::testARangeBeyondTheLastPageIsRefused` and `ScopeRedactionControllerTest::testARefusalIsABadRequest` (400 with the page count)
