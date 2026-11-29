# Tasks: render-returns-the-pdf

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 3 (all ticked). -->

## 1. The PDF in the answer

- [x] 1.1 `ReportRenderService::render()` adds base64 `content` when `options.output` is `"pdf"` (REQ-RRA-04). Files: `lib/Service/ReportRenderService.php`, `lib/Kernel/Contracts/ReportRenderServiceInterface.php` (`OUTPUT_PDF`). Test: `ReportRenderServiceTest::testAskingForThePdfAddsItAsBase64Content`, `::testWithoutAskingTheAnswerHasNoContent`.
- [x] 1.2 `ReportRenderController::render()` carries a top-level `output: "pdf"` into the options (REQ-RRA-04). Test: `ReportRenderControllerTest::testAskingForThePdfForwardsTheOutputOption`.

## 2. Default templates

- [x] 2.1 Seed `proof-of-enrolment`, `results-overview` and `permission-answer` (namespace `learniq`, no tenant) in `lib/Settings/filinq_mock_register.json` (REQ-RRA-05). Test: `PortalDocumentTemplatesSeedTest` renders each with Twig against the data learniq sends.
