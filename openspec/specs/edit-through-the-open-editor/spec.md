---
status: implemented
---

# edit-through-the-open-editor Specification

**OpenSpec changes**
- edit-through-the-open-editor

## Purpose

An agent edit reaches a document that is open in an office editor through that editor, so the editor stays the only writer and the user sees the change as an edit they can undo. An editor that cannot take a delivery is refused by name.

## Requirements

### Requirement: An agent edit MUST reach a document that is open for editing

When the target document is open in an office editor, the edit MUST be applied
through that editor, and MUST NOT require the user to close the document.

The document being open is the NORMAL case for a document assistant — it is why
the user is looking at it and why the companion is on that page. A capability that
works only when the document is closed is not available in the situation it exists
for.

#### Scenario: The document is open and the edit lands

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAnOpenDocumentIsEditedThroughTheEditor (phpunit) — no rendered surface here; the test asserts the edit is delivered to the open editor as text replacements, nothing is written to the file and the document is never closed or reopened -->

- **GIVEN** a document open in an office editor
- **AND** an agent asked to replace a phrase in it
- **WHEN** the edit is applied
- **THEN** the change MUST appear in the open document
- **AND** the user MUST NOT be asked to close it first

#### Scenario: No editor open keeps the direct path

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testWithoutAnEditorTheDirectPathIsUsed (phpunit) — no rendered surface here; the test asserts editForAgent runs once and the result carries a file artefact with no editor delivery -->

- **GIVEN** a document that is not open anywhere
- **WHEN** an agent edits it
- **THEN** the existing in-process file edit MUST be used, lock included

### Requirement: The editor MUST remain the only writer while it is open

The system MUST NOT write to the file, take the editor's lock, or bypass it while
an editor session holds the document.

#### Scenario: The file layer is not used while an editor is attached

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAnOpenDocumentIsEditedThroughTheEditor (phpunit) — no rendered surface here; the test asserts delivery editor, written false, the text replacements, and that editForAgent is never called -->

- **GIVEN** an editor session holding the document
- **WHEN** an agent edit is applied
- **THEN** the change MUST be delivered through the editor
- **AND** no direct file write MUST occur for that edit

#### Scenario: The lock is never taken from the editor

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testTheEditorsLockIsNeverTakenByTheAgent (phpunit) — no rendered surface here; the test asserts that with an editor attached none of the EditSessionService writes, which own the file lock, is called -->

- **GIVEN** a document locked by an open editor
- **WHEN** an agent edit is applied
- **THEN** the editor's lock MUST NOT be broken, replaced or extended by the agent

### Requirement: The stored document MUST be made current before the agent reads it

Before computing an edit against a document that is open, the editor MUST be asked
to flush its unsaved state, and the agent MUST read the document after that flush.

Anchors are content hashes over the stored bytes. With unsaved changes pending,
those bytes are stale, so an edit computed from them can target text that is no
longer present — and anchored replacement then misses, or worse, matches the wrong
paragraph.

#### Scenario: Unsaved changes are flushed first

<!-- @e2e exclude covered by tests/vitest/editorDelivery.spec.js::reads only after the editor saved + tests/vitest/editorDelivery.spec.js::does not read when the save failed (vitest) — the flush ordering is asserted against a fake connector without a browser; the tests assert the document is read only after the editor's save and not at all when the save is refused -->

- **GIVEN** a document with unsaved changes in the editor
- **WHEN** an agent is asked to edit it
- **THEN** the editor MUST be asked to save before the document is read
- **AND** the edit MUST be computed from the post-flush content

#### Scenario: A stale target fails loudly

<!-- @e2e exclude covered by tests/vitest/editorDelivery.spec.js::fails loudly naming a target that is gone, and changes nothing (vitest) — the delivery logic is asserted against a fake connector without a browser; the test asserts the error names the missing text, nothing was changed and no approximate location was used -->

- **GIVEN** an edit whose target text no longer matches the document
- **WHEN** delivery is attempted
- **THEN** it MUST fail with a message naming the text it could not find
- **AND** MUST NOT apply the change at an approximate location

### Requirement: An edit MUST be expressed as text to match, never as an offset

A delivered edit MUST identify its target by content. Absolute positions MUST NOT
be used.

Between the flush and the delivery the user may keep typing. Content-addressed
edits survive unrelated typing; positional ones silently corrupt the document when
anything earlier changes length.

#### Scenario: Typing elsewhere does not misplace the edit

<!-- @e2e exclude covered by tests/vitest/editorDelivery.spec.js::survives typing elsewhere, because it matches text not positions (vitest) — the delivery logic is asserted against a fake connector without a browser; the test types a new sentence before the target and asserts the intended text is still the one replaced -->

- **GIVEN** an edit prepared for a document
- **AND** the user types in an unrelated paragraph before it is applied
- **WHEN** the edit is delivered
- **THEN** it MUST still replace the intended text

### Requirement: Suite-specific code MUST be confined to delivery

Computing an edit MUST remain suite-independent. Only DELIVERY may vary per suite,
behind one interface, and a suite with no adapter MUST degrade to a refusal.

⚠️ ADR-087 §5 bans a per-suite dependency. This is the one place divergence is
unavoidable — ONLYOFFICE and Euro-Office expose a connector object, Collabora uses
`postMessage`, and there is no common client API. The line that keeps §5 satisfied
is that no adapter decides WHAT changes: an adapter that starts computing edits has
crossed it.

The connector object belongs to the document server's Automation API, which the
community ONLYOFFICE and Euro-Office servers do not ship (measured live 6 Dec 2026:
no `createConnector` in the `api.js` of ONLYOFFICE Docs 10.0.0 or Euro-Office 9.3.8).
A suite declared without an adapter MUST be named in the refusal, and a read of a
document open there MUST NOT announce a save, because nothing on the page saves it.

#### Scenario: A suite whose server offers no connector is refused by name

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAnEditorWithoutAnAdapterRefusesByName and tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAReadOfADocumentOpenWithoutADeliveryAnnouncesNoSave (phpunit) — no rendered surface here; the tests assert the read says the document cannot take a change and announces no save, and the edit is refused naming the suite with editForAgent never called -->

- **GIVEN** a document open in Euro-Office, declared without an adapter
- **WHEN** the agent reads it
- **THEN** the read MUST say the document cannot take a change while it is open, and MUST NOT announce a save
- **WHEN** the agent edits it
- **THEN** the edit MUST be refused naming Euro-Office, and the stored file MUST be unchanged

#### Scenario: Manipulation logic sees no suite

<!-- @e2e exclude covered by tests/unit/Service/Editing/EditorEditPlanTest.php::testTheManipulationCodeNamesNoSuite (phpunit) — no rendered surface here; the test tokenises the edit-computing code and asserts none of the declared suites is named -->

- **GIVEN** the code that computes a document edit
- **WHEN** it is reviewed
- **THEN** it MUST contain no reference to any office suite

#### Scenario: An unknown suite refuses rather than guesses

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAnEditorWithoutAnAdapterRefusesByName (phpunit) — no rendered surface here; the test asserts the refusal names the suite and says the edit can be written directly with the document closed -->

- **GIVEN** a document open in a suite with no delivery adapter
- **WHEN** an agent edit is attempted
- **THEN** it MUST refuse
- **AND** the refusal MUST name the suite and say the direct path would work with the document closed

### Requirement: An agent-proposed edit MUST remain attributable after the editor saves it

When an edit is delivered through an editor, the audit record MUST still show that
an agent proposed it.

The direct path writes a `generatedDocument` audit row. An editor-delivered change
is saved by the editor under the user's own account, so without this the agent's
authorship disappears exactly when the feature becomes the normal route.

#### Scenario: Editor-delivered edits are audited

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAnEditorDeliveredEditIsAudited (phpunit) — no rendered surface here; the test asserts the generation record is made under the user and says the document agent proposed it through the suite -->

- **GIVEN** an agent edit delivered through an open editor
- **WHEN** the audit trail is read
- **THEN** it MUST record that an agent proposed the change, and which agent

### Requirement: The agent MUST say that it is going to save the user's document

Before flushing an editor's unsaved state, the agent MUST state that it will do so.

Force-saving commits whatever the user had typed. That is usually welcome and it is
still a side effect the agent caused without being asked for it.

#### Scenario: The flush is announced

<!-- @e2e exclude covered by tests/unit/Service/Editing/DocumentAgentServiceEditorDeliveryTest.php::testAReadOfAnOpenDocumentAnnouncesTheSave (phpunit) — no rendered surface here; the test asserts the read of an open document says the document will be saved first -->

- **GIVEN** a document with unsaved changes
- **WHEN** the agent prepares to edit it
- **THEN** it MUST tell the user their document will be saved first
