# ocr-document-scanning Specification (delta)

## ADDED Requirements

### Requirement: OCR answers each word with its page and box (REQ-OCR-06)

`OcrService::processFile(int $fileId)` SHALL, when OCR read text, add `words`: a list of
`{text, page, box: {x, y, w, h}}` in reading order, one entry per word Tesseract's TSV output
reports with a non-empty text and a positive size. `page` SHALL be one-based (an image is page 1, a
PDF is read page by page). `box` SHALL be relative to the page image: `x` and `w` are fractions of
its width, `y` and `h` of its height, so the box holds at any resolution the page is rendered at.
When the positions cannot be read (the TSV pass fails, reports no page size or no word), the answer
SHALL NOT carry `words`, and `text`, `confidence` and `ocrProcessed` SHALL stand as before.

#### Scenario: A word on the second page has its page and a relative box
- GIVEN a two-page scanned PDF whose second page, read at 2480 x 3508 pixels, has the word "Vries" at left 620, top 351, width 248, height 70
- WHEN `processFile()` reads it
- THEN `words` holds `{text: "Vries", page: 2, box: {x: 0.25, y: 0.100057, w: 0.1, h: 0.019954}}`
- @e2e exclude Server-side contract read by OpenCatalogi; covered by PHPUnit `OcrWordReaderTest::testAWordOnTheSecondPageHasItsPageAndARelativeBox` and `OcrServiceWordsTest::testProcessFileAddsTheWords`

#### Scenario: Text without positions carries no words
- GIVEN a scan whose text is read but whose TSV pass fails
- WHEN `processFile()` reads it
- THEN the answer has `text`, `confidence` and `ocrProcessed: true` and no `words` key
- @e2e exclude Fail-closed path of a server-side contract; covered by PHPUnit `OcrServiceWordsTest::testWithoutPositionsTheWordsKeyIsAbsent`

### Requirement: A redacted scan gets an invisible text layer in place (REQ-OCR-07)

`OcrService::addTextLayer(int $fileId): array{fileId: int, pages: int, pagesWithText: int}` SHALL
read every page of one of the acting user's PDFs with Tesseract and write the words as an invisible
text layer over the unchanged pages, as a new version of the same file (REQ-FHB-01's writer).
`pages` SHALL be the PDF's page count and `pagesWithText` the number of pages that got at least one
word. It SHALL refuse with an exception, writing nothing, when OCR is switched off or Tesseract is
missing, the file is not found, the file is not a PDF, or the layer is not written (the PDF is
final, under signature or a filinq anonymisation output, may not be changed, or no word was read).

#### Scenario: A three-page redacted scan becomes searchable
- GIVEN a three-page redacted scan the acting user may change
- WHEN `addTextLayer()` runs on it
- THEN the file has a new version with a text layer and the answer is `{fileId, pages: 3, pagesWithText: 3}`
- @e2e exclude File bytes; covered by PHPUnit `OcrServiceWordsTest::testAddTextLayerAnswersThePageCounts` and `OcrTextLayerServiceTest::testWriteCountsThePagesWithText`

#### Scenario: A layer that is not written is never an answer
- GIVEN a signed PDF, or a PDF with no word Tesseract can read
- WHEN `addTextLayer()` runs on it
- THEN it throws naming the reason and the file keeps its bytes
- @e2e exclude Fail-closed path; covered by PHPUnit `OcrServiceWordsTest::testAddTextLayerThrowsWhenTheLayerIsNotWritten`
