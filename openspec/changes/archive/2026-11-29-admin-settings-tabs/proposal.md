# Proposal: admin-settings-tabs

## Why

ADR-004 Settings (amended 29 Nov 2026, hydra change `admin-settings-tabs`, row 11) makes every fleet admin page one `CnAdminSettingsShell` with tabs: board look, underline strip, the open tab in the address fragment, one tab mounted at a time, the version card on the first tab. Filinq's admin page was 26 sections in one column under the Nextcloud look, so an administrator scrolled past signing, mail and archiving to find one setting, and the page mounted (and fetched for) every section at once. Board FqInstellingen now draws the tab strip (design-system#1242).

## What changes

- `src/views/settings/Settings.vue`: the shell gets `look="board"`, `tabs`, `tabsVariant="underline"`, `tabInFragment`, `lazyTabs` and the board's path under the title (Administration settings / Filinq / the open tab). The sections move, unchanged, into seven tabs:
  - `general` General: version card, Data storage, Confidentiality labels, Page layouts
  - `detection` Detection and anonymisation: the anonymiser backend warning, Anonymisation, Entity types to detect, Entity detection provider, Legal basis per entity type, Consent settings, Model filling
  - `documents` Documents: OCR document scanning, PDF/A validation, Metadata enrichment, Integrity scan, Final documents by record state
  - `signing` Signing: Digital signing, Waarmerk, Apps that request signatures, Signer identity
  - `archiving` Archiving: Archiefbeheer, Woo refusal grounds, Case system, Case system sources
  - `mail` Mail: Email ingestion, Mail archive import, Document webhooks
  - `privacy` Privacy: Processing activity register (AVG Art. 30)
- The one Save All Settings button sits under each tab that holds fields it saves (General, Detection and anonymisation, Documents, Signing), as `SaveAllBar`; it still saves the whole page, so a tab never drops another tab's edits.
- `@conduction/nextcloud-vue` `^2.262.0` (`tabInFragment` arrived in 2.259.0).
- The e2e specs that open the admin page open the tab of the section they test (`#documents`, `#signing`, ...).

## Not in this change

- Splitting the root into one component per tab: the sections share the page's settings object and its one save, so they stay in the root and move into the tab slots. A later change can lift a tab's state into its own component.
- Delegation per tab (ADR-004 rule 6): filinq registers one admin section; the sections that need it keep their `isAdmin` guards.
