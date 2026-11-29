---
kind: code
depends_on: []
---

# Proposal: ocr-word-positions-and-text-layer

## Summary

filinq's OCR answers each word with its page and its box, and writes an invisible text layer onto a redacted scan, so OpenCatalogi's Woo path can redact a scan by position and still release a searchable file.

- Rows: supporting, supports 4.14 "Text inside a scan is found before it is redacted" and 4.15 "The redacted document is still machine readable, and its text can be searched" (OpenCatalogi `woo-redaction-scans-and-text-layer` closes both rows).
- Wave 2.
- Dependencies: none. Needed by `opencatalogi/woo-redaction-scans-and-text-layer` tasks 2.1-2.3 and 3.1, whose tasks.md says to raise this with the filinq lane and not OCR inside OpenCatalogi.
- Decisions: D2, option 1 (the pipeline gates on OpenRegister's verdict; filinq is called for OCR only). Coordinator, 29 Nov 2026: build it in filinq as this change (Tesseract TSV for per-word page and box, a text layer per page for `addTextLayer()`).

## Why

`OcrService::processFile(int $fileId)` answers `{text, confidence, ocrProcessed}`. A caller that
redacts a scan has to know where a name is on the page to burn it out (OpenRegister REQ-AIS-001
takes `words: [{text, page, box}]` through `TextExtractionService::extractFromProvidedText()`),
and today it gets the text without positions. After the redaction the burned output is a set of
page images again, without a text layer, so it fails readers who rely on assistive technology and
the Woo index's full-text search.

filinq already reads Tesseract's TSV (`TesseractCommand::words()`, `OcrPage::fromTsv()`) and lays
invisible words over page images (`SearchablePdfWriter`, `OcrTextLayerService`, REQ-FHB-01). This
change exposes both on the OCR service under the contract OpenCatalogi states.

## What changes

- `processFile()` adds `words: list<{text, page, box: {x, y, w, h}}>`: page one-based, box relative
  to the page (x and w fractions of its width, y and h of its height), in reading order. When the
  positions cannot be read the key is absent, never an empty guess, so a caller can refuse.
- New `OcrService::addTextLayer(int $fileId): array{fileId, pages, pagesWithText}` writes an
  invisible OCR text layer onto a PDF in place, as a new version of the file. It throws when OCR is
  off or Tesseract is missing, the file is not found or not a PDF, or the layer was not written
  (final, signed or filinq-anonymised PDF, not writable, no words read, failure).

## Fail closed

- No positions, no `words` key. A text without positions is never presented as positioned.
- `addTextLayer()` answers only when it wrote the layer; every other outcome throws with the reason,
  so a caller never reads zero pages as success.

## Out of scope

- The redaction itself, the verifier and the review gate (OpenRegister).
- The Woo pipeline that calls these methods (OpenCatalogi).
