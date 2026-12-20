# companion-page-context Specification

## Purpose

Filinq pages tell the AI companion which document or folder they show, so a question asked there is scoped to it and the answer cites it (hermiq `chat-about-a-document-cites-its-sources`).

## Requirements

### Requirement: The companion knows the document or folder a page shows (REQ-CKOD-001)

A filinq page that shows one document MUST set the companion context to
`pageKind: "document"` and that document's file id; a dossier page MUST set
`pageKind: "folder"` and the dossier's home folder id. Leaving the page MUST
take the file id back out of the context.

#### Scenario: A document page

<!-- @e2e exclude covered by tests/vitest/companionContext.spec.js::the file viewer points the companion at the open file, and releases it on leaving (vitest) — the context object is asserted without a browser; the test asserts opening file 4711 gives the context fileId 4711 and pageKind document -->

- **GIVEN** the file viewer showing file 4711
- **WHEN** the companion opens
- **THEN** its context carries `fileId: 4711` and `pageKind: "document"`

#### Scenario: A dossier page

<!-- @e2e exclude covered by tests/vitest/companionContext.spec.js::a dossier points the companion at its home folder, and releases it on leaving (vitest) — the context object is asserted without a browser; the test asserts a dossier with home folder 88 gives the context fileId 88 and pageKind folder -->

- **GIVEN** a dossier whose home folder is 88
- **WHEN** the companion opens on that dossier
- **THEN** its context carries `fileId: 88` and `pageKind: "folder"`

#### Scenario: Leaving the page

<!-- @e2e exclude covered by tests/vitest/companionContext.spec.js::the file viewer points the companion at the open file, and releases it on leaving and tests/vitest/companionContext.spec.js::a dossier points the companion at its home folder, and releases it on leaving (vitest) — the context object is asserted without a browser; the tests assert unmounting the page removes the file id and returns the page kind to custom -->

- **GIVEN** the companion context points at a document
- **WHEN** the user leaves the page
- **THEN** the context no longer carries that file id

### Requirement: The dossier detail names its home folder (REQ-CKOD-002)

The dossier detail response MUST carry `folderId`, the id of the dossier's home
folder, or null when it has none.

#### Scenario: A dossier with and without a folder

<!-- @e2e exclude covered by tests/unit/Service/DossierManagementServiceTest.php::testDetailNamesTheHomeFolder and tests/unit/Service/DossierManagementServiceTest.php::testDetailWithoutAHomeFolderNamesNone (phpunit) — a response field with no page of its own; the tests assert the detail of a dossier with home folder 4242 carries folderId 4242 and one without a folder carries folderId null -->

- **GIVEN** a dossier with home folder 4242, and one without
- **WHEN** each detail is read
- **THEN** the first carries `folderId: 4242` and the second `folderId: null`
