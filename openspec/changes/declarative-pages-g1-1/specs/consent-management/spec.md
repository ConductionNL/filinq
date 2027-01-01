## MODIFIED Requirements

### Requirement: Consent UI (REQ-CONS-10)

The consent detail page is a manifest detail page over the consent controller, not a routed custom page.

#### Scenario: The consent detail is declared in the manifest
- **GIVEN** the page `ConsentDetail` on `/consent/:id`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with `entitySource: endpoint` over `GET api/consents/{id}`, and `ConsentDetail` is no longer a routed `type: "custom"` page
- **AND** its body is the registered `ConsentDetailBody` section
- @e2e exclude covered by tests/vitest/consentDetailPage.spec.js 'is a detail page over the consent controller, no longer a custom page' and 'mounts the ConsentDetailBody section with the record id' (vitest)

#### Scenario: Every function of the old page is still reachable
- **GIVEN** the converted `ConsentDetail` page
- **WHEN** an operator opens a consent record
- **THEN** the body still offers the anonymisation switch, the consent, notification and publication-decision form with its evidence field, the status history, notes and Save Changes, through the same consent store and controller and with the same rights check
- @e2e exclude covered in part by tests/vitest/consentDetailPage.spec.js 'still offers every function of the old page from the body' (vitest) and tests/e2e/workflows/consent-workflow.spec.ts 'operator advances notification status manually via ConsentDetail' (playwright)

#### Scenario: An unknown record shows the shared not-found state
- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders
- @e2e exclude covered in part by tests/e2e/spec-coverage/page-components.spec.ts 'ConsentDetail is a shared detail page at /consent/<absent-id>' (playwright, not run in this session)
