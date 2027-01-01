---
status: in-progress
---

# document-creatie-sjablonen Specification

**Status**: in-progress
**OpenSpec changes**:
- [guided-document-wizard](../../changes/guided-document-wizard/) _(active)_ — wizard-driven generations validate `options.wizardContext` server-side and record the interview context (wizard id + version + answers) on the `generatedDocument` audit object (REQ-DDGDW-008) (kind: code)
- [multi-format-output](../../changes/multi-format-output/) _(active)_ — `options.formats` produces multiple outputs from a single render pass with a JSON manifest; `docx` becomes a first-class editable generation format; every produced output is recorded on `generatedDocument.outputs` (REQ-DDMFO-001/003/006) (kind: code)
- [document-generation-list-refs](../../changes/archive/2026-09-28-document-generation-list-refs/) _(archived 2026-09-28)_ — `options.listRefs` resolves an array of OpenRegister objects (via the slug-aware search path, including external DBAL registers) into the Twig context under a named key, alongside single-object `dataRefs`; scoped to generate/preview only (REQ-DDLR-001/002/003/004) (kind: code)
- [documents-from-a-template](../../changes/archive/2026-09-28-documents-from-a-template/) _(archived 2026-09-28)_ — versioned page layouts with an admin surface, the case archive with its manifest and the download-all leaf, periodic documents, review dates, legible signature verification (REQ-DFT-01..04, 06) (kind: code)
- [forms-as-documents](../../changes/archive/2026-11-24-forms-as-documents/) _(archived 2026-11-24)_ — a document reference as a form field value, and a submitted form filed as a document (REQ-DFT-05); the form surface owns the field type, filinq checks the reference and files the form (kind: code)

## Purpose
Generates documents from templates by merging resolved data into a sandboxed Twig template. Merge data is resolved from OpenRegister objects by register, schema, and object UUID with nested resolution up to three levels deep, optional external data via OpenConnector, and ad-hoc JSON context, while rendering supports conditional sections, iteration, and per-field warnings for missing values. This enables automated creation of formal documents such as beschikkingen from structured case data.

## Requirements

### Requirement: REQ-DCS-01 Data Resolution from OpenRegister (Priority: Must)

The system MUST resolve merge data from OpenRegister objects by register, schema, and object UUID, with support for nested resolution and ad-hoc context data.

#### Scenario: Resolve data from a single zaak object

<!-- @e2e exclude covered by tests/unit/Service/DataResolverServiceTest.php::testResolveSingleReference (phpunit) — data resolution has no rendered surface; the test asserts every field of the resolved object is available under its schema key and no error is returned -->
- GIVEN a zaak object exists in OpenRegister with UUID "abc-123"
- AND the object contains fields: aanvrager, status, datum
- WHEN DocumentService resolves data for register "zaken", schema "zaak", object "abc-123"
- THEN all object fields are available as template variables

#### Scenario: Nested data resolution

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN a zaak object references a persoon (aanvrager), which references an adres
- WHEN data resolution runs with recursive resolution enabled
- THEN the persoon is resolved from its register/schema
- AND the adres is resolved from the persoon reference
- AND resolution stops at 3 levels deep (zaak -> persoon -> adres)

#### Scenario: Data resolution failure

<!-- @e2e exclude covered by tests/unit/Service/DataResolverServiceTest.php::testResolutionFailureProducesError and testPartialResolutionOnFailure (phpunit) — data resolution has no rendered surface; the tests assert a missing object yields an error naming register, schema, id and a non-empty message instead of an exception, and that a reference that resolved is still available beside it -->
- GIVEN a data reference points to a non-existent object
- WHEN data resolution is attempted
- THEN a descriptive error is returned per field (not a generic 500)
- AND other fields that resolved successfully are still available

#### Scenario: Ad-hoc data context

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN a template needs both OpenRegister data and user-supplied context
- WHEN the API is called with both object references and a JSON data object
- THEN the ad-hoc data is merged with the resolved OpenRegister data
- AND ad-hoc values take precedence over resolved values

#### Scenario: External data via OpenConnector

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN a template needs BRP citizen data
- WHEN the data reference specifies an OpenConnector source (e.g., BRP API)
- THEN data is resolved via OpenConnector
- AND the result is available as template variables

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-001 | Resolve merge data from OpenRegister objects by register + schema + object UUID | MUST | Planned |
| DCS-002 | Resolve merge data from external API sources via OpenConnector | SHOULD | Planned |
| DCS-003 | Support nested data resolution up to 3 levels deep | MUST | Planned |
| DCS-004 | Data resolution failures return descriptive errors per field | MUST | Planned |
| DCS-005 | Accept ad-hoc JSON data context alongside or instead of object references | MUST | Planned |

### Requirement: REQ-DCS-02 Template Merge Execution (Priority: Must)

The system MUST render templates by merging resolved data context using the existing Twig sandbox, with support for conditional sections and iteration.

#### Scenario: Generate a beschikking from a zaak

<!-- @e2e exclude covered by tests/unit/Service/DocumentCreatieOutputAndHuisstijlTest.php::testABeschikkingIsMergedFromTheZaaksData and tests/unit/Service/GeneratedDocumentLoggerTest.php::testTheEntryCarriesEveryFieldAndTheCanonicalOnesWin (phpunit) — no rendered surface here; the first renders a beschikking through the real Twig sandbox and asserts the aanvrager, each activiteit and only the omgevingsvergunning section appear, the second asserts the document's entry is saved in the filinq register -->
- GIVEN a template "Beschikking Omgevingsvergunning" exists with namespace "procest"
- AND a zaak object is resolved with aanvrager, activiteiten, and besluit data
- WHEN DocumentService::generateDocument() is called
- THEN the Twig template is rendered with the merged data
- AND conditional sections show/hide based on zaaktype
- AND document metadata is stored in the `filinq` register

#### Scenario: Conditional sections in template

<!-- @e2e exclude covered by tests/unit/Service/TemplateRendererTest.php::testConditionalSectionRendersWithData and tests/unit/Service/TemplateRendererTest.php::testConditionalSectionHiddenWhenNotMet (phpunit) — no rendered surface here; the tests assert the block shows for a matching zaaktype and is hidden for another -->
- GIVEN a template has `{% if zaaktype == 'omgevingsvergunning' %}` blocks
- WHEN the zaak has type "omgevingsvergunning"
- THEN the conditional block is rendered
- AND other conditional blocks for different types are hidden

#### Scenario: Iteration over collections

<!-- @e2e exclude covered by tests/unit/Service/TemplateRendererTest.php::testALoopRendersOncePerItemWithEachItemsData (phpunit) — Twig rendering has no rendered surface of its own; the test asserts a for-loop over three activiteiten renders three items with each item's data, through the sandbox that allows the for tag -->
- GIVEN a template has `{% for activiteit in activiteiten %}` loops
- WHEN the zaak has 3 activiteiten
- THEN the loop renders 3 times with each activiteit's data

#### Scenario: Missing required fields produce warnings
- GIVEN a template references `{{ aanvrager.naam }}` but aanvrager.naam is null
- WHEN the template is rendered
- THEN the field is rendered as empty (Twig strict_variables is false)
- AND a warning is included in the response indicating the missing field

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-010 | `DocumentService::generateDocument()` resolves data, renders template, returns document metadata + binary | MUST | Planned |
| DCS-011 | Merge uses the existing Twig sandbox from pdf-generation (same security policy) | MUST | Planned |
| DCS-012 | Support conditional sections in templates | MUST | Planned |
| DCS-013 | Support iteration over collections | MUST | Planned |
| DCS-014 | Missing required fields produce warnings, not silent empty values | SHOULD | Planned |

### Requirement: REQ-DCS-03 Output Format Support (Priority: Must)

The system MUST support PDF, ODF, and HTML output formats, selectable per request.

#### Scenario: PDF output (default)

<!-- @e2e exclude covered by tests/unit/Service/DocumentCreatieOutputAndHuisstijlTest.php::testThePdfFormatIsRenderedByMpdfAndReturnedAsAPdfBinary and tests/unit/Service/DocumentServiceTest.php::testGenerateDocumentPdf (phpunit) — no rendered surface here; the first test asserts the real PdfService (mPDF) returns a one-page PDF binary and no office conversion runs, the second that a request without a format answers format pdf with the PdfService bytes -->
- GIVEN a template is rendered with data
- WHEN the format is "pdf" (or not specified)
- THEN the output is generated via PdfService using mPDF
- AND the PDF binary is returned

#### Scenario: ODF output

<!-- @e2e exclude covered by tests/unit/Service/OfficeTemplate/OfficeTemplateOutputScenariosTest.php::testOdfIsTheFilledDocxConvertedToOdt (phpunit) — no rendered surface here; the test asserts the filled DOCX with the data resolved is handed to the LibreOffice conversion as docx to odt and its bytes are the output -->
- GIVEN a template is rendered with data
- WHEN the format is "odf"
- THEN an ODF (.odt) file is produced via server-side conversion
- AND the file conforms to ODF 1.2 specification (ISO/IEC 26300:2015)

#### Scenario: HTML preview

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testGeneratePreviewReturnsHtml (phpunit) — no rendered surface here; the test asserts the rendered HTML and warnings come back and that the PDF renderer is never called -->
- GIVEN a template needs to be previewed before final generation
- WHEN the format is "html"
- THEN the rendered HTML is returned without PDF/ODF conversion
- AND the preview can be displayed in the browser

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-020 | PDF output via existing PdfService (default) | MUST | Planned |
| DCS-021 | ODF output (.odt) via server-side conversion | MUST | Planned |
| DCS-022 | HTML output for browser preview | SHOULD | Planned |
| DCS-023 | Output format selectable per request via `format` option | MUST | Planned |

### Requirement: REQ-DCS-04 Huisstijl Enforcement (Priority: Must)

Templates MUST be able to reference a corporate identity (huisstijl) configuration for consistent branding.

#### Scenario: Automatic huisstijl application

<!-- @e2e exclude covered by tests/unit/Service/DocumentCreatieOutputAndHuisstijlTest.php::testAHuisstijlAppliesLogoColoursFontsHeaderAndFooterWithoutTheTemplateNamingThem (phpunit) — no rendered surface here; the test asserts a body that names no huisstijl is rendered between the huisstijl header (logo, primary colour) and footer, and the huisstijl margins and fonts reach the PDF options -->
- GIVEN a template references a huisstijl configuration stored in OpenRegister
- WHEN the document is rendered
- THEN the logo, colors, fonts, and header/footer are applied automatically
- AND the template author does not need to hardcode brand elements

#### Scenario: NL Design System token integration
- GIVEN a template uses CSS variables for styling
- WHEN NL Design System tokens are available
- THEN the tokens can be used as CSS variables in the template
- AND the output matches the municipality's design system

#### Scenario: No huisstijl configured

<!-- @e2e exclude covered by tests/unit/Service/DocumentCreatieOutputAndHuisstijlTest.php::testWithoutAHuisstijlDefaultStylingStillGivesAValidReadablePdf (phpunit) — no rendered surface here; the test asserts the body renders alone with the default A4 portrait options and the real PdfService still produces a complete one-page PDF -->
- GIVEN a template does not reference a huisstijl configuration
- WHEN the document is rendered
- THEN default styling is applied
- AND the document is still valid and readable

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-030 | Templates can reference a huisstijl configuration stored in OpenRegister | MUST | Planned |
| DCS-031 | Huisstijl applied automatically during rendering | SHOULD | Planned |
| DCS-032 | NL Design System tokens can be used as CSS variables | SHOULD | Planned |

### Requirement: REQ-DCS-05 Bulk Document Generation (Priority: Must)

The system MUST generate documents for multiple objects in a single request, with async processing for large batches and partial failure handling.

#### Scenario: Bulk generate citizen letters

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testGenerateBulkAsyncForLargeBatch (a batch above the synchronous size queues a job and returns its id), tests/unit/Service/BulkGenerationAndRunsTest.php::testBulkRunCountsSuccessesAndFailures (each object is rendered on its own data) and tests/unit/Controller/DocumentControllerTest.php::testJobStatusReturns200ForOwnJob (the job status route returns progress) (phpunit) — no rendered surface; each Then is asserted on the service or route result -->
- GIVEN a template "Kennisgeving Bestemmingsplan" exists
- AND 150 persoon objects are selected
- WHEN POST /api/documents/generate/bulk is called
- THEN a job ID is returned (>10 objects = async)
- AND each letter is generated with the individual citizen's data
- AND GET /api/documents/jobs/{jobId} returns progress

#### Scenario: Partial failure in bulk generation

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testBulkPartialFailureDoesNotAbort and tests/unit/Service/DocumentServiceTest.php::testSyncBulkItemsAndFailedEntryGolden (phpunit) — no rendered surface here; the tests assert the batch continues past a failing object (2 of 3 completed) and the failed entry carries its error message -->
- GIVEN 50 objects are being processed in bulk
- AND 3 objects have missing required data
- WHEN bulk generation runs
- THEN 47 documents are generated successfully
- AND 3 failures are returned with per-item error details
- AND the batch is not aborted

#### Scenario: Merged PDF output
- GIVEN a bulk generation request with mergedOutput option
- WHEN all documents are generated
- THEN all documents are concatenated into a single PDF with page breaks
- AND the merged PDF is returned as a single download

#### Scenario: Small batch synchronous processing

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testGenerateBulkSyncForSmallBatch (phpunit) — no rendered surface here; the test asserts three objects give three results in the response with no errors -->
- GIVEN 5 objects are submitted for bulk generation
- WHEN the batch size is <= 10
- THEN processing is synchronous
- AND all results are returned in the response

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-040 | `DocumentService::generateBulk()` generates one document per object | MUST | Planned |
| DCS-041 | Async processing for >10 objects with job ID and status query | SHOULD | Planned |
| DCS-042 | Merged output: all documents concatenated into single PDF | SHOULD | Planned |
| DCS-043 | Partial failures do not abort the batch | MUST | Planned |

### Requirement: REQ-DCS-06 Template Versioning (Priority: Must)

Templates MUST support versioning so that generated documents can reference the exact template version used.

#### Scenario: Template version on update
<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testUpdateTemplateSnapshotsExistingStateIntoVersionHistory and tests/unit/Service/TemplateVersionServiceTest.php::testGetVersionReturnsArrayWhenFound and testGetNextVersionNumberReturnsCountPlusOne (phpunit) — versioning is a service rule around the save with no screen of its own; the tests assert the pre-edit state is snapshotted once on update, the earlier version stays retrievable and the next number follows the count, and the first goes red when the snapshot is dropped -->
- GIVEN template "Vergunningbrief" version 1 exists
- WHEN the template is updated with new content
- THEN a new version 2 is created
- AND version 1 is retained and retrievable

#### Scenario: Document references template version

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testDocumentMetadataIncludesTemplateVersion (phpunit) — no rendered surface here; the test asserts the stored generation record carries the template id and version 3 -->
- GIVEN a document is generated from template version 3
- WHEN the document metadata is stored
- THEN it includes the template UUID and version number 3

#### Scenario: Re-generate with previous version

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testReGenerationCanChooseTheOriginalVersionOrTheCurrentOne (phpunit) — no rendered surface here; the test asserts a generation pinned to version 3 renders and records version 3 while one without a pin renders and records the current version 4 -->
- GIVEN a document was originally generated from version 3
- AND the template is now at version 4
- WHEN the user requests re-generation
- THEN they can choose version 3 (original) or version 4 (current)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-050 | Each template update creates a new version; previous versions retained | MUST | Planned |
| DCS-051 | Generated documents reference template UUID + version number | MUST | Planned |
| DCS-052 | Previous versions retrievable for re-generation | SHOULD | Planned |

### Requirement: REQ-DCS-07 Document Generation API (Priority: Must)

The system MUST expose REST API endpoints for single and bulk document generation, preview, and job status.

#### Scenario: Single document generation

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testGenerateDocumentPdf (phpunit) — the endpoint is a thin wrapper without a rendered surface; the test asserts a generated PDF comes back with its format, content and metadata -->
- GIVEN an authenticated user
- WHEN POST /api/documents/generate is called with templateId and data references
- THEN the document is generated and returned with metadata

#### Scenario: Bulk document generation

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceTest.php::testGenerateBulkAsyncForLargeBatch + tests/unit/Service/DocumentServiceTest.php::testJobStatusIsStoredAndReadBack (phpunit) — no rendered surface; the tests assert a large batch is queued with a job id and total, and that the job status is stored and read back by id -->
- GIVEN an authenticated user with 20 object IDs
- WHEN POST /api/documents/generate/bulk is called
- THEN a job ID is returned for async processing
- AND the job can be queried via GET /api/documents/jobs/{jobId}

#### Scenario: HTML preview (document Generation API)

<!-- @e2e exclude covered by tests/unit/Controller/DocumentControllerTest.php::testPreviewReturnsHtmlAndWarnings + tests/unit/Controller/DocumentControllerPreviewTraceTest.php::testPreviewAnswersHtmlAndWarnings + tests/unit/Service/DocumentServiceTest.php::testGeneratePreviewReturnsHtml (phpunit) — an API answer; the tests assert POST api/documents/generate/preview answers 200 with the rendered html and warnings and that the PDF renderer is never called -->
- GIVEN an authenticated user
- WHEN POST /api/documents/generate/preview is called
- THEN the rendered HTML is returned without producing final output
- AND the preview can be displayed inline

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-060 | `POST /api/documents/generate` for single document generation | MUST | Planned |
| DCS-061 | `POST /api/documents/generate/bulk` for bulk generation | MUST | Planned |
| DCS-062 | `POST /api/documents/generate/preview` for HTML preview | SHOULD | Planned |
| DCS-063 | `GET /api/documents/jobs/{jobId}` for async job status | SHOULD | Planned |
| DCS-064 | All endpoints require authentication | MUST | Planned |

### Requirement: REQ-DCS-08 Zaaksysteem Integration (Priority: Should)

Generated documents MUST be linkable to cases in Procest and triggerable from workflows.

#### Scenario: Attach document to case

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceCaseSystemTest.php::testAFiledDocumentIsQueuedForTheCaseSystemAndLinked, tests/unit/Service/CaseSystemDeliveryServiceTest.php::testARequestDestinationWinsAndAnInactiveOneIsIgnored and tests/unit/Service/CaseSystemDeliveryServiceTest.php::testAnotherDestinationGetsItsOwnDeliveryAndACaseUrlIsCarried (phpunit) — no rendered surface; the tests assert a filed document is queued for the case system and linked to its generatedDocument entry, a request can name the zaak to attach it to, and the delivery carries that zaak URL -->
- GIVEN a document is generated from a zaak's data
- WHEN the generation completes
- THEN the document can be automatically attached to the source zaak in Procest
- AND document metadata is stored in the `filinq` register

#### Scenario: Workflow-triggered generation

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- GIVEN an n8n workflow monitors zaak status changes
- WHEN a zaak status changes to "besluit genomen"
- THEN the workflow triggers document generation via the API
- AND the generated beschikking is attached to the zaak

#### Scenario: Audit trail

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN a document is generated
- WHEN the metadata is stored in the `filinq` register
- THEN it includes: template ID, version, data sources, generation timestamp, generating user

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-070 | Generated documents can be attached to zaak in Procest | SHOULD | Planned |
| DCS-071 | Document generation triggerable from n8n workflows | SHOULD | Planned |
| DCS-072 | Generated document metadata stored in the `filinq` register | MUST | Planned |

### Requirement: REQ-DCS-09 Mock Register Test Data (Priority: Should)

Mock registers MUST provide realistic test data for template merge testing during development.

#### Scenario: BRP data merge test

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN BRP mock register is loaded with 35 person records
- WHEN a template is merged with BSN 999993653 (Suzanne Moulin)
- THEN person fields (naam, adres, geboortedatum) are available as template variables

#### Scenario: Bulk generation test

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN BRP mock register has 35 person records
- WHEN bulk generation is tested
- THEN 35 letters are generated with individual citizen data

#### Scenario: Nested resolution test

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN BAG mock register has nummeraanduiding records
- WHEN nested resolution is tested (zaak -> persoon -> adres)
- THEN address data is resolved from BAG through the reference chain

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DCS-080 | BRP mock register (35 persons) for person data merge testing | SHOULD | Planned |
| DCS-081 | KVK mock register (16 businesses) for business data merge testing | SHOULD | Planned |
| DCS-082 | BAG mock register (32 addresses) for nested address resolution testing | SHOULD | Planned |

### Requirement: listRefs resolve collections into the Twig context (REQ-DDLR-001)

`DataResolverService::resolve()` MUST accept an optional `listRefs`
parameter: an array of `{register, schema, filter?, limit?, order?, as?}`
entries. Each entry MUST resolve via
`OCA\OpenRegister\Service\ObjectService::setRegister()` /
`::setSchema()` (both slug-aware) followed by `::searchObjectsPaginated()`
— the register/schema-context pattern that also reaches a schema's
`x-openregister-object-source` provider when one is configured (unlike
the sibling `searchObjects()`/`searchObjectsBySlug()` methods, which never
consult the object-source and return nothing for a DBAL-backed schema) —
to an array of the matching objects (each serialized via `jsonSerialize()`
where available), placed in the merged data context under the key `as`.
When `as` is omitted it MUST default to the schema slug converted to a
legal Twig identifier (every character outside `[a-zA-Z0-9_]` replaced
with `_`, a leading digit prefixed with `_`) with `_list` appended — e.g.
schema `v-app-competitors` defaults to `v_app_competitors_list`. `filter`
entries (if present) MUST be passed through as top-level search filter
keys; `limit` MUST be forwarded as the search's `_limit`; `order` (if an
array) MUST be forwarded as `_order`.

#### Scenario: Resolve a DBAL-backed collection with an explicit `as` key

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN a virtual register `spectr-live` with schema `v-app-competitors`, reachable via OpenRegister's DBAL search path
- WHEN a `listRefs` entry `{register: "spectr-live", schema: "v-app-competitors", filter: {app_id: 6}, limit: 5, as: "competitors"}` is resolved
- THEN the Twig context contains a `competitors` key
- AND it is an array of at most 5 objects, each matching `app_id: 6`
- @e2e tests/e2e/spec-coverage/document-generation-list-refs.spec.ts

#### Scenario: Default `as` key sanitises a hyphenated schema slug

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- GIVEN a `listRefs` entry with `schema: "v-app-competitors"` and no `as`
- WHEN the listRef is resolved
- THEN the resolved array appears under the context key `v_app_competitors_list`
- AND `{% for c in v_app_competitors_list %}` is valid, renderable Twig
- @e2e tests/e2e/spec-coverage/document-generation-list-refs.spec.ts

#### Scenario: A listRef search failure is a soft, per-item error

- GIVEN two `listRefs` entries, one referencing an unresolvable schema slug
- WHEN `resolve()` runs
- THEN the listRef with the valid slug still resolves its array under its `as` key
- AND the failing listRef's `as` key is present with an empty array
- AND the failure is reported in `errors` (mirroring how `dataRefs` failures are reported), not thrown
- @e2e exclude fault-injection (an unresolvable slug at request time) is not browser-drivable — covered by PHPUnit (tests/unit/Service/ListReferenceResolverTest.php::testSearchFailureIsSoftError)

### Requirement: listRefs precedence and resolution order (REQ-DDLR-002)

`resolve()` MUST resolve `listRefs` AFTER `dataRefs` and BEFORE `adHocData`.
`adHocData` MUST take precedence over a `listRefs`-resolved key on conflict,
consistent with `adHocData`'s existing precedence over `dataRefs`
(REQ-DCS-01). The combined precedence order is: `dataRefs` < `listRefs` <
`adHocData`.

#### Scenario: adHocData overrides a listRef's key

- GIVEN a `listRefs` entry resolves under the key `competitors`
- AND `options.adHocData` also supplies a `competitors` key
- WHEN `resolve()` runs
- THEN the Twig context's `competitors` value is the `adHocData` value, not the listRef's resolved array
- @e2e exclude precedence-ordering pin; covered by PHPUnit (tests/unit/Service/DataResolverServiceTest.php::testAdHocDataOverridesListRef)

### Requirement: listRefs guardrails reject malformed requests with HTTP 400 (REQ-DDLR-003)

Guardrail violations MUST be validated for every `listRefs` entry BEFORE any
OpenRegister search runs for the request (fail-fast: a malformed entry
aborts the whole request, not just itself), and MUST surface as HTTP 400
through `DocumentController`'s existing exception-to-status mapping
(`Exception` code 400). The guardrails are: (a) at most 10 `listRefs`
entries per request; (b) each entry's `filter` values MUST be scalars (or
null) — an array/object filter value is rejected, not silently coerced or
dropped; (c) each entry's `limit`, if present, MUST be an integer between 1
and 500 inclusive; (d) each entry's resolved `as` key MUST match
`/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/`; (e) no two resolved `as` keys within one
request — across `dataRefs` schema keys and all `listRefs` — may collide.

#### Scenario: More than 10 listRefs is rejected

- GIVEN a request with 11 `listRefs` entries
- WHEN `POST /api/documents/generate/preview` is called
- THEN the response is HTTP 400
- AND no OpenRegister search runs for any of the 11 entries
- @e2e exclude guardrail boundary; covered by PHPUnit (tests/unit/Service/ListReferenceResolverTest.php::testTooManyListRefsRejected, ::testGuardrailViolationAbortsBeforeAnySearch)

#### Scenario: A non-scalar filter value is rejected

- GIVEN a `listRefs` entry with `filter: {nested: {not: "scalar"}}`
- WHEN the request is validated
- THEN the response is HTTP 400 and identifies the offending filter key
- @e2e exclude guardrail boundary; covered by PHPUnit (tests/unit/Service/ListReferenceResolverTest.php::testNonScalarFilterValueRejected)

#### Scenario: `as` colliding with a dataRefs key is rejected

- GIVEN a `dataRefs` entry resolves under the schema key `persoon`
- AND a `listRefs` entry explicitly sets `as: "persoon"`
- WHEN the request is validated
- THEN the response is HTTP 400
- @e2e exclude guardrail boundary; covered by PHPUnit (tests/unit/Service/DataResolverServiceTest.php::testListRefAsKeyCollidesWithDataRefKey, tests/unit/Service/ListReferenceResolverTest.php::testAsKeyCollisionWithReservedKeyRejected, ::testAsKeyCollisionBetweenTwoListRefsRejected)

### Requirement: listRefs are not wired into bulk generation (REQ-DDLR-004)

`DocumentService::generateBulk()` MUST NOT accept or resolve
`options.listRefs`, on either the synchronous or the async
`BatchDocumentJob` path. This is an explicit scope exclusion, not an
oversight: the async job
persists per-object job status/progress but no per-object rendered output
artifact, so a per-object-resolved list would have nowhere durable to
attach to on the majority (>10 objects) branch, and silently doing nothing
is worse than not offering it.

#### Scenario: listRefs on a bulk request has no effect

- GIVEN a `POST /api/documents/generate/bulk` request includes `options.listRefs`
- WHEN bulk generation runs (sync or async)
- THEN `options.listRefs` is not read or resolved by `generateBulk()`
- AND this is documented on `DocumentService::generateBulk()`'s docblock, not silently dropped without explanation
- @e2e exclude scope-exclusion pin, not a behaviour to browser-test; covered by code review of DocumentService::generateBulk() docblock

### Requirement: The page layout is administered and versioned (REQ-DFT-01)

Filinq MUST carry a `pageLayout` object declaring paper size, margins,
header, footer, logo and whether the first page differs, and MUST version
it. A template MUST name a layout version, and rendering MUST use that
version. The generated document MUST record both the template version and
the layout version it used. Editing a layout MUST create a new version
and MUST NOT change documents already generated or templates naming an
earlier version.

#### Scenario: A besluit on the right briefpapier

- GIVEN a template naming the "Gemeente, besluit" layout
- WHEN a handler generates a besluit
- THEN the output carries that layout's header, footer and logo, with the first page as the layout declares

#### Scenario: A layout change does not rewrite history

- GIVEN a besluit generated in March against layout version 2
- WHEN the layout is edited to version 3
- THEN the March besluit still records version 2 and its file is unchanged
- @e2e tests/e2e/workflows/documents-from-a-template.spec.ts

### Requirement: A dossier is downloaded as one bundle with a manifest (REQ-DFT-02)

Filinq MUST offer a download of every file on an object as one archive,
honouring an administered size ceiling. The archive MUST contain a
manifest listing every file included, and every file left out with the
reason. When a selection already exceeds the ceiling the user MUST be
told before the job starts.

#### Scenario: One bundle for the bezwaarcommissie

@e2e exclude covered by tests/unit/Service/CaseArchiveServiceTest.php::testOneBundleForTheBezwaarcommissie (phpunit)

- GIVEN a case with twenty files the handler may read
- WHEN they download all case files
- THEN one archive is produced containing those twenty files and a manifest naming them
- @e2e tests/e2e/workflows/documents-from-a-template.spec.ts

#### Scenario: Nothing is dropped silently

- GIVEN a case whose files exceed the ceiling
- WHEN the archive is produced
- THEN the manifest names every file left out and the reason, and the user was warned before the job started
- @e2e tests/e2e/workflows/documents-from-a-template.spec.ts

#### Scenario: A file the user may not read

- GIVEN a case carrying a file outside the user's access
- WHEN they download all case files
- THEN the file is absent and the manifest records that it was left out on permission
- @e2e exclude a second user with a partial share is not seeded in the e2e suite; covered by PHPUnit on CaseArchiveService (tests/unit/Service/CaseArchiveServiceTest.php)

### Requirement: A periodic document renders from a saved view (REQ-DFT-03)

Filinq MUST render a template over the records a named saved view
returns, on a declared cadence or on demand. Each run MUST write a new
generated document recording the view, the number of records read and the
moment it ran, and MUST NOT edit a document from an earlier run. A run
against a view that no longer exists MUST fail visibly, naming the view,
and MUST NOT produce an empty document.

#### Scenario: The besluitenlijst makes itself

- GIVEN a saved view of the decisions taken this month and a besluitenlijst template
- WHEN the weekly run fires
- THEN a new document is generated listing those decisions, recording the view and the count
- @e2e exclude a cron cadence is not driven in a browser; covered by PHPUnit (tests/unit/Service/PeriodicDocumentServiceTest.php)

#### Scenario: Last week's list is untouched

- GIVEN a besluitenlijst generated last week
- WHEN this week's run fires
- THEN a second document is generated and the first is unchanged
- @e2e exclude a cron cadence is not driven in a browser; covered by PHPUnit (tests/unit/Service/PeriodicDocumentServiceTest.php)

#### Scenario: A deleted view fails loudly

- GIVEN a schedule naming a view somebody has deleted
- WHEN the run fires
- THEN it fails naming the view, and no document is produced
- @e2e tests/e2e/workflows/documents-from-a-template.spec.ts

### Requirement: A released document is reviewed again on a date (REQ-DFT-04)

A released document MUST accept a review interval, from which filinq
computes a review date. On that date the document MUST be listed as due
for review and its owner MUST be notified through the notification
dialect. The document MUST stay listed as due until somebody reviews it.

#### Scenario: A beleidsregel comes back

- GIVEN a released beleidsregel with a review interval of twelve months
- WHEN the review date arrives
- THEN the document is listed as due and its owner is notified
- @e2e tests/e2e/workflows/documents-from-a-template.spec.ts

#### Scenario: An unread notification changes nothing

- GIVEN a due document whose owner has not read the notification
- WHEN the list of due documents is opened
- THEN the document is still listed as due
- @e2e exclude a scheduled notification is not driven in a browser; covered by PHPUnit `DocumentReviewServiceTest::testAnUnreadNotificationLeavesTheDocumentDue`

### Requirement: A file is a value a field can hold, and a form becomes a document (REQ-DFT-05)

A form field MUST be able to hold a reference to a document record. The
field MUST validate that the reference resolves and that the caller may
read it, and MUST NOT copy the file into the field. A submitted form MUST
be rendered to a document at submission, from the values as submitted,
and filed on the record.

#### Scenario: Evidence as a field value

- GIVEN a permit form with a field "Overzicht DigiD-aansluitingen" holding a document reference
- WHEN the applicant selects a document they may read
- THEN the field holds the reference and the file is stored once
- @e2e exclude API only: filinq has no form screen; the form surface's own e2e drives it, PHPUnit covers filinq's routes

#### Scenario: The form in the dossier

- GIVEN a submitted aanvraagformulier
- WHEN it is submitted
- THEN a document is generated from the values as submitted and filed on the case
- @e2e exclude API only: filinq has no form screen; the form surface's own e2e drives it, PHPUnit covers filinq's routes

#### Scenario: A later value change does not rewrite the form

- GIVEN a filed aanvraagformulier document
- WHEN a field on the case is changed afterwards
- THEN the filed document still shows what was submitted
- @e2e exclude API only: filinq has no form screen; the form surface's own e2e drives it, PHPUnit covers filinq's routes

### Requirement: A verified signature says what was verified (REQ-DFT-06)

When filinq verifies a signature on a document it MUST state which
signature was checked, against which key or certificate, at what time,
and what the result proves. A verification that could not be completed
MUST say so rather than rendering as unverified.

#### Scenario: The trust is legible

- GIVEN a signed besluit whose signature verifies
- WHEN a handler opens the document
- THEN the result names the signer, the key, the time of checking and what it proves
- @e2e exclude verification output is covered by PHPUnit (tests/unit/Service/SigningVerificationServiceTest.php)

#### Scenario: An unavailable trust anchor is not a failed signature

- GIVEN a signature whose certificate chain cannot be reached
- WHEN verification runs
- THEN the result says verification could not be completed, and does not report the signature as invalid
- @e2e exclude verification output is covered by PHPUnit (tests/unit/Service/SigningVerificationServiceTest.php)

### Requirement: A periodic document runs on its cadence and produces a file (REQ-PDS-001)

Filinq MUST run every active periodic document whose cadence has come round
since its last run, without a user action, and each run MUST render the
named template over the records the saved view returns into a stored PDF.
A run that fails MUST record the reason on the schedule and MUST NOT change
the previous document.

#### Scenario: The weekly besluitenlijst appears on Monday

- GIVEN an active weekly periodic document "Besluitenlijst" last run seven days ago
- WHEN the hourly job runs
- THEN a new PDF of the besluitenlijst is stored and the schedule's last run points at it
- @e2e exclude a cron cadence is not driven in a browser, covered by PHPUnit (tests/unit/Service/PeriodicDocumentServiceTest.php::testTheSweepRunsWhatIsDueAndSkipsTheRest and tests/unit/BackgroundJob/PeriodicDocumentJobTest.php)

#### Scenario: A broken view is visible on the schedule

- GIVEN a periodic document whose saved view was deleted
- WHEN the job runs it
- THEN the schedule records "The view no longer exists" and last week's document is unchanged
- @e2e exclude a cron cadence is not driven in a browser, covered by PHPUnit (tests/unit/Service/PeriodicDocumentServiceTest.php::testABrokenViewIsWrittenOnTheScheduleAndLastWeeksDocumentStays)

### Requirement: A decision letter carries its legal basis and objection deadline (REQ-DLB-001)

Generation MUST add a `bezwaar` object to the template context when the data
carries a decision date, with the term in weeks (app setting
`bezwaar_termijn_weken`, default 6) and the last day to object, counted from
the day after the decision date, with a deadline on a Saturday or Sunday moved
to the Monday. Without a decision date the context MUST NOT carry `bezwaar`, and when the
template uses `bezwaar` the generation warnings MUST say that no decision date
was found. A resolved `base` object MUST also be offered as `grondslag`. The
merge field dialog MUST offer the legal basis (`grondslag.name`,
`grondslag.description`) and objection deadline fields.

#### Scenario: The letter states the last day to object

- GIVEN a decision letter template using `{{ bezwaar.uiterlijk }}` and data with `besluitDatum` 2026-09-01
- WHEN the letter is generated
- THEN it reads 13-10-2026 as the last day to object
- @e2e exclude date arithmetic with no UI surface, covered by PHPUnit (tests/unit/Service/ObjectionTermCalculatorTest.php)

#### Scenario: No decision date is a warning, not a wrong date

- GIVEN a template using `bezwaar` and data without a decision date
- WHEN the letter is generated
- THEN the context has no `bezwaar` and the warnings name the missing decision date
- @e2e exclude generation warning, covered by PHPUnit (tests/unit/Service/DocumentServiceDecisionLetterTest.php)

#### Scenario: The author picks the fields instead of typing them

- GIVEN an author in the template editor
- WHEN they open the merge field dialog
- THEN the legal basis and the objection deadline are in the list
- @e2e tests/e2e/spec-coverage/templates.spec.ts

### Requirement: One render request produces multiple formats from a single render pass (REQ-DDMFO-001)

`POST /api/documents/generate` MUST accept `options.formats` (array of at
least one valid output format, deduplicated) and produce every requested
format from a **single** render pass: the template is rendered exactly once
to its canonical intermediate (rendered HTML), and each requested format is
converted from that intermediate. Outputs MUST be written as Nextcloud files to the
generated-documents output folder and returned as a JSON manifest with one
entry per format (`format`, `fileId`, `fileName`, `downloadUrl`, `size`,
`status`, optional `error`) plus the shared generation warnings. A failure of
the render step MUST abort the job; a failure of an individual format
conversion MUST NOT abort the other formats (that entry reports `status:
failed` with its error). Supplying both `options.format` and
`options.formats` MUST be refused with HTTP 400, and requests using the
existing single `options.format` MUST behave byte-identically to before this
change.

#### Scenario: PDF and DOCX from one render

- GIVEN a seeded Twig template and resolved Demostad dossier data
- WHEN `POST /api/documents/generate` is called with `options.formats: ["pdf", "docx"]`
- THEN the response is a JSON manifest with two entries, both `status: generated`
- AND both referenced files exist in the output folder and derive from the same rendered HTML
- @e2e tests/e2e/spec-coverage/multi-format-output.spec.ts

#### Scenario: One failing conversion does not sink the job

- GIVEN a multi-format request `["pdf", "odf"]` on an instance where the ODF conversion fails
- WHEN the job runs
- THEN the manifest reports the `pdf` entry `generated` and the `odf` entry `failed` with an error message
- @e2e exclude backend fault-injection (disabling soffice mid-job) is not browser-drivable — covered by PHPUnit (tests/unit/Service/MultiFormatOutputProducerTest.php::testPartialFormatFailure)

### Requirement: Editable DOCX is a first-class document-generation format (REQ-DDMFO-003)

The document generation path MUST accept `docx` as an output format: for
templates via the shared local HTML to DOCX LibreOffice converter (promoted
from the correspondence implementation: exactly one DOCX conversion
implementation exists in the app). The produced file MUST be genuine
editable WordprocessingML (openable and editable in Word/LibreOffice), never
a renamed or wrapped PDF. Generating `docx` while no capable backend is
available MUST fail with HTTP 503 (no silent substitution), and the
correspondence path's existing `docx` behaviour MUST be preserved by the
extraction.

#### Scenario: Correspondence DOCX behaviour survives the extraction

- GIVEN the existing correspondence generation tests
- WHEN `CorrespondenceService` produces `docx` output through the shared converter
- THEN the produced content and error behaviour match the pre-extraction implementation
- @e2e exclude refactor-equivalence pin; covered by PHPUnit (tests/unit/Service/CorrespondenceServiceTest.php::testDocxGoesThroughTheSharedConverter)

### Requirement: Every produced output is recorded on the generation audit object (REQ-DDMFO-006)

Multi-format jobs MUST write exactly one `generatedDocument` object per
render carrying an `outputs` array with one `{format, fileId, status,
error?}` entry per requested format (including failed ones), with the scalar
`format` property set to the first requested format for consumers of the
existing field. The `generatedDocument` schema MUST gain `docx` in its
`format` enum and the optional `outputs` property
(`lib/Settings/filinq_register.json`, additive document-register bump).
Single-format generations MUST keep their existing audit shape with no
`outputs` property.

#### Scenario: Audit object lists all outputs including failures

- GIVEN a multi-format job where `pdf` succeeded and `odf` failed
- WHEN the logged `generatedDocument` object is fetched
- THEN `outputs` contains both entries with their statuses and the `odf` error
- AND `format` equals the first requested format
- @e2e exclude audit-shape assertion; covered by PHPUnit (tests/unit/Service/MultiFormatOutputProducerTest.php::testMultiFormatAuditOutputs)

### Requirement: Wizard-driven generations record the interview context (REQ-DDGDW-008)

The resulting `generatedDocument` object MUST, whenever a generation request
carries `options.wizardContext`, include a `wizardContext` property
containing the wizard's id, the wizard object's OpenRegister version at run
time, and the submitted answers, alongside the existing `templateId`,
`templateVersion`, and `dataRefs` metadata (DCS-051/DCS-072) — so the exact
interview that produced a document can be audited and replayed. The
`generatedDocument` schema in `lib/Settings/filinq_register.json` MUST gain
`wizardContext` as an optional property (`generatedDocument` 1.6.0 in the
`filinq` register 8.43.0, additive only), and generations without a wizard MUST omit it and
behave exactly as before this change. Stored answers are personal data:
access follows the register's existing RBAC and the property MUST be deleted
with the object (no separate copy).

#### Scenario: Generated document carries the wizard context

- GIVEN a completed wizard run that generated a document
- WHEN the logged `generatedDocument` object is fetched
- THEN it contains `wizardContext` with the wizard id, the wizard version at run time, and every submitted answer
- AND the existing `templateId`, `templateVersion`, and `dataRefs` metadata are present unchanged
- @e2e tests/e2e/spec-coverage/guided-document-wizard.spec.ts

#### Scenario: Non-wizard generations are unaffected

- GIVEN a direct API generation without `options.wizardContext`
- WHEN the document is generated and logged
- THEN the `generatedDocument` object has no `wizardContext` property
- AND the response is byte-identical in shape to the pre-change contract
- @e2e exclude absence-of-property regression pin; covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testGenerationWithoutWizardContextUnchanged)

### Requirement: options.output selects return, files, or both (REQ-DDOB-001)

`POST /apps/filinq/api/documents/generate` MUST accept an optional
`options.output.mode` of `return`, `files`, or `both`, defaulting to
`return` when `options.output` is omitted entirely. `mode: return` MUST
produce byte-for-byte the same response `DocumentController` produces
today (`DataDownloadResponse` for pdf/odf, JSON `{content, format,
metadata, warnings}` for html) — no added headers, no added response keys,
no additional service calls made during generation.

#### Scenario: options.output omitted behaves exactly as before

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN a `POST /apps/filinq/api/documents/generate` request with no `options.output` field
- WHEN the request is processed
- THEN the response is identical (status, headers, body bytes) to the response produced before this change existed
- @e2e tests/e2e/spec-coverage/document-output-destinations.spec.ts

#### Scenario: mode "files" stores the document and returns JSON refs

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN a valid generate request with `options.output = {mode: "files"}`
- WHEN the request is processed
- THEN no binary download is returned
- AND the response is JSON `{fileId, path, name, size, format}`
- AND a file exists at `path` in the requesting user's Files, containing the generated bytes
- @e2e tests/e2e/spec-coverage/document-output-destinations.spec.ts

#### Scenario: mode "both" returns the binary and stores it, with headers identifying the stored file

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN a valid generate request with `options.output = {mode: "both"}`
- WHEN the request is processed
- THEN the response is the same binary download `mode: "return"` would have produced
- AND the response carries `X-Docudesk-File-Id` and `X-Docudesk-File-Path` headers identifying the stored file
- AND a file exists at that path containing the generated bytes
- @e2e tests/e2e/spec-coverage/document-output-destinations.spec.ts

### Requirement: files storage location, folder creation, and filename dedupe (REQ-DDOB-002)

When `options.output.mode` is `files` or `both`, the system MUST store the
generated binary via `IRootFolder::getUserFolder($userId)` at
`options.output.targetPath` if provided, else at
`Filinq/<template namespace>/` by default. The destination folder MUST
be created if it does not exist, recursively and idempotently (an existing
folder is reused, never recreated or emptied). The stored filename MUST be
the same name the `mode: return` download would have used for that format
(the request's `filename` option + the format's extension); on a name
collision within the destination folder, the filename MUST be
disambiguated using `OCP\Files\Folder::getNonExistingName()` (Nextcloud's
own `name (2).ext` convention). `targetPath`, if provided, MUST be
rejected with HTTP 400 if it is not a relative path (no leading `/`),
contains a `..` path segment, or contains characters outside
`[A-Za-z0-9 _.-]` in any path segment — validated before any folder is
created or file written.

#### Scenario: Default target path uses the template's namespace

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN a template with `namespace: "procest"` and no `options.output.targetPath`
- WHEN a document is generated with `options.output.mode: "files"`
- THEN the file is stored under `Filinq/procest/` in the requesting user's Files
- @e2e tests/e2e/spec-coverage/document-output-destinations.spec.ts

#### Scenario: A second generation with the same filename is deduped, not overwritten

- GIVEN a file `beschikking.pdf` already exists at the destination folder
- WHEN a second document is generated with the same `filename` and destination
- THEN the new file is stored as `beschikking (2).pdf`
- AND the original `beschikking.pdf` is untouched
- @e2e exclude dedupe-suffix pin; covered by PHPUnit (tests/unit/Service/DocumentStorageServiceTest.php::testDedupesFilenameOnCollision)

#### Scenario: A path-traversal targetPath is rejected

- GIVEN `options.output.targetPath = "../../etc"`
- WHEN a generate request is made with `options.output.mode: "files"`
- THEN the response is HTTP 400
- AND no folder is created and no file is written
- @e2e exclude security-boundary pin; covered by PHPUnit (tests/unit/Service/DocumentStorageServiceTest.php::testRejectsPathTraversalTargetPath, ::testRejectsAbsoluteTargetPath, ::testRejectsDisallowedCharset)

### Requirement: storage failure handling is mode-dependent; fail-open only for "both" (REQ-DDOB-003)

A `targetPath` validation failure MUST be a hard HTTP 400 in every mode,
including `both`. A storage **execution** failure (the destination folder
or file could not be written — quota, permissions, or any other Files-layer
error, after `targetPath` validation already passed) MUST cause the whole
request to fail (a 507-class JSON error) when `options.output.mode` is
`files`. When `options.output.mode` is `both`, a storage execution failure
MUST NOT fail the request — generation MUST succeed as if `mode: return`
had been requested, and the response MUST include a `warnings` entry
describing the storage failure.

#### Scenario: A storage execution failure in "files" mode fails the request

- GIVEN the destination folder cannot be written to (e.g., quota exceeded)
- WHEN a generate request is made with `options.output.mode: "files"`
- THEN the response is a 507-class JSON error and no binary is generated for the caller
- @e2e exclude fault-injection (storage backend failure) is not browser-drivable — covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testFilesModeStorageFailureIsHardFailure)

#### Scenario: A storage execution failure in "both" mode still returns the binary

- GIVEN the destination folder cannot be written to (e.g., quota exceeded)
- WHEN a generate request is made with `options.output.mode: "both"`
- THEN the response is the binary download that `mode: return` would have produced
- AND the response's `warnings` includes an entry describing the storage failure
- AND no `X-Docudesk-File-Id` header is present
- @e2e exclude fault-injection; covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testBothModeStorageFailureFailsOpenToReturn)

### Requirement: generatedDocument audit trail records the stored file (REQ-DDOB-004)

`DocumentService::logGeneratedDocument()` MUST record `fileId` and
`filePath` on the `generatedDocument` audit object whenever the document
was stored to Files (`mode: files` or `mode: both` with a successful
store), and MUST record them as `null` otherwise. `filinq_register.json`'s
`generatedDocument` schema MUST declare matching optional, nullable
`fileId`/`filePath` properties.

#### Scenario: A stored document's audit row references the file

- GIVEN a document generated with `options.output.mode: "files"` succeeds
- WHEN the `generatedDocument` audit object is inspected
- THEN it has `fileId` and `filePath` matching the stored file
- @e2e exclude audit-record assertion; covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testLogsFileIdAndPathWhenStored)

### Requirement: async bulk generation requires output.mode "files" (REQ-DDOB-005)

`DocumentService::generateBulk()` MUST reject (HTTP 400) any request for
more than the synchronous batch limit (10 objects) whose
`options.output.mode` is not exactly `files` — this includes `options.output`
omitted, `mode: return`, and `mode: both`. The rejection MUST occur before
any background job is dispatched and MUST include an actionable message
naming the required fix (`options.output.mode: "files"`).

#### Scenario: A large bulk request without output.mode=files is rejected

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN a `generate/bulk` request for 12 objects with no `options.output`
- WHEN the request is processed
- THEN the response is HTTP 400 with a message instructing the caller to set `options.output.mode` to `"files"`
- AND no `BatchDocumentJob` is dispatched
- @e2e tests/e2e/spec-coverage/document-output-destinations.spec.ts

#### Scenario: A large bulk request with output.mode=both is rejected

- GIVEN a `generate/bulk` request for 12 objects with `options.output = {mode: "both"}`
- WHEN the request is processed
- THEN the response is HTTP 400
- AND no `BatchDocumentJob` is dispatched
- @e2e exclude guardrail boundary; covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testAsyncBulkRejectsBothMode)

### Requirement: async bulk stores per-object output under a per-job folder (REQ-DDOB-006)

`BatchDocumentJob` MUST store each object's generated document to the
initiating user's Files when a `generate/bulk` request for more than the
synchronous batch limit is accepted (`options.output.mode: "files"`), using
the `userId` captured in `options` at dispatch time (the same value
already used for the job-status authorization check), under
`<targetPath>/<jobId>/`, where `<targetPath>` is the request's
`options.output.targetPath` if provided, else the same
`Filinq/<template namespace>/` default single-generate uses. Each
per-object entry in the job's `results` array MUST gain `fileId` and
`path` on success; `GET /api/documents/jobs/{jobId}` MUST surface them
unchanged as part of the existing `results` array.

#### Scenario: A 12-object async job stores all outputs under one per-job folder

@e2e exclude background job or trigger: it runs server-side on a schedule or an event, with no page to drive

- GIVEN a `generate/bulk` request for 12 objects with `options.output = {mode: "files"}` is accepted and its job is executed
- WHEN `GET /api/documents/jobs/{jobId}` is polled after completion
- THEN each of the 12 `results` entries with `status: "success"` has a `fileId` and `path`
- AND all 12 paths share the same `<targetPath>/<jobId>/` parent folder
- @e2e tests/e2e/spec-coverage/document-output-destinations.spec.ts

### Requirement: sync bulk (≤10 objects) honours output.mode per object (REQ-DDOB-007)

`DocumentService::generateBulkSync()` MUST honour `options.output.mode` for
every object exactly as single-generate does: `return` (default) keeps
today's inline `content` per result; `files` stores each object's output
(using the single-generate default `targetPath` convention, not the
per-job subfolder convention) and returns `{fileId, path, name, size}`
inline instead of `content`; `both` returns both `content` and the stored
file's refs inline.

#### Scenario: A 5-object sync bulk request with mode files returns refs, not content

- GIVEN a `generate/bulk` request for 5 objects with `options.output = {mode: "files"}`
- WHEN the request is processed synchronously
- THEN each of the 5 result entries has `fileId`, `path`, `name`, `size` and no `content` key
- AND 5 files exist in the requesting user's Files
- @e2e exclude sync-path assertion; covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testSyncBulkFilesModeReturnsRefsNotContent)

### Requirement: correspondence generation is out of scope for options.output (REQ-DDOB-008)

`CorrespondenceService`/`CorrespondenceController` MUST NOT be modified by
this change. This is an explicit scope exclusion: `CorrespondenceService`
does not depend on or share code with `DocumentService`, so extending it
would mean re-implementing this entire change against a second,
independent implementation rather than reusing shared plumbing.

#### Scenario: Correspondence generation behaviour is unchanged

- GIVEN `POST /apps/filinq/api/correspondence/generate` is called with any request body
- WHEN the request is processed
- THEN behaviour is identical to before this change (no `options.output` support exists on this endpoint)
- @e2e exclude scope-exclusion pin, not a behaviour to browser-test; covered by code review confirming no changes to CorrespondenceService/CorrespondenceController

### Requirement: A merge preview names the fields a template fills

filinq SHALL offer a merge preview of a template for given data references. It SHALL return the rendered HTML, the warnings, and the template's merge fields. Each field SHALL carry its path, its label, its source, its value, and whether it is filled. The preview SHALL also say whether every field is filled. The merge preview SHALL NOT store a document or write an audit entry.

#### Scenario: every field is filled
<!-- @e2e exclude covered by tests/unit/Service/TemplateMergeFieldServiceTest.php::testEveryFieldFilled (phpunit) — the merge preview is computed by a service from the template and data, and the screens only list its answer; the test asserts both fields are returned filled with their values and complete is true -->
- GIVEN a template that prints `{{ aanhef }}` and `{{ client.address }}`, and data that holds both
- WHEN a caller asks for its merge preview
- THEN both fields are returned as filled with their values, and the preview reports that all fields are filled

#### Scenario: a field stays empty
<!-- @e2e exclude covered by tests/unit/Service/TemplateMergeFieldServiceTest.php::testAMissingFieldIsNotFilled and tests/unit/Service/TemplateMergeFieldServiceTest.php::testAnEmptyFieldIsNamed (phpunit) — the merge preview is computed by a service from the template and data, and the screens only list its answer; the tests assert a field the data lacks, or holds empty, is returned as not filled and complete is false; both go red when every field counts as filled -->
- GIVEN the same template and data without `client.address`
- WHEN a caller asks for its merge preview
- THEN `client.address` is returned as not filled, and the preview reports that not all fields are filled

#### Scenario: a template names its fields
<!-- @e2e exclude covered by tests/unit/Service/TemplateMergeFieldServiceTest.php::testDeclaredFieldsCarryTheirLabels (phpunit) — the merge preview is computed by a service from the template and data, and the screens only list its answer; the test asserts the declared label and source come back, in the declared order, with undeclared fields after them -->
- GIVEN a template whose `mergeFields` declares `{path: "aanhef", label: "Aanhef", source: "op basis van het opgegeven geslacht"}`
- WHEN a caller asks for its merge preview
- THEN that field is returned with the label "Aanhef" and that source, in the declared order

#### Scenario: only printed variables are fields
<!-- @e2e exclude covered by tests/unit/Service/TemplateMergeFieldServiceTest.php::testOnlyPrintedVariablesAreFields (phpunit) — the merge preview is computed by a service from the template and data, and the screens only list its answer; the test asserts the printed paths are fields in order and the filter, the loop variable and the set variable are not -->
- GIVEN a template that uses `{{ title|upper }}`, `{{ chart(data) }}` and `{% for row in rows %}{{ row.name }}{% endfor %}`
- WHEN its merge fields are extracted
- THEN `title` is a field, and neither the filter, the function nor the loop variable is

### Requirement: The owner marks a due document reviewed (REQ-SCR-014)

A document due for review MUST offer a reviewed action to its owner. Marking it reviewed MUST record who reviewed it and when, take it off the due list, and set the next review date from its review interval.

Rows: `wk-review-due` (filinq matrix)

#### Scenario: A beleidsregel is reviewed

@e2e tests/e2e/workflows/documents-from-a-template.spec.ts
- GIVEN a beleidsregel due for review with an interval of twelve months
- WHEN its owner marks it reviewed on 1 March
- THEN it leaves the due list
- AND its next review date is 1 March next year
- @e2e tests/e2e/workflows/documents-from-a-template.spec.ts

### Requirement: Office templates produce HTML output via LibreOffice DOCX→HTML (REQ-DDMFO-007)

The generation path MUST accept `html` for `office` templates, produced from
the filled DOCX by the shared local LibreOffice DOCX→HTML converter, which
MUST reuse the cascade's soffice lock, temp-dir hygiene and timeouts (one
soffice invocation pattern in the app). Office `html` MUST be gated on
LibreOffice availability in the matrix; without it a forced office `html`
generation MUST fail with HTTP 503 and the matrix reason. `twig` `html`
output MUST stay the existing render passthrough.

#### Scenario: Office template delivers HTML via DOCX→HTML

- GIVEN a seeded office template on an instance with a working LibreOffice backend
- WHEN `POST /api/documents/generate` is called for that template with format `html`
- THEN the output is HTML derived from the filled DOCX and contains the resolved data
<!-- @e2e exclude covered by tests/unit/Service/OfficeTemplate/OfficeTemplateOutputScenariosTest.php::testHtmlIsDerivedFromTheFilledDocxWithTheResolvedData (phpunit) — the test asserts the DOCX handed to the docx to html conversion already holds the resolved data and the conversion output is returned -->

#### Scenario: Office html fails 503 when LibreOffice is unavailable

- GIVEN a seeded office template on an instance without a working LibreOffice backend
- WHEN an `html` generation is forced for that template
- THEN the request fails HTTP 503 with the same reason the matrix reports and no other-format file is produced
- @e2e exclude requires an instance-level LibreOffice teardown — covered by PHPUnit (tests/unit/Service/DocumentServiceTest.php::testOfficeHtmlRequiresLibreOffice)

#### Scenario: Office template delivers its filled source as editable DOCX

- GIVEN a seeded office template and a generation with format `docx`
- WHEN the output is downloaded and opened
- THEN it is the filled DOCX (merge tags replaced with resolved data) and is editable
<!-- @e2e exclude covered by tests/unit/Service/OfficeTemplate/OfficeTemplateRendererTest.php::testDocxIsTheFilledSourceWithItsFragments (phpunit) — the test asserts the DOCX output is the filled source with the tags replaced by the resolved data and no conversion runs -->

#### Scenario: Template matrix reflects the template type

- GIVEN an office template on an instance with a working LibreOffice backend
- WHEN `GET /api/templates/{id}/formats` is fetched
- THEN `docx` is offered as the editable passthrough format, `html` is offered (produced via DOCX→HTML), and `pdf`/`odf` are offered
- @e2e exclude a server-side capability answer; covered by PHPUnit `MultiFormatOfficeOutputTest::testTheMatrixOffersEveryFormatForAnOfficeTemplateWithLibreOffice` (docx, html, pdf and odf offered) and `::testTheMatrixGatesOfficeHtmlOnLibreOffice`

#### Scenario: Office html is LibreOffice-gated in the matrix

- GIVEN an office template on an instance without a working LibreOffice backend
- WHEN `GET /api/templates/{id}/formats` is fetched
- THEN `html`, `docx`, and `odf` are reported unavailable with a reason and only `pdf` is available
- @e2e exclude requires an instance-level LibreOffice teardown — covered by PHPUnit (tests/unit/Service/FormatMatrixServiceTest.php::testOfficeHtmlGatedOnLibreOffice)

#### Scenario: The converter command
- GIVEN the shared converter
- WHEN it converts a filled DOCX to HTML
- THEN it runs `soffice --headless --convert-to html` under the cascade's serialization lock
- @e2e exclude converter wiring; covered by PHPUnit (tests/unit/Service/MultiFormatOfficeOutputTest.php::testTheMatrixGatesOfficeHtmlOnLibreOffice, tests/unit/Service/Conversion/HtmlToOfficeConverterTest.php::testWithoutLibreOfficeItIsA503WithTheMatrixReasonAndSofficeNeverRuns)

### Requirement: A render names its engine (REQ-TEV-001)

`DocumentService::generateDocument()` SHALL read `options.engine`. Absent or
`filinq`, it SHALL render as it does without the option. `vendor:<sourceSlug>`
SHALL render through the integriq document generation source of that slug.
Any other value SHALL be refused with HTTP 400 naming the value.

#### Scenario: no engine renders as before

<!-- @e2e exclude covered by tests/unit/Service/DocumentServiceVendorEngineTest.php::testWithoutAnEngineFilinqRenders (phpunit) — a service rule with no rendered surface; the test asserts a generation without options.engine (or with engine filinq) renders with filinq's own renderer, never calls the vendor and logs it as generated -->
- **GIVEN** a published template
- **WHEN** a document is generated without `options.engine`
- **THEN** filinq renders it with its own engine, exactly as before

#### Scenario: an unknown engine is refused
- **WHEN** a document is generated with `options.engine` `docmosis`
- **THEN** the call is refused with 400 naming `docmosis`
- @e2e exclude refusal path; covered by PHPUnit

### Requirement: A vendor render goes to integriq and never falls back (REQ-TEV-002)

A `vendor:<sourceSlug>` render SHALL dispatch integriq's
`DocumentRenderRequestedEvent` for that source with the template's
`vendorTemplateId`, the merge data, the acting user and `requestedByApp`
`filinq`, and SHALL record a `generatedDocument` in state `pending` carrying
the job id integriq answered. When integriq is not installed, the slug names
no source, the template has no `vendorTemplateId`, or the event comes back
refused or unanswered, the render SHALL be refused with a message naming the
source. A vendor render SHALL NOT fall back to filinq's own engine.

#### Scenario: a render reaches SmartDocuments
- **GIVEN** an active integriq source `smartdocuments` and a template with a `vendorTemplateId`
- **WHEN** a document is generated with engine `vendor:smartdocuments`
- **THEN** integriq receives the render request and a `pending` entry holds its job id
- @e2e exclude cross-app typed events; covered by PHPUnit with a stubbed event answer

#### Scenario: integriq refuses

<!-- @e2e exclude covered by tests/unit/Service/Vendor/VendorRenderServiceTest.php::testARefusalRefusesTheCallNamingTheSource (phpunit) — a service rule with no rendered surface; the test asserts a refusal from the source is raised as a 502 naming the source and its reason and that nothing is logged as generated -->
- **GIVEN** integriq answers the request with a refusal
- **WHEN** the render runs
- **THEN** the call is refused naming the source, and nothing is rendered by filinq's engine

### Requirement: The vendor's file is stored like a filinq render (REQ-TEV-003)

On integriq's `DocumentRenderedEvent` for a job filinq requested, filinq
SHALL store the vendor's file where it stores its own output for that
request and mark the `generatedDocument` `generated`, or `failed` with the
vendor's error.

#### Scenario: a rendered job becomes the document
- **GIVEN** a `pending` entry for job J
- **WHEN** integriq dispatches `DocumentRenderedEvent` for J with a file
- **THEN** the file is stored and the entry is `generated` with its file id
- @e2e exclude cross-app typed events; covered by PHPUnit

### Requirement: The engines an instance offers are listed (REQ-TEV-004)

`GET /api/templates/engines` SHALL answer `filinq` and one `vendor:<slug>`
per active integriq document generation source, with its display name; with
integriq absent it SHALL answer `filinq` alone.

#### Scenario: without integriq only filinq is offered
- **GIVEN** integriq is not installed
- **WHEN** the engines are listed
- **THEN** the answer is `filinq` alone
- @e2e exclude depends on app presence; covered by PHPUnit
