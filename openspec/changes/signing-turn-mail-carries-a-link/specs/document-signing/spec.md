## ADDED Requirements

### Requirement: The turn mail says where to sign

The mail filinq sends a signer when it is their turn MUST tell them where to act. A signer with a Nextcloud account MUST get the absolute address of the signing request in Filinq. A signer without an account MUST NOT be sent into Filinq, which they cannot open; their mail MUST point them to the portal they were invited through. When the app that asked for the signature recorded that portal's address on the signer (`portalUrl`, an absolute http(s) address), the mail MUST carry it; any other value MUST NOT be mailed.

#### Scenario: A signer with an account gets the address of the request

- GIVEN a native sequential signing request whose first signer has signed
- AND the next signer is the Nextcloud user `bert`
- WHEN it becomes bert's turn
- THEN bert's mail carries the absolute address `/apps/filinq/signing/<request id>` on this instance
- @e2e exclude a mail body; covered by PHPUnit (tests/unit/Service/Signing/SigningMailTest.php)

#### Scenario: A signer without an account is not sent into Filinq

- GIVEN a native signing request whose first signer is known only by the address `a@x.nl`
- WHEN the request is created
- THEN the mail to `a@x.nl` does not name Filinq
- AND it says to sign or decline through the portal where they were invited
- @e2e exclude a mail body; covered by PHPUnit (tests/unit/Service/Signing/SigningMailTest.php)

#### Scenario: A signer without an account gets the portal address the initiating app recorded

- GIVEN pipelinq raises a signing request whose signer entry is `{email: "a@x.nl", portalUrl: "https://portaal.example.nl/klant/ondertekenen"}`
- WHEN the request is created
- THEN the signer record holds that `portalUrl`
- AND the mail to `a@x.nl` says to sign or decline it in the portal at that address
- @e2e exclude a mail body; covered by PHPUnit (SigningMailTest, PortalAddressTest) and the live mail check in tasks.md

#### Scenario: A portal address that is not http(s) is dropped

- GIVEN a signer entry whose `portalUrl` is `javascript:alert(1)`
- WHEN the request is created
- THEN the signer record holds no `portalUrl`
- AND the mail keeps the wording without an address
- @e2e exclude a mail body; covered by PHPUnit (PortalAddressTest, SigningMailTest)
