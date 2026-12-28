# Portal consent actions

## Why

A data subject named in a document that is to be published under the Woo can read their consent on the portal, but can only answer by e-mail. The portal contribution lists consent and objection as deferred actions. This change lets the subject give consent or object, with a reason, on the portal before the objection deadline.

## What changes

- `PortalContributionProvider` declares `consent` and `object` as contract-v2 endpoint row actions on the data subject's own consents, at `substantial` trust, scoped by the `contactId` claim.
- A new receiver, `PortalConsentReceiverController`, verifies portaliq's `X-Portal-Subject` assertion the way the signing receiver does, takes the subject from the `contactId` claim and fails closed with 403 while the claim is missing.
- `PortalConsentActs` binds the subject to the consent (the claim against the consent's `contactRef`), refuses an objection after `objectionDeadline`, and records the answer through `ConsentService::updateConsentStatus`, the path a staff member's update takes, so the status event, its evidence and `objectionReceivedAt` are written the same way.

## Out of scope

The consent-document upload and the inbox notifications for the subject. They become their own stories.

## Depends on

portaliq forwarding the subject's `contactId` claim, as the signer receiver depends on `signerEmail`. Until it does, every act answers 403, which is the intended safe posture.

Spec: openspec/specs/consent-management/spec.md
