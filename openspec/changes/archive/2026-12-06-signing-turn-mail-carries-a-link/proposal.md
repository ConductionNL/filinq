---
kind: code
---

# Proposal: signing-turn-mail-carries-a-link

## Why

When it is a signer's turn, filinq mails them (`SigningMail::turnStarted`). The
mail says "Open the signing request in Filinq to sign or decline it." and
carries no link. Seen live on 6 Dec 2026 (pipelinq overflow lane, filinq
development d96aea5 with pipelinq's "Send for signing"): a client who has no
Nextcloud account gets that mail and has nothing to click and no Filinq to open.
A colleague with an account has to find the request by hand.

## What changes

- A signer with a Nextcloud account (`signerRecord.userId`) gets the absolute
  address of the request in Filinq (`/apps/filinq/signing/<request id>`, the
  page the signer step-up already returns to) in the turn mail.
- A signer without an account is no longer told to open Filinq. Their mail
  says to sign or decline through the portal where they were invited.
- The portal address itself is not in the mail yet: filinq does not know which
  portaliq site invited the signer. That half stays open (task 2) until the
  signing request records it or portaliq offers a resolver.

## Out of scope

- External providers (ValidSign, LibreSign) mail their own signers; unchanged.
- The decline mail to the initiator; unchanged.
