---
kind: code
depends_on: [hermiq-ai-tooling]
---

# Proposal: agent-letter-lands-in-files

## Why

`hermiq-ai-tooling` names one walkthrough as the reason the signing tool
exists: "generate the contract from the template and send it for signing",
`generateCorrespondence` then `startSigningRequest`. Run live on 6 Dec 2026
(Nextcloud 34, PostgreSQL 16, Hermiq on a local model), it stopped after the
first step:

- `generateCorrespondence` sat on `CorrespondenceService::generate()`, which
  answers the rendered bytes. A PDF or DOCX does not JSON-encode, so the
  agent received `false`.
- Nothing was saved in Files, so `startSigningRequest` had no
  `documentFileId` to take.

## What changes

- The tool `generateCorrespondence` moves to a new method,
  `CorrespondenceService::generateIntoFiles()`. It runs the same generation
  (template, data, huisstijl, render, correspondence entry with the signed-in
  user as generator), saves the letter in the invoking user's `DocuDesk`
  folder (the folder My documents shows) through `DocumentStorageService`,
  and answers `fileId`, `path`, `name`, `format`, `warnings` and
  `correspondenceId`, never the bytes.
- `generate()` keeps its signature and answer for the in-app routes and loses
  the attribute. The tool name, scope and hints are unchanged.
- Without a signed-in user the tool refuses (401) before anything is
  generated.

## Impact

- `lib/Service/CorrespondenceService.php`
- `tests/unit/Service/CorrespondenceServiceTest.php`,
  `tests/unit/Service/Editing/DocumentAgentServiceTest.php`
- Spec `filinq-mcp-surface`: the generation requirement names the new method
  and the answer shape.
