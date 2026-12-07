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
