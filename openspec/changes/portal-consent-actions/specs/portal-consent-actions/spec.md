# Portal consent actions

## ADDED Requirements

### Requirement: A data subject gives consent or objects on the portal (REQ-PCA-001)
The portal contribution for the `data-subject` audience SHALL declare `consent` and `object` as contract-v2 endpoint row actions on the subject's own consents. Both MUST be gated `minTrust: substantial`, scoped by the `contactId` claim, stamped with the consent id as `consentId`, and offered only on a consent whose `consentStatus` is `pending` or `no_response`. `object` MUST post a `reason`. The receiver MUST verify the `X-Portal-Subject` assertion, require the `data-subject` audience and at least `substantial` trust, and take the subject ONLY from the `contactId` claim, never from the request body. A missing or bad assertion MUST answer `401`; any other failed check MUST answer the same `403`.

#### Scenario: The data subject objects before the deadline
- **GIVEN** a signed-in portal subject whose `contactId` claim matches a `publicationConsent` with an open objection period
- **WHEN** they object with a reason through the portal action
- **THEN** the consent records the objection, its reason and `objectionReceivedAt`, through the same path a staff member's update takes
- @e2e exclude server-to-server receiver with no Filinq UI surface; covered by tests/unit/Service/PortalConsentActsTest.php::testObjectionIsRecordedThroughTheUpdatePath and tests/unit/Controller/PortalConsentReceiverControllerTest.php::testObjectionUsesTheContactFromTheAssertion

#### Scenario: The data subject consents
- **GIVEN** the same subject and consent
- **WHEN** they give consent through the portal action
- **THEN** the consent status becomes `consent_given` and the subject sees it on their own consent
- @e2e exclude server-to-server receiver with no Filinq UI surface; covered by tests/unit/Service/PortalConsentActsTest.php::testConsentMovesTheConsentToConsentGiven and tests/unit/Controller/PortalConsentReceiverControllerTest.php::testConsentReachesTheActs

#### Scenario: The actions are declared on the portal manifest
- **GIVEN** a `data-subject` portal subject
- **WHEN** portaliq asks for the contribution
- **THEN** the manifest carries `consent` and `object`, each `POST`, `substantial` trust, `rowField` `consentId`, `scopeClaim` `contactId`, and `rowWhen` on `pending` and `no_response`
- @e2e exclude contract with portaliq, no Filinq UI surface; covered by tests/unit/Portal/PortalContributionProviderTest.php::testDataSubjectDeclaresConsentAndObjectionActions

### Requirement: The deadline closes the objection (REQ-PCA-002)
An objection sent after the consent's `objectionDeadline` MUST be refused with `409` and a message saying the objection period has ended, and nothing MUST change. An objection MUST carry a reason; one without MUST be refused with `422`. Giving consent is not closed by the deadline.

#### Scenario: After the deadline the action is refused
- **GIVEN** a consent whose `objectionDeadline` has passed
- **WHEN** the subject sends an objection
- **THEN** it is refused with a clear message and nothing changes
- @e2e exclude server-to-server receiver with no Filinq UI surface; covered by tests/unit/Service/PortalConsentActsTest.php::testObjectionAfterTheDeadlineIsRefused and ::testAnObjectionNeedsAReason

### Requirement: Someone else's consent cannot be changed (REQ-PCA-003)
The receiver MUST bind the subject to the consent by comparing the verified `contactId` claim with the consent's `contactRef`. A consent that belongs to another contact and a consent that does not exist MUST answer the same `403`, so a caller cannot probe which consents exist, and nothing MUST change.

#### Scenario: Someone else's consent cannot be changed
- **GIVEN** a portal subject whose `contactId` does not match the consent
- **WHEN** they send either action for it
- **THEN** the receiver refuses with 403 and nothing changes
- @e2e exclude server-to-server receiver with no Filinq UI surface; covered by tests/unit/Service/PortalConsentActsTest.php::testAnotherSubjectsConsentIsForbidden and ::testAMissingConsentIsForbidden
