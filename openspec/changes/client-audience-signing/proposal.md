# Client audience signing

## Why
A client portal (portaliq, `client` audience) shows a client's contact their contract. When Filinq asks that contact to sign a new processing agreement, the document should appear on the same portal. Today Filinq's portal contribution answers only the `signer` audience, and the signing receiver accepts only `signer` assertions, so a client portal never lists the document and a forwarded sign act would be refused.

Source: ConductionNL/portaliq#5104 (client support contract, REQ-CSP-006, scenario "A new processing agreement to sign"). Its design question Q3 is decided: the signature stays Filinq's, on a Filinq signing request whose signer is the client's contact.

## What changes
- `PortalContributionProvider::getAudiences()` includes `client`, and `getContribution()` returns the signer manifest for it: the `signerSigningRequests` and `signerRecords` collections and the `sign`, `decline` and `viewDocument` actions, unchanged.
- `PortalSigningReceiverController` accepts an assertion whose `audience` is `signer` or `client`. Every other check stays: trust at least `substantial`, the invited email taken only from the verified `signerEmail` claim, and the invited signer record on the exact request.
- The `data-subject` and `signer` manifests do not change.

## Security
This widens who can read and act on signing requests, so the scope stays the admitted `signerEmail` claim, never the organisation alone. A client account without that claim lists no rows and cannot forward an act (403).

Story: ConductionNL/filinq#3303.
