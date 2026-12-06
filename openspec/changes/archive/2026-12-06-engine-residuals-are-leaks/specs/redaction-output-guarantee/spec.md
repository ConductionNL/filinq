## ADDED Requirements

### Requirement: Values the engine still finds make the copy leaking (REQ-RWB-11)

When OpenRegister's anonymise result lists residual entities (values it still
found in the written copy), filinq SHALL store the verdict `leaking` with a
`residual_values` finding carrying their count and never a value, whatever
`verification.verdict` says, so publication readiness refuses the copy.

#### Scenario: A clean verdict with residuals is not published
- GIVEN OpenRegister answers `verification.verdict` `clean` and two residual entities for the copy it wrote
- WHEN filinq records the run
- THEN the link reads `leaking` with finding `residual_values` count 2, `mayBePublished` is false, and no value appears in the verdict
- @e2e exclude needs an engine that misses a text layer; covered by PHPUnit `EngineVerdictRecorderTest::testValuesTheEngineStillFindsMakeTheCopyLeaking` and the live run in the proposal

#### Scenario: No residuals keep the engine's verdict
- GIVEN OpenRegister answers `clean` and no residual entities
- WHEN filinq records the run
- THEN the link reads `clean`
- @e2e exclude covered by PHPUnit `EngineVerdictRecorderTest::testValuesTheEngineStillFindsMakeTheCopyLeaking`
