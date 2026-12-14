# filinq-api-reach-read and filinq-api-reach-write

Every route of filinq's own controllers in `appinfo/routes.php` (348 routes; the
`/api/v1/` aliases answer from the same controllers and are not counted twice).
`-read` holds the GET routes, `-write` the POST, PUT, PATCH and DELETE routes, one
folder per controller. CI runs them with `base_url`, `admin_user` and
`admin_password` (no environment file). Each route gets:

- an anonymous call that must be refused (401/403) and must not return data. The
  public routes (verification pages, portal signing, webhooks) assert their
  anonymous answer instead.
- a non-admin call: 403 where the route is admin-only, otherwise its answer.
- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404 or 400); writes are sent with an
  empty body, so they assert the refusal of missing fields.
- brute-force protected and rate-limited routes get one anonymous call only, where
  a 429 also counts as a refusal.

Admin calls left out on purpose, because with an empty body they change the
shared instance (settings, scans, imports, the finality rules); their anonymous and
non-admin refusals still run: settings#update, settings#load, settings#create,
setup#saveConfig, settings#integrityScanStart, finalDocument#applyStateChange,
scanIntake#declareProfiles, emailIngestion#scan, emailIngestion#updateSettings,
mailArchiveImport#updateSettings, waarmerkSettings#update,
organisationSettings#update, signerIdentitySettings#update,
detectionProviderSettings#update, detectionProviderSettings#test,
fieldFill#setEnabled, anonymiserWarning#dismiss, anonymiserWarning#reset.

## Routes that used to answer 500

On 7 Dec 2026 39 routes answered 500 to a made-up id or an empty body, so their
admin and non-admin calls were left out. They now answer 404 (unknown id), 403
(a policy surface the caller may not use) or 400 (missing fields), and every one
of them carries its anonymous, non-admin and admin call again. A new route that
answers 500 to a made-up id is a bug to fix, not a call to leave out.

`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. Nothing depends on demo data.

## filinq-api-file-flows

The 23 routes whose `{fileId}` must be digits (`\d+`) never saw a request from
the reach collections: their made-up uuid does not match the route, so the router
answered before the controller ran. `filinq-api-file-flows` uploads a one-page PDF
and a text file over WebDAV into a fresh folder and calls every such route on
them: conformance and accessibility (PDF/A, PDF/UA), password removal, document
review, the redaction-output check, page and document scope redaction (decide,
list, burn page 1, withhold a whole document), pseudonymisation status of the
burned copy, OCR, sanitization, classification, plus the entity-relation and
contract-suggestion decisions and the bearer-token report render. Each route gets
the admin answer with its body shape, an error path, a second user who cannot
open the file (refused with no data) and an anonymous call (401). Routes that need
a tool CI may lack (veraPDF, Tesseract) accept the tool's result or its documented
503. Setup creates the user and app passwords; teardown revokes them and deletes
the folder and the user.

It found that withholding a whole document (`POST /api/anonymization/scope/{fileId}/commit`
with `scope=document`) answered 500: `anonymizationLink.anonymizedFileId` was
required, so OpenRegister made its column NOT NULL, while a withheld link has no
copy by design.

## Body shapes (12 Dec 2026)

`-read` requests that asserted only a status now also pin what came back, guarded on
that status: an error body's `error`/`message` string and its keys, a success body's
top-level keys and their JSON types, an array, or the Content-Type of a non-JSON
answer (76 requests, recorded twice on a clean Nextcloud 34 + PostgreSQL 16 with
`strengthen.py` from the cov tools on the state branch). The identity callback calls
(non-admin, admin) no longer follow the 303 they assert, and check it leads back to
the signing folder with `stepUp=failed`.

`-write` got the same pass (253 requests). Its empty-body `POST /api/case-archive/manifest`
calls (non-admin, admin) now assert the 400 that names the missing register, schema and
id (the answer since #2791) instead of the old 200 with an empty bundle.

## filinq-api-consent-flow

Depth for `api/consents`, which the reach collections only call with made-up ids:
create, show, list by document, the status-move table and the evidence rule, the
status event log, field length limits, ownership (a non-owner gets 404 for show and
update, the list is filtered, an owner who is no officer gets 403 on update) and
the anonymous refusal. Consent records cannot be deleted through the API, so each
run uses its own document id; the non-admin user is created and removed by the
collection. The controller's own ownership check is backed by OpenRegister's RBAC, so
the ownership requests stay green when only the controller check is removed; the
evidence rule, the length limits and the officer rule turn red when removed.

## filinq-api-document-tools

Depth for `api/comparison/compare` and `api/validation/validate` on real uploaded
text files: the hunks and summary of a changed pair, an identical pair, an unknown
file or version (404 `not-found`), malformed subjects (400), another user's files
(404 without any file text) and the anonymous refusal. It found that a `fileId` sent
as a string (`"710"` or `"abc"`) answered 500 `Comparison failed` (a TypeError in
`DocumentComparisonService::resolveFile`); `ComparisonController` now casts a digit
string to int and answers 400 for anything else.

## filinq-api-final-flow

Depth for `api/documents/{fileId}/final`, `/final/correction` and `/audit` on a real
uploaded file: a fresh document is not final, finalising needs a reason and records
the actor and a SHA-256 checksum, the checksum matches, a second finalise answers 409
and names the correction, a correction is a draft that supersedes the final version,
unfreezing needs a reason and leaves its mark, other users and anonymous callers are
refused. It found that `GET /final` answered a user who cannot read the file with the
final reason, actor, document name and checksum once the version was unfrozen (a
final version answered 404 through the register's rules). The controller now resolves
the file for the caller first, so every state answers 404 `Document not found`.
