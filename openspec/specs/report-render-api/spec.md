# report-render-api Specification

## Purpose
Provides a stable, slug-addressed render contract that other Conduction apps call to turn an ad-hoc data payload into a stored, school-styled PDF without needing to know filinq's internal template UUIDs, registers, or schemas.

## Requirements

### Requirement: Shared-secret authentication (REQ-RRA-00)

**Priority:** MUST

Both render endpoints SHALL authenticate the caller via a static bearer token compared against an admin-configured shared secret, since the caller is another app (a server-to-server call), not an interactive Nextcloud session.

#### Scenario: Missing or mismatched token is rejected

<!-- @e2e exclude covered by tests/unit/Controller/ReportRenderControllerTest.php::testRenderRejectsInvalidToken + ::testRenderRejectsAMissingToken (phpunit) — a server-to-server bearer check with no rendered surface; the tests assert 401 for a wrong token, no header, an empty bearer and a non-bearer header, and that the render service is never called -->

- **WHEN** a request omits the `Authorization: Bearer` header, or the token does not match the configured `filinq.report_render_api_token`
- **THEN** the response status is 401

#### Scenario: No token configured refuses every call

<!-- @e2e exclude covered by tests/unit/Controller/ReportRenderControllerTest.php::testRenderRejectsWhenNoTokenConfigured (phpunit) — the tests assert 401 and no render call when the configured token is empty (fails closed) -->

- **WHEN** `filinq.report_render_api_token` is unset or empty
- **THEN** every request is rejected with 401 (the endpoint fails closed, never open, when unconfigured)

### Requirement: Single-document render by template slug (REQ-RRA-01)

**Priority:** MUST

`POST /api/v1/documents/render` SHALL resolve a template by `templateSlug` (optionally scoped by `tenantId`), render it against the request's ad-hoc `data` payload through the existing huisstijl/PDF pipeline, store the result, and return a JSON reference to it.

#### Scenario: Render with a tenant-specific template

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testResolveReturnsTenantSpecificMatch (phpunit) — template resolution behind the API route; the test asserts the tenant-specific template is returned with a single lookup -->

- **WHEN** `POST /api/v1/documents/render` is called with `{templateSlug: "report-card", tenantId: "school-a", data: {...}}` and a template with that slug and tenant exists
- **THEN** that tenant-specific template is used for rendering

#### Scenario: Render falls back to the namespace-wide default

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testResolveFallsBackToNamespaceDefault (phpunit) — the test asserts that with no tenant match the namespace-wide template (no tenantId) is returned -->

- **WHEN** the request names a `tenantId` for which no tenant-specific template exists with the given slug
- **THEN** the namespace-wide template carrying that slug (no `tenantId`) is used instead

#### Scenario: Unknown slug returns 404

<!-- @e2e exclude covered by tests/unit/Controller/ReportRenderControllerTest.php::testRenderPropagates404FromService + tests/unit/Service/TemplateSlugResolverTest.php::testResolveThrows404WhenNothingMatches (phpunit) — the tests assert the resolver throws code 404 when nothing matches and the controller answers 404 with a JSON error naming the slug -->

- **WHEN** no template exists with the given `templateSlug` in any resolution order
- **THEN** the response status is 404 with a JSON error body

#### Scenario: Successful render returns a document reference

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderReturnsDocumentRef + tests/unit/Controller/ReportRenderControllerTest.php::testRenderReturnsDocumentRefOnSuccess (phpunit) — the tests assert the stored file id comes back as documentRef with templateSlug and an ISO-8601 renderedAt, and the controller answers 200 with that body -->

- **WHEN** rendering succeeds
- **THEN** the response status is 200 with body `{documentRef, templateSlug, renderedAt}`
- **AND** `documentRef` identifies a stored, retrievable document

#### Scenario: Missing templateSlug is rejected

<!-- @e2e exclude covered by tests/unit/Controller/ReportRenderControllerTest.php::testRenderRejectsMissingTemplateSlug (phpunit) — the test asserts 400 and an error naming templateSlug -->

- **WHEN** the request body omits `templateSlug`
- **THEN** the response status is 400 with a JSON error naming the missing field

#### Scenario: No storage user available is rejected

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderThrowsWhenNoStorageUserAvailable (phpunit) — the test asserts code 400, a message naming filinq.report_render_storage_user and that nothing is stored -->

- **WHEN** no `filinq.report_render_storage_user` is configured
- **THEN** the response status is 400 with a JSON error naming the missing setting

#### Scenario: The request does not choose the storage user

<!-- @e2e exclude covered by tests/unit/Controller/ReportRenderControllerTest.php::testARequestNamingAStorageUserIsRefused + tests/unit/Service/ReportRenderServiceTest.php::testRenderFallsBackToConfiguredStorageUser (phpunit) — the tests assert 400 with no render for userId at the top level or in options on both endpoints, and that output is stored for the configured storage user -->

- **WHEN** the request carries `userId`, at the top level or inside `options`
- **THEN** the response status is 400 and nothing is rendered or stored
- **AND** output is only ever stored for `filinq.report_render_storage_user`

### Requirement: Print-quality output option (REQ-RRA-02)

**Priority:** MUST

The render endpoint SHALL accept an `outputQuality` option (`screen` default, `print`) that, when `print`, produces archival/print-shop-grade PDF output instead of the default screen-quality render.

#### Scenario: Default quality is screen

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderReturnsDocumentRef (phpunit) — the test asserts that without outputQuality the PDF/A-3 converter is never called and the screen render bytes are stored -->

- **WHEN** `outputQuality` is omitted
- **THEN** the document is rendered at the existing default screen quality

#### Scenario: Print quality routes through PDF/A-3 conversion

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderWithPrintQualityUsesPdfa3Conversion (phpunit) — the test asserts print quality calls the PDF/A-3 converter, skips the screen output and stores the converted bytes under the returned reference -->

- **WHEN** `outputQuality: "print"` is set
- **THEN** the rendered PDF is converted to PDF/A-3 archival quality before being stored
- **AND** the stored document reference reflects the converted (not the pre-conversion) file

### Requirement: Batch render and ZIP (REQ-RRA-03)

**Priority:** MUST

`POST /api/v1/documents/render/batch` SHALL render a list of data payloads against one shared `templateSlug`, package the resulting documents into a single ZIP archive, store it, and return a reference to the archive.

#### Scenario: Batch render produces one ZIP

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderBatchStoresOneZipWithOnePdfPerRenderedItem + tests/unit/Controller/ReportRenderControllerTest.php::testRenderBatchReturnsDocumentRefAndCount (phpunit) — the tests open the stored ZIP and assert one PDF per item, documentRef of the ZIP and the count -->

- **WHEN** `POST /api/v1/documents/render/batch` is called with `{templateSlug: "report-card", tenantId: "school-a", items: [{data:{...}}, {data:{...}}]}`
- **THEN** each item is rendered independently against the resolved template
- **AND** all rendered documents are packaged into one ZIP archive
- **AND** the response is `{documentRef, count: 2}` where `documentRef` identifies the ZIP

#### Scenario: One item's render failure does not abort the batch

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderBatchContinuesAfterOneItemFails + ::testRenderBatchStoresOneZipWithOnePdfPerRenderedItem (phpunit) — the tests assert the other items are rendered into the ZIP and failures carries the failed index and its error message -->

- **WHEN** one item in `items` fails to render (e.g. malformed data)
- **THEN** the remaining items are still rendered and included in the ZIP
- **AND** the response includes the failed item's index and error message alongside `documentRef`

#### Scenario: Empty items array is rejected

<!-- @e2e exclude covered by tests/unit/Service/ReportRenderServiceTest.php::testRenderBatchRejectsEmptyItems + tests/unit/Controller/ReportRenderControllerTest.php::testRenderBatchRejectsEmptyItems (phpunit) — the tests assert code 400 before any template lookup -->

- **WHEN** `items` is missing or empty
- **THEN** the response status is 400 with a JSON error

### Requirement: The caller can ask for the PDF itself (REQ-RRA-04)

**Priority:** MUST

`POST /api/v1/documents/render` SHALL, when the request carries `output: "pdf"` at the top level
or in `options`, add the rendered PDF as base64 `content` to its JSON answer. The document SHALL
still be stored and `documentRef`, `templateSlug` and `renderedAt` returned as REQ-RRA-01 says.
Without `output: "pdf"` the answer SHALL NOT carry `content`.

#### Scenario: A caller asks for the PDF itself
- **WHEN** `POST /api/v1/documents/render` is called with `{templateSlug: "results-overview", output: "pdf", data: {...}}`
- **THEN** the response status is 200 with `{documentRef, templateSlug, renderedAt, content}`
- **AND** `content` base64-decodes to the PDF that was stored
- @e2e exclude Server-to-server contract read by learniq's RecordPdf; covered by PHPUnit `ReportRenderServiceTest::testAskingForThePdfAddsItAsBase64Content` and `ReportRenderControllerTest::testAskingForThePdfForwardsTheOutputOption`

#### Scenario: A caller that does not ask gets the reference only
- **WHEN** the request carries no `output`, or another value than `"pdf"`
- **THEN** the answer has no `content` key
- @e2e exclude Server-to-server contract; covered by PHPUnit `ReportRenderServiceTest::testWithoutAskingTheAnswerHasNoContent`

### Requirement: Default templates for the portal documents (REQ-RRA-05)

**Priority:** SHOULD

filinq's demo register SHALL carry a namespace-wide default template (namespace `learniq`, no
`tenantId`) for each document the learner portal renders through the render endpoint:
`proof-of-enrolment`, `results-overview` and `permission-answer`. Each SHALL show every field its
caller sends and SHALL leave out the label of an optional field that is empty.

#### Scenario: Each portal document has a default template
- **GIVEN** the demo register is loaded
- **WHEN** learniq renders `proof-of-enrolment`, `results-overview` or `permission-answer` without a school-specific template
- **THEN** the namespace-wide default is used and the document shows the learner's name and the document's own fields
- @e2e exclude Seed data rendered server-side; covered by PHPUnit `PortalDocumentTemplatesSeedTest`
