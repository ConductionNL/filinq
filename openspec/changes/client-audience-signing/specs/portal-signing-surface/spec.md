# Portal signing surface (delta)

## ADDED Requirements

### Requirement: A client portal's contact gets the signer manifest (REQ-DDPSS-006)

`OCA\Filinq\Portal\PortalContributionProvider` MUST list `client` among its audiences and MUST return, for a subject with `audience: 'client'`, exactly the manifest it returns for the `signer` audience: the `signerSigningRequests` and `signerRecords` collections, each scoped by the `signerEmail` claim, and the `sign`, `decline` and `viewDocument` actions. No collection of the `client` manifest MAY be scoped by the organisation alone. The `data-subject` and `signer` manifests MUST stay as they are.

#### Scenario: A client contact sees the document awaiting their signature
- **GIVEN** a Filinq signing request "Verwerkersovereenkomst 2027" with a signer record for sanne@noorderwaard.nl, status PENDING
- **AND** Sanne's client portal account carries the claim `filinq.signerEmail` = sanne@noorderwaard.nl, admitted by Filinq
- **WHEN** portaliq asks Filinq's contribution for the `client` audience
- **THEN** the manifest holds the `signerSigningRequests` collection with its `sign`, `decline` and `viewDocument` row actions, exactly as for the `signer` audience
- @e2e exclude backend-only manifest rendered inside portaliq, not Filinq — covered by PHPUnit (tests/unit/Portal/PortalContributionProviderTest.php::testClientAudienceGetsTheSignerManifest)

#### Scenario: Other audiences unchanged
- **GIVEN** the `data-subject` and `signer` audiences
- **WHEN** their manifests are built
- **THEN** they are byte-for-byte what they were before (the golden test stays green)
- @e2e exclude backend-only manifest — covered by PHPUnit (tests/unit/Portal/PortalSignerManifestGoldenTest.php)
