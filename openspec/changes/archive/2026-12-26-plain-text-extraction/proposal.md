# plain-text-extraction

## Why

`DocumentTextSource::resolveText()` reads embedded text only for PDFs and OCRs images. A `text/plain` file comes back with empty text and confidence 1.0, and a file such as a zip comes back the same way, so field extraction ends with empty `fieldConfidence` and no reason (filinq#3172, from filinq#720 point 4).

## What changes

- A `text/*` file is read as it is, trimmed, with `ocrConfidence` 1.0 and no OCR. A file over 5 MiB, or one that cannot be read, yields no text and a warning in the log.
- A type that is neither text, PDF nor image yields no text and names its type (`unsupportedType`).
- The financial extraction stores that type as `unsupportedType` on the extraction and adds the verdict reason `unsupported-type`, so the review inbox says why it is empty.
- A PDF and an image are read as before.

## Out of scope

- Reading Office documents or other binary formats.
- A size cap on the PDF path (there is none today).
