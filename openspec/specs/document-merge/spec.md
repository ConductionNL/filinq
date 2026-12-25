---
capability: document-merge
status: done
built_by: openspec/changes/archive/2026-09-28-merge-documents-to-pdf
---

# document-merge Specification

**Status**: done
**Scope**: filinq
**OpenSpec changes**:
- [merge-documents-to-pdf](../../changes/archive/2026-09-28-merge-documents-to-pdf/) _(archived 2026-09-28)_ — merge job, service, endpoint and the `filinq-merge-to-pdf` leaf (kind: code)

## Purpose
A handler selects documents on an object and gets one ordered PDF/A-3b
with a cover page and bookmarks. Filinq converts, merges and stores the
result; the consuming app offers the action through a leaf (ADR-066) and
finds the file in its own folder. Requested by the dossiq competitor
analysis, register row 4.14.

## Requirements

### Requirement: A merge is a job object with a lifecycle (REQ-DMG-01)

Filinq MUST declare a `mergeJob` schema in the `document` register with
`inputs[]` (ordered `{fileId, label}`), `options`, `requestedBy`,
`hostObject`, `resultFileId`, `pageCount`, `progress`, `lastError` and a
declarative `x-openregister-lifecycle` on `status` with initial `queued`
and terminal states `done` and `failed`.

#### Scenario: Register import creates the schema

- GIVEN a Nextcloud instance with filinq and OpenRegister
- WHEN `ConfigurationService::importFromApp()` runs on boot
- THEN the `mergeJob` schema exists in the `document` register with the lifecycle above
- @e2e exclude register import runs at boot with no UI surface; covered by the register-import PHPUnit test

### Requirement: The merge converts, orders, bookmarks and stores (REQ-DMG-02)

`DocumentMergeService::merge()` MUST convert every input through
`PdfConversionService`, concatenate the results in `inputs[]` order, prepend
the cover page when `coverTemplateRef` is set, add one bookmark per input
when `bookmarks` is true, write the result to `options.targetFolder` (or
beside the first input) as PDF/A-3b, and set `resultFileId` and
`pageCount`. A conversion failure MUST fail the job with the cascade
report in `lastError` and MUST write no partial file.

#### Scenario: Three files become one PDF in the chosen order

- GIVEN a DOCX, a PNG and a PDF the user may read, listed in that order
- WHEN the user merges them with bookmarks on
- THEN one PDF/A-3b file exists in the target folder whose pages follow that order, with three outline entries, and the job is `done` with `pageCount` equal to the sum of the pages
- @e2e exclude page order and outline are read from the PDF bytes; covered by PHPUnit on `DocumentMergeService::merge()` with fixtures

#### Scenario: An input nobody can convert fails the job cleanly

- GIVEN an input whose type no backend supports
- WHEN the merge runs
- THEN the job is `failed`, `lastError` names the file and the backends tried, and no result file exists
- @e2e exclude failure path; covered by PHPUnit with the cascade report fixture

### Requirement: Read and write checks run server-side (REQ-DMG-03)

`POST /apps/filinq/api/merge` MUST refuse with 403 when the caller lacks
read on any input or write on the target folder, and MUST create no job.
Above `mergeSyncThresholdPages` the merge MUST run as a queued job under
the same checks, and `GET /apps/filinq/api/merge/{id}` MUST report
`progress`.

#### Scenario: A file the user may not read is refused

- GIVEN a selection that includes a file shared read-only to someone else
- WHEN the user submits the merge
- THEN the response is 403 and no `mergeJob` exists
- @e2e exclude authorization guard; covered by PHPUnit on the controller and service

#### Scenario: A large batch is queued and reports progress

- GIVEN a selection of 200 pages and a threshold of 50
- WHEN the user submits the merge
- THEN the response carries a `mergeJob` id in `queued`, and progress reads above 0 once the job has started
- @e2e exclude background job execution; covered by PHPUnit on `MergeDocumentsJob`

### Requirement: Merge to PDF is a leaf on an object's page (REQ-DMG-04)

Filinq MUST register a leaf with id `filinq-merge-to-pdf` on both halves:
a `LeafDescriptor` of kind `render-surface` through
`RegisterLeafProvidersEvent`, and a JS registration under the same id, icon,
surfaces (`detail-page`, `single-entity`) and render mode (`mount`). The leaf
MUST list the host object's documents the reader may see, and MUST let the
user choose them, put them in order without a pointer device, pick a cover
template, toggle bookmarks and name the result. With fewer than two
documents chosen it MUST NOT send a merge. The leaf MUST NOT invoke any
action in the consuming app (ADR-066 decision 2); the result reaches the
consumer as a file beside the first document.

#### Scenario: A handler merges the documents of a case

- GIVEN filinq and dossiq are installed and a case page places `filinq-merge-to-pdf`
- WHEN a handler ticks three documents, moves the last one to the top, and chooses "Merge"
- THEN the merged PDF appears in the case folder with the documents in that order, and the leaf says "The PDF is ready." with a link to it

#### Scenario: One document is not a bundle

<!-- @e2e exclude covered by src/integrations/mergeLeafOneDocument.spec.js (jest) — renders the leaf with one document ticked, sees the hint and the disabled Merge button, then with two the hint is gone -->

- GIVEN the leaf on a case with documents
- WHEN the handler ticks one document
- THEN the leaf says "Choose at least two documents" and the merge button stays disabled

#### Scenario: Descriptor and JS registration agree

- GIVEN the leaf is registered
- WHEN the PHP test reads the JS half
- THEN both name the same id, icon, surfaces and render mode, and the registrar wires the listener
- @e2e exclude parity is checked by tests/unit/EventListener/RegisterMergeToPdfLeafListenerTest.php and gate-24, not in a browser

### Requirement: A document is copied to another record the user may write (REQ-SCR-018)

From the documents list on a record's page, and from a finished merge job, a user MUST be able to copy a document to another record. The copy MUST be written to the target record's folder as a new file with the same name and content, and MUST be linked to the target record the way an uploaded document is. The source document MUST stay where it was. filinq MUST check read on the source and write on the target on the server before it writes anything, and MUST refuse the copy without writing when either check fails. The copy MUST be in the audit trail of both records, naming the other one.

Rows: dossiq `4.14` (provider row: merge to PDF, copy to another case)

#### Scenario: A merged PDF goes to a related case

<!-- @e2e exclude covered by tests/unit/Service/DocumentCopyServiceTest.php::testACopyLandsOnTheTargetRecord (phpunit) — the copy has the same name and content, is linked to case B, the source is never deleted, and both audit trails name the copy -->

- GIVEN a merge job that is `done` on case A, and a related case B the handler may write
- WHEN the handler copies the merged PDF to case B
- THEN case B's documents list shows a file with the same name and content
- AND the PDF is still on case A, and both audit trails name the copy

#### Scenario: No write on the target, no copy

<!-- @e2e exclude covered by tests/unit/Service/DocumentCopyServiceTest.php::testNoWriteOnTheTargetNoCopy and tests/unit/Controller/DocumentCopyControllerTest.php::testRefusals (phpunit) — the refusal writes, links and audits nothing and the route answers it with 403 -->

- GIVEN a handler who may read case A but not write case B
- WHEN they copy a document from A to B
- THEN the copy is refused with HTTP 403 and no file is written in B's folder
