# first-time-setup Specification

## Purpose
Defines how Filinq's first-time setup wizard loads example data. Each dataset card loads its own data in one step, the server refuses an unknown dataset and records the choice only after a successful load, and the setup status endpoint reports every step the manifest declares, so the wizard and the server agree on what is done.

## Requirements

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body is covered by tests/unit/Controller/SetupControllerTest.php

#### Scenario: An unknown dataset is refused

@e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts
- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A call without a body keeps working

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e exclude an API contract; covered by PHPUnit `SetupControllerTest::testLoadReportsHowMuchLanded` (no posted dataset, the stored `demo` set is loaded and the count reported)

#### Scenario: A failed load leaves the step open

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored
- @e2e exclude needs a load that fails on a live instance; covered by tests/unit/Controller/SetupControllerTest.php

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest

- GIVEN the Filinq manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e exclude an API contract; covered by PHPUnit `SetupControllerTest::testStatusReportsEveryManifestStepId` (status ids read from src/manifest.json) and `::testTheDatasetStepLoadsFromItsCards` (the retired `load-demo-data` step is no manifest step)
