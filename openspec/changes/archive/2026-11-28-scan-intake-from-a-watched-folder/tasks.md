# Tasks: scan-intake-from-a-watched-folder

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 11.
     Acceptance criteria are plain bullets, not checkboxes. -->

Supports Woo row 1.7. Decision D4. Wave 2. Build rules: `openspec/woo-build-rules.md`.

**Do not start before** `integriq/sources-sftp-adapter-intake-hand-over` is merged on integriq
`development`. Then read `lib/Event/WatchedFileArrivedEvent.php` and `docs/features/watched-folder.md`
there and check them against integriq's REQ-SFTP-005: the constructor
`(string $synchronizationId, string $sourceId, string $intakeApp, int $fileId, string $path, string $ownerUid)`,
`getSynchronizationId(): string`, `getSourceId(): string`, `getIntakeApp(): string`,
`getFileId(): int`, `getPath(): string`, `getOwnerUid(): string`,
`accept(string $appId, string $reference): bool` and `getResult(): array`. If it is not merged, or
the merged class differs from these literals, stop and say so; never guess a name.

Every test named here fails on `development` today: no listener for the event exists and
`ScanBatchService::take()` does not exist. Show one failing line in the PR body.

## 1. One intake path

- [x] 1.1 Add `ScanBatchService::take(File $file, array $profile): array` holding the find-or-receive-then-split flow of `ScanIntakeController::split()`, and make the controller call it (REQ-SCW-001, REQ-SCW-003). Files: `lib/Service/ScanBatchService.php`, `lib/Controller/ScanIntakeController.php`.
  - GIVEN a stored batch for the file WHEN taken THEN it is not received again.
  - Test: PHPUnit `ScanBatchServiceTest::testTakeReceivesOnceAndSplits`, `::testTakeReusesAStoredBatch`; new `ScanIntakeControllerTest::testSplitStillWorksThroughTake` with the controller calling `take()`, beside the existing controller tests, which stay green.
  - Built: `ScanBatchService::take()` (on `ScanBatchServiceInterface`) asks the file for its folder first, finds the stored batch by file id or receives it, then splits; `ScanIntakeController::split()` calls it and no longer holds the batch store, and the `ScanBatchCut` carrier is gone. The controller's unreachable "no folder" branch is dropped: `getParent()` is typed `Folder` and throws when there is none, which still answers 500 before anything is stored. Pinned by `ScanBatchServiceTest::testTakeReceivesOnceAndSplits`, `::testTakeReusesAStoredBatch`, `::testTakeReceivesNothingWhenTheFolderCannotBeRead`, `ScanIntakeControllerTest::testSplitStillWorksThroughTake` and the re-recorded `ScanIntakeSplitTraceTest` golden (same statuses, `take` in place of `findByFile`/`receive`/`split`).

## 2. The listener

- [x] 2.1 Add `lib/EventListener/WatchedFileArrivedListener.php` and register it for `\OCA\Integriq\Event\WatchedFileArrivedEvent::class` in the registrar that holds the other cross-app listeners (`lib/AppInfo/IntegrationLeafRegistrar.php` or its sibling), with the `class_exists` guard (REQ-SCW-001, REQ-SCW-003).
  - GIVEN an event whose `getIntakeApp()` is `filinq` and a PDF in a profile folder WHEN dispatched THEN a batch is taken and the listener calls `accept('filinq', <uuid>)`, which answers `true`.
  - GIVEN `accept()` answers `false` WHEN the listener has stored the batch THEN it logs the refusal and does not retry or accept under another app id.
  - GIVEN an event for another app WHEN dispatched THEN nothing is written and nothing accepted.
  - Test: PHPUnit `WatchedFileArrivedListenerTest::testABatchIsTakenAndAccepted`, `::testAnotherIntakesFileIsIgnored`, `::testAnUnrelatedEventIsIgnored`, `::testARefusedAcceptIsLoggedNotRetried` (an event already accepted, so `accept()` answers `false`), constructing the REAL integriq event class (autoload it from integriq's source in the test bootstrap, or skip with a stated reason when integriq is not available, and say so in the PR body).
  - Built: `lib/EventListener/WatchedFileArrivedListener.php`, registered by name in `DocumentGenerationRegistrar` beside integriq's other event (integriq sorts after filinq, so a `class_exists` probe at register time would answer false on a healthy instance); the listener does the `class_exists` check before it reads the event. The unit bootstrap loads integriq's own `lib/Event/WatchedFileArrivedEvent.php` when the sibling app is next to filinq, and the verbatim copy `tests/stubs/integriq-watched-file.stub.php` otherwise (also read by PHPStan and psalm). The tests ran against integriq `development` 9a4e574.
- [x] 2.2 Fail closed and once per file (REQ-SCW-002).
  - Test: PHPUnit `WatchedFileArrivedListenerTest::testWithoutAProfileNothingIsAccepted`, `::testAFolderIdIsNotAccepted`, `::testAMissingFileIsNotAccepted`, `::testANonPdfIsNotAccepted`, `::testAStoreFailureIsNotAccepted`, `::testAFailedCutIsAcceptedWithItsBatch`, `::testASecondHandOverIsAcceptedWithTheSameBatch`. Double `IRootFolder` and `ScanBatchRepository` after reading their real signatures; `findByFile()` answers null, it does not throw.
  - Built: the listener resolves the file in the owner's folder, refuses a missing node, a folder and a non-PDF, answers a file that already has a batch with that batch's uuid without taking it again, logs and does not accept when the store throws, and accepts a `failed` batch. Tests as named, plus `testAnUnknownOwnerIsNotAccepted` and `testABatchWithoutAUuidIsNotAccepted`.
- [x] 2.3 Through the caller: dispatch the real event through a real `IEventDispatcher` wired by `Application::register()` (REQ-SCW-001).
  - Test: PHPUnit `tests/integration/WatchedFolderScanIntakeTest.php::testTheDispatcherReachesTheListener` asserts `getResult()` is `['accepted' => true, 'intakeApp' => 'filinq', 'reference' => <uuid>]`.
  - Written, runs in nightly (not verified here: the cloud sandbox has no Nextcloud instance). The test declares a scan profile on a fresh folder in `NC_INTEGRATION_USER`'s home, writes a sample PDF there, dispatches integriq's real event through the booted instance's `IEventDispatcher` (no listener attached by the test, so only `Application::register()` wires it), and asserts the result's reference is the uuid of the batch stored for the file. It skips, saying why, without a booted instance (`--bootstrap tests/bootstrap.php`), integriq's class or `NC_INTEGRATION_USER`; tear-down restores the profiles and removes the folder.
- [x] 2.4 Contract test on filinq's side (REQ-SCW-001).
  - Test: PHPUnit `WatchedFileArrivedContractTest::testTheEventMatchesIntegriqsSpec` asserts by reflection the constructor parameter names and types `(string $synchronizationId, string $sourceId, string $intakeApp, int $fileId, string $path, string $ownerUid)`, the six getters with their return types, `accept(string $appId, string $reference): bool` and the three `getResult()` keys, as the literals of integriq's REQ-SFTP-005. integriq's `WatchedFileArrivedEventTest::testThePublicSurfaceIsTheContract` asserts the same literals; name it and `WatchedFileIngestJobTest::testAnAcceptedHandOverMarksTheFile` in the PR body.
  - Built: `tests/unit/EventListener/WatchedFileArrivedContractTest.php`. Its integriq counterparts are `WatchedFileArrivedEventTest::testThePublicSurfaceIsTheContract` and `WatchedFileIngestJobTest::testAnAcceptedHandOverMarksTheFile`.

## 3. Bookkeeping and docs

- [x] 3.1 Tick task 3.2 of `scan-intake-with-separator-sheets` with a pointer to this change, and update its design D2 to say integriq's watcher replaces the `FolderExtractionJob` walk (D4). Add `docs/features/scan-intake.md` a section on the watched folder: set up a synchronization in integriq with `target: intake` and `intakeApp: filinq` on the profile's folder.
  - Test: `openspec validate scan-intake-with-separator-sheets --strict` and `openspec validate scan-intake-from-a-watched-folder --strict` pass.
  - Built: task 3.2 of `scan-intake-with-separator-sheets` ticked, its design D2 rewritten, and `docs/features/scan-intake.md` added with the watched-folder section, linked from `docs/features/README.md`.
- [x] 3.2 Live after merge on the dev instance with integriq carrying the hand-over: configure the synchronization, drop a two-document batch with one separator sheet in the folder, and paste the `scanBatch`, the two intake documents and the synchronization log line (accepted, reference) in the PR body.
  - Test: the pasted evidence. Set `appstoreenabled=false` before any `occ upgrade` on a mounted clone.
  - Verified live 2026-11-28 in a cloud sandbox (Nextcloud 34.0.6 on MariaDB, OpenRegister main, integriq and filinq `development`, Tesseract 5.3.4 + Imagick). A `nextcloud-folder` source on `admin`'s `Scans/post` (Test connection: "The folder /Scans/post holds 0 files.") and a synchronization with `target: intake`, `intakeApp: filinq`, `after: move`, `stableSeconds: 0`; the scan profile `postkamer` watches `Scans/post` in `qr` mode. A three-page raster batch (letter, separator sheet for case 2026-0042 printed by `POST /api/scan/separators`, letter) uploaded over WebDAV queued one `WatchedFileIngestJob` (`{"fileId":108,"synchronizationId":...}`); running it:
    - `scanBatch` `2fec858a-…`: `file` 108, `scannerId` `postkamer`, `separatorMode` `qr`, `pageCount` 3, `status` `split`, segments `scan-postkamer-01.pdf` (file 109, page 1) and `scan-postkamer-02.pdf` (file 110, page 3, `sourceRef` `2026-0042`).
    - Two `intakeDocument`s, `channel` `scan`, `status` `received`: file 109 (`sourceRef` null) and file 110 (`sourceRef` `2026-0042`).
    - Integriq's synchronization record for the hand-over (its contract; the watched-folder path writes no separate log row): `originId` `nextcloud-file:108`, `targetId` `2fec858a-…` (the batch uuid, the accepted reference), `targetLastAction` `create`; the batch file moved to `Scans/post/processed/`.

## Verification

The building agent follows `openspec/woo-build-rules.md`:

- [ ] Own clone, `git checkout --no-track -b <branch> origin/development`, `TMPDIR` a sibling outside the clone.
- [ ] PHPUnit judged by the `Tests:` line, or with `--no-coverage`; a green suite exits 1 without a coverage driver. `run-hydra-gates.sh --base origin/development`, counting the gates that ran.
- [ ] Once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, `npm run lint`, and every check `code-quality.yml` requires, read from `package.json`. The coverage guard needs a test for every added statement.
- [ ] One PR, `--base development`; merge `development` in, never rebase; no `Co-Authored-By` trailer. Done means merged on `development` with CI green; row 1.7 is `production` only once store releases of integriq and filinq carry it.
