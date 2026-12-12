# Tasks

## 1. The pages tell the companion what they show

- [x] File viewer: `pageKind: "document"` and the open file id; released on leaving
- [x] Dossier: `pageKind: "folder"` and the home folder id; released on leaving
- [x] Tests: `tests/vitest/companionContext.spec.js`

## 2. The dossier detail names its folder

- [x] `DossierManagementService::detail()` returns `folderId`
- [x] Tests: `testDetailNamesTheHomeFolder`, `testDetailWithoutAHomeFolderNamesNone`

## 3. Verify

- [x] A live check: open a document in filinq, the companion shows "Over dit document" and its answer cites that document
  - Blocked 5 Dec 2026 (app lane filinq): the companion's answer needs Hermiq with a configured language model, which the sandbox lanes do not have.
  - Done 6 Dec 2026 (helper-filinq-1): Nextcloud 34.0.6 + PostgreSQL 16.16, OpenRegister main, filinq and hermiq development, Hermiq on a local Qwen2.5-7B-Instruct (openai-compatible). Opened Raadsvoorstel-Marktplein from My documents (Dutch locale): the viewer sent `context: { appId: "filinq", pageKind: "document", fileId: <the open file> }` with the turn, the companion showed the "Over dit document" chip, and the answer (start 12 April 2027, eighteen lime trees) listed that file as source [1] linking to /f/<id>. Found on the way and fixed in the same PR: with a PDF open the viewer header squeezed the file name to one letter per line; the name now stays on one line with an ellipsis and the actions wrap.
