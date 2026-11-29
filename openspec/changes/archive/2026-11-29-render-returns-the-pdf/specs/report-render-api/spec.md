# report-render-api Specification (delta)

## ADDED Requirements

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
