# Tasks: portal-signing-actions

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 12.
     Acceptance criteria are plain bullets, not checkboxes. -->

## Prerequisites (apply-blockers)

- [x] **BLOCKED (external, go-live only)**: Confirm the portaliq A6 amendment that forwards the resolved `signerEmail` scope claim in the `X-Portal-Subject` assertion (design.md Open Question 1, option a) is landed — OR the subjectRef→email callback (option b). The Filinq receiver fails closed `403` without a signer-identifying claim, so this gates go-live, not authoring — the receiver, verifier and entrypoint below are fully implemented and unit-tested against the frozen contract as specified.
  - 2026-10-30: the portaliq side is landed. portaliq#833 (merged 2026-09-28) resolves an action's declared `scopeClaim` server side (`ActionScopeResolver`) and adds it as a tenth claim to the signed `X-Portal-Subject` assertion (`PortalJwtService::createAssertion()`), answering 403 before the forward when it does not resolve. What is left is on filinq's side, the task below.
- [x] Declare the signer claim on the portal actions (sig-external go-live dependency on portaliq#833): in `lib/Portal/PortalContributionProvider.php` give the `sign` and `decline` row actions `rowField: signingRequestId` and `scopeClaim: signerEmail`, so portaliq resolves the signer's email and forwards it to `PortalSigningReceiverController`; unit test the declaration in `tests/unit/Portal/PortalContributionProviderTest.php` (REQ-DDPSA-001)
  - Done on development (f8912170a): `PortalContributionProvider::signerActions()` gives `sign` and `decline` `rowField: signingRequestId` and `scopeClaim: signerEmail`; pinned in `PortalContributionProviderTest` (the row-action contract test). The live acceptance check stays with the issue-closing task below.
  - Acceptance: with portaliq on `development`, a resident signs a document from its row and the receiver records the signature for the invited `signerRecord`; without the claim the receiver still fails closed 403.
- [x] Confirm the shared-secret sourcing (design.md Open Question 3): the verifier reads portaliq's `jwt_signing_secret` instance secret server-side (`IConfig::getAppValue('portaliq', 'jwt_signing_secret', '')`, falling back to `getSystemValue('secret', ...)`); fails closed `401` when unset or < 16 chars — unit-tested (`testUnusableSecretFailsClosed`, `testAppConfigSecretTakesPrecedence`, `testInstanceSecretFallback`).

## Implementation

- [x] Extend `lib/Portal/PortalContributionProvider.php` — signer manifest actions (REQ-DDPSA-001)
  - Added exactly `sign` (POST), `decline` (POST), `viewDocument` (GET) as `{id,label,endpoint,method,minTrust:'substantial'}`; endpoints are instance-local relative paths under `/apps/filinq/api/portal/signing/`. Class stays plain/dependency-free; `data-subject` `actions` stays `[]`. EUPL-1.2/SPDX docblock + `@spec` tags.

- [x] Ship `lib/Portal/PortalAssertionVerifier.php` (REQ-DDPSA-002)
  - Verifies HS256 vs the portaliq-managed shared secret; accepts `alg == HS256` ONLY (defeats `none`/alg-confusion); requires `iss=portaliq`, `use=assertion`, unexpired `exp`, and the frozen claim set; returns the derived claims or fails closed. No client input, no `Authorization` header.

- [x] Ship `lib/Controller/PortalSigningReceiverController.php` (REQ-DDPSA-003/004/006/007)
  - Three `#[PublicPage]` + `#[NoCSRFRequired]` routes; derives identity server-side (audience==signer, trust>=substantial, `signerEmail` from the verified assertion — never body); rejects a `signingRequestId` that is a URL/path (SSRF); resolves the invited `signerRecord` (email+signingRequestId) via OpenRegister; uniform not-authorised (no existence oracle); fails closed 401/403/404/502; never echoes raw exception text.

- [x] Add the verified-actor entrypoint to `lib/Service/SigningService.php` (REQ-DDPSA-005)
  - Accepts an already-resolved verified external `signerRecord` as actor; asserts against `signer['email']` instead of the Nextcloud uid; keeps the belongs-to-request C4 check, terminal-state status machine, MAC binding and audit write UNCHANGED; default (no actor) behaves exactly as before (byte-identical to the pre-change behaviour).

- [x] Wire `sign`/`decline`/`viewDocument` through the honest primitive + audit (REQ-DDPSA-005/006)
  - `sign`/`decline` call `SigningService` with the resolved actor; `decline` carries the client `reason`; `viewDocument` returns `{documentName,mimeType,contentBase64}` from `signingRequest.documentFileId`, IDOR-scoped identically; each act writes a signing-audit entry recording the portal email (namespaced `portal:<email>`) + assertion `jti`.

- [x] Register the three routes in `appinfo/routes.php`
  - Paths exactly match the manifest endpoints; each controller method carries `#[PublicPage]` + `#[NoCSRFRequired]`.

## Testing & quality

- [x] Unit tests `tests/unit/Portal/PortalContributionProviderTest.php` (extend)
  - Pins the three signer actions (ids, methods, `minTrust`, relative endpoints); asserts `data-subject` `actions` stays empty; register-drift pin covers `documentFileId`.

- [x] Unit tests `tests/unit/Portal/PortalAssertionVerifierTest.php` + `tests/unit/Controller/PortalSigningReceiverControllerTest.php`
  - Fail-closed matrix: missing/expired/wrong-`alg`/wrong-`iss`/wrong-`use`/bad-sig assertion → 401; no secret → 401; wrong audience / low trust / no signer claim → 403; cross-signer + non-existent request → identical result, `SigningService` never called; URL `signingRequestId` rejected; happy-path sign/decline/viewDocument; downstream failure → 502.

- [x] Newman receiver contract `tests/integration/portal-signing-actions.postman_collection.json` (the directory CI's Newman job globs; `tests/newman` was folded into it): written 2026-10-09, the fail-closed half, 9 cases: each of sign, decline and viewDocument answers a JSON 401 without an assertion, with a malformed one and with an unsigned `alg: none` one. (not run: needs a running instance with this branch; CI's Newman job runs it.) The happy path waits on portaliq's A6 `signerEmail` forward.
  - Run live (Nextcloud 34 + MariaDB, OpenRegister main, filinq development): 9 requests, 18/18 assertions; each of sign, decline and viewDocument answers a JSON 401 without, with a malformed and with an unsigned `alg: none` assertion.

- [x] Pass the quality gates (re-confirmed 2026-07-24 after a second merge of origin/development, baseline = origin/development @ 6b4f69d5): `php -l` clean; PHPCS 0 errors fleet-wide (183 warnings vs baseline 196 — fewer, zero new) on every touched file; the full unit suite is green — **1053/1053** in the `nextcloud:34.0.0-apache` container vs baseline **998/998** (+55, zero regressions); PHPStan **2 pre-existing unrelated errors** identical to baseline; Psalm **1 pre-existing unrelated error** identical to baseline; route-auth/route-reachability satisfied (`#[PublicPage]`/`#[NoCSRFRequired]` on all 3 routes, routes.php entries match controller methods).

- [x] `openspec validate --type change portal-signing-actions --strict` → **valid** (re-run 2026-07-23).
- [x] **DONE 6 Dec 2026**: closing Conduction/filinq#160 requires live-verify evidence — the A6 `signerEmail` claim forward from portaliq is still not landed (go-live blocker, not an authoring blocker; see Prerequisites above). The issue was NOT closed. 2026-10-30: portaliq#833 landed the forward; the claim declaration on filinq's side (Prerequisites) is what remains before the live check.
  - Live, filinq half (29 Nov 2026, sandbox Nextcloud 34 + MariaDB, OpenRegister main, portaliq and filinq development): assertions minted with portaliq's own `PortalJwtService::createAssertion()` over its `jwt_signing_secret`, posted to the receiver. Without the `signerEmail` claim, with trust `low`, or for an address that is not invited: 403; a malformed assertion: 401. With Carla's claim, every act answered 502 at first: the receiver has no session and no organisation, so `SigningService` read the request and the signer record as missing ("not found in any magic table"). Fixed in this PR: the act runs through `SystemContextSeam` after the binding holds (row in `docs/authorization-decisions.md`). After the fix: Carla signs (200, `SIGNED`, SES), Bert gets his turn mail, Bert's `viewDocument` answers 200, Bert's decline sets the request to `DECLINED` and mails the initiator. Still open for this task: the walk through portaliq itself (a resident on a substantial session whose account carries `claims.filinq.signerEmail`, signing from the row), then closing filinq#160.
  - Blocked 5 Dec 2026 (app lane filinq): the walk needs portaliq installed with a resident on a substantial-assurance session; portaliq is not one of this lane's repositories, so it goes to a portaliq lane (NOTE in COORDINATOR-QUEUE.md).
  - Walked 6 Dec 2026 (pipelinq overflow): Nextcloud 34.0.6 + PostgreSQL 16 (php -S), OpenRegister main c48cc5d6, filinq development 135f3450, portaliq development a88f491 (built), pipelinq development e60cc035. A portal `gk` on the default organisation with OIDC provider `generic` against a sandbox OIDC provider that answers `acr: substantial` (loaMap substantial -> substantial, claimMap audience signer): the resident's session is audience `signer`, trust `substantial`; their portal account carries `claims.filinq.signerEmail` info@goudenkorst.example. Mijn omgeving lists Filinq's two collections; "Documenten die op mijn handtekening wachten" lists only that signer's requests. (1) Pipelinq's quote OFF-2026-0201, sent for signing from the lead: the row-scoped forward `POST /portal/api/collections/filinq/signingRequest/<id>/actions/sign` answered 200 `{status: SIGNED, assurance: SES}`, the request went COMPLETED, and pipelinq's quote recorded signingStatus signed, signedAt, signedBy and the signed copy beside the original. (2) In Chromium: the row's Ondertekenen opens the sign dialog, ticking "Ik heb dit document gelezen en ik onderteken het." and Ondertekenen shows "U hebt Offerte.pdf ondertekend."; the request went COMPLETED; 0 page errors. Before `signing_verification_secret` was set, the receiver answered 502 (native SES needs it), as designed.

## Quality checklist

- Every MUST in the spec has a unit or Newman test; the fail-closed matrix and the no-cross-signer-IDOR guard are explicitly asserted (`SigningService` never called on a non-authorised path).
- Manifest labels ship in English source (i18n policy); portaliq owns portal-side translation.
- No register JSON change — every referenced property (`signerRecord.email/signingRequestId`, `signingRequest.documentFileId`) verified against HEAD.
- No Filinq UI ships (the signing frontend is portaliq's SPA) — no Playwright; receiver covered by PHPUnit + Newman.
- `openspec validate portal-signing-actions --strict` passes.
