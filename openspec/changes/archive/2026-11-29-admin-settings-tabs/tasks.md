# Tasks: admin-settings-tabs

- [x] 1.1 Board FqInstellingen draws the tab strip and the General tab (design-system#1242)
- [x] 1.2 Shell props `look="board"`, `tabs`, `tabsVariant="underline"`, `tabInFragment`, `lazyTabs`, path under the title; nextcloud-vue `^2.262.0`
- [x] 1.3 The 26 sections grouped into the seven tabs; `SaveAllBar` under General, Detection and anonymisation, Documents and Signing
- [x] 1.4 Jest `Settings.tabs.spec.js` (tab list, fragment, path); golden `settings-page.json` re-recorded (same switches, same settings written, new order)
- [x] 1.5 e2e `tests/e2e/admin-settings-tabs.spec.ts` (a fragment opens its tab, a tab click writes the fragment) and the 22 specs that open the admin page now open their section's tab: written, runs in nightly
- [x] 1.6 Spec synced into openspec/specs/admin-settings/spec.md (REQ-SET-13), change archived
