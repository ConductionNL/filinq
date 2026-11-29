---
kind: code
depends_on: []
---

# Proposal: render-returns-the-pdf

## Summary

The render endpoint can answer with the PDF itself, and filinq's demo register carries a default
template for each document the learner portal renders through it, so learniq's proof of
enrolment, results overview and permission answer stop failing at filinq.

- Rows: supporting, needed by learniq `school-documents-on-the-portal` T3/T4 (proof of
  enrolment, results overview) and the guardian's permission answer, built in learniq on the
  generic `RecordPdf`.
- Dependencies: none. learniq's `RecordPdf` already sends `output: "pdf"` and reads the answer as
  the PDF itself or as JSON with base64 `content`.

## Why

`POST /api/v1/documents/render` stores the rendered PDF in the storage user's Files and answers
`{documentRef, templateSlug, renderedAt}` (REQ-RRA-01). learniq's portal documents are kept on
the learner's own OpenRegister record, so learniq needs the bytes, not a reference into another
user's Files: today every proof of enrolment, results overview and permission answer reads no PDF
and answers 502. And no template named `proof-of-enrolment`, `results-overview` or
`permission-answer` exists in filinq (only `report-card` is seeded), so the render would answer
404 first.

## What changes

- A caller that sends `output: "pdf"` (top level, as learniq does, or in `options`) gets the PDF
  as base64 `content` in the same JSON answer. The document is still stored and `documentRef`
  still returned, so REQ-RRA-01 stands unchanged for every other caller.
- The demo register (`filinq_mock_register.json`, loaded on demand only) gains namespace-wide
  default templates `proof-of-enrolment`, `results-overview` and `permission-answer` in the
  `learniq` namespace, each showing the fields its learniq caller sends. A school overrides one
  with a tenant-specific template, as for `report-card`.

## Out of scope

- Not storing the PDF when the caller keeps it itself: that changes what lands in the storage
  user's Files and is left as it is.
- Production templates: like `report-card`, templates are data an administrator manages.
