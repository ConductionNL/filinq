## MODIFIED Requirements

### Requirement: Custom dictionary admin UI (REQ-DDCDR-006)

The custom dictionaries list is a manifest index page over the app endpoint, not a routed custom page.

#### Scenario: The dictionaries list is declared in the manifest
- **GIVEN** the page `CustomDictionary` on `/custom-dictionaries`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with `entitySource: endpoint`, and `CustomDictionaryIndex` is no longer a routed `type: "custom"` page
- **AND** a row click opens `CustomDictionaryDetail`, and delete, create and edit call the organisation-gated controller
