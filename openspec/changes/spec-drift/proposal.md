# Spec drift settled

## Why
Five scenarios described behaviour the code does not have, so the scenario coverage of Filinq could not reach zero uncovered without a test that fakes it. Ruben decided on 1 Jan 2027 to accept all five: the spec follows the code where the code is right, and what belongs elsewhere moves out.

## What changes
- `beta-alignment`: the requirement "info.xml, product page, and docs MUST agree on version and release status" is removed with its two scenarios, "Product page version tracks info.xml" and "Pre-1.0 apps are labelled Beta, not Stable". They describe the conduction.nl product page, which is built in ConductionNL/conduction-website, not in this repository.
- `beta-alignment`: "A claim about output format matches the code's supported set" lists `docx`, as `DocumentService::VALID_FORMATS` does. `BetaAlignmentTest::testGenerationSupportsPdfOdfHtmlAndDocx` names it.
- `document-register`: "A member leaves and the folder follows" follows the code. Filinq reconciles the groups a domain declares and reports the correction in the nightly report and the log; it writes no audit record. REQ-CDF-02 says the same. `DomainFolderServiceTest::testAGroupRemovedFromTheDomainLosesAccess` names it.
- `document-register`: "Create and govern a document" names the schema's `archive` block instead of `x-openregister-archival`, and no longer says a retention is stamped at creation. REQ-DREG-D01 says the same. Three schema tests name it.
- `document-register`: "Word on the desktop, through the sync client" carries an `@e2e exclude`: the Nextcloud desktop client provides it and filinq has no code for it.

Story: ConductionNL/filinq#3572.
