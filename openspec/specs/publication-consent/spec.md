# publication-consent Specification

**Status**: in-progress
**Scope**: filinq
**OpenSpec changes**:
- [woo-publicatie-pipeline](../../changes/archive/2026-09-29-woo-publicatie-pipeline/) _(archived 2026-09-29)_ — adds the read-only document consent-clearance signal (REQ-DDWPP-020) consumed by the publication-readiness gate; objection-window rules and consent CRUD unchanged (kind: code)

## Purpose
TBD - created by archiving change filinq-consent-to-or-gdpr. Update Purpose after archive.

## Requirements

### Requirement: Publication Consent Is A Distinct Domain From OR GDPR Data-Subject Rights

The filinq publication-consent stack SHALL remain app-owned and SHALL NOT be
re-pointed at OpenRegister's `DataSubjectRequestService`. filinq tracks consent to
publish a document or entity under the Wet open overheid (WOO) active-disclosure regime;
OR's service performs GDPR data-subject requests (access, rectification, erasure,
restriction, objection to processing, portability). These are different legal domains,
and filinq exposes none of OR's data-subject-rights verbs.

#### Scenario: Consent CRUD stays on the app-local publication-consent service

<!-- @e2e exclude covered by tests/unit/Architecture/ConsentCrudBoundaryTest.php::testConsentCrudIsServedByTheAppLocalServices and tests/unit/Architecture/ConsentCrudBoundaryTest.php::testNoOpenRegisterGdprServiceOrBridgeIsUsed (phpunit) — a routing boundary has no rendered surface; the tests assert every api/consents route is a consent# route of ConsentController, which takes ConsentCrudServiceInterface, whose implementation takes ConsentService, and that no lib/ file references DataSubjectRequestService, the OR Gdpr namespace or an OrGdprBridge -->

- GIVEN a consent officer creating, listing, viewing, or updating a publication-consent
  record via `/api/consents/*`
- WHEN the request is handled
- THEN it SHALL be served by `ConsentController` → `ConsentCrudService` / `ConsentService`
- AND it SHALL NOT be routed to `OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService`
- AND no `OrGdprBridge` SHALL be introduced into filinq for this workflow

#### Scenario: filinq exposes no GDPR data-subject-rights leg

- GIVEN the filinq backend
- WHEN its services and routes are inspected
- THEN there SHALL be no subject-data discovery, access export, erasure, rectification,
  restriction, or objection-to-processing endpoint
- AND the only objection concept present SHALL be the WOO publication objection window

### Requirement: WOO Publication Objection Period Is Not Delegated To OR's Art-12(3) Deadline

The WOO publication objection window computed by `ObjectionDeadlineChecker` SHALL NOT be
replaced by OpenRegister's `DataSubjectDeadline`. The filinq window is a configurable
period (default 28 days, set via the `publication_objection_period_days` app setting),
whereas OR's helper is the EU GDPR art-12(3) fixed one-month base term plus a single
two-month extension. The two periods have different durations and different legal bases,
and OR's helper has no notion of a configurable WOO objection period; substituting it
would change a legal control.

#### Scenario: Objection deadline keeps the configurable WOO period

<!-- @e2e exclude covered by tests/unit/Service/ObjectionDeadlineCheckerTest.php::testCalculateDeadlineReturnsFutureDate and tests/unit/Service/ObjectionDeadlineCheckerTest.php::testGetObjectionPeriodDaysReturnsConfiguredValue (phpunit) — the calculation has no rendered surface; the tests assert the deadline is now plus the 28-day default and the period is read from publication_objection_period_days -->

- GIVEN a new publication-consent record being created
- WHEN its `objectionDeadline` is computed
- THEN it SHALL be `now + publication_objection_period_days` (default 28) via
  `ObjectionDeadlineChecker::calculateDeadline()`
- AND it SHALL NOT be computed from `DataSubjectDeadline::computeDueAt()` (art-12(3) one month)

#### Scenario: NER anonymisation pipeline is unaffected

<!-- @e2e exclude covered by tests/unit/Architecture/AnonymisationPipelineBoundaryTest.php::testThePipelineClassesKeepTheirEntryPoints and testTheAnonymisationRoutesRemain (phpunit) — an architecture boundary with no rendered surface; the tests assert the three pipeline services stay concrete with their public entry points, reference no OR GDPR service, and that the extract, anonymise and batch-anonymise routes remain -->

- GIVEN filinq's document anonymisation pipeline (`AnonymizationService`,
  `BatchAnonymizeService`, `AnonymiserBackendStateClient`)
- WHEN the publication-consent boundary is recorded
- THEN the anonymisation pipeline SHALL remain present and unchanged

### Requirement: Document consent-clearance signal (REQ-DDWPP-020)

`ConsentService` MUST expose a read-only clearance query
`isDocumentConsentClear(string $documentId): array` returning a boolean
verdict plus per-record reasons. A document is consent-clear if and only if
every `publicationConsent` record for it satisfies one of: `consentStatus =
consent_given`; `consentStatus = anonymized`; or `consentStatus =
no_response` with `objectionDeadline` in the past (WOO active-disclosure
objection window elapsed). A document is NOT clear while any record has
`consentStatus` `pending` or `objection_received`, or `publicationDecision =
reject`. A document with zero consent records is clear (no affected entities
require consent). The query MUST NOT modify any consent record and MUST NOT
alter how `objectionDeadline` is computed.

#### Scenario: All consents terminal and permitting

- GIVEN a document with two consent records: one `consent_given` and one `no_response` whose `objectionDeadline` was yesterday
- WHEN the clearance query runs
- THEN the verdict is clear
- @e2e exclude pure read-only query, covered by PHPUnit (tests/unit/Service/Publication/ConsentClearanceTest.php::testEveryCombination)

#### Scenario: Unresolved objection blocks clearance

- GIVEN a document with a consent record in `objection_received` and `publicationDecision` `pending`
- WHEN the clearance query runs
- THEN the verdict is not clear and the reasons name that record's UUID and status
- @e2e exclude pure read-only query, covered by PHPUnit (tests/unit/Service/Publication/ConsentClearanceTest.php::testEveryCombination)

#### Scenario: Rejection decision blocks clearance regardless of status

- GIVEN a document with a consent record whose `publicationDecision` is `reject`
- WHEN the clearance query runs
- THEN the verdict is not clear
- @e2e exclude pure read-only query, covered by PHPUnit (tests/unit/Service/Publication/ConsentClearanceTest.php::testEveryCombination)

#### Scenario: Objection window computation is untouched

- GIVEN the clearance query implementation
- WHEN it evaluates `no_response` records
- THEN it compares against the stored `objectionDeadline` computed by `ObjectionDeadlineChecker` and introduces no alternative deadline computation
- @e2e exclude architectural boundary, covered by PHPUnit (tests/unit/Service/Publication/ConsentClearanceTest.php: the clearance reads objectionDeadline and never computes it)

### Requirement: Consent Records Are A Mail Link Target With Create-From-Email

The `publicationConsent` schema SHALL declare `configuration.linkedTypes` containing
`"mail"` and a `configuration.mailObjectTemplate` field map, so that from the NC Mail
sidebar a caseworker can (a) link an objection or consent email to the existing consent
record it concerns, and (b) create a new consent record from an email, with the message's
sender address pre-filling `contactEmail` and the subject pre-filling `notes`. Every key
in the `mailObjectTemplate` map SHALL name a real `publicationConsent` property (OR's
`Schema` configuration validation rejects the import otherwise). Creation from email
SHALL produce a record in the normal initial consent state; it SHALL NOT set a
`publicationDecision` or advance `consentStatus` by itself.

#### Scenario: Objection email becomes a consent record

- GIVEN an inbound objection email in NC Mail from "burger@example.org"
- WHEN the caseworker uses the create-from-email action targeting `publicationConsent`
- THEN a new consent record SHALL be created with `contactEmail` pre-filled from the sender
- AND the record SHALL carry the normal initial status, with no publication decision taken

#### Scenario: Objection email linked to an existing record

- GIVEN an existing consent record and a follow-up email about the same entity
- WHEN the caseworker links the message from the Mail sidebar
- THEN the message SHALL appear on the consent record's leaf surface
- AND `consentStatus`, `objectionDeadline`, and `publicationDecision` SHALL be unchanged
<!-- @e2e exclude the link is made by OpenRegister's mail leaf, which writes the link and nothing else; this app declares the leaf and its mail template. Covered by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testTheSixSchemasDeclareTheirLeaves (publicationConsent declares mail) and ::testNoMailTemplateAdvancesARecord (no template field sets a status, decision or deadline) (phpunit). The rendered leaf is OpenRegister's and is not driven from here -->

### Requirement: The Objection Window Surfaces On The Calendar Leaf

The `publicationConsent` schema SHALL declare `configuration.linkedTypes` containing
`"calendar"`, so the calendar leaf renders on the consent record and the record's
`objectionDeadline` — the Woo four-week objection window — is visible as its temporal
anchor. The consent object SHALL remain the canonical store of the deadline; the leaf
SHALL NOT introduce a second write path for it, and passing the deadline SHALL NOT be
acted on by the leaf (decision flows stay in-app).

#### Scenario: The objection deadline is visible on the record

- GIVEN a consent record with `objectionDeadline` four weeks after notification
- WHEN the caseworker opens the consent record
- THEN the calendar leaf SHALL be rendered with the objection deadline visible
<!-- @e2e exclude the calendar leaf is rendered by OpenRegister from the schema's declared leaves; this app owns the declaration and the deadline field. Covered by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testAConsentWithoutADeadlineIsValidAndTheLeavesHoldNoCopyOfIt and ::testTheSixSchemasDeclareTheirLeaves (calendar declared, objectionDeadline a property of the consent) and tests/vitest/leafWritePaths.spec.js 'the schemas whose leaves show a canonical field still hold it as a property'. The rendered leaf is OpenRegister's and is not driven from here -->

#### Scenario: No deadline, no entry

- GIVEN a consent record without an `objectionDeadline`
- WHEN its record surface renders
- THEN the calendar leaf SHALL render without an entry and SHALL NOT error
<!-- @e2e exclude what the leaf draws without a deadline is OpenRegister's; the part this app owns is that such a record is valid. Covered by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testAConsentWithoutADeadlineIsValidAndTheLeavesHoldNoCopyOfIt (objectionDeadline is not required) (phpunit) -->

### Requirement: Publication Follow-Ups Use The Deck Leaf

The `publicationConsent` schema SHALL declare `configuration.linkedTypes` containing
`"deck"`, so publication follow-up work (send notification, await objection window,
publish or withhold) can be tracked as Deck cards linked to the consent record through
the leaf, instead of an app-local task widget. Deck cards SHALL be follow-up tracking
only: completing or moving a card SHALL NOT change `consentStatus` or
`publicationDecision`.

#### Scenario: A follow-up card is created from the consent record

- GIVEN a consent record whose objection window is running
- WHEN the caseworker creates a "publish after 2026-09-12" card via the deck leaf
- THEN the card SHALL be linked to the consent record and visible on its leaf surface
- AND the consent record's own status fields SHALL be unchanged
<!-- @e2e exclude the card is created and linked by OpenRegister's deck leaf; this app declares the leaf and keeps no field a card could write. Covered by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testTheSixSchemasDeclareTheirLeaves (publicationConsent declares deck) and ::testAConsentWithoutADeadlineIsValidAndTheLeavesHoldNoCopyOfIt (no deck, card or calendar property on the schema) (phpunit). The leaf itself is OpenRegister's and is not driven from here -->

#### Scenario: Deck absent

- GIVEN a host instance without the Deck app
- WHEN the consent record surface renders
- THEN the deck leaf SHALL NOT be present and the page SHALL render without error
<!-- @e2e exclude whether a leaf shows without its app is decided by OpenRegister's leaf registry, not by this app, which only declares deck in linkedTypes. Covered by tests/unit/Settings/LeafIntegrationsConfigurationTest.php::testEveryLinkedTypeIsAcceptedByOpenRegister (deck is an id the registry accepts, so the import keeps the schema on an instance without Deck) (phpunit) -->

### Requirement: Consent Leaves Do Not Widen The Agent Surface

Enabling mail, calendar, and deck leaves on `publicationConsent` SHALL NOT expose the
schema through MCP: the `filinq-mcp-adoption` exclusion of `publicationConsent`
(citizen contact details and objection reasons) SHALL continue to hold, and no leaf
SHALL be reachable through an agent tool.

#### Scenario: Agent still cannot enumerate consent records

- GIVEN the leaves of this delta enabled on `publicationConsent`
- WHEN an agent enumerates Filinq's MCP tool surface
- THEN no tool exposes `publicationConsent`
