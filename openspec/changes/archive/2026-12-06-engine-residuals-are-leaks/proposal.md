---
kind: code
---

# Proposal: engine-residuals-are-leaks

## Why

Live on 6 Dec 2026 (Nextcloud 34, PostgreSQL 16, OpenRegister main, filinq
development, Tesseract text layer, regex + NL pattern set): a scanned PDF
with "BSN 123456782" and an e-mail address, both decided "redact" and the
document checked, was anonymised to PDF. OpenRegister answered
`verification.verdict: clean`, `mayBePublished: true`, and in the same run
its residual list named two values still in the written copy. `pdftotext`
on the copy shows the BSN and the address. filinq stored `clean`, so
publication readiness would have let the copy out.

## What changes

When OpenRegister's own residual list says values are left in the written
copy, filinq stores the verdict `leaking` with a `residual_values` finding
carrying the count (never a value), whatever `verification.verdict` says.
Publication readiness already accepts only `clean`, so it refuses the copy.
filinq still verifies nothing itself (decision D2); it stops trusting the
weaker of the engine's two answers.

## Impact

- `lib/Service/Redaction/RedactionVerdictRecorder.php`
- `tests/unit/Service/Redaction/EngineVerdictRecorderTest.php`
- OpenRegister: the text replacement and `verifyWrittenCopy()` miss a
  Tesseract (GlyphLessFont) text layer; queued for an OpenRegister lane.
