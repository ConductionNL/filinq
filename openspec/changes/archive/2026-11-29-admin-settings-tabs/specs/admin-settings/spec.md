# Delta: admin-settings

## ADDED Requirements

### Requirement: The admin page groups its sections in tabs

The filinq admin page MUST be one `CnAdminSettingsShell` with the board look and an underline tab strip (board FqInstellingen): General (with the version card), Detection and anonymisation, Documents, Signing, Archiving, Mail and Privacy. Only the open tab MUST be mounted, and the open tab MUST be the address fragment (`#<id>`); a fragment that names no tab MUST open General. The path under the title MUST name the open tab. Every tab holding fields saved together MUST show the Save All Settings button, and that button MUST save the whole page.

#### Scenario: A fragment opens its tab
@e2e tests/e2e/admin-settings-tabs.spec.ts
- GIVEN an administrator
- WHEN they open /settings/admin/filinq#signing
- THEN the Signing tab MUST be open with the Digital signing section
- AND the Data storage section of General MUST NOT be mounted

#### Scenario: Choosing a tab writes the fragment
@e2e tests/e2e/admin-settings-tabs.spec.ts
- GIVEN the admin page on General
- WHEN the administrator chooses the Mail tab
- THEN the address MUST end in #mail
- AND the path under the title MUST end in Mail

#### Scenario: An unknown fragment opens General
@e2e exclude Asserted in src/views/settings/Settings.tabs.spec.js; the shell falls back the same way.
- GIVEN the address /settings/admin/filinq#nonsense
- WHEN the page opens
- THEN General MUST be open
