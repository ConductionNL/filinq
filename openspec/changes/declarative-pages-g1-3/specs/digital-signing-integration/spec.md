## ADDED Requirements

### Requirement: The signing request page is a declared detail page over the request endpoint

The SigningRequestDetail page on `/signing/:id` SHALL be a manifest detail page over `GET api/signing/requests/{id}` and SHALL NOT be a routed custom page. Its header SHALL name the request by its document name, show the request status as a pill and show the signature level, signing mode and provider. It SHALL list the recipients of the request, each with its role and state, and the audit trail read from `GET api/signing/requests/{id}/audit`. Everything the old page let a reader do SHALL stay reachable from the page, through the `SigningRequestActions` section it mounts, with the same rights check: Linked apps, the envelope panel, signing again after an identity step-up, Verify, the signing evidence and Withdraw. A request that does not exist, or that the reader may not see, SHALL show the shared not-found state, because the endpoint answers not found for both.

#### Scenario: The page shows the routed request
@e2e tests/e2e/workflows/signing-workflow.spec.ts

- **GIVEN** a signing request the reader created for a document
- **WHEN** the reader opens `/signing/{id}`
- **THEN** the header shows the document name and the request status
- **AND** the page shows the Recipients and Audit Trail cards and mounts the actions section

#### Scenario: Recipients show their role and state
@e2e exclude covered by vitest `tests/vitest/signingRequestDetailPage.spec.js`, which asserts the recipients list reads the record's `recipients` with a pill for every recipient state

- **GIVEN** a request with a signer who signed and an accept-only recipient who is still waiting
- **WHEN** the reader opens the request
- **THEN** each recipient is a row with its role and a Signed or Waiting pill

#### Scenario: Only the creator of an open request can withdraw it
@e2e exclude covered by jest `src/views/signing/SigningRequestActions.withdraw.spec.js`, which asserts the Withdraw action shows only to the creator of an open request and shows the server's refusal

- **GIVEN** an open request created by someone else
- **WHEN** the reader opens the request
- **THEN** Withdraw request is not offered

#### Scenario: An unknown request shows the not-found state
@e2e exclude the endpoint answers 404 for an unknown or unreadable id (SigningController::showRequest), and the shared detail page draws its not-found state for a 404; covered by the page's own tests in @conduction/nextcloud-vue

- **GIVEN** an id that no request has, or a request the reader may not see
- **WHEN** the reader opens `/signing/{id}`
- **THEN** the shared not-found state renders

### Requirement: The signature verification page is a declared detail page over the verify endpoint

The SignatureVerification page on `/signing/verify/:fileId` SHALL be a manifest detail page over `GET api/signing/verify/{fileId}` and SHALL NOT be a routed custom page. Its header SHALL name the file, show the document verdict (verified, tampered, unverifiable or mixed) as a pill and list each signature with its signer, its status and its reason. The page SHALL show what the signing engine answers and SHALL NOT compute or assert a validity of its own. Verify SHALL stay reachable from the signing request detail page, and a file the reader may not see SHALL show the shared not-found state. A file id other than the one of a request is verified by opening its address.

#### Scenario: The page shows the verdict of the routed file
@e2e exclude covered by tests/vitest/signatureVerificationPage.spec.js: the page is declared as a detail page over the verify endpoint with the verdict as its pill and the signatures as rows; no stack ran to open it in a browser.

- **GIVEN** a signed file whose signatures the signing engine can check
- **WHEN** the reader opens `/signing/verify/{fileId}`
- **THEN** the header shows the file name and the verdict, and each signature is listed with its status
