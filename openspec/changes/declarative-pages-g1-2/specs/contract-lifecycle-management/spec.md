## ADDED Requirements

### Requirement: The contract detail is a declared page over the contract object

The ContractDetail page SHALL be a manifest detail page over the `documentContract` object, named by its `title`, and SHALL NOT be a routed custom page. The page chrome SHALL draw the header and the shared not-found state for a contract that does not exist or that the reader may not see. The body SHALL mount the registered ContractWorkspace section with the record id, which carries the status (an active contract past its end date reads expired), the lifecycle actions, the terms, parties, documents, signing and suggested terms.

#### Scenario: The page shows the contract
@e2e exclude covered by jest `src/manifest.d/dossiersPage.spec.js` (the page is a detail page over documentContract with the workspace section) and Playwright `tests/e2e/workflows/contract-lifecycle.spec.ts` and `tests/e2e/spec-coverage/contracts.spec.ts`, which drive the workspace by its `/contracts/:id` route

- **GIVEN** a draft contract
- **WHEN** the reader opens it
- **THEN** the header names the contract, and the workspace shows "Draft" with Put in force, its terms, parties, documents, signing and suggested terms

#### Scenario: A contract that does not exist
@e2e exclude the not-found state is the shared detail page's own, for a 404 or a refusal of the object API

- **GIVEN** an id that is no contract, or one the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
