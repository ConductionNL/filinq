# Tasks: ocr-word-positions-and-text-layer

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 6 (all ticked). -->

Supports Woo rows 4.14 and 4.15 through `opencatalogi/woo-redaction-scans-and-text-layer`
(tasks 2.1-2.3, 3.1). Decision D2, option 1. The contract is OpenCatalogi's proposal, "Dependencies":
`processFile(int $fileId)` extended with `words: list<{text, page, box: {x, y, w, h}}>` (relative
boxes, as OpenRegister REQ-AIS-001 expects) and `addTextLayer(int $fileId): array{fileId: int, pages: int, pagesWithText: int}`.

## 1. Word positions

- [x] 1.1 Add `OcrWordReader::read(string $path, bool $isPdf, string $languages, int $dpi): array` on Tesseract's TSV, boxes relative to the page (REQ-OCR-06). Files: `lib/Service/Ocr/OcrWordReader.php`. Test: `OcrWordReaderTest`.
  - Built: an image is page 1, a PDF is rendered by `PdfPageRasterizer` and each page read with `TesseractCommand::words()` (TSV) through `OcrPage::fromTsv()`; boxes are pixel boxes divided by the page image's size, rounded to 6 decimals; a page without a reported size answers no words; page images are removed on success and on failure. Pinned by `OcrWordReaderTest::testAWordOnTheSecondPageHasItsPageAndARelativeBox`, `::testAnImageIsPageOne`, `::testAPageWithoutASizeAnswersNoWords`, `::testARenderFailureThrowsAndCleansUp`.
  - Red found against real Tesseract 5.3.4 (29 Nov 2026): `exec()` strips each output line's trailing tab, so the TSV size row (no text) had 11 cells and `OcrPage::fromTsv()` skipped it; every page read 0 x 0 and every word was dropped. That also meant REQ-FHB-01's text layer never wrote from real Tesseract output (always `no_words`); the doubles fed TSV with the tab kept. Fixed: a row is read from 10 cells, a word still needs its text column. Pinned by `SearchablePdfWriterTest::testTheSizeRowCountsWithoutItsTrailingTab` (fails without the fix).
- [x] 1.2 `OcrService::processFile()` adds `words`, absent when no position was read (REQ-OCR-06). Test: `OcrServiceWordsTest::testProcessFileAddsTheWords`, `::testWithoutPositionsTheWordsKeyIsAbsent`.
  - Built: `OcrScanPositions::words()` reads a local copy with the configured languages and DPI after OCR read text (no second pass when it read none); a failed or empty word pass is logged and leaves `words` out. `OcrService` takes `OcrScanPositions` as its fourth constructor argument. Also pinned by `OcrServiceWordsTest::testNoTextNoWordPass`; `OcrProcessFileGoldenTest` unchanged.

## 2. Text layer

- [x] 2.1 `OcrTextLayerService::write()` and `SearchablePdfWriter` count the pages and the pages with text (REQ-OCR-07). Test: `OcrTextLayerServiceTest::testWriteCountsThePagesWithText`, `SearchablePdfWriterTest`.
  - Built: `SearchablePdfWriter::fromPdf()` and `fromImage()` add `pages` and `pagesWithText` (a page with at least one word laid over it); `OcrTextLayerService::write()` answers `{status, pages, pagesWithText}` with zeros on every skip, and `apply()` keeps answering the status. Pinned by `SearchablePdfWriterTest::testABlankPageIsNotCountedAsAPageWithText` and the page counts in `::testAScannedPdfHasExtractableTextAfterTheRun` and `::testAPhotographedPageGetsASearchablePdf`.
- [x] 2.2 Add `OcrService::addTextLayer(int $fileId): array` on that writer, throwing on every outcome but a written layer (REQ-OCR-07). Test: `OcrServiceWordsTest::testAddTextLayerAnswersThePageCounts`, `::testAddTextLayerThrowsWhenTheLayerIsNotWritten`, `::testAddTextLayerRefusesWhatIsNotAPdf`.
  - Built: on `OcrServiceInterface` too. OCR off or Tesseract missing and a file not found throw `Exception`; a file that is not a PDF throws `InvalidArgumentException`; a layer not written (protected, not writable, no words, failure) throws `RuntimeException` naming the status, so zero pages is never an answer. The layer is the existing REQ-FHB-01 writer: the file before it stays in the version history, and a final, signed or filinq-anonymised PDF is refused by `DocumentGuard` as an edit is.

## 3. Verification

- [x] 3.1 Live: on a dev instance with Tesseract and Imagick, `processFile()` on a scanned letter answers words with boxes over the name, and `addTextLayer()` on a burned copy makes `pdftotext` read every page. (live pass)
  - Done 29 Nov 2026 on a sandbox Nextcloud 34.0.6 (MariaDB 10.11, OpenRegister main, filinq development 01b22e95, Tesseract 5.3.4, PHP 8.3 Imagick), both methods called through the app container as the acting user `admin` on files in that user's folder. Letter: an image-only three-page A4 PDF at 150 dpi (`pdftotext` reads nothing).
  - `processFile()`: `ocrProcessed: true`, confidence 95.3, 21 words; the name has its box, `{"text":"Vries,","page":1,"box":{"x":0.339516,"y":0.167617,"w":0.075,"h":0.017104}}`, and page 3 `{"text":"Jansen","page":3,"box":{"x":0.125806,"y":0.156784,"w":0.091129,"h":0.018244}}`.
  - That box burned black on page 1 of a copy, uploaded as a new file: `addTextLayer()` answers `{"fileId":105,"pages":3,"pagesWithText":3}`, the file has a new version (the burned copy stays in its version history), and `pdftotext` reads every page ("Gemeente Voorbeeld Geachte heer De MN Uw bezwaar is ontvangen.", "Wij behandelen het binnen zes weken.", "Met vriendelijke groet, P. Jansen"), with no "Vries" in the file.
  - Refusals live: a JPEG throws `InvalidArgumentException` ("A text layer is written onto a PDF, not onto image/jpeg."), an unknown file id throws `Exception` ("File 99999 was not found.").
- [x] 3.2 Tell the OpenCatalogi lane the filinq tests to link from its contract tests (OpenCatalogi task 2.3): the test names above.
  - Done 29 Nov 2026: a line in the pipeline's builders-idle.md names this PR, the contract and the five filinq tests to link.
