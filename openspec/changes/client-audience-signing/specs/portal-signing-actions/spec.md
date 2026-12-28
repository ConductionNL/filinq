# Portal signing actions (delta)

## MODIFIED Requirements

### Requirement: Signer identity is derived server-side, never from the client (REQ-DDPSA-003)
After signature validation the receiver MUST derive the acting signer's identity ONLY from the verified assertion, NEVER from the request body, query, or `Authorization` header. It MUST require `audience` to be `signer` or `client` (a client portal's contact asked to sign, scoped by the same claim) and re-check `trust` server-side to be at least `substantial` (defence in depth — portaliq already gates the action, but the receiver MUST NOT rely on that); any other audience or a lower trust MUST fail closed with `403`. The signer's scoping identity is the invited email carried as the assertion's resolved `signerEmail` scope claim; the receiver MUST take that email from the verified assertion only and MUST fail closed with `403` when no signer-identifying claim is present. A client-supplied email, `userId`, `subjectRef` or `claims` value MUST NEVER influence the resolved identity.

#### Scenario: Identity comes from the assertion and client-supplied identity is ignored
- **GIVEN** a valid assertion whose `audience` is `signer`, `trust` is `substantial`, and which carries the resolved `signerEmail` scope claim
- **AND** a request body that also contains an `email` and a `userId` naming a DIFFERENT signer
- **WHEN** the receiver resolves the acting signer
- **THEN** the identity used is the assertion's `signerEmail`, and the body's `email`/`userId` are ignored entirely
- **AND** an assertion with `audience` other than `signer` or `client`, with `trust` below `substantial`, or with no signer-identifying claim is rejected `403`
- @e2e exclude server-derived-identity contract with no Filinq UI surface — covered by PHPUnit (tests/unit/Controller/PortalSigningReceiverControllerTest.php)

#### Scenario: A client contact signs through the receiver
- **GIVEN** a valid assertion whose `audience` is `client`, `trust` is `substantial`, and which carries the resolved `signerEmail` scope claim of an invited signer on the target request
- **WHEN** the receiver handles a `sign` act
- **THEN** the act runs through `SigningService::sign()` as that invited signer, exactly as for the `signer` audience
- @e2e exclude server-derived-identity contract with no Filinq UI surface — covered by PHPUnit (tests/unit/Controller/PortalSigningReceiverControllerTest.php::testAClientContactSignsAsTheInvitedSigner)

#### Scenario: No claim, no rows
- **GIVEN** a client account without an admitted `filinq.signerEmail` claim
- **WHEN** it reads `signerSigningRequests` or forwards a sign act
- **THEN** no row is listed, and the receiver answers `403` without reaching the signing service
- @e2e exclude server-derived-identity contract with no Filinq UI surface — covered by PHPUnit (tests/unit/Controller/PortalSigningReceiverControllerTest.php::testAClientWithoutASignerEmailClaimReturns403)
