## ADDED Requirements

### Requirement: The Anonymization page is a manifest dashboard page

The page at `/anonymization` SHALL be declared in the manifest as a `type: "dashboard"` page
hosting the anonymization upload widget, and SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The Anonymization page loads
- **GIVEN** the page `Anonymization` on `/anonymization`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard page whose one widget is the registered `AnonymizationRecentWidget`
- **AND** the upload drop zone and the recent documents show under the page heading, as before
- **AND** `AnonymizationIndex` is no longer a routed `type: "custom"` page
