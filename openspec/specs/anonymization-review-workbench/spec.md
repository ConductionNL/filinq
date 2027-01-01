# anonymization-review-workbench Specification

## Purpose

The interactive human-review workbench for anonymisation: a per-document
split view (original preview | anonymized preview) with the existing
`EntityReviewTable` as the decision panel, selection-to-manual-entity,
pre-application of the org-level "always anonymise" (prohibition) and
"never anonymise" (standing consent) rule lists, grondslag auto-proposal
surfacing, and a per-document human-checked gate that anonymize-commit and
export respect. Detection, extraction and anonymisation engines remain in
OpenRegister; the workbench orchestrates and renders (GDPR Art. 5(1)(d)
accuracy — human verification of machine detections; Woo Art. 5 grondslag
per redaction).

## Requirements

### Requirement: Side-by-side review workbench per document (REQ-DDARW-001)

The system MUST provide a review workbench view for a single document that
renders the original document preview side-by-side with the anonymized
result preview, and hosts the existing `EntityReviewTable` as the decision
panel. The anonymized pane MUST resolve its file via the `anonymizationLink`
OR object (`sourceFileId` → `anonymizedFileId`) and show a pending
placeholder while none exists. The previews degrade by file type as the
scenarios below state.

#### Scenario: Previews by file type

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a document in the workbench
- WHEN its panes render
- THEN the original preview reuses the existing `PdfViewer`/`WordViewer`/`TextViewer` components by MIME type
- AND for a file type no viewer supports, the pane shows the existing "cannot be previewed" message while the entity table remains fully functional

#### Scenario: Reviewer opens the workbench for an extracted document

- GIVEN a PDF that has been extracted and has detected entities
- AND no anonymized result exists yet for the file
- WHEN the reviewer opens the review workbench for the file
- THEN the left pane shows the original PDF preview
- AND the right pane shows the pending placeholder, stating that anonymisation has not been committed (no `anonymizationLink` object for the file's `sourceFileId`)
- AND the entity review table lists the detected entities
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Anonymized result appears after a commit

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a document with a committed anonymisation run (an `anonymizationLink` object exists)
- WHEN the reviewer opens the review workbench
- THEN the right pane previews the file referenced by `anonymizedFileId`
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

### Requirement: One shared entity decision model (REQ-DDARW-002)

The workbench MUST use the existing `EntityReviewTable` entity state model
(`included`, `_decisionSkip`, `_decisionBases`) as the single source of
truth for per-entity decisions. Actions from the preview panes (clicking a
highlighted occurrence) MUST mutate the same model the table mutates, and
MUST NOT introduce a second entity state store. The table's search, type
filter, counters and bulk selection MUST stay available in the workbench.

#### Scenario: Toggling from the preview updates the table

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN the workbench shows a document with the entity "Jan Jansen" (PERSON) included
- WHEN the reviewer clicks the highlighted "Jan Jansen" occurrence in the original pane and chooses reject
- THEN the entity's `included` flag becomes false in the review table row
- AND the selected/total counter decreases by one
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Search and type filter operate in the workbench

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a document with 40 detected entities of mixed types
- WHEN the reviewer types "Utrecht" in the search box and selects type ORGANIZATION
- THEN only ORGANIZATION entities whose value contains "Utrecht" remain visible
- AND the counter shows the filtered count out of the total
- AND the search filters in real time, and bulk select/deselect acts on the visible rows
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

### Requirement: Select text in the preview to create a manual entity (REQ-DDARW-003)

The system MUST let the reviewer select a text range in the original
preview and create a manual entity from it in the existing
`AddManualEntityModal`, pre-filled with the selected text, an entity-type
picker and a grondslag (bases) picker pre-filled from the auto-proposal for
the chosen type (REQ-DDARW-006). Submission MUST go to OpenRegister's
chunk-aware matcher (`POST /api/files/{fileId}/manual-entities`); the client
MUST NOT compute or transmit character offsets.

#### Scenario: Reviewer creates a manual entity from a selection

- GIVEN the original pane shows extracted text containing "Pieter de Vries"
- WHEN the reviewer selects "Pieter de Vries" and chooses "Add as entity", picks type PERSON, and submits
- THEN the modal was pre-filled with the selected text
- AND one review-table row appears per occurrence matched by OpenRegister, without a full page reload
- AND the row carries the proposed grondslag for PERSON as its pre-filled bases
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Selection matches nothing in the extracted chunks

- GIVEN a selection whose normalised text does not occur in the file's extracted chunks
- WHEN the reviewer submits the manual entity
- THEN the workbench shows the zero-match notice, as a non-error notice (existing modal behaviour)
- AND no review-table row is added
- @e2e exclude zero-match path depends on OR matcher internals; covered by vitest store tests (tests/vitest) and the existing PoC widget contract — no stable UI fixture can force a zero-match deterministically

### Requirement: Org rule lists pre-apply during review (REQ-DDARW-004)

The system MUST pre-apply the org-level rule lists to every entity in the
review workbench in one `PolicyMatchService::match()` pass, prohibitions
winning on conflict: an entity matching an active
`publicationProhibition` rule MUST be pre-set `included: true` with a
warning badge naming the rule; one matching an active standing-consent
`publicationConsent` rule (scope `entity`) MUST be pre-set `included: false`
with an info badge naming the rule. The reviewer MAY override both.

#### Scenario: Overriding a pre-applied rule, and its badge

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN entities pre-applied from the prohibition list ("always anonymise") and from the standing-consent list ("never anonymise")
- WHEN the reviewer overrides either default
- THEN the override is kept, except that overriding a prohibition remains subject to the existing prohibition commit gate
- AND both badges link to the matched rule's detail view

#### Scenario: Prohibited entity arrives pre-included with a badge

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN an active prohibition rule matching "Beschermde Getuige A" (PERSON)
- AND a document in which that entity was detected
- WHEN the reviewer opens the workbench
- THEN the entity row is pre-set included with a prohibition badge naming the rule
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Standing-consent entity arrives pre-excluded with a badge

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN an active standing consent for "Gemeente Voorbeeldstad" (ORGANIZATION)
- AND a document in which that entity was detected
- WHEN the reviewer opens the workbench
- THEN the entity row is pre-set excluded with a standing-consent badge naming the rule
- AND the reviewer can still re-include it manually
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Entity matching both kinds follows the prohibition

- GIVEN one active prohibition and one active standing consent that both match the same entity text
- WHEN the entity is pre-applied in the workbench
- THEN the prohibition wins and the entity is pre-set included with the prohibition badge
- @e2e exclude conflict precedence is matcher logic already unit-covered in PolicyMatchService; asserted by PHPUnit (tests/unit/Service/PolicyMatchServiceTest.php), not by UI

### Requirement: Grondslag per org rule (REQ-DDARW-005)

The `publicationProhibition` and `publicationConsent` schemas MUST gain an
optional `bases` array of grondslag slugs referencing `base` objects (the
dialect of `dossier.bases`), which the policy CRUD endpoints
(`/api/policy/prohibitions`, `/api/policy/standing-consents`) MUST accept,
persist and return. Rules without `bases` MUST keep matching exactly as
before. A rule's `bases` MUST pre-fill a matched entity's grondslag only
when that entity's decision bases are empty (the proposal semantics).

#### Scenario: The rule category is unchanged

- GIVEN a prohibition or standing-consent rule
- WHEN its category is read
- THEN it is still the existing `entityType` property, and its enum is not widened by this change
- @e2e exclude a register shape; covered by PHPUnit `ReviewWorkbenchRegisterShapeTest::testTheRuleCategoryIsStillTheEntityTypeEnum`

#### Scenario: Admin adds a grondslag to a prohibition rule

- GIVEN an existing prohibition rule without bases
- WHEN an admin edits the rule in the prohibition form and picks "Woo art. 5.1.2.e" as grondslag
- THEN `PUT /api/policy/prohibitions/{id}` persists `bases: ["woo-art-5-1-2-e"]`
- AND the rule detail shows the grondslag
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Rule bases pre-fill the matched entity's grondslag

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a prohibition rule with `bases: ["woo-art-5-1-2-e"]` matching a detected entity whose decision bases are empty
- WHEN the workbench pre-applies the rule
- THEN the entity row's grondslag picker is pre-filled with "woo-art-5-1-2-e"
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Pre-change rule without bases keeps matching

- GIVEN a prohibition rule created before this change (no `bases` property)
- WHEN `PolicyMatchService` evaluates entities
- THEN the rule matches exactly as before
- AND the API returns the rule without error
- @e2e exclude backwards-compatibility of an optional schema property; covered by PHPUnit (tests/unit/Service/PolicyCrudServiceTest.php, PolicyMatchServiceTest.php)

### Requirement: Grondslag auto-proposal surfaced and overridable (REQ-DDARW-006)

The workbench MUST show the per-entity-type grondslag proposals that
`GrondslagProposalService` already writes at extraction time (config key
`filinq.grondslagen.entity_type_bases`) as the pre-filled value
of each entity row's grondslag picker, visually marked as proposed until
the reviewer confirms or changes it. The proposal MUST also pre-fill the
grondslag picker of the manual-entity modal for the chosen entity type. Reviewer overrides MUST always win over proposals and rule `bases`.

#### Scenario: Proposal appears pre-filled for a detected BSN

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN the admin mapping assigns grondslag "woo-art-5-1-2-e" to entity type BSN
- AND a document in which a BSN was detected
- WHEN the reviewer opens the workbench
- THEN the BSN row's grondslag picker is pre-filled with "woo-art-5-1-2-e" and marked as proposed
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Reviewer override wins

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN an entity row with a proposed grondslag
- WHEN the reviewer picks a different grondslag
- THEN the reviewer's choice is what is sent on the anonymise request
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

### Requirement: Per-document checked gate (REQ-DDARW-007)

The system MUST provide a per-document "reviewed" mark persisted as a
`documentReview` OR object, set via `POST /api/review/{fileId}/check`,
removed via `DELETE /api/review/{fileId}/check` and read via
`GET /api/review/{fileId}`. Marking a document checked MUST require that
extraction has completed for the file. Any mutation of the file's entity
decisions after `checkedOn` MUST invalidate the check: the gate MUST treat
the document as unchecked until re-checked.

#### Scenario: The documentReview object

- GIVEN a document marked as reviewed
- WHEN its `documentReview` object is read
- THEN it carries `fileId` (the idempotency key), `checkedOn`, `checkedBy`, `entityCountAtCheck`, `manualEntityCount` and an optional `note`
- @e2e exclude a register shape; covered by PHPUnit `ReviewWorkbenchRegisterShapeTest::testTheDocumentReviewCarriesItsFields`

#### Scenario: Reviewer marks a document as checked

- GIVEN an extracted document whose entities the reviewer has reviewed
- WHEN the reviewer clicks "Mark as reviewed" in the workbench
- THEN a `documentReview` object is created with `checkedBy` = the reviewer and `checkedOn` = now
- AND the workbench shows the document as reviewed
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Editing entities invalidates the check

- GIVEN a document marked checked
- WHEN the reviewer adds a manual entity to the document
- THEN the document reverts to unchecked
- AND the workbench prompts for re-review
- AND a toggled entity or a changed grondslag (bases) invalidates the check the same way
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

### Requirement: Checked gate blocks anonymize-commit and export (REQ-DDARW-008)

The system MUST enforce the checked gate at commit time while the admin
setting `filinq.review.checked_gate` is `enforced` (default): the single-file
and the batch anonymize commit MUST answer HTTP 409 with a machine-readable
reason for unchecked files, committing nothing, and export/download surfaces
for anonymized results of this flow MUST be blocked by the same predicate.
In `advisory` mode the operations MUST proceed with the gate verdict in the
response. Only admins MAY change the setting.

#### Scenario: Export is blocked while unchecked

- GIVEN gate mode `enforced` and an anonymized result of this flow whose document has no valid `documentReview`
- WHEN the result is exported or downloaded
- THEN the export/download is blocked by the same predicate as the commit

#### Scenario: Single-file commit blocked while unchecked

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN gate mode `enforced` and an extracted, unchecked document
- WHEN `POST /api/anonymization/anonymize/{fileId}` is called
- THEN the system returns HTTP 409 with OpenRegister's review refusal: its reason in `reviewRequired` (`undecided-entities`, `no-mark` or `stale-mark`) and its message in `error` (REQ-RWB-02: OpenRegister is the only enforcement)
- AND no anonymized file is produced
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: Batch commit blocked listing unchecked files

- GIVEN gate mode `enforced` and a batch of 3 files of which 1 is unchecked
- WHEN `POST /api/anonymization/batch/{batchId}/anonymize` is called
- THEN the system returns HTTP 409 listing the unchecked file
- AND no file in the batch is anonymized
- @e2e exclude batch API contract without stable UI surface for partial-checked batches; covered by PHPUnit + Newman (tests/integration/batch-lifecycle.postman_collection.json, /api/anonymization/batch contracts)

#### Scenario: Advisory mode proceeds with verdict

- GIVEN gate mode `advisory` and an unchecked document
- WHEN the anonymise commit is called
- THEN the operation succeeds
- AND the response contains `checkedGate: { passed: false, uncheckedFiles: [...] }`
- @e2e exclude admin-config branch of an API contract; covered by PHPUnit (tests/unit/Controller/AnonymizationControllerTest.php)

### Requirement: Rule lists reachable and manageable from the workbench (REQ-DDARW-009)

The workbench MUST link to the org rule lists (the existing
`ProhibitionIndex` and `StandingConsentIndex` views), and those views MUST
be reachable from the app navigation (until now deep-link only). The
prohibition and standing-consent form modals MUST include the grondslag
(`bases`) picker and still show the rule category (`entityType`). Creating
or updating a rule MUST invalidate the policy matcher cache (`PolicyMatchService::invalidateCache()`) so the next
review pass uses the new rule.

#### Scenario: Reviewer navigates from a badge to the rule list

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a workbench entity carrying a prohibition badge
- WHEN the reviewer clicks the badge
- THEN the prohibition detail/list view opens showing the matched rule
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: New rule applies to the next review

@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a reviewer-created standing consent for "Stichting Voorbeeld"
- WHEN a new document containing "Stichting Voorbeeld" is extracted and opened in the workbench
- THEN the entity is pre-excluded with the standing-consent badge
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

### Requirement: Review runs on one PDF rendition with a text layer, and the link records it (REQ-DDARW-012)

Before detection and review, filinq SHALL prepare one review rendition per
source file, by input kind, and record it on the file's `anonymizationLink` as `reviewRendition`, which the workbench SHALL
show. The `documentReview` check SHALL store the rendition's `sha256`, and an
anonymize commit SHALL be refused when the rendition's current `sha256`
differs from it. A rendition with `textLayer` `none` SHALL only be marked
checked with an explicit by-eye confirmation.

#### Scenario: each input kind gets its rendition, and the link records it
- GIVEN source files of each kind
- WHEN their renditions are prepared
- THEN a PDF with a native text layer is its own rendition, office, e-mail and HTML inputs are converted through `PdfConversionService::convertToPdfReporting()`, and scans and images get an OCR text layer through `OcrService`
- AND `reviewRendition` carries `fileId`, `sha256`, `kind` (`native-pdf`, `converted`, `ocr-text-layer`), `backend`, `textLayer` (`native`, `ocr`, `none`) and `preparedAt`
- @e2e exclude covered by tests/unit/Service/Review/ReviewRenditionServiceTest.php::testANativePdfIsUsedAsItIs + ::testAWordFileIsConverted + ::testAScanGetsAnOcrTextLayer + ::testRecordStoresTheRendition (phpunit); together they assert a native PDF is its own rendition, an office file is converted through convertToPdfReporting, a scan gets an OCR text layer, and the rendition carries exactly the listed fields

#### Scenario: a Word document is reviewed as a PDF and the link says so
@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN a `.docx` with a name in it
- WHEN the reviewer opens it in the workbench
- THEN the preview is the converted PDF, the name is detected on it, and the link's `reviewRendition` reads kind `converted`, the backend that converted it and `textLayer` `native`
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: a scan gets a text layer
- GIVEN a scanned PDF without text and OCR available
- WHEN the rendition is prepared
- THEN `reviewRendition.kind` is `ocr-text-layer`, `textLayer` is `ocr`, and detection runs on the OCR text
- @e2e exclude needs Tesseract; covered by PHPUnit `ReviewRenditionServiceTest::testAScanGetsAnOcrTextLayer`

#### Scenario: a changed rendition voids the check
- GIVEN a document checked against rendition sha256 `a1...`
- WHEN the rendition is prepared again with a different sha256 and the reviewer commits the anonymisation
- THEN the commit is refused, and the workbench asks for re-review
- @e2e exclude needs the rendition prepared again with different bytes between the check and the commit, which no page action causes; covered by PHPUnit `DocumentReviewControllerTest::testACheckOnAnotherRenditionDoesNotHold`

#### Scenario: no text layer is not a clean page
- GIVEN a scan and no OCR installed
- WHEN the rendition is prepared
- THEN `textLayer` is `none`, the workbench shows it as such and says detection could not read the pages, and "mark as reviewed" asks for an explicit confirmation that the pages were read by eye
- @e2e exclude covered by tests/unit/Service/Review/ReviewRenditionServiceTest.php::testNoOcrMeansNoTextLayer, tests/unit/Service/Review/DocumentReviewServiceTest.php::testNoTextLayerNeedsTheByEyeConfirmation (phpunit) and src/views/anonymization/ReviewWorkbench.spec.js::asks for the by-eye confirmation without a text layer and sends it (jest): a scan with no OCR gets `textLayer: none`, the check is refused as `no_text_layer` until the by-eye confirmation is sent, and the workbench names the scan as having no text layer

### Requirement: The screen tells a certain finding from an uncertain one, by organisation settings (REQ-DDARW-013)

filinq SHALL read OpenRegister's `anonymisation.confidenceThreshold` (the
detection floor) and its own setting `filinq.review.certain_from` (default
0.85), refusing a `certain_from` below the floor. A detected
finding below `certain_from` SHALL be marked uncertain, one at or above it
certain. The workbench SHALL show both numbers with their source, and an
uncertain-findings filter and counter. A document SHALL NOT be marked
checked while an uncertain finding has no explicit decision.

#### Scenario: an organisation sets its thresholds
@e2e tests/e2e/spec-coverage/review-workbench.spec.ts
- GIVEN OpenRegister's floor at 0.6 and `certain_from` set to 0.9 by an administrator
- WHEN a document with findings at 0.65 and 0.95 is opened in the workbench
- THEN the 0.65 finding is marked uncertain and the 0.95 finding certain, and the panel reads "found from 0.6 (OpenRegister), certain from 0.9 (filinq)"
- AND the uncertain finding is pre-selected for redaction, and a manual entity counts as certain
- @e2e tests/e2e/spec-coverage/review-workbench.spec.ts

#### Scenario: an uncertain finding blocks the check until decided

<!-- @e2e exclude covered by tests/unit/Service/Review/DocumentReviewServiceTest.php::testAnUndecidedUncertainFindingBlocksTheCheck (phpunit) — a service rule with no rendered surface; the test asserts the mark is refused naming the undecided finding and writes nothing, and that it succeeds once the finding is decided in the workbench or in OpenRegister -->
- GIVEN a document with one undecided uncertain finding
- WHEN the reviewer marks it as reviewed
- THEN the mark is refused naming the finding, and after the reviewer skips or includes it the mark succeeds

#### Scenario: a certain-from below the floor is refused

<!-- @e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testCertainFromBelowTheFloorIsRefused (phpunit) — a settings rule with no rendered surface; the test asserts saving certain_from 0.5 over a 0.6 floor is refused with a 400 naming the floor and that nothing is stored -->
- GIVEN OpenRegister's floor at 0.6
- WHEN an administrator saves `certain_from` 0.5
- THEN the save is refused naming the floor

### Requirement: The split view is mountable by another app (REQ-DDARW-014)

The original/other split view of REQ-DDARW-001 SHALL exist as one component
(`src/components/compare/DocumentCompare.vue`) that renders each side in the
viewer the file viewer uses for that type (`viewerRouting.js`), so the
workbench and other apps share one split view. filinq SHALL expose it to
other apps as `OCA.Filinq.mountCompare(el, { original, delivered, labels })`
from a self-contained bundle `js/filinq-compare.js` (no shared chunks), with
the argument contract the scenarios state.

#### Scenario: the mount arguments

<!-- @e2e exclude covered by tests/vitest/compareView.spec.js::comparePane (path read over WebDAV, url from a same-origin URL) and tests/vitest/compareView.spec.js::mountCompare (labels), with assertCompareFiles refusing a file with neither (vitest) — the mount contract has no page of its own; the tests assert a file given by path is read from the user's storage, one given by url from that url, the labels reach the component, and a side with neither is refused -->
- GIVEN a host app calling `mountCompare`
- WHEN it describes the two files
- THEN a file is `{ fileName, mimeType, path?, url?, downloadUrl? }`: `path` is read over WebDAV from the user's files, `url` from a same-origin URL for a file outside them, and one of the two is given
- AND `labels` optionally names the two panes

#### Scenario: refusal, unmount and the host's dialog

<!-- @e2e exclude covered by tests/vitest/compareView.spec.js::mountCompare (non-element and unusable file refused with a TypeError naming the side before an app is created, unmount runs once, no listener is handed to the component) (vitest) — the mount contract has no page of its own; the tests assert the TypeError refusals, the single unmount and that the component is given only original, delivered and labels -->
- GIVEN a host app calling `mountCompare`
- WHEN the argument is not an element, or a side is missing or names neither a path nor a URL
- THEN it is refused with a `TypeError` naming the side, before anything is mounted
- AND for a valid call it returns a handle whose `unmount()` removes the view once
- AND the component emits no events: the host owns its dialog and calls `unmount()` when it closes

#### Scenario: another app shows an original beside what it delivered
- GIVEN the `filinq-compare` bundle is loaded on another app's page
- WHEN that app calls `OCA.Filinq.mountCompare(el, { original: { fileName: 'besluit.pdf', mimeType: 'application/pdf', url: '/x/original' }, delivered: { fileName: 'besluit-gelakt.docx', mimeType: '…wordprocessingml.document', url: '/x/delivered' } })`
- THEN the element shows the original in the PDF viewer and the delivered file in the Word viewer, each read from its URL, the original first
- @e2e exclude a mount contract for another app, with no Filinq page of its own; covered by Vitest `tests/vitest/compareView.spec.js` and Jest `src/components/compare/DocumentCompare.spec.js`, and driven live by the host's e2e (dossiq `tests/e2e/woo-delivered-set.spec.ts`)

#### Scenario: an unusable call is refused before anything mounts
- GIVEN a host that passes only the original
- WHEN it calls `mountCompare`
- THEN a `TypeError` says the delivered file is missing and no app is created
- @e2e exclude argument validation; covered by Vitest `tests/vitest/compareView.spec.js`

#### Scenario: a type no viewer renders

<!-- @e2e exclude covered by src/components/compare/DocumentCompare.spec.js::says a type cannot be previewed and still offers the download (jest) and tests/vitest/compareView.spec.js::comparePane has no viewer for a type nothing renders (vitest) — the mount contract has no page of its own; the tests assert the pane shows 'This file type cannot be previewed.' with no viewer and keeps its download link -->
- GIVEN a delivered file of a type no in-app viewer renders
- WHEN the view is mounted
- THEN that pane says "This file type cannot be previewed." and offers the file through the pane's download link
