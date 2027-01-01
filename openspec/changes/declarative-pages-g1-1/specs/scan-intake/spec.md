## ADDED Requirements

### Requirement: The intake channels page is a manifest index page over the scan profile endpoint

The intake channels page MUST be a manifest index page over the scan profile endpoint, not a routed custom page. Adding a profile MUST go through the scan profile route, so only an administrator can declare one.

#### Scenario: The intake channels page is declared in the manifest
- **GIVEN** the page `IntakeChannels` on `/intake-channels`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page with `entitySource: endpoint` over `/apps/filinq/api/scan/profiles`, and `IntakeChannels` is no longer a routed `type: "custom"` page
- **AND** each row shows the profile's name, watched folder, resolution, colour mode and separator

#### Scenario: An administrator adds a scanner profile from the page
- **GIVEN** the intake channels page
- **WHEN** an administrator chooses Add, fills in the dialog and confirms
- **THEN** the profile is added to the declared list through `POST /apps/filinq/api/scan/profiles`
- **AND** the list reads its rows again and shows the new profile
- **AND** a form without a name or folder, or with a resolution outside 75 to 1200 dpi, is not sent, and a refused declaration stays in the dialog with its message
