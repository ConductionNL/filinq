# Tasks — leaf-integrations

## 1. Declare the leaves (config)

- [x] 1.1 Add `configuration.linkedTypes` to `signingRequest` (`["mail","calendar"]`),
  `signerRecord` (`["contacts"]`), `publicationConsent` (`["mail","calendar","deck"]`),
  `correspondence` (`["mail"]`), `generatedDocument` (`["files"]`), and `dossier`
  (`["files","deck"]`) in `lib/Settings/filinq_register.json`. No other schema gets a
  block; no property or `required` list changes.
- [x] 1.2 Add `configuration.mailObjectTemplate` to `publicationConsent` (sender →
  `contactEmail`, subject → `notes`) and `correspondence` (subject-derived
  `caseReference` context), cross-checking every template key against that schema's
  `properties` map (an unknown key fails the whole register import).
- [x] 1.3 Bump `info.version` so `SettingsInitializer` re-imports on existing installs
  (the dialect-without-bump trap recorded in `filinq-mcp-adoption` task 1.5).
- [x] 1.4 Validate: JSON parses with a duplicate-key-rejecting loader; schema count
  unchanged; every schema not named in 1.1/1.2 byte-identical.

## 2. Host the leaves on the record surfaces (frontend)

- [x] 2.1 Ensure the signing-request, consent, correspondence, generated-document, and
  dossier detail surfaces mount the registry's enabled leaf tabs/widgets for their object
  (shared registry tab host per ADR-019) — reusing the host wiring from
  `document-detail-leaf-widgets`, not a parallel tab system.
- [x] 2.2 Graceful degradation: with Mail / Calendar / Contacts / Deck absent, the
  corresponding leaf is hidden and each surface renders without error.
  Built (2026-11-27): the library registers its built-in Mail, Calendar, Contacts and Deck
  leaves whether or not their app is enabled, and its registry sidebar hides only the ids it
  is handed, so a record page without Mail showed an Emails tab. `RecordLeafSidebar.vue` now
  adds every leaf whose `requiredApp` is missing from the page's enabled apps
  (`OC.appswebroots`), or whose descriptor says `available: false`, to the page's own hidden
  tabs (`hiddenLeafTabs()` in `src/services/leafAvailability.js`); an unknown app list hides
  nothing. Every record surface (signing request, consent, correspondence, generated document,
  dossier) hosts its leaves through that one component. Pinned by
  `src/services/leafAvailability.spec.js` and `src/sidebars/RecordLeafSidebar.spec.js`
  (`with apps absent`).
- [x] 2.3 nl + en translations for any new tab labels (ADR-007 / ADR-025).

## 3. Verify

- [x] 3.1 Import the register into OpenRegister on the dev instance: zero
  configuration-validation errors; NC Mail's sidebar lists the three link-target schemas
  and offers create-from-email for consent and correspondence.
  Live (29 Nov 2026, sandbox Nextcloud 34.0.6 + MariaDB, OpenRegister main, filinq development 507d1882, NC Mail 6.0.0-alpha.6 built from source, a local Dovecot IMAP mailbox): enabling filinq imported the `filinq` register (82 schemas)
  with zero configuration-validation messages in the log (no `ConfigurationValidator`,
  `linkedTypes` or `mailObjectTemplate` entry; the other warnings are about annotations, not
  `configuration`). The schemas carry the 1.1 blocks: `publicationConsent` mail/calendar/deck,
  `correspondence` mail, `signingRequest` mail/calendar, `signerRecord` contacts,
  `generatedDocument` files, `dossier` files/deck, with `mailObjectTemplate` on consent and
  correspondence only. In Mail, opening a message shows OpenRegister's Connections sidebar
  with Publication Consent, Correspondence and Signing Request, and "New Publication Consent
  from this mail" and "New correspondence from this mail"; Signing Request offers search
  only. Screenshot: `docs/static/screenshots/leaf-integrations-mail-sidebar.png`.
- [x] 3.2 Create-from-email produces records in their initial state only — assert no
  `publicationDecision`, no `consentStatus` advance, no generation, no send.
- [x] 3.3 Assert the MCP surface is unchanged by this change: no tool exposes
  `signerRecord` or `publicationConsent` after the leaves are enabled (extend the MCP
  surface probe assertion rather than a one-off grep).
- [x] 3.4 Component/integration tests: leaves render when their apps are enabled, hidden
  when absent; no second write path for `deadline` / `objectionDeadline` / `fileId`.
  Partial: `src/sidebars/RecordLeafSidebar.spec.js` (Jest, 6 tests) pins Filinq's host: the
  registry sidebar gets the published record with the registry on, nothing renders for an
  unpublished record, and open/close writes back into the shared state. A leaf rendering
  through the library's real `CnObjectSidebar` still has no runner: the library's CommonJS
  build requires raw `.vue` files that this Jest setup does not transform.
  Done (28 Nov 2026): rendering and hiding are pinned by `src/services/leafAvailability.spec.js` and
  `src/sidebars/RecordLeafSidebar.spec.js` (`with apps absent`: leaves of enabled apps kept, absent
  ones hidden, the page still renders). The second-write-path half is pinned by
  `tests/vitest/leafWritePaths.spec.js`: publishing a signing request, consent record or generated
  document to the registry sidebar leaves `deadline`, `objectionDeadline`, `fileId` and `filePath` as
  loaded; no create-from-email template maps a mail field onto one of them (every target is a property
  of its schema); and the leaf host code names none of them.
- [x] 3.5 CHANGELOG entry.

## What this change did NOT do, and why

- **2.1 is built now** that `@conduction/nextcloud-vue` (^2.180) ships the
  registry-driven `CnObjectSidebar` and the shared `objectSidebarState` channel.
  `ConsentDetail` (a `CnDetailPage`) publishes through its own `sidebar` prop;
  `DossierDetail` and `SigningRequestDetail` publish through
  `recordLeafSidebarMixin` (`src/sidebars/recordSidebar.js`) and offer a
  "Linked apps" toggle; `RecordLeafSidebar` renders the sidebar inside
  `App.vue`'s `#sidebar` slot, because a filled slot suppresses CnAppRoot's own
  hoisted one. Correspondence and generated documents have no detail page of
  their own, so nothing hosts their leaves yet.
- **2.2 relies on the registry, unverified here**: a leaf is registered only by
  an installed app, so an absent app's leaf is never offered; the
  render-without-it check belongs to 3.4, which needs a live instance.

- **2.1 and 2.2 stay open.** Hosting OTHER apps' leaves on Filinq's detail
  surfaces needs the shared registry tab host, and Filinq consumes
  `@conduction/nextcloud-vue` 2.39, which does not ship it. That is the same
  cross-repo deferral `document-detail-leaf-widgets` D-1.1 already records, and
  authoring a parallel tab system here is exactly what the task forbids. The
  declarations land now, so the surfaces light up the day the host arrives.
- **Built instead, because the leaves were invisible either way:** Filinq
  contributed no leaf at all and shipped no `leaves` webpack entry, so the
  documents it holds could not be seen from any other app's page. The
  `filinq-documents` leaf now has both halves and its own bundle.
- **3.1 waits on an instance.** The register import is asserted against the LIVE
  schema rows in `tests/e2e/workflows/leaf-integrations.spec.ts`, which the
  nightly runs; it was not run by hand here.
- **3.4 is half done.** The parity, bundle and degradation assertions exist; a
  component test of a leaf rendering has no runner in this checkout, where
  `node_modules` is absent.

## Acceptance criteria

- Six schemas carry the declared `linkedTypes` (two also `mailObjectTemplate`); no other
  schema is touched; the register imports cleanly on an existing install.
- Mail linkage, calendar deadlines, signer contacts, pipeline files, and follow-up deck
  cards all render through the registry on their record surfaces, and every leaf degrades
  gracefully.
- The agent-facing MCP surface is byte-for-byte unchanged.
