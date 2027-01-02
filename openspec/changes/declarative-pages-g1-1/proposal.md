# Declarative pages, group 1, part 1

The pages that read an app endpoint become manifest config over the shared
index and detail pages. This slice converts the custom dictionaries list;
the other pages of the story follow in later slices.

- `CustomDictionary` (`/custom-dictionaries`) is an index page over the
  `endpoint` source with delete, create and edit through the controller.
- `@conduction/nextcloud-vue` is bumped to 2.313.0-dev.50, which carries
  the endpoint source create, edit and delete.

## Part 2: publish never and publish always

- `Prohibitions` (`/policy/prohibitions`) and `StandingConsents`
  (`/policy/standing-consents`), one hand-written `PolicyRuleIndex` before,
  are index pages over the `endpoint` source. Delete goes through
  `sourceConfig.deleteEndpoint` behind the shared confirm dialog.
- Create and edit open the existing policy rule form as a registry modal
  (`ProhibitionModal`, `StandingConsentModal`): Add through `createModal`, a
  row's Edit through an `open-modal` action. The form keeps its match-rule
  editor, its legal-bases picker and its warnings, which a schema form cannot
  express. It saves through the surface's store, so the policy controllers
  keep their RBAC check, then refreshes the list.
- The match rules column uses a new `matchRules` cell formatter; type,
  severity, method and status are badges.
- The total, active and inactive tiles above the old list are not carried
  over: the endpoint source has no counters. The page's count line gives the
  total, and the sortable status column groups active and inactive rules.
- `PolicyRuleIndex.vue` and its golden specs are removed, and so are the
  golden specs that still mounted the custom dictionaries list from part 1.

## Part 3: intake channels

- `IntakeChannels` (`/intake-channels`) is an index page over the scan
  profile endpoint. Add opens `ScanProfileModal`, a registry modal that reads
  the declared list, adds the new profile and declares the list again, as the
  page's inline form did. Profiles had no edit or delete before, and have
  none now.
- The `IntakeChannels` component is removed; the Playwright test opens the
  dialog from Add instead of filling in a form on the page.

- The Consent page shows its statuses, notification states and decisions as plain text and the policy marker as its own column, where the hand-written view drew coloured chips; the shared index page has no status-chip column formatter, so this is a deliberate difference until one exists.
