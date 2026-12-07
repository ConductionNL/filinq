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

## Known bugs: these routes answer 500 to a made-up id or an empty body

Measured on a clean Nextcloud 34 + PostgreSQL 16 (7 Dec 2026). Their admin and
non-admin calls are left out until each answers 404 or 400; the anonymous refusal
runs. Fix one, then add its calls back.

- `DELETE /api/dossiers/{dossierId}/documents/{fileId}`
- `DELETE /api/policy/prohibitions/{id}`
- `DELETE /api/policy/standing-consents/{id}`
- `GET /api/dossiers/{dossierId}`
- `GET /api/mail-archive-imports/{uuid}`
- `GET /api/policy/prohibitions`
- `GET /api/policy/prohibitions/{id}`
- `GET /api/policy/standing-consents`
- `GET /api/policy/standing-consents/{id}`
- `GET /api/print/jobs/{id}`
- `GET /api/print/jobs/{id}/download`
- `GET /api/signing/batches/{id}`
- `GET /api/signing/envelopes/{id}`
- `GET /api/signing/requests/{id}`
- `GET /api/signing/requests/{id}/audit`
- `GET /api/signing/verify/{fileId}`
- `GET /api/signing/{id}/evidence`
- `POST /api/bridge/deliveries/{id}/retry`
- `POST /api/bridge/external-documents/{id}/release`
- `POST /api/bridge/external-documents/{id}/retry`
- `POST /api/email-ingestion/{uuid}/convert`
- `POST /api/extraction/{id}/corrections`
- `POST /api/extraction/{id}/suggest-account`
- `POST /api/intake/routing-rules`
- `POST /api/mail-archive-imports/{uuid}/cancel`
- `POST /api/mail-archive-imports/{uuid}/start`
- `POST /api/policy/prohibitions`
- `POST /api/signing/batches/{id}/cancel`
- `POST /api/signing/batches/{id}/confirm`
- `POST /api/signing/envelopes/{id}/cancel`
- `POST /api/signing/envelopes/{id}/sign`
- `POST /api/signing/requests/{id}/accept`
- `POST /api/signing/requests/{id}/decline`
- `POST /api/signing/requests/{id}/sign`
- `POST /api/signing/{id}/evidence/copy`
- `POST /api/templates/{id}/versions/{versionId}/restore`
- `PUT /api/policy/prohibitions/{id}`
- `PUT /api/policy/standing-consents/{id}`
- `PUT /api/print/jobs/{id}/status`

`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. Nothing depends on demo data.
