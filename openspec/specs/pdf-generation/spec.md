---
status: in-progress
---

# PDF Generation

**Status**: in-progress
**OpenSpec changes**:
- [pdfua-accessible-output](../../changes/pdfua-accessible-output/) _(active)_ — adds tagged, accessible PDF output (PDF/UA-1 target): `accessible` option routed through the LibreOffice accessible-export mode with mandatory language/title metadata and honest non-conformance failure on the mPDF path (REQ-DDPUA-001/002) (kind: code)
- [template-charts](../../changes/template-charts/) _(active)_ — extends the Twig sandbox whitelist with exactly three side-effect-bounded visual-content functions `chart`/`data_table`/`nc_image`; all other sandbox guarantees unchanged (REQ-DDTCH-005) (kind: code)

## Purpose

@e2e exclude pure backend PDF rendering service — no dedicated UI surface; behavior verified by PHPUnit and API contract tests

Provides a shared, reusable PDF rendering service that any co-installed Nextcloud app can call. Accepts a Twig template string and data context, renders HTML, converts to PDF via mPDF, and returns the binary content. The service is stateless -- callers provide template content directly. Includes a Twig sandbox with strict security policy and an HTTP API endpoint for PDF generation.

## Requirements

### Requirement: PDF Rendering Service (REQ-PDF-01)

**Priority:** MUST

PdfService accepts a Twig template string and data context, renders HTML via a sandboxed Twig environment, and converts to PDF via mPDF.

#### Scenario: Render PDF from template and data
- GIVEN a valid Twig template `<h1>{{ title }}</h1>` and data `{"title": "Hello"}`
- WHEN `PdfService::renderPdf()` is called
- THEN the HTML is rendered with the data context
- AND mPDF converts it to a PDF
- AND the PDF binary string is returned
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfGenerationScenariosTest.php::testATemplateAndItsDataBecomeAPdf and tests/unit/Service/PdfServiceTest.php::testRenderPdfGeneratesValidPdf)

#### Scenario: Static HTML template without data
- GIVEN a template with no Twig variables: `<h1>Static Report</h1>`
- AND an empty data context
- WHEN renderPdf() is called
- THEN a valid PDF is generated with the static HTML
- AND no errors occur from the empty data
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testAStaticTemplateRendersUnchangedWithoutData and tests/unit/Service/PdfServiceTest.php::testRenderPdfWithEmptyTemplate)

#### Scenario: Invalid Twig syntax
- GIVEN a template with broken syntax: `<h1>{{ unclosed`
- WHEN renderPdf() is called
- THEN an Exception is thrown with a descriptive parse error message
- AND the error message includes "Template rendering failed"
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testBrokenTwigSyntaxIsReportedAsATemplateError and tests/unit/Service/PdfServiceTest.php::testRenderPdfThrowsOnRendererFailure)

#### Scenario: Service is injectable via DI
- GIVEN any Nextcloud app has Filinq as a dependency
- WHEN the app resolves `OCA\Filinq\Service\PdfService::class` from the container
- THEN the PdfService instance is provided
- AND the app can generate PDFs without own mPDF/Twig integration

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-001 | `PdfService::renderPdf()` renders Twig, converts to PDF, returns binary | MUST | Implemented |
| PDF-002 | Service is stateless -- no template lookup or storage | MUST | Implemented |
| PDF-003 | Injectable via DI container | MUST | Implemented |
| PDF-004 | Empty data with static HTML produces valid PDF | MUST | Implemented |
| PDF-005 | Invalid Twig syntax throws Exception with descriptive message | MUST | Implemented |

### Requirement: Page Configuration Options (REQ-PDF-02)

**Priority:** MUST

PDF output can be configured with page format, orientation, margins, and document title metadata.

#### Scenario: A4 portrait with default margins
- GIVEN no options are specified (empty array)
- WHEN renderPdf() is called
- THEN the output is A4 portrait with 15mm margins on all sides
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfServiceTest.php::testThePageSetupDefaultsAndOverrides and ::testPageMarginsDefaultToFifteenMillimetres)

#### Scenario: Landscape A3 with custom margins
- GIVEN options: `{"format": "A3", "orientation": "L", "margin": {"top": 20, "right": 10, "bottom": 20, "left": 10}}`
- WHEN renderPdf() is called
- THEN the PDF is A3 landscape with the specified margins
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfServiceTest.php::testThePageSetupDefaultsAndOverrides)

#### Scenario: PDF title metadata
- GIVEN options: `{"title": "Annual Report 2024"}`
- WHEN renderPdf() is called
- THEN the PDF document title metadata is set to "Annual Report 2024"
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfServiceTest.php::testCreateMpdfInstanceSetsTitleAndPdfaAuthorship)

#### Scenario: Letter format
- GIVEN options: `{"format": "Letter"}`
- WHEN renderPdf() is called
- THEN the PDF uses US Letter page size
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfServiceTest.php::testTheLetterFormatGivesAUsLetterPage)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-010 | `format` option: A4 (default), A3, Letter, Legal | MUST | Implemented |
| PDF-011 | `orientation` option: P (portrait, default) or L (landscape) | MUST | Implemented |
| PDF-012 | `margin` option: top/right/bottom/left in mm, default 15mm all | MUST | Implemented |
| PDF-013 | `title` option: PDF document title metadata | MUST | Implemented |
| PDF-014 | Empty options = A4 portrait with 15mm margins | MUST | Implemented |

### Requirement: Twig Sandbox Security Policy (REQ-PDF-03)

**Priority:** MUST

Twig templates are rendered in a sandboxed environment with strict security policy to prevent template injection attacks.

#### Scenario: Allowed filter usage
- GIVEN a template using `{{ name | upper }}`
- WHEN the template is rendered
- THEN the filter is applied successfully (SandboxExtension allows it)
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testAnAllowedFilterIsApplied)

#### Scenario: Forbidden function blocked
- GIVEN a template containing `{{ system('ls') }}`
- WHEN renderTemplate() is called
- THEN the Twig sandbox throws a SecurityError
- AND PDF generation fails with a descriptive error
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testAShellFunctionIsRefused)

#### Scenario: Object method call blocked
- GIVEN a template trying `{{ user.getPassword() }}`
- WHEN renderTemplate() is called
- THEN the sandbox blocks the method call (zero allowed methods/properties)
- AND only array access is permitted
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testObjectMethodCallsStillRefused)

#### Scenario: Conditional and loop rendering
- GIVEN a template with `{% if items %}{% for item in items %}{{ item }}{% endfor %}{% endif %}`
- WHEN rendered with `{"items": ["a", "b", "c"]}`
- THEN the output contains "abc"
- AND the if/for tags are in the allowed tags list
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfGenerationScenariosTest.php::testAnIfAroundAForRendersEveryItem)

#### Scenario: Complete allowed filter list
- GIVEN the sandbox security policy
- WHEN the allowed filters are inspected
- THEN the following 23 filters are permitted: escape, e, upper, lower, trim, nl2br, date, number_format, join, split, first, last, length, default, raw, sort, reverse, keys, values, merge, slice, batch, column, round, abs
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testTheSandboxAllowsExactlyTheListedFilters)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-020 | Twig uses SandboxExtension with strict SecurityPolicy | MUST | Implemented |
| PDF-021 | 23 allowed filters including escape, date, number_format | MUST | Implemented |
| PDF-022 | 5 allowed functions: range, cycle, date, max, min | MUST | Implemented |
| PDF-023 | 10 allowed tags: if, for, set, block, extends, include, macro, spaceless, apply, autoescape | MUST | Implemented |
| PDF-024 | Zero allowed methods and properties on objects | MUST | Implemented |
| PDF-025 | Forbidden functions (system, exec, etc.) blocked by sandbox | MUST | Implemented |

### Requirement: mPDF Temp Directory Management (REQ-PDF-04)

**Priority:** MUST

mPDF requires a writable temp directory, which is created and configured automatically.

#### Scenario: Temp directory creation
- GIVEN `/tmp/mpdf` does not exist
- WHEN the first PDF generation occurs
- THEN the directory is created with permissions 0777
- AND mPDF uses it as its tempDir
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfServiceTest.php::testAMissingTempDirectoryIsCreated)

#### Scenario: Temp directory already exists
- GIVEN `/tmp/mpdf` already exists
- WHEN a PDF is generated
- THEN the permissions are set to 0777 (ensured)
- AND mPDF proceeds without error
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfServiceTest.php::testAnExistingTempDirectoryGetsItsPermissionsBack)

#### Scenario: mPDF generation failure
- GIVEN mPDF throws an MpdfException during PDF generation
- WHEN the error is caught
- THEN the error is logged with "mPDF generation failed" message
- AND an Exception with code 500 is thrown to the caller
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/PdfGenerationScenariosTest.php::testAnMpdfFailureDuringGenerationIsLoggedAndA500)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-030 | Temp directory at `/tmp/mpdf` with 0777 permissions | MUST | Implemented |
| PDF-031 | Temp directory created if not exists | MUST | Implemented |
| PDF-032 | MpdfException caught, logged, and re-thrown as Exception with code 500 | MUST | Implemented |

### Requirement: PDF Rendering API Endpoint (REQ-PDF-05)

**Priority:** MUST

An HTTP endpoint allows authenticated users to generate PDFs on demand.

#### Scenario: API render with template and data
- GIVEN an authenticated user
- WHEN POST /api/pdf/render is called with `{"template": "<h1>{{ title }}</h1>", "data": {"title": "Hello"}, "filename": "report.pdf"}`
- THEN the response is a PDF download with filename "report.pdf"
- AND the content type is "application/pdf"
- @e2e exclude an HTTP endpoint with no screen of its own; covered by PHPUnit (tests/unit/Controller/PdfControllerRenderTraceTest.php::testRequestReachesTheServiceAndDownloads)

#### Scenario: Missing template field
- GIVEN an authenticated user
- WHEN POST /api/pdf/render is called with `{"data": {"title": "Hello"}}`
- THEN a 400 JSONResponse is returned with "Template content is required"
- @e2e exclude an HTTP endpoint with no screen of its own; covered by PHPUnit (tests/unit/Controller/PdfControllerRenderTraceTest.php::testAMissingTemplateFieldAnswers400)

#### Scenario: Default filename
- GIVEN no filename is specified in the request
- WHEN POST /api/pdf/render is called
- THEN the default filename "document.pdf" is used
- @e2e exclude an HTTP endpoint with no screen of its own; covered by PHPUnit (tests/unit/Controller/PdfControllerRenderTraceTest.php::testNonArrayDataAndOptionsAreEmptiedAndFilenameDefaults)

#### Scenario: Custom page options via API
- GIVEN options: `{"format": "A3", "orientation": "L"}`
- WHEN POST /api/pdf/render is called with these options
- THEN the generated PDF uses A3 landscape format
- @e2e exclude an HTTP endpoint with no screen of its own; covered by PHPUnit (tests/unit/Controller/PdfControllerRenderTraceTest.php::testThePageOptionsOfTheRequestReachTheService)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-040 | `POST /api/pdf/render` authenticated endpoint | MUST | Implemented |
| PDF-041 | Accepts: template (required), data (optional), options (optional), filename (optional) | MUST | Implemented |
| PDF-042 | Returns DataDownloadResponse with PDF binary and application/pdf MIME | MUST | Implemented |
| PDF-043 | Returns 400 if template field is missing or empty | MUST | Implemented |

### Requirement: Dependencies (REQ-PDF-06)

**Priority:** MUST

PdfService requires mPDF and Twig libraries at specific minimum versions.

#### Scenario: mPDF dependency
- GIVEN Filinq's composer.json
- WHEN dependencies are inspected
- THEN `mpdf/mpdf: ^8.2` is declared

#### Scenario: Twig dependency
- GIVEN Filinq's composer.json
- WHEN dependencies are inspected
- THEN `twig/twig: ^3.18` is declared

#### Scenario: TemplateRenderer separation
- GIVEN PdfService and TemplateRenderer are separate classes
- WHEN PdfService needs to render a template
- THEN it delegates to TemplateRenderer::renderTemplate()
- AND separation of concerns is maintained

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-050 | `mpdf/mpdf: ^8.2` in composer.json | MUST | Implemented |
| PDF-051 | `twig/twig: ^3.18` in composer.json | MUST | Implemented |
| PDF-052 | TemplateRenderer extracted from PdfService for separation of concerns | MUST | Implemented |

### Requirement: Twig Sandbox Configuration Details (REQ-PDF-07)

**Priority:** MUST

The sandbox configuration is centralized in TemplateRenderer with explicit whitelists.

#### Scenario: Sandbox is always enabled
- GIVEN TemplateRenderer creates a Twig Environment
- WHEN the SandboxExtension is added
- THEN it is created with `sandboxed: true` (always enforced)
- AND the sandbox cannot be bypassed

#### Scenario: strict_variables disabled
- GIVEN the Twig Environment is configured
- WHEN `strict_variables` is inspected
- THEN it is set to `false`
- AND undefined variables render as empty (no error thrown)
- @e2e exclude backend PDF rendering with no screen of its own; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testAnUndefinedVariableRendersEmpty)

#### Scenario: ArrayLoader for template content
- GIVEN template content is passed as a string
- WHEN TemplateRenderer processes it
- THEN an ArrayLoader is used with key "document"
- AND the template is rendered via `$twig->render('document', $data)`

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-060 | SandboxExtension created with `sandboxed: true` (always enforced) | MUST | Implemented |
| PDF-061 | `strict_variables: false` -- undefined variables render as empty | MUST | Implemented |
| PDF-062 | ArrayLoader used with template key "document" | MUST | Implemented |

### Requirement: The Twig sandbox whitelists exactly three visual-content functions (REQ-DDTCH-005)

The sandboxed Twig environment MUST extend its allowed-functions whitelist
with exactly `chart`, `data_table`, and `nc_image`, and with nothing else: no
new tags, no new filters, and no relaxation of the existing policy (object
methods and properties remain uncallable; non-whitelisted functions remain
refused with a sandbox security error). The three functions MUST be pure with
respect to the instance, no writes, no network I/O; `nc_image` performs
read-only file access strictly as the generating user (REQ-DDTCH-006). Their
return values are app-generated markup emitted as safe HTML while all
data-derived content inside that markup MUST be escaped by the renderers.
The existing sandbox refusal tests MUST be extended (not replaced) to pin the
new whitelist as exact.

#### Scenario: New functions are callable, everything else still refused

- GIVEN the sandboxed renderer after this change
- WHEN a template calls `chart`, `data_table`, and `nc_image`, and another template calls a non-whitelisted function such as `dump` or attempts an object method call
- THEN the three whitelisted functions execute
- AND the non-whitelisted function and the method access are refused with a Twig sandbox security error, exactly as before this change
- @e2e exclude sandbox-policy pin with no UI surface, covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testWhitelistIsExact and ::testFunctionWhitelistIsPinnedExactly)

#### Scenario: Whitelisted functions cannot write or reach the network

- GIVEN the implementations registered for the three functions
- WHEN their execution paths are exercised in the unit suite
- THEN no code path performs a write operation or an outbound network call
- AND `nc_image` reads only through the generating user's folder
- @e2e exclude purity/static-contract pin; covered by PHPUnit (tests/unit/Service/TemplateRendererTest.php::testVisualFunctionsAreSideEffectBounded and tests/unit/Service/Charts/TemplateImageResolverTest.php)

### Requirement: Accessible output routes through a tagged-capable backend (REQ-DDPUA-001)

The generation pipeline MUST support an `accessible: true` output option for
PDF output. When set, rendering MUST be produced by a backend capable of
tagged PDF: `LibreOfficeHeadlessBackend` MUST gain an accessible-export mode
adding `PDFUACompliance=true` to its `writer_pdf_Export` filter options
(keeping `UseTaggedPDF=true`), selected via the per-call options of
`PdfConversionService::convertToPdf()`. For Twig/HTML templates the rendered
HTML MUST be converted through this LibreOffice accessible mode instead of
mPDF; for office templates the filled DOCX takes the same path. Because mPDF
cannot emit structure tags, the mPDF path MUST NOT be used to satisfy an
`accessible: true` request and MUST NOT silently substitute untagged output:
when no tagged-capable backend is available the request MUST fail with a
structured conversion error carrying the per-backend attempt records. When
both `accessible` and PDF/A are requested the export MUST retain PDF/A
conformance alongside tagging.

#### Scenario: Accessible generation produces a tagged PDF

- GIVEN LibreOffice headless is available
- AND a template rendered with `accessible: true`
- WHEN the PDF is generated
- THEN the output contains a structure tree (`/StructTreeRoot`) and `/MarkInfo` with `/Marked true`
- AND the export used the `PDFUACompliance=true` filter mode
- @e2e exclude needs LibreOffice on the test instance; covered by PHPUnit (tests/unit/Service/Conversion/AccessiblePdfRendererTest.php, tests/unit/Service/Conversion/LibreOfficeTaggedExportTest.php)

#### Scenario: Accessible request fails closed without a tagged-capable backend

- GIVEN LibreOffice headless is unavailable
- WHEN a generation with `accessible: true` is requested
- THEN the request fails with a structured error listing the attempted backends
- AND no untagged PDF is returned for the request
- @e2e exclude backend-outage fault injection is not browser-drivable; covered by PHPUnit (tests/unit/Service/PdfConversionServiceTaggedTest.php)

### Requirement: Accessible output carries mandatory language and title metadata (REQ-DDPUA-002)

Accessible PDF output MUST set the document language (`/Lang`) and the
document title metadata. The language MUST be resolved in this precedence:
an explicit per-call language option, the rendered template's language
variant, then the instance default locale; when no language is resolvable
the `accessible: true` generation MUST fail with a descriptive error rather
than emit output without `/Lang`. The title MUST come from the existing
`title` option or fall back to the template name. Semantic structure present
in the source (heading hierarchy, image alternative text, table headers)
MUST be preserved into the tagged output rather than flattened.

#### Scenario: Language and title are present in accessible output

- GIVEN a Dutch template rendered with `accessible: true` and title "Besluit parkeervergunning"
- WHEN the PDF is generated
- THEN the PDF catalog carries `/Lang` with the Dutch language tag
- AND the document title metadata equals "Besluit parkeervergunning"
- @e2e exclude needs LibreOffice on the test instance; covered by PHPUnit (tests/unit/Service/Conversion/AccessiblePdfRendererTest.php, tests/unit/Service/Conversion/LibreOfficeTaggedExportTest.php)

#### Scenario: Unresolvable language fails the accessible request

- GIVEN a template with no language variant, no explicit language option, and no resolvable instance locale
- WHEN generation with `accessible: true` is requested
- THEN the request fails naming the missing language
- AND no PDF without `/Lang` is produced for the request
- @e2e exclude locale-resolution permutation; covered by PHPUnit (tests/unit/Service/Conversion/AccessiblePdfRendererTest.php)

#### Scenario: Heading structure survives into the tag tree

- GIVEN a template whose content uses h1/h2 headings and an image with alt text
- WHEN an accessible PDF is generated
- THEN the structure tree contains corresponding heading elements in order
- AND the image carries the alternative text
- @e2e exclude tag-tree introspection requires a PDF parser in the test harness; covered by PHPUnit: AccessiblePdfRendererTest proves the HTML structure (headings, alt text) reaches the tagged export unchanged, and the output is refused without tags (tests/unit/Service/Conversion/AccessiblePdfRendererTest.php)

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/pdf/render` | Generate PDF from template and data |

## Dependencies

- **mpdf/mpdf ^8.2**: HTML-to-PDF conversion
- **twig/twig ^3.18**: Template rendering with sandbox
- **TemplateRenderer**: Twig rendering (extracted from PdfService)
- **PdfController**: REST API endpoint

### Current Implementation Status
- **Fully implemented** with file paths:
  - `lib/Service/PdfService.php` -- PDF rendering with mPDF
  - `lib/Service/TemplateRenderer.php` -- Twig sandboxed rendering
  - `lib/Controller/PdfController.php` -- REST API endpoint
  - `composer.json` -- mpdf and twig dependencies
  - `appinfo/routes.php` -- route for pdf#render

### Standards & References
- **PDF 1.4+ (ISO 32000-1)**: mPDF generates PDF 1.4 compliant output
- **PDF/A (ISO 19005)**: Not currently configured; should be considered for archival
- **Twig 3.x Security**: Sandbox prevents template injection
- **WCAG 2.1 AA**: PDF accessibility (tagged PDF) not currently enforced
