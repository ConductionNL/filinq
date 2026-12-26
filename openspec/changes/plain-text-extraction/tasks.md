# Tasks: plain-text-extraction

- [x] 1. Read `text/*` in `DocumentTextSource::resolveText()`, with a 5 MiB cap and a warning for a file left unread
- [x] 2. Return `unsupportedType` for a type with no text path, store it on the extraction and add the verdict reason `unsupported-type` (register `financialExtraction` 1.2.0, register 8.122.0, docs of the reasons)
- [x] 3. Unit tests for the three scenarios
