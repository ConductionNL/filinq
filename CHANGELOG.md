# Changelog

## Unreleased

### Behavior changes
- **The batch anonymisation report names its organisation (`multi-tenant-hardening`).** The CSV from `GET api/anonymization/batch/{batchId}/report` has two more columns, `organisationName` and `organisationUuid`: the organisation the batch belongs to. The name is filled in only for an organisation you are a member of.
- **Prohibition and standing-consent records stay inside your organisation (`multi-tenant-hardening`).** The prohibition and standing-consent endpoints and the consent update no longer pass OpenRegister's access and organisation checks by flag, so a policy admin lists and changes the rules of the active organisation only. `publicationProhibition` 1.4.0 grants `filinq-prohibition-admins` beside the policy admins, and `publicationConsent` 1.6.0 grants `filinq-standing-consent-admins` read, update and delete of standing consents, so the people those endpoints admit keep their access. Anonymisation still applies every rule: it loads them as the system through the one logged seam, and a saved prohibition resolves the matching in-flight document consents through that same seam, so prohibition admins get no direct access to consent records. Register 8.57.0.
- **Four eyes when anonymising Woo documents (`redaction-four-eyes-setting`).** A new admin setting, Four eyes when anonymising (`redaction_four_eyes`: `woo`, `always` or `off`, default `woo`), stops the person who marked a document's findings as checked from also anonymising it. Under `woo` it applies to Woo runs: a dossier-scoped run, or a call with `wooCase: true`. The refusal is a 409 with reason `same_person`, and a run that does not say who is anonymising gets `anonymiser_unknown`. Batch and folder runs now pass their starter as the acting user and report a refused document with `refusal` next to its `reason`. If one officer both checks and anonymises dossier runs today, a colleague now has to anonymise, or an admin sets the choice to Off. A refused settings value is now answered 400 instead of 500.
- **Batch anonymisation now puts each copy in an `anonymised` subfolder (`anonymisation-batch-output-folder-layout`).** Like the folder flow, a batch run moves each redacted copy to `<source>/anonymised/<original name>` and returns that path in `anonymizedFilePath`. A rerun replaces a copy of the same name. Admins can rename the subfolder under Settings; a name with anything but lowercase letters, digits, hyphens or underscores is refused on save, with the characters named. Single-document anonymisation is unchanged.
- **ODT output and DOCX letters now go through the configured LibreOffice (`multi-format-output`).** They used the first `soffice` on the PATH, outside the conversion lock. They now use `filinq.conversion.libreoffice_binary_path`, respect `filinq.conversion.backends.libreoffice_enabled` and wait for the lock. Without LibreOffice both answer 503 with "LibreOffice is not available on this server".
- **Most PDFs now validate with warnings instead of passed (`pdfua-accessible-output`).** The four accessibility checks run on every PDF and default to `warning`, and most PDFs have no tags. Nothing is blocked. To keep the old verdicts, set the checks to `off` in `validation.profiles`.
- **An anonymisation with no live entity detector is now refused instead of producing a file (`anonymisation-fails-closed-without-a-detector`).** Before this, a run on an instance with entity detection switched off, with its detector down, or where filinq could not read OpenRegister's detector state wrote an "anonymised" copy with nothing removed and reported success. It now answers 503 with `detectionUnavailable` (`detection_disabled`, `detection_backend_unavailable` or `detection_state_unknown`) and writes nothing. Batch and folder runs mark the file as an error. If you anonymised documents while detection was off, run them again: those copies may still hold names.
- **Folder-analysis anonymisation outputs now land in a subfolder.** Redacted files are written to `<source-folder>/anonymised/<original-filename>` instead of `<source-folder>/<base>_anonymized.<ext>`. The subfolder name is tenant-configurable via `docudesk.anonymisation.output_subfolder_name` (default `anonymised`). Single-file anonymisation is unchanged. (`anonymisation-folder-output-folder-layout`)
- **Folder source-discovery excludes `_anonymized`-suffixed files.** Legacy redacted outputs from pre-layout runs are no longer included as sources for re-anonymisation; they are left as-is for operator cleanup. (`anonymisation-folder-output-folder-layout`)
- **Response field `anonymizedFilePath` reflects the subfolder location.** After a successful post-process move, `anonymizedFilePath` in the batch file entry points into the `anonymised/` subfolder. On move failure (permissions, disk error), the path is the legacy location and a `warning` field with `code: "MOVE_FAILED"` is attached to the file entry. (`anonymisation-folder-output-folder-layout`)

### Added
- **An agent edit reaches a document that is open in an office editor (`edit-through-the-open-editor`).** When `editDocument` answers `delivery: "editor"`, the new page script `filinq-editor-relay` (loaded on the pages of the declared editor apps and Files) applies the replacements through the open ONLYOFFICE / Euro-Office connector or Collabora frame, after counting each target in the live document; the user sees a toast with the outcome and can undo the change in the editor. New route `GET api/documents/{fileId}/text` reads a document back as the agent's readDocument does. Needs a companion built on nextcloud-vue with the `cn-ai:tool-result` event (nextcloud-vue#2582).
- **Per-organisation settings, the register half (`multi-tenant-hardening`).** New schema `organisationSettings` 1.0.0: one object per OpenRegister organisation, keyed by the object's own organisation stamp, holding overrides of the objection period, the anonymization profile and the default huisstijl. Every override may be left empty, which means "use the instance setting". Read by every member, written by admins. Nothing reads it yet; the settings surface and the resolution helper follow. Register 8.52.0.
- **The docs site shows the real API (`connect-openapi-documentation`).** `/api` on the docs site now renders `openapi.json`, the document the app serves at `GET /api/v1/openapi.json`, copied in when the site is built. The hand-written `docs/static/oas/filinq-api.yaml` is gone: it listed twelve paths (`/documents`, `/privacy/files`, `/parsing/logs`, `/reports`, `/anonymization/logs`, `/anonymization/deanonymize` and others) that Filinq never served. The API page now explains app password authentication and links OpenRegister's per-register OpenAPI document for the stored records.
- **Templates can say which objects they are for (`template-library-leaf`).** A template gains `scope`, a list of `{register, schema}` slug pairs; empty means any object. `TemplateService::listForObject(register, schema)` returns the templates that apply to an object of that register and schema, for the template leaf a sibling app will place. `template` 1.6.0, register 8.55.0.
- **An agent can record a consent decision, after a person approves it (`hermiq-ai-tooling`, consent half).** The new MCP tool `filinq.recordConsentDecision` records the outcome of one consent request by its id: consent given, objection received, no response or anonymised, with the evidence the in-app form asks for. Hermiq holds it for human approval because it is declared as an update write. Only a consent officer may use it, as in the app. A record the caller cannot reach answers the same `not_found` as one that does not exist. The answer holds status fields only, never contact details or the entity text, and no tool lists, searches or reads consent records. Each status event the agent writes records `via: mcp` beside the user it ran as. `publicationConsent` 1.6.0 `statusEvents[].via`, register 8.55.0.
- **An agent can start a signing request, after a person approves it (`hermiq-ai-tooling`, signing half).** The new MCP tool `filinq.startSigningRequest` (`SigningService::startSigningRequest()`, the same creation as `createRequest()`) is declared as a create write so Hermiq holds it for human approval of the resolved request, and an admin must grant it per agent. It runs the same checks as the signing form, on a document in the caller's own Files. A request an agent starts records `initiatedVia: mcp` and its creation audit entry `via: mcp`, beside the user it ran as; the signing form, bulk and envelope paths never do. Signing, declining, bulk signing, cancelling and verifying stay out of reach of agents. `signingRequest` 1.12.0 `initiatedVia`, register 8.56.0.
- **Make a document by answering questions (`guided-document-wizard`).** A template editor adds a wizard on the new Wizard tab of a template: ordered questions (text, choice, date, or an object from a register), each optionally asked only when an earlier answer matches. A clerk clicks Generate with wizard, answers one question per step, checks the review and gets the document through the normal generate endpoint. The server checks the answers again (422 per question) and the generated document records the wizard, its version and the answers. A dossier page offers its wizards with the dossier already filled in. Opening a template by its URL now loads that template, so the Versions tab renders too (filinq#782). New routes `api/wizards`, `GET api/templates/{id}/wizard`, `POST api/wizards/{id}/prefill`; `wizardDefinition` 1.0.0 and `generatedDocument` 1.6.0 `wizardContext`, register 8.43.0.
- **Sanitize a document before you share it (`document-sanitization`).** New action Sanitize on My documents: a Word or OpenDocument file gets a clean copy next to it without comments, tracked changes, author properties, field codes or hidden data parts, and a panel with how many items were removed per category. Anonymisation now keeps and shows the same report. The Woo hand-off warns when the file is not a sanitized copy. PDFs answer `sanitizationSkipped` (`pdf_sanitizer_unavailable`) until OpenRegister can clean them. New routes `POST` and `GET api/sanitization/{fileId}`, schema `sanitizationRecord` 1.0.0, register 8.41.0.
- **Contracts and a renewal pipeline (`contract-lifecycle-management`).** New pages Contracts and Renewal pipeline. The contract page shows the terms, the parties (named from their contacts), the documents and the signing status. From there you put a contract in force, renew it or end it with a reason, attach files, generate a document from a template, send a document for signature, and accept or reject suggested terms. The pipeline sorts active contracts into expired, notice due within 30 days, ending within 90 days and later. New routes `POST api/contracts/{id}/signing` and `GET api/contracts/{id}/parties`, admin setting Contract terms. `documentContract` 1.1.0 is searchable, register 8.40.0.
- **Contracts, the backend half (`contract-lifecycle-management`).** A new `documentContract` schema holds a contract's parties, dates, value, documents and signature, with a declared lifecycle (draft, active, renewed, terminated, expired) that OpenRegister enforces, and reminders for the notice deadline and the end date from OpenRegister's scheduled notifications. A contract saved without a notice deadline gets the end date minus the notice period. `POST api/contracts/{id}/renew` makes a linked successor draft, `POST api/contracts/{id}/terminate` needs a reason, and `POST api/contracts/{id}/suggestions` reads the contract's text and PDF files for dates, notice period, value and supplier, which change nothing until someone accepts or rejects them with `PUT api/contracts/{id}/suggestions/{index}`. Contracts belong to the group `filinq-contract-managers`. Switch the suggestions off with `enable_contract_term_extraction` = `0`. `documentContract` 1.0.0, register 8.39.0.
- **Send several documents to be signed together (`bulk-signing-field-builder`, envelopes).** Put a contract and its annexes in one envelope from the signing request form. The signers get one notification instead of one per document and sign everything with Sign all documents; each document keeps its own signed file, audit trail and checks. A declined document leaves the envelope partly declined and what was signed stays signed. New page Envelopes. `signingEnvelope` 1.0.0, `signingRequest` 1.9.0 and `signerRecord` 1.6.0 `envelopeRef`, register 8.37.0.
- **Place signature fields on a document (`bulk-signing-field-builder`, field placement).** Put a signature, initials, a date, a name or a checkbox for each signer on the page where it goes. The native provider draws them into the document before it computes the signature, so a moved field fails verification. A request without fields signs exactly as before. Refused with a 400 for a page the document lacks, a signer the request lacks, a document that is not a readable PDF, or a LibreSign request. `signingRequest` 1.8.0 `fieldPlacements`, register 8.36.0.
- **Send one document to many people for signature (`bulk-signing-field-builder`, bulk send).** Upload a CSV or XLSX list against one document, read the report of rows left out, confirm, and filinq creates one ordinary signing request per row in the background. Cancel stops the send and cancels the open requests. New page Bulk sends. `bulkSigningBatch` schema 1.0.0, register 8.35.0 (bulk-signing-field-builder).
- **A generated document names its template version (`generated-document-names-its-template-version`).** `options.templateVersion` on `POST api/documents/generate` renders that stored version instead of the current one, and an unknown version is a 404, never a fallback. The result carries `templateVersion`, `sha256` and, for a PDF, `pageCount`. `TemplateVersionService::versionInForceAt()` answers which version was current on a date. `generatedDocument.templateVersion` is optional from 1.5.0 (register 8.34.0): an unknown version is left out instead of recorded as 1. Records written before this all say 1 and stay as they are.
- **Accessibility after redaction (`accessible-redaction-output`).** Anonymisation asks OpenRegister to keep the tag structure, records on the anonymisation link whether it did (`structurePreservation`), checks a PDF/UA claim with veraPDF, and shows the outcome in the file viewer. The Woo publication records `accessibilityState`; with `filinq.redaction.accessibility_gate=block` a copy that lost it waits for a recorded reason. Register 8.33.0.
- **One generation, several formats (`multi-format-output`).** `options.formats: ["pdf", "docx"]` on `POST api/documents/generate` renders the template once, files every format and answers with a list of the files. `docx` is now a generation format. `GET api/documents/formats` and `GET api/templates/{id}/formats` say which formats this server can make, and Letters & correspondence offers only those. The `generatedDocument` entry records every format in `outputs`.

- **Generate PDFs a screen reader can read, and see what stands in the way (`pdfua-accessible-output`).** With `pdfOptions.accessible` a generated PDF is made by LibreOffice with tags, PDF/UA switched on, a language and a title, and checked before it is returned; without LibreOffice or a language the request fails instead of giving an untagged PDF. Document validation gains an accessibility group (`pdf-not-tagged`, `pdf-language-missing`, `pdf-title-missing`, `pdfua-identifier-missing`, warnings by default; presence checks, not PDF/UA certification). **Publish** warns about open accessibility findings first, and the template preview shows an accessibility checklist. Also fixed: LibreOffice conversions looked for the PDF under the wrong name, so every one of them failed and fell through to the next backend.

- **Check that a PDF/A file really meets the standard (`verapdf-validation`).** With veraPDF installed on the server, a PDF's **PDF/A report** in the file viewer gives the verdict for its level, the rules it breaks, the fonts it does not embed and what to do, and stores it as a `conformanceReport` (register 8.31.0, new schema; rule references and font names only). Document validation gains an archival group (`pdfa-conformance-failed`, `pdfa-font-not-embedded`, `archival-validator-unavailable`), off until a profile sets a severity. Every PDF/A-3 conversion is checked and says so in `X-Docudesk-Pdfa3-Verified`; `filinq.pdfa3.strict_verify` refuses a failing one. Admin settings show whether the validator is installed. Without veraPDF nothing changes, and the check says it did not run.

- **Find the documents a person or other detected value appears in (`entity-search`).** An **Entity search** page searches OpenRegister's detected-entity catalogue (part of a value, optional type) and shows per document where a value occurs: the dossier, the anonymisation state, OpenRegister's risk level and the detection confidence. Documents the searcher cannot open are counted, never named. Only admins and the groups in `entity_search.allowed_groups` may search (empty by default: admins only; a broken setting refuses everyone), and non-admins see only their organisations' values. Every search and detail view writes an `entitySearchLog` row (register 8.30.0, new schema, its own processing activity `filinq-entity-search`) with the sha256 of the query, never the query; a lookup the log cannot record is refused. `GET /apps/filinq/api/entity-search`, `/{entityUuid}` and `/access`.

- **Erase a person from the documents while the records stay (`erase-a-person-while-the-records-stay`).** An **Erasure requests** page records an AVG erasure request (register 8.29.0, `subjectErasureRequest` and `erasureCertificate`), builds a preview of every document the person is in (at most 200 listed, the real count stated), takes exclusions with a reason, and runs the erasure: each document is rewritten without the person and checked, a final version is superseded by a new version and the old version's content cleared, and reversible-pseudonymisation keys for the person are destroyed. A legal hold (a Filinq hold case, or a hold on the OpenRegister record behind the file) and a record appraised to be kept permanently refuse the document; the refusal names who decides, and a record that cannot be read refuses too. The run resumes where it stopped. The certificate lists what was erased, what was refused and why, and published copies that need republishing, and cannot be changed or deleted. Only admins and the groups in `subject_erasure_groups` may act, and every step is audited; a step the audit trail cannot record is not done.

- **Freeze the records a lawsuit, an audit or a Woo appeal needs (`e-discovery-legal-hold`).** A **Legal holds** page places a hold case (register 8.28.0, new schema `legalHoldCase`) on explicit documents and dossiers: each record gets an OpenRegister legal hold, so no destruction list picks it up, and its files an app lock where `files_lock` is installed. The case shows per record whether that worked, and retries what did not. Releasing needs a reason and lifts a hold only where no other active case still needs it; another party's hold is never touched. Owners and the custodian are notified. Only admins and the groups in `legal_hold_authority_groups` may place or release. A held dossier says so and switches off removal.

- **Anonymise with a key, and let a permitted colleague put the names back (`reversible-pseudonymization`).** The anonymise sidebar offers *Keep an encrypted key*; irreversible stays the default. A reversible run stores a `pseudonymMap` (register 8.27.0, new schema; `anonymizationLink` 1.2.0 gains `mappingRef`): the placeholder-to-value mapping, encrypted with `ICrypto`, `writeOnly`, admin-only in the schema, deleted with its link. **Restore original** on the anonymised copy writes a `_restored` copy for text formats and shows a table for the rest. Only admins and the groups in `pseudonymisation_restore_allowed_groups` may restore; a broken setting refuses everyone. Every attempt, allowed or refused, goes into the OpenRegister audit trail, and a restore the trail cannot record does not happen.

- **An arriving scan is read without anyone starting it (`intake-ocr-on-arrival`).** A scan or photo that lands in the intake inbox is marked *Waiting to be read* and read by a background job (`IntakeOcrJob`); the text goes on the intake document as `contentText` (register 8.26.0, `intakeDocument` 1.2.0) and the inbox's new **Text** column shows the reading state, with the reason when it failed. The admin setting **Read scans on arrival** (`ocr_on_arrival`) is on by default. `readingError` is now `''` rather than `null` when there is no error: the register types it as a string and refuses null.

- **Run OCR on a scan yourself, and scans no longer read as clean in the anonymisation pipeline (`ocr-trigger-surface`).** My documents and the file viewer offer **Run OCR** on images and PDFs when OCR is on and Tesseract is installed, and show a confidence badge afterwards. `POST/GET /apps/filinq/api/ocr/{fileId}` and `GET /apps/filinq/api/ocr?fileIds=` expose the same (409 OCR off, 503 no Tesseract, 400 wrong type, 404 not your file). Each run stores an `ocrResult` row (register 8.25.0; confidence, settings, length, never the text), and the file listing's `ocrProcessed`/`ocrConfidence` now come from it instead of the MIME type. After OpenRegister's extraction, a scan without text gets OCR; the extract answer carries `ocr`, and `ocrSkipped` or `ocrDetectionPending`, and the review keeps such a scan open with a warning. OpenRegister cannot take the OCR text yet (ConductionNL/openregister#2033), so detection on scans is pending until it can.

- **Every anonymisation result names the detector that looked (`anonymisation-fails-closed-without-a-detector`).** The result, each batch entry and each folder entry carry `detection`: `backend` (the method OpenRegister ran), `entitiesRedacted`, and `outcome` (`redacted`, or `nothing_found` when a live detector found nothing; the file is still written). The admin banner names the detector in use, warns by name on regex, and shows a refusal that cannot be dismissed when anonymisation is off.

- **A pupil under the age of consent signs only with a parent or guardian beside them (`signer-identity-rails`, guardian consent).** A request names the guardian as a signer entry with `role: guardian` and `guardianFor` the pupil; the guardian co-signs, or consents against a statement the requesting app supplies. The age is an admin setting, 16 by default (the Dutch age of consent); a request can raise it, for example to 18 on a praktijkovereenkomst, and never lower it.

  Filinq refuses a request that names a pupil under the age without a guardian (400), refuses the pupil's signature while no guardian is on the request (403, through the portal too), refuses a guardian who is the pupil or a minor, and completes nothing until a guardian has acted. The completed request and the signed file record both signers and the consent basis, inside the signature seal, without the birth date. The register moves to 8.17.0 (`signerRecord` 1.3.0, `signingRequest` 1.5.0); every new field is optional.

- **Report templates can now be selected by a stable slug, per school, with a print-quality option and batch ZIP export (`filinq-configurable-report-templates`).** `POST /api/v1/documents/render` resolves a template by `templateSlug`, prefers a tenant-specific override and falls back to the namespace default, then renders it against inline data through the existing huisstijl pipeline and returns a document reference. `outputQuality: "print"` produces PDF/A-3 output through the existing archival conversion service. `POST /api/v1/documents/render/batch` renders a list of items against one template and packages them into a single ZIP; one item failing does not stop the rest. Both endpoints authenticate with a shared-secret bearer token, since the caller is another app, not a logged-in user.

- **Filinq records now sit on the standard leaves, and Filinq's documents are visible outside Filinq (`leaf-integrations`).** Six schemas opt in: a signing request and a consent record link to NC Mail and show their deadline on the calendar leaf, a signer bridges to Contacts, generated documents and dossiers carry the files leaf, and publication follow-ups get a Deck card. An objection mail or an inbound case mail can seed a consent or correspondence record from the Mail sidebar, in its initial state only: no decision, no status advance, no send.

  Filinq also contributes its first leaf. `filinq-documents` renders the documents Filinq holds for any Open Register object, on the object's own page in whichever app shows it, through Filinq's existing flat list and its existing access control.

  The leaf ships as its own `filinq-leaves` bundle. Without one, Open Register looks for `js/filinq-leaves.js`, finds nothing and skips the app in silence, so a leaf whose halves both registered would render nowhere with every check green.

  Each leaf hides when its Nextcloud app is absent, and the record still opens. The agent surface is unchanged: a signer record and a consent record stay off it.

- **Agents can now edit spreadsheets and presentations, not just text documents (`multi-format-editing-tools`).** Four new tools — `readSpreadsheet`, `editSpreadsheet`, `readPresentation`, `editPresentation` — over `.ods`/`.xlsx` and `.pptx`/`.odp`. They reuse the existing lock, version precondition and agent-authored marking rather than opening a second write path.

  Addressing follows the durable identity each kind already has: spreadsheets by `Sheet!Cell`, presentations by slide id and shape id (**never position** — slide order changes and ids do not). Speaker notes are a distinct region so drafting talking points cannot alter what is on screen.

  Three refusals, each with a control-pair test:
  - a literal write over a **formula** needs `replaceFormula` on that specific edit; the flag is per cell and is not carried across a bulk write
  - over 200 cells (or 100 shapes) the call is **refused, never truncated**
  - macro-bearing packages, `.odb` and PDF content rewriting are refused — and the macro check reads the **bytes**, so a package carrying VBA is refused even when named `.docx`

  Dependent cells are reported **stale**, never recalculated: DocuDesk has no formula engine, and the difference is observable — after one write the same file showed `1218` in ODS (LibreOffice recalculated on open) and `290` in XLSX (it served the cached value).

- **Style and layout now work on `.odt` (`document-rich-editing`).** Previously refused outright. ODF has no direct formatting, so this mints an automatic style in `content.xml` and points the block at it; `heading` rewrites `text:p` ↔ `text:h`, which is only safe because the block scanner now spans both. `list` remains refused by name — an ODF list wraps the paragraph rather than setting a property on it.

- **A measured supported-type matrix, per office suite (`multi-format-editing-tools` Phase 0).** `SupportedTypeProbe` reads each suite's own WOPI discovery rather than trusting a hard-coded table, and publishes the answer with the suite name, version and probe date. An **unprobed type is UNSUPPORTED** — a probe that cannot reach the suite reports everything unsupported rather than unknown.

  Measured 2026-08-18 on this instance:

  | Type | Collabora | Euro-Office 1.0 | ONLYOFFICE 1.0 | LibreOffice 7.6.7.2\* |
  |---|:---:|:---:|:---:|:---:|
  | odt, docx, ods, xlsx, odp, pptx, csv | ✅ | ✅ | ✅ | ✅ |
  | doc, xls, ppt | ✅ | ❌ | ❌ | ✅ |
  | odg | ✅ | ❌ | ❌ | ❌ |
  | pdf | ❌ | ✅ | ✅ | ✅ |

  \* A different measurement: LibreOffice desktop exposes no WOPI discovery, so DocuDesk cannot open an editing session against it at all. Those ticks are conversion filters, not editability. Per ADR-087 §4, suite-specific types (legacy `doc`/`xls`/`ppt` and `odg` on Collabora; `pdf` on the ONLYOFFICE lineage) resolve absent and visibly, and no feature may require them.

### Fixed

- **The first signer can decline a request (`signingRequest` 1.10.0, register 8.38.0).** Declining was only allowed once somebody had signed, so the first signer of a new request got "Cannot decline request in status: PENDING" and had to sign or wait. A request that nobody has signed yet now moves to declined like any other. The register's lifecycle now also declares cancelling a draft and cancelling or expiring a request that is under way: OpenRegister refuses a status change the schema does not declare, so those steps failed on a live instance.

- **A signer named only by user id no longer gets an empty e-mail address.** The signer record stored `email: ""`, which the register's `format: email` refuses, and saved only because the register checks softly. The record now leaves `email` out when the request gives none.

- **The `template` schema imports again, with `slug` and `tenantId` as real properties (register 8.17.1, `template` 1.4.1).** The report-templates change put both field definitions beside the schema's own keys instead of inside `properties`. The `slug` definition was a duplicate JSON key, so the schema's own slug `template` was replaced by a property definition, and OpenRegister refuses a schema fragment without a string slug: the whole `template` schema was skipped on import while the import reported success, and the slug resolver queried fields no schema declared. `SchemaSlugIntegrityTest` now pins that every schema carries its own key as a string slug.

- **ODF headings were invisible to `readDocument`, and could not be edited.** ODF writes a heading as `text:h`, its own element, and the block scanner spanned `text:p` only — so on a four-block `.odt` the tool reported three blocks and an agent asked to edit the heading was told its anchor did not exist for text plainly on the page.

- **Duplicate derived tool ids were hiding real tools.** A derived id carries no register, so 13 copies of one schema slug collided. Suppressing them took the catalogue from 207 rows / 159 distinct to 173 / 173 — and 14 tools became visible that were not before, including `template` and `huisstijl`.


- **DocuDesk is reachable by agents, and agents can change documents (`docudesk-mcp-adoption`, `document-editing-tools`).** DocuDesk had no MCP surface at all, so it was invisible to Hermiq; and no tool in the fleet could read a `.docx`/`.odt` as text and write a change back.

  **The MCP surface (ADR-063)** is deliberately narrow and read-biased. Eight of twenty-one schemas — `template`, `huisstijl`, `correspondence`, `generatedDocument`, `batchCorrespondenceJob`, `signingRequest`, `dossier`, `base` — declare `x-openregister-mcp` with `search` + `get` only. **No DocuDesk schema exposes a derived `create`/`update`/`delete` verb**: templates and huisstijl are governance artefacts, the correspondence and batch rows are audit records, and `signingRequest` is the legal spine of a signature process. The remaining thirteen schemas stay off entirely (signature material, citizen contact data, re-identification links, extracted invoice content). `lib/Mcp/DocudeskScannableServices.php` is the per-app `#[McpTool]` scan opt-in.

  **Four curated tools.** `docudesk.generateCorrespondence` (one letter, from a template, for one recipient); `docudesk.readDocument`, `docudesk.editDocument` and `docudesk.convertDocumentToPdf`. `generateBatch()` is **not** exposed — an agent-triggerable mail-merge over N recipients is a spam and exfiltration primitive — and no signing service carries a tool attribute, because applying an electronic signature has legal effect and stays a deliberate human action.

  **Editing is byte-surgical.** `PackageCodec` rewrites only the byte range of the targeted paragraph inside the one body part of the ODF/OOXML package. Comments, tracked changes, headers, styles, embedded objects and every other package entry survive because they are never re-serialised — losses invisible in a diff of the visible text are made structurally impossible rather than guarded. Edits address **content-hash anchors** recomputed on every read, never positional indexes; editing a paragraph spends its anchor, so a stale edit is refused instead of landing in the wrong place. (`w14:paraId` was measured and does **not** survive a Collabora round trip, which is why native ids are not used.)

  **Concurrency, and why this is not a WOPI client.** `richdocuments`' `WopiController::lock()` ignores `X-WOPI-Lock` and takes an `ILockManager` `TYPE_APP` lock owned by the literal string `richdocuments`; `files_lock` **extends** a lock whose type and owner both match. A WOPI client's lock would therefore be indistinguishable from Collabora's own, and a document open in the editor would have its lock silently extended rather than refusing — exactly the data-loss case the lock exists to prevent. The session instead takes an in-process `TYPE_APP` lock owned by `docudesk`, which conflicts with Collabora's (the refusal) while staying distinct from it, and needs no self-addressed HTTP call. Lock contention is a **structured refusal** — never a poll, a queue, a retry, or a stolen lock. A file etag re-read immediately before the write closes the remaining out-of-session race: a version that moved is refused, never merged.

  **Output mode.** In place by default, producing a restorable Nextcloud file version; `sibling` writes a new file beside the original. Configuration (`docudesk.agent_edit_output_mode`) sets the **ceiling** and a tool argument may only narrow it — an agent cannot widen its own blast radius.

  **Marking and recording (ADR-088).** Every produced file gets the fleet-wide `Agent authored` system tag, applied **before** the write and rolled back if the write then fails — so neither an unmarked agent artefact nor a mark on an unchanged file can survive the operation. Results carry an `artefact` descriptor that Hermiq lifts into its run trace, and a `generatedDocument` row records the file id. No tool returns document, attachment or signature bytes.

  **Refusals:** a document under a non-cancelled `signingRequest` (fails **closed** when the register is unreachable); anonymisation output; unsupported formats; oversized packages; read-only files; a file outside the acting user's folder; no signed-in user.

- **`PdfConversionService::convertToPdfReporting()`** returns the PDF *and* the backend that claimed it, so an office-app conversion can be told from the built-in fallback in a log after the fact. `convertToPdf()` is unchanged.

- **`generatedDocument.format`** accepts `docx`, which an agent edit produces.

- **Output destinations for document generation
  (`document-output-destinations-and-bulk-retention`).**
  `POST /apps/docudesk/api/documents/generate` accepts a new
  `options.output = {mode: 'return'|'files'|'both', targetPath?}`. Default
  `mode: 'return'` is byte-identical to today's behaviour. `'files'` stores
  the generated document in the requesting user's Files
  (`DocuDesk/<template namespace>/` by default, created recursively;
  filename collisions resolved via Nextcloud's own
  `Folder::getNonExistingName()` convention) and returns JSON
  `{fileId, path, name, size, format}` instead of a binary. `'both'` stores
  AND returns the binary, with the stored file identified via
  `X-Docudesk-File-Id`/`X-Docudesk-File-Path` response headers. A storage
  execution failure (quota, permissions) fails the request for `'files'`
  but fails open — binary returned, warning attached — for `'both'`;
  `targetPath` validation failures (path traversal, absolute paths, bad
  charset) always hard-fail. New `DocumentStorageService`. The
  `generatedDocument` audit record gains additive `fileId`/`filePath`
  fields (register bumped to v7.6.0; schema to v1.1.0).
  **Async bulk generation (`generate/bulk`, >10 objects) no longer
  discards generated output.** `BatchDocumentJob` now requires
  `options.output.mode: 'files'` (HTTP 400 otherwise, before the job is
  ever dispatched) and stores every object's output under
  `<targetPath>/<jobId>/`; each job-status result item gains `fileId`/
  `path`. Sync bulk (≤10 objects) honours `options.output.mode` per
  object the same way single-generate does. Correspondence
  (`CorrespondenceService`/`CorrespondenceController`) is unchanged — it
  is a fully independent implementation and out of scope for this change.

- **AVG Art. 30 processing-activity register (`processing-activity-export`).**
  DocuDesk now declares its four processing activities (anonymisation, OCR,
  metadata-enrichment, signing) as `x-openregister-processing` catalogue
  annotations in `docudesk_register.json` (register bumped to v5.7.0), each
  carrying purpose, legal basis, NER data categories, backend identifier, and a
  retention reference taken from the existing `x-openregister-archival`
  annotations ("not declared" where absent). The annotations also opt their
  schemas into OpenRegister's per-access read-logging (`logReads: true`),
  attributing reads to the activity code. A new admin compliance section
  surfaces the OpenRegister-maintained controller identity (with a configure
  prompt) and deep-links to OpenRegister's per-access processing log and
  per-subject extract, scoped to DocuDesk's registers. The aggregation, export,
  no-literal-PII contract, and access gating are provided by OpenRegister
  (>= 0.2.14); DocuDesk ships no export service, controller, or template
  (ADR-022). The aggregate Art. 30 JSON/CSV/PDF export and the full
  register-import catalogue seeder remain forthcoming OpenRegister capabilities.

- **`register-i18n` full adoption (W7).** Extended `translatable: true`
  to user-facing string fields across the full register. Register
  bumped to v5.5.0; ten schemas bumped from v1.0.0 → v1.1.0
  (`templateVersion`, `huisstijl`, `base`, `correspondence`,
  `signingRequest`, `signingSession`, `signerRecord`,
  `publicationConsent`, `publicationProhibition`,
  `batchCorrespondenceJob`). New
  `LanguageNegotiationMiddleware` registered via
  `Application::register()` so docudesk requests propagate the
  resolved language onto OR's request-scoped `LanguageService`. New
  `docs/features/i18n.md` documents the language-negotiation
  contract end-to-end. (`register-i18n`)

### Changed

- **`SigningAuditService` now emits via OR audit trail.**
  `SigningAuditService::logEvent()` no longer writes to the private `signingAuditEntry`
  OR schema. All signing events are now routed through
  `AuditTrailMapper::createAuditTrailEntry()` with action types of the form
  `docudesk.signing.{ACTION}` (e.g. `docudesk.signing.SIGNED`). OR's native hash-chained
  audit trail enforces immutability and Archiefwet 1995 compliance natively; the in-app
  `rejectUpdate()` / `rejectDelete()` guards were already removed in a prior release.
  (`migrate-signing-audit-to-or-audit`)

### Deprecated

- **`signingAuditEntry` schema.** The `signingAuditEntry_register` and
  `signingAuditEntry_schema` IAppConfig keys are deprecated as of this release.
  Existing records remain readable (read-only) for one major release. No new events are
  written to the `signingAuditEntry` schema. (`migrate-signing-audit-to-or-audit`)

### Important: Archiefwet 1995 retention configuration required

Deployments MUST configure OR retention for the signing-related register to **≥ 3650 days**
(10 years) to comply with Archiefwet 1995. This is an OR admin UI / `occ` command
configuration — not enforced in application code. See the administration guide for details.
(`migrate-signing-audit-to-or-audit`)

### Added
- **`template` + `dossier` user-facing string fields adopt
  OpenRegister `register-i18n`.** `template.name`, `template.description`,
  `template.content`, `template.category`, `dossier.name`, and
  `dossier.description` are now flagged `"translatable": true` in
  `lib/Settings/docudesk_register.json` (register v5.4.0; template
  schema v1.1.0; dossier schema v1.1.0). OR's `TranslationHandler`
  picks up the flag automatically — simple string values are wrapped
  under the register's default language on save, and the API surface
  respects `Accept-Language` / `?_lang=` via the OR language-negotiation
  middleware. No database migration is required because translations
  live in the existing object JSON column. Templates can now ship in
  Dutch + English variants from the same register record. See
  `openspec/changes/register-i18n/tasks.md`. (`register-i18n`)
- **EML inputs now produce assembled PDF/A-3b documents.** When an `.eml`
  file enters DocuDesk and a downstream operation (anonymise, OCR, sign,
  archive) needs a PDF, the conversion cascade routes it through the new
  `EmlBackend` + `EmlPdfAssemblyService`. The assembled output combines a
  Dutch-language envelope page (Van/Aan/Cc/Onderwerp/Datum + body),
  PDF/A-3 file-attachment annotations carrying every attachment's raw
  bytes, divider pages per attachment, and rendered content pages for
  PDF / image / plain-text / nested-EML attachments (depth-3 cap on
  nested EML). Tenant configuration covers a kill-switch
  (`docudesk.conversion.backends.eml_enabled`), envelope-only mode
  (`docudesk.conversion.eml.append_attachment_pages`), a per-attachment
  render byte cap (`docudesk.conversion.eml.max_attachment_render_size_bytes`,
  default 25 MiB), and configurable Twig template paths. Operators no
  longer need `outputFormat: "preserve"` for EML inputs. Templates are
  NL-only in v1; EN follows under `register-i18n`. See
  `docs/features/eml-pdf-assembly.md`. (`eml-pdf-assembly`)
- **Idempotent `ConsentService::createConsentRequest()`** — keyed on `(documentId, entityKey, scope: "document")`. A second call for the same key updates the existing record rather than creating a duplicate; the caller receives `wasUpdated: true` in the response. Falls back to `entityText` matching when `entityKey` is null (legacy records). `scope: "entity"` standing-consent records are never matched as duplicates. (`consent-create-idempotency-and-notes`)
- **Sentinel-tagged additional-bases serialisation in `publicationConsent.notes`** — `publicationBases[0]` writes to the existing `legalBasis` field (truncated at 500 chars at word boundary); elements `[1..N]` are rendered inside an HTML-comment sentinel region (`<!-- docudesk:additional-publication-bases:begin/end -->`). The sentinel is markdown-invisible, re-submittable (idempotent re-render), and operator-authored content outside the brackets is preserved across re-submits. (`consent-create-idempotency-and-notes`)
- **`PolicyRejectedException`** — new typed exception thrown when `PolicyMatchService` returns a prohibition match during `createConsentRequest`. Carries `ruleUuid` and `ruleName` for operator-facing notification. (`consent-create-idempotency-and-notes`)
- **`ConsentNotesHelper`** — new service encapsulating sentinel region write/strip/truncate logic. (`consent-create-idempotency-and-notes`)

### Behavior changes
- **`createConsentRequest()` is now idempotent**: re-submitting a duplicate `(documentId, entityKey)` pair now updates the existing record (previously would have created a duplicate or raised a 409-style error). Existing operator-authored notes content is preserved across re-submits. The bracketed `<!-- docudesk:additional-publication-bases:* -->` region is auto-managed by the service.
- **`createConsentRequest()` signature** now accepts `extra['publicationBases']`, `extra['entityKey']`, `extra['contactEmail']`, `extra['contactAddress']` in addition to the existing fields. The `ALLOWED_CREATE_FIELDS` whitelist in `ConsentCrudService` is updated accordingly.


- **`prohibitionMatch` per entity on `GET /api/anonymization/batch/{batchId}/entities`.**
  Each consolidated entity now carries a `prohibitionMatch` field: `null` when no publication-prohibition rule matches, or `{ruleId, ruleName, highConfidence}` when a `publicationProhibition` rule matches. `highConfidence` is `true` when the entity's `highestConfidence` is at or above the configured threshold (`docudesk.prohibition.high_confidence_threshold`, default 0.85). The frontend review UI uses this to render prohibition-locked entities without re-running the matcher client-side. (`anonymisation-entity-review-prohibition-hints`)
- **`suggestedBases` per entity on `GET /api/anonymization/batch/{batchId}/entities`.**
  Each consolidated entity now carries a `suggestedBases` field: a deduplicated union of `bases[]` from the dossier(s) the batch's files belong to. Empty array when files are not in any dossier or the dossier has no bases configured. Used to pre-fill the grondslag picker in the review UI. (`anonymisation-entity-review-prohibition-hints`)
- **`BasesResolverService`** — new service that resolves the union of Woo Art. 5 grondslagen bases from dossier(s) for a batch's files, supporting folder-based batches, upload batches, multi-dossier batches, and orphan files. (`anonymisation-entity-review-prohibition-hints`)
- **`PolicyMatchService::matchProhibition()`** — new convenience method that wraps the existing `match()` call and returns only prohibition matches in the shape expected by the entity-review and extract surfaces. (`anonymisation-entity-review-prohibition-hints`)
- **PDF-by-default output on the anonymise endpoints.** After OpenRegister returns an anonymised file in its native format, DocuDesk now converts the result to PDF (PDF/A-3b where feasible) before writing back to Nextcloud Files. The conversion is driven by a new `PdfConversionService` cascade:
  1. `OfficeAppBackend` — Collabora, OnlyOffice, or Euro Office via Nextcloud's `OCP\Files\Conversion\IConversionManager` (NC 31+). Single API for all three Office app integrations.
  2. `PhpWordBackend` — DOC, DOCX, ODT, RTF, HTML via PhpOffice\PhpWord + mPDF. Spreadsheet and presentation formats are explicitly out of scope.
  3. `MpdfBackend` — HTML and TXT direct via mPDF, reusing the print-preview PDF/A-3b configuration.
  4. `EmlBackend` — stubbed; activates once OpenRegister ships `message/rfc822` text extraction.
  First success wins; total failure throws `ConversionFailedException` whose attempt records surface in the HTTP 422 response body. (`anonymise-output-as-pdf-by-default`)
- **Per-call `outputFormat` request field** on `POST /api/anonymization/anonymize/{fileId}` and `POST /api/anonymization/batchAnonymize/{batchId}`. Accepts `"pdf"` (default) or `"preserve"`. Per-call value overrides the tenant default. (`anonymise-output-as-pdf-by-default`)
- **Admin setting "Always export anonymised documents as PDF"** in the new Anonymisation section of the DocuDesk settings panel. Backed by the `docudesk.anonymisation.default_output_format` `IAppConfig` key. Switching off flips the tenant default to `"preserve"`; callers can still override per-request. (`anonymise-output-as-pdf-by-default`)
- **`phpoffice/phpword ^1.2`** added to `composer.json` as the engine for the in-process PhpWord conversion backend. Reuses the existing `mpdf/mpdf` dependency for PDF/A-3b emission. (`anonymise-output-as-pdf-by-default`)
- **`unredactedEntities[]` on per-document and batch anonymise endpoints.**
  Operators can now pass entities they intend to publish unredacted alongside
  the usual `entities[]`. Each entry requires `entityId`, `entityText`,
  `entityType`, and a non-empty `publicationBases[]`; `contactEmail` and
  `contactAddress` are optional.
- **`createdConsents[]` in the anonymise response.** When `unredactedEntities`
  is supplied, the response gains a `createdConsents[]` field with one entry
  per entity including the resulting `publicationConsent` UUID and status.
- **Batch endpoint returns HTTP 207** when some files have prohibition
  violations on `unredactedEntities[]`; HTTP 422 when all files failed; HTTP
  200 when all succeeded.
- **Dossier register and `dossier` / `base` schemas in `docudesk_register.json`.** A dossier is a Nextcloud folder (`@self.folder`) whose contents are anonymised under one or more Woo Art. 5 grondslagen; the `base` schema holds the canonical six grondslagen as seed objects (`persoonsgegevens`, `bijzondere-persoonsgegevens`, `strafrechtelijk`, `bedrijfs-fabricagegegevens`, `onevenredige-benadeling`, `nationale-veiligheid`). The dossier schema carries `name`, optional `description`, optional `bases[]` (JSON array of strings — each element is the slug of a `base` object in the same register; intentionally NOT a `$ref` array per design D1's v1 trade-off, see `openspec/changes/add-dossier-schema/`), and optional `checkedOn` (date-time review timestamp). Five seed dossiers ship across the three personas (Gemeente Demostad × 2, Conduction × 1, ReisBureau Zonnestraal × 2), including one with empty `bases` + `null` `checkedOn` to exercise the optionality cases. No new PHP code — folder binding and CRUD ride on OpenRegister's existing `@self.folder` pipeline and the generic `/api/objects/{register}` routes. (`add-dossier-schema`)
- `publicationProhibition` schema for entity-level deny rules in the publication-clearance flow (court orders, minor protection, undercover officers, AVG categorical exemptions). Includes seed data covering four representative scenarios. (`entity-publication-policies`)
- `scope` discriminator on `publicationConsent` plus the entity-scope field set (`matchRules`, `validFrom`, `validUntil`, `active`, `consentMethod`, `consentDocument`, `consentScope`) — enables "standing publication consent" records that pre-empt the per-document workflow. (`entity-publication-policies`)
- `policyMatch` field on `publicationConsent` linking a `scope: "document"` record back to the prohibition or standing consent that drove its outcome. (`entity-publication-policies`)
- New **Standing Publication Consents** admin page (`scope: "entity"` records — list, edit, expire, revoke). (`entity-publication-policies`)
- New **Publication Prohibitions** admin page (CRUD for `publicationProhibition` records). (`entity-publication-policies`)
- Detection-time `PolicyMatchService` matches detected entities against active rules with O(1) lookup; conflict resolution is deterministic ("prohibition wins", lexicographic UUID tie-break). (`entity-publication-policies`)
- Retroactive force-resolve: creating or widening a prohibition force-resolves matching in-flight `scope: "document"` records to `anonymized`. Standing-consent creation is **not** retroactive (future detections only). (`entity-publication-policies`)
- Service-level RBAC gate: writes to standing consents require membership in `docudesk-standing-consent-admins`. Writes to prohibitions require admin role or membership in `docudesk-prohibition-admins`. (`entity-publication-policies`)
- `appendBasisSummary` flag on the per-document anonymise endpoint. When `true`, a Twig-rendered per-document grondslagen summary page is appended to the resulting anonymised PDF (or saved as a separate `<base>_grondslagen.pdf` file when the output isn't a PDF). Summary content: each redacted entity with its Woo Art. 5 grondslagen (resolved against the `base` schema), entity type, replacement placeholder, and footer totals. Same flag is honoured on the batch anonymise endpoint per file. (`anonymisation-grondslagen-summary`)
- New endpoint `POST /api/anonymization/dossier/{dossierId}/grondslagen-pdf` that regenerates a per-dossier summary PDF aggregating every anonymised file under the dossier's folder. Output is PDF/A-3b at `<dossier-folder>/grondslagen.pdf`. (`anonymisation-grondslagen-summary`)
- Auto-regeneration of the per-dossier summary on `dossier.checkedOn` updates. Opt-out per dossier via `configuration.grondslagen.autoRegenOnReview: false`. (`anonymisation-grondslagen-summary`)
- Dossier object's `configuration.grondslagen.{fileId, lastGeneratedAt}` populated after a successful render so the dossier UI can badge the report as fresh. (`anonymisation-grondslagen-summary`)

### Behavior changes
- **Anonymise may now respond HTTP 422** when any `unredactedEntities[]` entry
  matches an active `publicationProhibition` rule (any confidence — hard gate).
- **Batch anonymise may now respond HTTP 207** on per-file prohibition
  violations; per-file details in `prohibitedEntries[]` on the file entry.
- **The anonymise endpoint now returns PDF/A-3b output by default.** Callers that need the legacy native-format behaviour must send `outputFormat: "preserve"` on the request body. Conversion failures return HTTP 422 with a structured `conversionAttempts` array — operators that previously got native-format output for unsupported types may need to install a supported Office app integration (Collabora, OnlyOffice, or Euro Office) or send `outputFormat: "preserve"`. The un-converted anonymised intermediate is best-effort rolled back on conversion failure so the operator never sees a half-finished mixed-format result. Spreadsheet and presentation formats (XLSX, ODS, PPTX, ODP) are NOT supported by the no-Office-app fallback tier — they will return 422 unless an Office app is configured. (`anonymise-output-as-pdf-by-default`)
- **Batch anonymise responses now carry per-file `conversionAttempts`** on the file's batch entry when conversion fails for that file. The batch continues with the next file rather than aborting. (`anonymise-output-as-pdf-by-default`)
- Inside publication-clearance flows, the consent service consults the policy layer **before** defaulting to the WOO workflow. Existing `consentStatus` enum is unchanged; the policy-pre-empted distinction lives in `policyMatch` + `notificationStatus: "skipped"`. (`entity-publication-policies`)
- Generic anonymisation flows (file sanitisation prior to email/storage) are unaffected — they do not call `ConsentService::createConsentRequest` and therefore do not consult the policy layer. (`entity-publication-policies`)
### Security / Fixed
- **NativeSigningProvider sessions now persist via OpenRegister** (fixes #287).
  The previous implementation held sessions in a per-request `$sessions` PHP
  array, so `initiateSigning()` wrote one entry that `checkStatus()`,
  `downloadSignedDocument()` and `cancelSigning()` (running in fresh requests)
  could never find — every native signing flow failed with "session not found".
  A new `signingSession` schema is added to the `signing` register (keyed by
  `externalId`); the provider reads/writes via the OR `ObjectService`. The SES
  marker / HMAC embedding in `downloadSignedDocument()` is acknowledged as a
  separate follow-up: until the PDF marker writer ships, the provider returns
  the persisted `signedDocumentPath` (or the original `documentPath`) and logs
  an info-level note flagging that the marker hasn't been embedded yet.
- **`SigningController::listRequests()` no longer masks real failures as empty
  success** (fixes #288). The broad `catch (\Throwable)` previously returned
  an empty list with `notConfigured: true` and logged at WARNING for any
  failure — an OR/DB outage was indistinguishable from "not configured". The
  catch is now narrowed to `\Error` (the genuine missing-method/OR-sidecar-lag
  case) and logs at ERROR; real `\Exception` / runtime infra failures now
  propagate to the framework's 500 handler so they surface in monitoring.
- **Signing audit immutability is now enforced at the OpenRegister storage
  layer** (fixes #289). The `signingAuditEntry` schema in
  `lib/Settings/docudesk_register.json` carries `immutable: true` *and*
  `appendOnly: true`, so OR rejects update/delete against existing audit
  entries regardless of which code path tries it. The misleading dead-code
  `rejectUpdate()` / `rejectDelete()` methods on `SigningAuditService` —
  which were never wired into any mutation path and could give the false
  impression that immutability was enforced in-app — have been removed.

### Behavior changes
- **Batch anonymisation outputs now land in a `<source>/anonymised/` subfolder**
  (closes #36). Previous layout (`<source>/<base>_anonymized.<ext>`) is replaced
  for batch / folder flows only. The `_anonymized` suffix is dropped from the
  destination filename; the subfolder is the signal. Single-file anonymisation
  is unchanged. The subfolder name is tenant-configurable via
  `docudesk.anonymisation.output_subfolder_name` (default `anonymised`).
- **Batch source-discovery now excludes `_anonymized`-suffixed files.** Legacy
  outputs in a source folder are not re-anonymised by an automated batch run.
  Use the per-file anonymise endpoint for files that happen to end in
  `_anonymized`.
- **`anonymizedFilePath` in API responses reflects the new subfolder location.**
  Pre-change clients reading this field work without code changes.

### Changed
- **DocuDesk register configuration version bumped 5.0.0 → 5.1.0** to trigger
  OpenRegister's `imported_config_docudesk_version` gate so the new
  `signingSession` schema and the `appendOnly` flag on `signingAuditEntry`
  are imported on app upgrade. Consumers reading
  `occ config:app:get openregister imported_config_docudesk_version` MUST
  expect `5.1.0` post-upgrade. (#287, #289)
- **DocuDesk register configuration version bumped 4.0.0 → 5.0.0** to trigger OpenRegister's `imported_config_docudesk_version` gate so the new `dossier` register + `base` / `dossier` schemas + the eleven seed objects (6 base + 5 dossier) are imported on app upgrade. Consumers reading the configuration version (e.g. `occ config:app:get openregister imported_config_docudesk_version`) MUST expect `5.0.0` post-upgrade. (`add-dossier-schema`)
- The Consent Management admin page is now **Consent Workflow** and filters to `scope: "document"` records only. Rows whose `policyMatch` is non-null show a "policy" badge. (`entity-publication-policies`)
- The publication-prep anonymisation toggle is now keyed off the **referent type** of `policyMatch`, not `consentStatus`: prohibition → ON+locked, standing consent → OFF+overridable, no match → existing UX. (`entity-publication-policies`)

### Cross-change dependencies (Wave 4a)
- Hard: `openregister:entity-relation-grondslagen` (Wave 1.3) provides `EntityRelation.bases` and the `findAnonymisedEntitiesWithBasesForFile` read method this feature consumes.
- Hard: `docudesk:add-dossier-schema` (Wave 1.1) provides the `dossier` register, the `base` schema, and the free-form `configuration` field used for freshness metadata.
- Soft: `docudesk:anonymise-output-as-pdf-by-default` (Wave 4b) — when PDF is the default output, the per-document append always lands in-place. Until 4b ships, native-format outputs use the separate-PDF fallback path.
- Soft: `docudesk:anonymisation-output-folder-layout` (Wave 2) — once shipped, summary destinations move into `<source-folder>/anonymised/`. Until then, the flat in-folder path is used.

### Limitations (Wave 4a)
- Templates are NL-only in v1. EN follows when `register-i18n` lands.
- Per-document append is not strictly PDF/A — FPDI's PDF merge doesn't enforce the source's PDF/A conformance. The per-dossier output IS PDF/A-3b (pure mPDF render).

## 0.1.5 – 2024-09-07
### Added
- First version for the Nextcloud store

### Changed
- Changes in existing functionality for this release:

### Fixed
- Bug fixes for this release:

### Added
- Initial release

