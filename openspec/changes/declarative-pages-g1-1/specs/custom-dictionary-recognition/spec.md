## MODIFIED Requirements

### Requirement: Custom dictionary admin UI (REQ-DDCDR-006)

The custom dictionaries list is a manifest index page over the app endpoint, not a routed custom page.

#### Scenario: The dictionaries list is declared in the manifest
- **GIVEN** the page `CustomDictionary` on `/custom-dictionaries`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with `entitySource: endpoint`, and `CustomDictionaryIndex` is no longer a routed `type: "custom"` page
- **AND** a row click opens `CustomDictionaryDetail`, and delete, create and edit call the organisation-gated controller

#### Scenario: The dictionary detail is declared in the manifest
- **GIVEN** the page `CustomDictionaryDetail` on `/custom-dictionaries/:id`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with `entitySource: endpoint` over `GET api/custom-dictionaries/{id}`, and `CustomDictionaryDetail` is no longer a routed `type: "custom"` page
- **AND** its body is the registered `CustomDictionaryTerms` section, which keeps the metadata edit, adding and removing terms behind the shared confirm dialog, and the CSV or newline import, each through the organisation-gated controller
- @e2e exclude covered by src/manifest.d/customDictionaryPage.spec.js 'CustomDictionaryDetail page' (jest) and tests/e2e/spec-coverage/page-components.spec.ts 'CustomDictionaryDetail mounts its term-management section at /custom-dictionaries/<absent-id>' (playwright)
