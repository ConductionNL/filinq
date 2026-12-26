## ADDED Requirements

### Requirement: A plain-text file's text is read like a PDF's (REQ-FIN-08)

The text source SHALL read a file whose type starts with `text/` as it is, trimmed, and report `ocrConfidence` 1.0, without running OCR. A text file larger than 5 MiB, or one whose content cannot be read, SHALL yield no text and a log warning. A PDF with embedded text SHALL give that text and an image SHALL go through OCR, as before.

#### Scenario: A plain-text file's text is read

- GIVEN a `text/plain` file with an invoice number and an amount in it
- WHEN `DocumentTextSource::resolveText()` reads it
- THEN the result holds the file's text, with `ocrConfidence` 1.0
- @e2e exclude backend text source, no browser surface; covered by PHPUnit tests/unit/Service/DocumentTextSourceTest.php

#### Scenario: A PDF and an image read as before

- GIVEN a PDF with embedded text, and an image
- WHEN their text is resolved
- THEN the PDF gives its embedded text and the image goes through OCR, as today
- @e2e exclude backend text source, no browser surface; covered by PHPUnit tests/unit/Service/DocumentTextSourceTest.php

### Requirement: A file with no text path is named as the reason (REQ-FIN-09)

A file whose type is neither text, PDF nor image SHALL yield no text and its type as `unsupportedType`. The financial extraction SHALL store that type as `unsupportedType` on the `financialExtraction` and SHALL add the verdict reason `unsupported-type`, so the verdict is `review` and says why. The reasons of REQ-ERP-003 are therefore `missing-field`, `low-confidence`, `not-reconciled`, `model-only`, `possible-duplicate` and `unsupported-type`.

#### Scenario: A type with no text path says so

- GIVEN a file whose type is neither text, PDF nor an image (for example `application/zip`)
- WHEN financial extraction runs on it
- THEN the extraction holds `unsupportedType` `application/zip` and the verdict reason `unsupported-type`, instead of empty `fieldConfidence` without a reason
- @e2e exclude backend pipeline with no filinq screen; covered by PHPUnit tests/unit/Service/FinancialExtractionServiceTest.php and tests/unit/Service/Extraction/UnattendedVerdictTest.php
