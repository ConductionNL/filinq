# Tasks

## 1. Know whether an editor holds the document

- [x] Detect an attached editor session and which suite it is
- [x] Route to editor-delivery when one is attached, to the existing file path when not

Acceptance criteria:
- The existing in-process path, lock included, MUST be untouched for the no-editor case. It was always correct there.
- ⚠️ Do NOT make `filinq`'s lock compatible with the editor's, and do not break it. The lock is not the obstacle — the second writer is. `EditSessionService` documents why: the editor holds the authoritative copy, so a write underneath it is discarded on its next save, which LOOKS LIKE SUCCESS (agent reports done, bytes briefly correct, change gone).

## 2. Make the document current before reading it

- [x] Ask the editor to flush unsaved state, then read
- [x] Have the agent announce the save before it happens

Acceptance criteria:
- Anchors hash the STORED bytes; with unsaved changes pending they describe text that is no longer there.
- Force-saving commits whatever the user had typed — a side effect the agent caused unasked, so it must be stated first.

## 3. Deliver the edit through the editor

- [x] Define one delivery interface; implement an adapter per suite
- [x] Express edits as text-to-match, never as offsets
- [x] Fail loudly and specifically when the target text is not found
- [x] Relay the edit from the companion, which already runs on the editor's page
  - 30 Nov 2026 (b-filinq): the companion announces every tool step as a window event (nextcloud-vue#2582, `cn-ai:tool-call` / `cn-ai:tool-result`; Hermiq relays once rebuilt on the release that carries it). `src/services/editorRelay.js` (entry `filinq-editor-relay`, 8 KB, no `@nextcloud/*` imports) hears filinq's `editDocument` answer with `delivery: "editor"`, finds the editor's live handle on the page by the ADAPTER the backend names (`connector`: `DocsAPI.DocEditor.instances[*].createConnector()`, `Asc.scope` copied into the editor's own window; `postMessage`: Collabora's `coolframe`/`loleafletframe`, origin from its src), in the page or a same-origin frame (the Files viewer), and applies it through `editorDelivery.js`; a `readDocument` call saves the open editor first. Not on the page: the user is told and nothing changes. The Collabora confirm step reads the stored document back through `GET api/documents/{fileId}/text` (`DocumentTextController`, uniform 404). `EditorRelayScriptListener` loads the script on signed-in pages of the registry's editor apps and Files. Tests: `tests/vitest/editorRelay.spec.js` (21), `EditorRelayScriptListenerTest`, `DocumentTextControllerTest`, `EditorDeliveryRegistryTest::testOwnersAreTheDeclaredEditors`. The handle lookups are not yet seen on a live editor: that is the live task below.
- [x] Send fixed connector commands that read their texts from `Asc.scope`, never command source built from the texts
- [x] Needs live verification against a document server: flush, count and replace through the connector on a Euro-Office server, confirming the commands receive `Asc.scope` set from the host page
  - 6 Dec 2026, live lane live-5 (own sandbox: Nextcloud 34.0.6 on PostgreSQL 16.15, OpenRegister main, filinq development ffe9021 plus this PR, files_lock 34, Euro-Office Document Server 9.3.8 (ghcr `latest`, `ALLOW_PRIVATE_IP_ADDRESS=true`) with the eurooffice connector 11.0.7): a .docx opened in Euro-Office in the Files viewer, and the backend detected the session (`editor: {suite: "Euro-Office", deliverable: true}`, `editDocument` answered `delivery: "editor"`, adapter `connector`). The relay then answered "not on this page": the server has no connector to hand over. Its `api.js` defines no `createConnector` at all (the Automation API is not in the community build), and the editor is not registered in `DocsAPI.DocEditor.instances` (the connector app keeps it at `OCA.Eurooffice.docEditor`, whose methods are the plain editor API). ONLYOFFICE Docs 10.0.0 community (`onlyoffice/documentserver:latest`) measured the same. So the claim "Euro-Office and ONLYOFFICE expose a connector object" does not hold for the servers people install: both are now declared with `"adapter": null` (this PR), and live on the same stack the read answers `deliverable: false, saveFirst: false` with "close it first", the edit is refused naming Euro-Office, and the stored file is byte-identical afterwards. The connector adapter stays for a server with the Automation API; none was available to see it run.
  - Blocked 5 Dec 2026 (app lane filinq, own sandbox: Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main 1c2eed1e, filinq development e57eb8e plus this PR, Collabora CODE 26.04.6.2 with richdocuments 11.1.3 and files_lock 34.0.1, Euro-Office Document Server `latest` with the eurooffice connector 11.0.7): the document server refuses to fetch the file from Nextcloud's private docker address (`DNS lookup 172.17.0.1 is not allowed. Because, It is private IP address`), so no document opens in Euro-Office; lifting that filter (`ALLOW_PRIVATE_IP_ADDRESS`) was refused by this run's permissions. Needs a run that may set it, or a Nextcloud on a public address.

Acceptance criteria:
- ⚠️ ADR-087 §5 bans a per-suite DEPENDENCY. Divergence is unavoidable here (connector object vs `postMessage`, no common API), so the line is: no adapter decides WHAT changes. An adapter that computes an edit has crossed it — assert the manipulation code contains no suite reference.
- The user may type between the flush and the delivery. Content-addressed edits survive that; positional ones corrupt the document silently.
- An unknown suite refuses and names itself, rather than guessing.

## 4. Keep the agent attributable

- [x] Record agent authorship for editor-delivered edits

Acceptance criteria:
- The direct path writes a `generatedDocument` row; an editor-delivered change is saved by the editor under the USER's account, so authorship vanishes exactly when this becomes the normal route.

## 5. Verify in the situation it exists for

- [x] Test with the document OPEN in each suite that has an adapter
  - 6 Dec 2026: after the measurement above, Collabora (postMessage) is the only suite with an adapter, and it is done live (5 Dec, below). Euro-Office was also tested open: it is refused by name with the file unchanged (live, 6 Dec, see the task above).
  - 5 Dec 2026, Collabora (postMessage adapter) DONE live (app lane filinq, own sandbox: Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main 1c2eed1e, filinq development e57eb8e plus this PR, Collabora CODE 26.04.6.2 with richdocuments 11.1.3 and files_lock 34.0.1, Euro-Office Document Server `latest` with the eurooffice connector 11.0.7): a .docx opened in the Files viewer; `readDocument` answered with `editor: {suite: "Collabora Online", deliverable: true, saveFirst: true}` and `editDocument` with `delivery: "editor"`, `written: false`, adapter `postMessage`, one replacement. The relay first answered "not on this page": richdocuments 11 names the viewer frame `collaboraframe_<random>` (`data-cy="coolframe"`) and loads it by a form post, so it has no src. Fixed in this PR (`editorRelay.js` matches that frame and takes the origin from the form posted into it). After the fix the outcome is `applied: 1`, the editor shows "binnen zes weken" with the toast "The change was made ... You can undo it in the editor", Ctrl+Z in the editor brings "binnen acht weken" back, and after the next save the stored file reads "zes weken". Left: the connector adapter (ONLYOFFICE / Euro-Office), blocked as the task above.
- [x] Test the no-editor path still works unchanged
  - Live 29 Nov 2026 (live lane, own sandbox: Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main ac28fe08, filinq development c71f83f6, no office suite installed, so no editor holds any file): `DocumentAgentService` called as the signed-in user on a two-paragraph .docx. `readDocument` answered without an `editor` block (2 anchored blocks, version). `editDocument` replaced one anchored paragraph with no `delivery: editor`; the output mode was `inPlace` on the same file id, a re-read showed the new text, and Nextcloud kept 2 file versions, so the prior one can be restored. A second edit with the now stale anchor and version was refused (RuntimeException: the anchor matches no block), and nothing was written.
- [x] Test an unsaved-changes document: flush, edit, and confirm the user's typing survived
  - 5 Dec 2026, live on Collabora (app lane filinq, own sandbox: Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main 1c2eed1e, filinq development e57eb8e plus this PR, Collabora CODE 26.04.6.2 with richdocuments 11.1.3 and files_lock 34.0.1, Euro-Office Document Server `latest` with the eurooffice connector 11.0.7): the user typed " Getypt door de gebruiker." in the open document without saving (the stored file still read the original); the agent's read made the relay save the editor (`Action_Save_Resp` success true), the edit was delivered (`applied: 1`), and the stored file after the next save reads "Besluit op uw aanvraag Getypt door de gebruiker." and "Wij beslissen binnen zes weken.": the typing survived and the edit landed. Found on the way and fixed in this PR: on a document with nothing unsaved Collabora answers the save with `success: false, result: "unmodified"`, which the relay took as a refusal ("The open editor refused to save the document") and so never edited a clean open document; `editorDelivery.js` now accepts "unmodified" (`editorDelivery.spec.js`, "accepts a save Collabora skipped because nothing was unsaved"). The connector suites wait on the Euro-Office blocker above.

Acceptance criteria:
- ⚠️ Verifying only with the document closed tests the path this change is not about. The measured failure — "close the document, then I'll retry" — happened with it open.
- Confirm the change is visible IN the editor, not merely present in the stored file.
