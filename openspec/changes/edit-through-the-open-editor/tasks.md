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
- [ ] Relay the edit from the companion, which already runs on the editor's page
- [x] Send fixed connector commands that read their texts from `Asc.scope`, never command source built from the texts
- [ ] Needs live verification against a document server: flush, count and replace through the connector on a Euro-Office server, confirming the commands receive `Asc.scope` set from the host page

Acceptance criteria:
- ⚠️ ADR-087 §5 bans a per-suite DEPENDENCY. Divergence is unavoidable here (connector object vs `postMessage`, no common API), so the line is: no adapter decides WHAT changes. An adapter that computes an edit has crossed it — assert the manipulation code contains no suite reference.
- The user may type between the flush and the delivery. Content-addressed edits survive that; positional ones corrupt the document silently.
- An unknown suite refuses and names itself, rather than guessing.

## 4. Keep the agent attributable

- [x] Record agent authorship for editor-delivered edits

Acceptance criteria:
- The direct path writes a `generatedDocument` row; an editor-delivered change is saved by the editor under the USER's account, so authorship vanishes exactly when this becomes the normal route.

## 5. Verify in the situation it exists for

- [ ] Test with the document OPEN in each suite that has an adapter
- [x] Test the no-editor path still works unchanged
  - Live 29 Nov 2026 (live lane, own sandbox: Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main ac28fe08, filinq development c71f83f6, no office suite installed, so no editor holds any file): `DocumentAgentService` called as the signed-in user on a two-paragraph .docx. `readDocument` answered without an `editor` block (2 anchored blocks, version). `editDocument` replaced one anchored paragraph with no `delivery: editor`; the output mode was `inPlace` on the same file id, a re-read showed the new text, and Nextcloud kept 2 file versions, so the prior one can be restored. A second edit with the now stale anchor and version was refused (RuntimeException: the anchor matches no block), and nothing was written.
- [ ] Test an unsaved-changes document: flush, edit, and confirm the user's typing survived

Acceptance criteria:
- ⚠️ Verifying only with the document closed tests the path this change is not about. The measured failure — "close the document, then I'll retry" — happened with it open.
- Confirm the change is visible IN the editor, not merely present in the stored file.
