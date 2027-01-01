## ADDED Requirements

### Requirement: The print jobs page is a declared index over the jobs endpoint

The PrintJobs page SHALL be a manifest index page over `GET api/print/jobs` and SHALL NOT be a routed custom page. It SHALL list only the caller's own jobs, as the endpoint answers them, and SHALL offer no create, edit, copy or delete. Each job SHALL show when it was sent, its file name, how many letters are ready and how many there are in total, its status with the time it last changed, and the status details. A job with at least one rendered letter SHALL offer a Download action that saves its PDF through `GET api/print/jobs/{uuid}/download`, with the same rights check as before.

#### Scenario: The page lists the caller's jobs
@e2e openspec/specs/print-preview/spec.md#the-print-service-reports-back

- **GIVEN** a printed job of the caller
- **WHEN** the reader opens the Print jobs page
- **THEN** the row shows the file name, "Printed" and the time the status changed

#### Scenario: A rendered job can be downloaded
@e2e openspec/specs/print-preview/spec.md#the-print-service-reports-back

- **GIVEN** a job with at least one rendered letter
- **WHEN** the reader opens the row's actions
- **THEN** Download is offered, and choosing it requests `api/print/jobs/{uuid}/download`

#### Scenario: A job with no rendered letter has no download
@e2e exclude covered by vitest `tests/vitest/printJobs.spec.js`, which asserts the action's `visibleWhen` rule (rendered greater than 0)

- **GIVEN** a job that has no rendered letter yet
- **WHEN** the reader opens the row's actions
- **THEN** Download is not offered
