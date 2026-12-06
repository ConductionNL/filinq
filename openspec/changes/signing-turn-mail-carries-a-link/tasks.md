# Tasks: signing-turn-mail-carries-a-link

- [x] 1 `SigningMail::turnStarted` words the mail per signer: an account signer gets `<filinq>/signing/<request id>` (absolute, through `IURLGenerator`), an accountless signer is pointed to the portal instead of Filinq. nl wording in `l10n/source/nl.json`.
  - `tests/unit/Service/Signing/SigningMailTest.php`: `testASignerWithAnAccountGetsTheAddressOfTheRequest`, `testASignerWithoutAnAccountIsNotSentIntoFilinq`, `testWithoutAUrlGeneratorTheAccountSignerKeepsThePlainWording`; the first two fail on the old code.
- [ ] 2 Put the portal address in the accountless signer's mail.
  - Open (6 Dec 2026, integriq-3): filinq does not know which portaliq site invited the signer, and portaliq has no resolver for "the signing page for this request". Needs the signing request to record its portal (set by the initiating app, e.g. pipelinq or dossiq) or a portaliq seam; DECISION in COORDINATOR-QUEUE.md.
- [ ] 3 Live: a turn mail to an account signer and to an accountless signer, read in the sandbox mail catcher.
