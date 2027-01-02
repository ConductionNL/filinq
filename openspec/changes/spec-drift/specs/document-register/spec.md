## MODIFIED Requirements

### Requirement: A domain folder is created and kept in step (REQ-CDF-02)
Filinq MUST create the file folder for a unit or case domain when the
domain is created, and MUST reconcile the folder's group access whenever
the domain's declared groups change. A nightly job MUST reconcile and MUST
report both the drift it corrected and the drift it could not. Every
correction MUST be in the nightly report and the log. A folder MUST be able to
be pinned out of reconciliation with a recorded reason.

#### Scenario: A member leaves and the folder follows
- GIVEN a domain whose declared groups no longer include a group that still has access to the folder
- WHEN the folder is reconciled
- THEN that group loses access, and the outcome names it as revoked

### Requirement: Governed document object schema (REQ-DREG-D01)
The schema MUST declare its retention in an `archive` block (default term `P10Y`, default nomination `vernietigen`, counted from `creationDate`), overridable per object via `retentionClass`, and MUST NOT carry an `x-openregister-archival` annotation.

#### Scenario: Create and govern a document
- **GIVEN** the document register is imported with the `managedDocument` schema
- **WHEN** a client POSTs a document with `title`, `documentType` and `confidentiality`
- **THEN** the object is created with `status` at the lifecycle initial state and its name renders as `title`
- **AND** the retention declared in the schema's `archive` block applies unless `retentionClass` overrides it

### Requirement: An external store is validated before it is used (REQ-CDF-06)

#### Scenario: Word on the desktop, through the sync client
- @e2e exclude the Nextcloud desktop client provides this and filinq has no code for it
