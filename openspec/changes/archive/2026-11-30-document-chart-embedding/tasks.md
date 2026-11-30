# Tasks

## 1. Build the chart

- [x] Add `ChartCodec` producing bar, line and pie charts as native DrawingML
- [x] Write values and labels into `<c:numCache>`/`<c:strCache>`, which is what suites render from
- [x] Omit axes for pie charts, which open with a repair prompt if they carry them
- [x] Validate the definition: one value per category, one series for a pie, known type

Acceptance criteria:
- A mismatched series length is refused naming both counts. Padding would draw a chart the caller did not describe; truncating would drop data.

## 2. Keep the package consistent

- [x] Write the chart part, the content-type Override, the relationship, and the body drawing
- [x] Derive the relationship id by scanning existing ones; never hard-code it
- [x] Append before the `sectPr`, which must remain the body's last child
- [x] Support placement after an anchored paragraph, refusing an unresolvable anchor

Acceptance criteria:
- On a document with six relationships the chart takes `rId7` and all six survive.
- The id in the rels and in the drawing are asserted to be the same — a mismatch makes the file unopenable.

## 3. Agent surface

- [x] Add `addDocumentChart`, and `EditSessionService::embedChartForAgent()` running through the same session as a text edit
- [x] Name the no-embedded-workbook limitation in the tool description so the model can tell the user

Acceptance criteria:
- Same lock, same version precondition, same `Agent authored` tag as a text edit.
- Document tools: 5 → 6.

## 4. Verify against a real suite

- [x] Render the same document through ONLYOFFICE with and WITHOUT the chart and compare
  - 30 Nov 2026, ONLYOFFICE 10.0.0-169: `tests/unit/Service/Office/ChartRenderSuiteTest.php` renders one docx to PDF without (control) and with the chart: 26,557 B without, 55,697 B with; passed (1 test, 13 assertions). Without `FILINQ_OFFICE_CONVERT_URL` it skips saying NOT MEASURED.
- [x] Treat a suite error as a hard failure, not a warning
  - Verified: with the fixture URL pointing at nothing the suite answers `{"error":-4}` and the test FAILS (`the suite refused the control run`), it does not skip or warn.

Acceptance criteria:
- The control run is mandatory. A conversion returning success is not evidence — a suite that skips an unparseable part still emits a PDF.
- Measured: 25,793 bytes without, 51,777 with.

## 5. Regression

- [x] Full unit suite green; `phpcs` clean across `lib/Service/Editing/`

Acceptance criteria:
- The pre-existing editing tests pass unmodified.
