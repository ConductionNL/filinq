---
status: done
---

# folder-analysis-anonymization Specification

## Purpose
Governs where folder-driven anonymisation writes its redacted outputs, placing them in a configured subfolder (default `anonymised`) alongside the source files using the same layout and suffix-stripping rules as the batch flow. Source discovery excludes legacy `_anonymized`-suffixed files so prior runs are never re-redacted, and background anonymisation jobs honour the same layout. This keeps anonymised outputs predictably organised and consistent across the folder and batch flows.

## Requirements

### Requirement: Folder-driven anonymisation MUST write outputs to the configured subfolder

The folder analysis flow (orchestrating extraction + anonymisation across all files in a target folder) MUST emit redacted outputs at `<source-folder>/<subfolder>/<cleanBase>.<ext>`, using the same `filinq.anonymisation.output_subfolder_name` configuration key as the batch flow (default `anonymised`). The same `_anonymized` suffix-stripping rules from the `batch-anonymization` delta apply.

#### Scenario: Folder analysis flow uses the same layout as batch

<!-- @e2e exclude covered by tests/unit/Service/AnonymizeRequestSubfolderTest.php::testTheFolderFlowMovesTheCopyAndItsDerivative + tests/unit/Service/BatchAnonymizeServiceOutputLayoutTest.php::testPostProcessMovePlacesFileAtExpectedPath (phpunit) — placement is a service rule with no rendered surface; both tests assert the redacted copy lands under the dossier's anonymised subfolder with the clean base name -->

- **GIVEN** a target folder `<dossier>` containing source files
- **WHEN** the folder analysis triggers anonymisation across the folder
- **THEN** redacted files are written to `<dossier>/anonymised/<cleanBase>.<ext>`
- **AND** the layout matches what the batch flow produces

#### Scenario: Background anonymisation jobs honour the layout

- **GIVEN** the background `FolderExtractionJob` (or equivalent scheduled work) processing a folder
- **WHEN** the job's anonymisation step runs
- **THEN** outputs land in the configured subfolder
- **AND** the output paths recorded in any persisted job state reflect the subfolder location
- @e2e exclude scheduled work with no rendered surface; covered by PHPUnit `tests/unit/Service/BatchAnonymizeServiceOutputLayoutTest.php::testABackgroundRunPlacesTheOutputInTheSubfolderAndRecordsIt` (the per-file step the background run uses moves the output into the subfolder and records that path)

### Requirement: The folder flow MUST coexist cleanly with pre-change outputs

When a target folder contains legacy `_anonymized`-suffixed redactions from a pre-change run, the folder flow MUST NOT treat those legacy files as new sources to re-redact. Re-running the folder flow MUST produce a clean subfolder containing only the current anonymised version of each true source file. Legacy files in the source folder are left as-is for operator cleanup.

#### Scenario: Legacy `_anonymized`-suffixed files in source are not re-anonymised

<!-- @e2e exclude covered by tests/unit/Service/FolderBatchServiceTest.php::testEnumerateFilesExcludesLegacyAnonymizedOutputs + tests/unit/Service/AnonymizeRequestSubfolderTest.php::testTheFolderFlowMovesTheCopyAndItsDerivative (phpunit) — source discovery and output placement are service rules with no rendered surface; the tests assert a folder holding report.pdf and report_anonymized.pdf enqueues only report.pdf, and the folder flow moves the new copy into the anonymised subfolder -->

- **GIVEN** a folder containing `foo.pdf` and `foo_anonymized.pdf` (the latter from a prior pre-change run)
- **WHEN** the folder analysis runs
- **THEN** only `foo.pdf` is treated as a source for anonymisation (the source-discovery logic excludes legacy `_anonymized`-suffixed files)
- **AND** the new redaction is written to `<folder>/anonymised/foo.pdf`
- **AND** `<folder>/foo_anonymized.pdf` is unchanged (operator deletes manually if desired)

#### Scenario: Source-discovery filter is consistent across batch and folder flows

- **GIVEN** the same folder structure
- **WHEN** processed via the batch anonymise endpoint OR the folder analysis flow
- **THEN** both flows discover the same set of sources (excluding legacy `_anonymized`-suffixed files)
- **AND** both flows produce the same destinations in the subfolder
- @e2e exclude both flows use one enumerator and one layout mover, so there is no screen to compare; covered by PHPUnit `tests/unit/Service/FolderBatchServiceTest.php::testEnumerateFilesExcludesLegacyAnonymizedOutputs` (the shared enumerator drops `_anonymized` files) and, for the destination `<folder>/anonymised/<clean-name>`, `tests/unit/Service/BatchAnonymizeServiceOutputLayoutTest.php::testPostProcessMovePlacesFileAtExpectedPath` (batch) beside `tests/unit/Service/AnonymizeRequestSubfolderTest.php::testTheFolderFlowMovesTheCopyAndItsDerivative` (folder flow)

### Requirement: Folder decisions pass the publication prohibition check

A skip or legal-basis decision made on the folder anonymisation screen MUST be
saved through filinq's relation route, so the same prohibition check applies
as on the single-file screen. The browser MUST NOT write an entity relation
directly to OpenRegister.

#### Scenario: skipping a prohibited person from the folder screen
- GIVEN a detected person who matches a publish-never rule below the high-confidence threshold
- WHEN a user marks that person as skipped on the folder screen and starts the anonymisation
- THEN the decision is sent to `/apps/filinq/api/anonymization/relations/{id}`
- AND the refusal is shown on that person's row
- AND the person stays included
- @e2e exclude the refusal is a state on the screen's own store and card; covered by jest `src/store/modules/folderAnonymization.spec.js` (the skip goes to the relation route, the refusal stays on the entity, the person stays included and is still sent to the anonymisation) and `src/components/DdEntityCard.spec.js` (the row shows the refusal and keeps its checkbox checked)
