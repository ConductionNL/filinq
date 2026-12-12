# Tasks: engine-residuals-are-leaks

- [x] 1. `RedactionVerdictRecorder::record()` downgrades the verdict to `leaking` with a `residual_values` finding (count only) when the run's `residualCount` is above zero.
- [x] 2. PHPUnit `EngineVerdictRecorderTest::testValuesTheEngineStillFindsMakeTheCopyLeaking`.
- [x] 3. Live: the scanned PDF from the proposal now records `leaking`, finding `residual_values` 2, `mayBePublished` false (6 Dec 2026, helper-filinq-1).
