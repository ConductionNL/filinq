# Tasks: ocr-word-positions-and-text-layer

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 6. -->

Supports Woo rows 4.14 and 4.15 through `opencatalogi/woo-redaction-scans-and-text-layer`
(tasks 2.1-2.3, 3.1). Decision D2, option 1. The contract is OpenCatalogi's proposal, "Dependencies":
`processFile(int $fileId)` extended with `words: list<{text, page, box: {x, y, w, h}}>` (relative
boxes, as OpenRegister REQ-AIS-001 expects) and `addTextLayer(int $fileId): array{fileId: int, pages: int, pagesWithText: int}`.

## 1. Word positions

- [ ] 1.1 Add `OcrWordReader::read(string $path, bool $isPdf, string $languages, int $dpi): array` on Tesseract's TSV, boxes relative to the page (REQ-OCR-06). Files: `lib/Service/Ocr/OcrWordReader.php`. Test: `OcrWordReaderTest`.
- [ ] 1.2 `OcrService::processFile()` adds `words`, absent when no position was read (REQ-OCR-06). Test: `OcrServiceWordsTest::testProcessFileAddsTheWords`, `::testWithoutPositionsTheWordsKeyIsAbsent`.

## 2. Text layer

- [ ] 2.1 `OcrTextLayerService::write()` and `SearchablePdfWriter` count the pages and the pages with text (REQ-OCR-07). Test: `OcrTextLayerServiceTest::testWriteCountsThePagesWithText`, `SearchablePdfWriterTest`.
- [ ] 2.2 Add `OcrService::addTextLayer(int $fileId): array` on that writer, throwing on every outcome but a written layer (REQ-OCR-07). Test: `OcrServiceWordsTest::testAddTextLayerAnswersThePageCounts`, `::testAddTextLayerThrowsWhenTheLayerIsNotWritten`, `::testAddTextLayerRefusesWhatIsNotAPdf`.

## 3. Verification

- [ ] 3.1 Live: on a dev instance with Tesseract and Imagick, `processFile()` on a scanned letter answers words with boxes over the name, and `addTextLayer()` on a burned copy makes `pdftotext` read every page. (live pass)
- [ ] 3.2 Tell the OpenCatalogi lane the filinq tests to link from its contract tests (OpenCatalogi task 2.3): the test names above.
