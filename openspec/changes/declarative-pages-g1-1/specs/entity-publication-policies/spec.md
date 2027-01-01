## ADDED Requirements

### Requirement: The publish never and publish always lists are manifest index pages

The Publication Prohibitions and Standing Publication Consents pages MUST be manifest index pages over the policy endpoints, not routed custom pages. Create, edit and delete MUST go through the policy controllers, so their RBAC check applies to every write.

#### Scenario: The publish never list is declared in the manifest
- **GIVEN** the page `Prohibitions` on `/policy/prohibitions`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with `entitySource: endpoint` over `/apps/filinq/api/policy/prohibitions`, and `ProhibitionIndex` is no longer a routed `type: "custom"` page
- **AND** Add and a row's Edit open the `ProhibitionModal` dialog, and delete calls the same endpoint with the row's id

#### Scenario: The publish always list is declared in the manifest
- **GIVEN** the page `StandingConsents` on `/policy/standing-consents`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with `entitySource: endpoint` over `/apps/filinq/api/policy/standing-consents`, and `StandingConsentIndex` is no longer a routed `type: "custom"` page
- **AND** Add and a row's Edit open the `StandingConsentModal` dialog, and delete calls the same endpoint with the row's id

#### Scenario: The dialog saves through the store and refreshes the list
- **GIVEN** the policy rule dialog opened from either list
- **WHEN** the user submits a valid rule
- **THEN** the surface's store creates it, or updates the row the dialog was opened for
- **AND** the dialog asks the page to read its rows again and closes
- **AND** a refused save keeps the dialog open with the server's error
