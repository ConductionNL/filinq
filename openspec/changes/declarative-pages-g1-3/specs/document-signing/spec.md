## ADDED Requirements

### Requirement: The signing folder page is a declared index over the folder endpoint

The SigningFolder page SHALL be a manifest index page over `GET api/signing/folder` and SHALL NOT be a routed custom page. It SHALL list only what the caller holds a pending signature, acceptance or mandate for, as the endpoint answers it, read on every visit, and SHALL offer no create, edit, copy or delete. Its rows SHALL be grouped by case, named by the case's label, else its reference, else its id (the entry's `caseLabel`). Each row SHALL show the document, the case, who asked, when, the deadline and the signature level. A row SHALL offer Read, which opens the document without leaving the folder; Accept, only for an accept-only recipient; and Fill in and sign, only for a document with fields for this signer. A selection SHALL be signed in one pass through `POST api/signing/folder/sign` from the Sign selected action, which SHALL show each document's outcome and offer the step-up for a document that asks for a stronger identity. A selected document with fields, or one the caller only accepts, SHALL be held back from the pass with the reason. The signer's delegations SHALL open from a Delegations header action. A signer sent back from a failed step-up (`?stepUp=failed`) SHALL be told their identity could not be confirmed. Every function SHALL keep its rights check, which the endpoints make.

#### Scenario: The signing folder groups its documents by case
@e2e openspec/specs/document-signing/spec.md#forty-decisions-on-nine-cases-one-folder

- **GIVEN** pending documents on two cases, one case without a label but with a reference
- **WHEN** the signer opens the Signing folder page
- **THEN** the rows are grouped under each case's label, and the case without a label under its reference

#### Scenario: A row offers the acts that fit it
@e2e exclude covered by vitest `tests/vitest/signingFolderPage.spec.js`, which asserts each row action's target and `visibleWhen` rule

- **GIVEN** one plain document, one with fields for the signer and one the caller only accepts
- **WHEN** the signer opens each row's actions
- **THEN** every row offers Read, the document with fields also offers Fill in and sign, and the accept-only document offers Accept

#### Scenario: Sign selected signs the plain documents and explains the rest
@e2e openspec/specs/document-signing/spec.md#a-signed-document-leaves-the-folder

- **GIVEN** a selection of a plain document and a document with fields
- **WHEN** the signer chooses Sign selected and confirms
- **THEN** the plain document is signed and leaves the folder, and the dialog says the other has fields to fill in on its row

#### Scenario: A document asking for a stronger identity offers the step-up
@e2e exclude covered by vitest `tests/vitest/signingFolderPass.spec.js`, which asserts the pass keeps the step-up hint of a refused document

- **GIVEN** a selected document that asks for a higher assurance than the signer's login
- **WHEN** the pass refuses it
- **THEN** the dialog shows the reason and a Confirm my identity button

#### Scenario: A failed step-up is explained on return
@e2e exclude covered by vitest `tests/vitest/stepUpReturnNotice.spec.js`, which asserts the notice fires on the signing folder route with `stepUp=failed` and not otherwise; the broker round trip needs an identity provider the e2e stack does not run

- **GIVEN** a signer whose step-up at the identity broker failed
- **WHEN** the broker sends them back to the signing folder with `stepUp=failed`
- **THEN** an error says their identity could not be confirmed and how to proceed
