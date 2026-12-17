# Authorisation decisions

Every schema Filinq declares in `lib/Settings/filinq_register.json` carries an
explicit authorisation decision. This file is the record of *why*, and
`tests/unit/Settings/SchemaAuthorizationCoverageTest.php` fails if a schema exists
without an entry here.

> **The rule this file exists to prevent breaking again:** OpenRegister treats an
> **unconfigured** cascade as OPEN. `_rbac: true` means "apply the cascade"; it does
> not mean "a cascade exists". With `authorization: null`, applying the cascade
> permits everything. Absence of an opt-out is not the presence of a guard.

> ⚠️ **The group ids below still say `docudesk-`, and that is deliberate.** The app
> id was renamed `docudesk` → `filinq`; these Nextcloud GROUP ids were not, and must
> not be renamed as part of a rebrand. OpenRegister provisions a declared group
> **create-only**, so renaming `filinq-template-editors` to `filinq-template-editors`
> does not rename anything — it creates a **new, empty** group while the existing one
> keeps every member and nothing reads it any more. An empty group denies everyone
> except admins and object owners, so the symptom is writes starting to 403 for
> exactly the people who were granted them, with no error at provisioning time and
> nothing in the log. Same failure shape as renaming an OpenRegister register slug.
> Renaming these groups requires its own membership migration, and that migration has
> not been written. The same reasoning pins the AVG Art. 30 processing-activity codes
> (`docudesk-anonymisation`, `docudesk-ocr`, `docudesk-signing`,
> `docudesk-metadata-enrichment`) in the register and in `src/views/settings/Settings.vue`:
> they are already recorded on written read-log rows, and renaming them would detach
> that history from the catalogue entry describing it.

## What was measured

Development instance, 2026-08-16, before the change:

- **20 of 21** schemas declared no `authorization` cascade.
- All three `filinq` register rows carried `authorization = NULL`, so the
  register-level cascade did not fill the gap either.
- Two ordinary users in **no groups** and the **same organisation**:
  `ddauth-bob` read `ddauth-alice`'s private template (HTTP 200, full `content`),
  **overwrote its content** via `PUT` (HTTP 200), and duplicated it.

That last point matters: this was a **write** exposure, not only disclosure.

### The bound

`ddauth-carol`, authenticated and in a different organisation (Gemeente Utrecht),
requested the same template and received **404**, while `ddauth-bob` in the same
organisation received **200** for the identical request.

**Multitenancy is a separate axis and remains enforced.** The exposure was to
authenticated users **within one organisation** — not anonymous, not cross-tenant.
Both available one-line summaries are wrong in the same way: "it's an IDOR" reads as
anonymous and drives panic-shaped work, and "RBAC covers it" is the belief that
produced the gap.

## The shape of the fix

**`update` and `delete` are restricted on every schema.** That is where the proven
harm was. OpenRegister's owner bypass is unconditional, so a creator keeps full
control of their own objects — this closes cross-user writes with no read-path
outage. Verified after deploy: `ddauth-bob` → **403** on `PUT`, `ddauth-alice` →
**200** on the same object.

**`read` is restricted only where the data justifies it**, because an over-tight read
cascade is a visible outage, and a read restriction I cannot verify is a guess. Where
`read` stays `authenticated`, that is a recorded decision below, not an omission.

## Reserved principals

`admin` and the object owner bypass every rule — they are not listed anywhere.
`authenticated` is any logged-in user; combined with multitenancy that means
"anyone in this organisation". `public` is anonymous and **is used by no Filinq
schema**.

## Groups

Five groups are named. OpenRegister provisions declared groups create-only on import,
ahead of the content-hash skip, so they exist on every instance.

| Group | Owns |
|---|---|
| `filinq-template-editors` | templates, versions, house style, and the correspondence/document audit rows they produce |
| `filinq-policy-admins` | Woo Art. 5 grounds, anonymisation recognisers, consent, prohibition overrides, dossiers |
| `filinq-financial-admins` | invoice/receipt extraction and GL-account mapping |
| `filinq-signing-admins` | signing requests, signers, sessions, signing audit |
| `filinq-privacy-officer` | subject erasure requests and the certificates that close them. Introduced by the erasure change (#1128). |
| `filinq-woo-officers` | Woo redaction review: confirming a human looked at the detected entities before a redacted copy may be written. Introduced by the redaction change (#1124); recorded here because a misspelt group denies everyone and logs nothing, so it is indistinguishable from a working access control. |
| `filinq-intake-clerks` | the intake inbox: reading waiting documents, assigning them to a record, rejecting them |
| `filinq-standing-consent-admins` | standing consents (publish-always rules for a recurring person) |
| `filinq-prohibition-admins` | prohibitions (publish-never rules), beside the policy admins. The prohibition endpoints admitted it already; since multi-tenant-hardening the `publicationProhibition` cascade names it too. |
| `filinq-final-document-admins` | unfreezing a final document, and declaring which record-type states freeze one |

**They ship empty on purpose.** An empty group denies everyone except admins and
object owners. That is the correct default and it is immediately visible, which is
better than back-filling 21 schemas' worth of grants nobody chose. Populate them
deliberately.

## Per-schema decisions

| Schema | read | create | update / delete | Why |
|---|---|---|---|---|
| `template` | authenticated | authenticated | template-editors | Templates exist to be **used** across the organisation, so read stays open; the measured defect was a foreign user rewriting one. |
| `templateVersion` | authenticated | authenticated | template-editors | Snapshots follow their template. `create` must be as open as template create, because a version row is written as a side effect of editing. |
| `textFragment` | authenticated | template-editors | template-editors | A fragment is rendered into every template that names it, so everyone who generates must read it; writing one changes many documents at once, which is a managed act. |
| `templateImportJob` | template-editors | template-editors | template-editors | An import run and its report are the working state of whoever migrates a template estate; nobody else needs to see or change it. |
| `huisstijl` | authenticated | template-editors | template-editors | Branding must be readable or nothing renders; changing the organisation's house style is a managed act. |
| `organisationSettings` | authenticated | admin | admin | Every member reads the effective settings of their organisation; overriding them is an admin act. The organisation-admin check (`OrganisationService::isOrganisationAdmin()`) belongs at the single service write path, added with the settings surface; until then only instance admins write. |
| `correspondence` | authenticated | authenticated | template-editors | Audit row written as a side effect of generating, so `create` follows the generator. |
| `generatedDocument` | authenticated | authenticated | template-editors | Same. |
| `batchCorrespondenceJob` | authenticated | authenticated | authenticated / template-editors | Job state is advanced by the worker running **as the submitting user**, so `update` must stay open; deletion is not part of running a job. |
| `caseSystemDestination` | authenticated | **admin** | admin | Where generated documents go in the case system, with the document type, confidentiality and source organisation. Generation reads it (as the generating user, see the bypass below), so `read` stays open; declaring or changing a destination is an admin setting. |
| `caseSystemDelivery` | authenticated | authenticated | authenticated / admin | One delivery of a stored generated document to the case system, written as a side effect of generating, so `create` follows the generator like `generatedDocument`; integriq's push synchronisation advances its status. Deletion is an admin act: a removed delivery reads as never sent. |
| `financialExtraction` | **financial-admins** | authenticated | financial-admins | Carries supplier IBAN, KvK and BTW numbers. Not organisation-wide readable. `create` stays open so an ordinary user can scan a receipt — they then own the row and can read it back. |
| `glAccountBooking` | **financial-admins** | authenticated | financial-admins | Ledger-mapping feedback derived from the above. |
| `glAccountMappingRule` | authenticated | financial-admins | financial-admins | Must be readable at extraction time to be applied at all; maintained by finance. |
| `customDictionary` | authenticated | policy-admins | policy-admins | A recogniser list must be readable when matching runs. |
| `customDictionaryTerm` | authenticated | policy-admins | policy-admins | Same. |
| `base` | authenticated | policy-admins | policy-admins | Woo Article 5 grounds are public-law reference data, and must be readable to explain **why** something was redacted. |
| `dossier` | authenticated | authenticated | policy-admins | A dossier points at a Nextcloud folder; Nextcloud's own share permissions govern the contents. |
| `anonymizationLink` | authenticated | **nobody** (server only) | nobody | Evidence that a copy is the anonymised output of a source. Written only by `AnonymizationPersistenceService`, past the cascade and owned by the system, so nobody can forge or reopen a link through the OpenRegister API (see the bypass table). |
| `anonymizationBatch` | **policy-admins** | authenticated | policy-admins | Working state of one multi-file anonymisation run. `read` is restricted because the record lists the filenames of a user's private documents, and the batch owner reaches their own batch through the owner bypass. Filinq's own reads and writes go through `BatchStateRepository` with `_rbac: false` (recorded below) and are ownership-checked in `BatchStateService::getBatch()` instead, so this cascade governs only direct OpenRegister API access. Added with the schema in register v7.10.0 rather than omitted — an omitted cascade is OPEN, so shipping a new schema without one re-opens exactly the hole v7.9.0 closed. |
| `documentRegistration` | authenticated | **policy-admins** | policy-admins | The post register is a shared record: colleagues across the organisation need to see what came in and what went out, so `read` stays open to authenticated users. Writing is restricted, because a registration is a numbered claim about an official act and its number is drawn from a shared sequence: a number allocated and then abandoned leaves a gap in a series meant to read end to end, and an unexplained gap reads as a lost document. `delete` is restricted for the same reason, and `withdrawnReason` exists so a gap can be explained rather than hidden. |
| `subjectErasureRequest` | admins only | nobody (server only) | nobody | A request names a person and every document they appear in. Who handles erasures is set in ONE place, the `subject_erasure_groups` setting (default `filinq-privacy-officer` and `filinq-policy-admins`) that `SubjectErasureAuthority` checks on every endpoint. The schema grants nobody but admins, so the API and the endpoints cannot disagree when the setting changes. `SubjectErasureStore` writes past the cascade with the system as owner. |
| `erasureCertificate` | admins only | nobody (server only) | nobody | ⚠️ A certificate cannot be amended. Written by `SubjectErasureStore` past the cascade with the system as owner, and served by the erasure endpoints after `SubjectErasureAuthority` (the `subject_erasure_groups` setting). Empty lists are deliberate. |
| `integrityScan` | admins only | nobody (server only) | nobody | A run of the integrity scan names files and records across the whole collection, so only administrators read it, through the admin section. Written by `IntegrityScanService` past the cascade; a stored run is never amended. Empty lists are deliberate. |
| `waarmerk` | authenticated | nobody (server only) | nobody | ⚠️ A seal is evidence and cannot be forged or amended through the API. Seals are written and revoked only by the waarmerk service (`document-waarmerk-certification`), past the cascade with the system as owner; the public verification reads one by its code in the system context. Empty lists are deliberate. |
| `mdtoSupplement` | authenticated | filinq-policy-admins | nobody (server only) | The MDTO metadata of a record is read wherever the record is (the MDTO panel), and edited by the people who prepare overbrenging. A supplement lives exactly as long as the record it describes and goes with it through the vernietigingslijst path, so nobody deletes one on its own (`tmlo-mdto-metadata`). |
| `redactionReviewMark` | authenticated | **woo-officers + policy-admins** | policy-admins | The mark is the evidence a person looked at the detected entities before a redacted copy was written, so `create` is the act being evidenced and belongs to the officers who perform it. `read` stays open because the mark is what lets anybody else trust the redacted copy, and a review nobody can see proves nothing. |
| `documentReview` | authenticated | **woo-officers + policy-admins** | policy-admins | The checked mark of the anonymisation review workbench: evidence that a person reviewed a document's findings before it is anonymised, so it takes the cascade of `redactionReviewMark`, the same kind of evidence one level up. `create` is the act being evidenced and belongs to the officers who perform it; `read` stays open because the mark is what lets anybody else trust the anonymised copy. Added with the schema rather than omitted, because an omitted cascade is OPEN. |
| `reviewRendition` | authenticated | **nobody** (server only) | nobody | The current review rendition of a source file: the PDF the reviewer sees, with its sha256. A check holds only for the rendition it was made on, so a writable rendition would let anyone make an old check match a document nobody reviewed. `ReviewRenditionRepository` writes it past the cascade with the system as owner during detection, after the extraction's own file access checks; `read` stays open because the workbench shows it to whoever reviews the document. |
| `downloadAgreement` | authenticated | authenticated | policy-admins | `create` is deliberately open: the agreement records that THIS person accepted these terms, so the person accepting has to be able to write it. Restricting it would mean somebody else recording an acceptance on their behalf, which is the one thing the record exists to rule out. `update` and `delete` are restricted, because an acceptance that can be edited afterwards is not evidence of anything. |
| `publicationConsent` | **policy-admins**; standing-consent-admins for `scope: entity` | authenticated for `scope: document` only; standing-consent-admins | policy-admins; standing-consent-admins for `scope: entity` | GDPR consent records about identified people. A data subject's document consent is created by a signed-in user; a standing consent (`scope: entity`, "publish always") only by `filinq-standing-consent-admins`, so nobody can grant themselves a publish-always rule through the OpenRegister API. The standing-consent admins read, update and delete standing consents only: `PolicyCrudService` admits them on those endpoints and passes the cascade without bypass flags since multi-tenant-hardening, so the reads stay inside the active organisation. |
| `publicationProhibition` | **policy-admins + prohibition-admins** | policy-admins + prohibition-admins | policy-admins + prohibition-admins | Publish-never rules. Read was declared for a group named `consent`, which no setup creates; it now names the policy admins who maintain the rules, and the prohibition admins the prohibition endpoints admit. Matching loads them as the system through `SystemContextSeam` (see `PolicyMatchService`), because every user's anonymisation must apply them. |
| `prohibitionOverrideAudit` | **policy-admins** | **nobody** (server only) | nobody | The trace of a publish-never rule overridden. `ProhibitionOverrideCommitter` writes it past the cascade with the system as owner, so the fail-closed override path no longer depends on the acting user holding `create`, and nobody can add or edit an entry by hand. |
| `signingRequest` | initiator (`initiatorUserId` = `$userId`) + **signing-admins** | **nobody** (server only) | nobody | A signing request names its signers and drives the signature evidence. Only `SigningService` and its jobs write it, past the cascade and owned by the system, after their own checks (initiator can read the file, signer record belongs to the caller). The initiator reads their own requests through the match rule. |
| `signerRecord` | the signer (`userId` = `$userId`) + **signing-admins** | **nobody** (server only) | nobody | Identifies an individual signer and holds their identity evidence. Written only by `SigningService`, owned by the system; a signer reads their own record through the match rule. |
| `signingAuditEntry` | **signing-admins** | authenticated | signing-admins | Deprecated, retained read-only history. |
| `signingSession` | **signing-admins** | **nobody** (server only) | nobody | Native signing session state, written only by `NativeSigningProvider` past the cascade with the system as owner. |
| `signatureVerification` | **signing-admins** | **nobody** (server only) | nobody | The outcome of a signed document's signatures under a random 128-bit token, for the public verification page. It holds no document bytes, no key and no path. `SignatureVerificationLinkService` writes it at signing completion past the cascade with the system as owner; the public page reads it by exact token only, and an unknown, malformed or revoked token answers the same as a missing one. |
| `documentVersion` | authenticated | **nobody** (server only) | nobody | The record says whether a version is final, and everyone who can open the document needs to read that. Only `FinalDocumentRepository` writes it, past the cascade and owned by the system, behind `FinalDocumentService` (finalise, correct, unfreeze with `mayUnfreeze`) and the subject erasure. A user can no longer freeze another user's file or edit `finalisedBy`, `unfrozen*` or `erasedAt` through the OpenRegister API. |
| `documentRelease` | **woo-officers + policy-admins** | **nobody** (server only) | nobody | One document released to the person who requested a record: it names their contact, so `read` is limited to the officers who handle requests. `DocumentReleaseService` writes and withdraws it past the cascade with the system as owner, only after the caller proved write rights on the record (`IntakeAuthorizationGate::mayFileOnto`) and only for a document linked to that record. The portal reads it through portaliq's own subject scope (`contactRef` = the session's `contactId`). |
| `documentFinalityRule` | authenticated | **final-document-admins** | final-document-admins | The rule says which record-type states freeze a document, so it is applied on every state change and must be readable. Declaring one is an administrative act: a wrong rule freezes documents nobody meant to freeze. |

| `intakeDocument` | **intake-clerks** (`filinq-intake-clerks`) | authenticated | intake-clerks / nobody | The inbox holds scanned post, mail and digital post, so only clerks read it, and only clerks assign or reject (the service checks write rights on this schema AND that the clerk can see the record a document is filed onto). `create` stays open because arrivals are recorded as they come in. Nobody deletes one through the API: deleting a waiting document is how an arrival would disappear with nobody having decided to reject it. |
| `intakeDefaultRule` | authenticated | **admins** | admins | The rule stamps metadata on everything that arrives, so it is read on every arrival. Writing one is administrative: a wrong rule mislabels every document from a channel, and the stamped values look like somebody's decision. |
| `bridgeSource` | authenticated | **admins** | admins | A configured case-system source and its last synchronization outcome. Health is shown to every user beside staged documents, so it is readable. Configuring a source, and the outcome OpenConnector writes after each run, is administrative: a wrong source stages documents from the wrong system. |
| `externalDocument` | **admins** | **admins** | nobody | A staged copy of a document mastered in a case system, with its zaak and confidentiality. Until a handling group is defined for bridge work it is readable and writable by admins only, and OpenConnector writes it with administrative rights. Nobody deletes one through the API: the staging record is the trail of what came in and what went back. |
| `intakeRoutingRule` | authenticated | **admins** | admins | The declaration says who inbound documents on a record type go to. It is read at every assignment; changing it redirects other people's work, which is not an ordinary handler's act. |
| `fieldFillProfile` | authenticated | **admins** | admins | The profile says which fields of a record schema a text model may suggest. It is read on every suggestion request; writing one widens what a model is asked to read and fill, so it is administrative. `FieldFillProfileService` refuses a profile that names a field with the `bsn` format. |
| `fieldSuggestion` | the requester (`requestedBy` = `$userId`) + admins | authenticated (create) / requester + admins (update) | admins | One suggestion per request: values a model read from a file for a record's declared fields, and the decision a person took per field. It holds what the file says, so only the person who asked and admins read it. `SchemaFieldFillService` creates it for the session user and decides it only for that person or an admin, and refuses a second decision; the values it writes to the record go through OpenRegister with the decider's own rights. |
| `intakePartyCorrection` | authenticated | authenticated | admins | Accept, edit and reject are recorded by the clerk who decided, so `create` is open to them. The corpus is what the next suggestion is ranked against, so an entry is not edited afterwards and only an admin may remove one. |
| `uploadPolicy` | authenticated | **admins** | admins | Every write path reads the policy to decide whether a file may be stored, so it must be readable. Writing one changes what the whole instance accepts, including what it refuses to accept. |

| `pageLayout` | authenticated | **admins** | admins | Every generated document renders through a layout, so it is read on every render. A layout is the paper the organisation goes out on; editing one is administrative, and an edit makes a new version rather than changing the one existing documents name. |
| `periodicDocument` | authenticated | **admins** | admins | The schedule says which template renders over which saved view, on what cadence. It is read by the run and by anyone looking at what the list is made of; changing it changes a document the whole organisation reads. |
| `archiveJob` | authenticated | authenticated | admins | A bundle is asked for by an ordinary handler, so `create` is theirs, and the job records who asked because the archive holds what THAT person may read. The job is the evidence of what was handed over, so only an admin may remove one. |
| `documentShare` | authenticated | **nobody** (server only) | nobody | What left the organisation by link: the files and their versions, the sharer, the expiry and who took it back. Only `DocumentShareStore` writes it, owned by the system, after `DocumentShareService` made the link as the session user (Nextcloud refuses a file the user may not share) or checked that the person taking it back made it or is an admin. It never holds the link's token or URL, so reading it opens nothing. |

| `mergeJob` | authenticated | authenticated | admins | A merge is an ordinary handler's act, so `create` and `update` are theirs; the job records who asked because every input is read as that person and the result holds only what they could read. Only an admin may delete one: the job is the trace of what was bundled and handed over. |

| `flowOperationRun` | authenticated | **nobody** (server only) | admins | The processing log of a Filinq operation a Nextcloud Flow rule started. Only the background job that runs the operation writes a run, as the file owner it acts for; no person adds or edits one, so a log cannot claim a run that did not happen. The row holds the file id and name and counts or verdicts, never extracted text or detected personal data. Only an admin deletes one; the log is otherwise rotated by its retention. |

| `digitisationProject` | authenticated | authenticated | admins | An archivist sets up the digitisation of a paper archive and moves it from open to closed, so `create` and `update` are theirs; the project names only the archive, its boxes, the scan profile, the record the scans are filed on and the share to check, no document content. Only an admin deletes one: its originals point at it. |

| `paperOriginal` | authenticated | authenticated | admins | An archivist registers the originals of a box by hand or from a box list, and a checker passes or rejects a scan, so `create` and `update` are theirs; the scan itself is a file under Nextcloud's own file rights, the original holds only its file id. Only an admin deletes one: it is the trace that the paper was scanned and checked. |
| `mailArchiveImport` | authenticated | **nobody** (server only) | admins | One bulk import of a mail archive. Only `MailArchiveImportService` writes it: the import routes as the user who started it, after checking they can read the archive file and write every mapped dossier, and the import job as the system. The routes answer only that user, so another user cannot read or cancel someone else's import. The row holds folder names, counts and the Message-IDs of failed messages, never message content. Only an admin deletes one; otherwise its retention rotates it. |

| `publicationLogEntry` | authenticated | **nobody** (server only) | nobody | The publication history. `PublicationStore` writes every entry past the cascade with the system as owner, after `PublicationAccess`; nobody can add an entry with another `actor` or `timestamp`. |

| `publicationRecord` | authenticated | **nobody** (server only) | nobody | Only `PublicationStore` writes a record, after `PublicationAccess`, and owned by the system. Readiness always derives the redacted copy from the anonymisation link, so a `redactedFileRef` written onto the record can never make the original get published. |

| `ocrResult` | authenticated | authenticated | admins | A handler runs OCR on a file they can open, and the anonymisation pipeline runs it for them, so `create` and `update` are theirs. The OCR routes only answer for a file in the caller's own folder (404 otherwise), and the row holds no text: confidence, settings and length only. Only an admin deletes one. |
| `conformanceReport` | authenticated | authenticated | admins | A handler checks a PDF they can open, and document validation and PDF/A-3 conversion check it for them, so `create` and `update` are theirs. The conformance routes only answer for a file in the caller's own folder (404 otherwise), and the row holds no text from the document: the PDF/A level, the verdict, rule references (standard, clause, test) and font names. Only an admin deletes one. |
| `accessibilityConformanceReport` | authenticated | authenticated | admins | The PDF/UA-1 sibling of `conformanceReport`, with the same reasoning: a handler checks a PDF they can open, so `create` and `update` are theirs. The accessibility route only answers for a file in the caller's own folder (404 otherwise), and the row holds no text from the document: the profile, the verdict, clause and test references and a guidance key. Only an admin deletes one. |

| `bulkSigningBatch` | owner and admins | authenticated | owner and admins | A bulk send's report names people who were not sent a request and why, so it is the initiator's and an admin's only: `read`, `update` and `delete` are empty lists, which leaves OpenRegister's owner and admin bypasses and nobody else. Any signed-in user may start one (`create`), exactly as any signed-in user may create a single signing request. The sending job runs as the initiator, so it updates the batch as its owner. BulkSigningService repeats the initiator-or-admin check on every endpoint and answers anybody else with 404. |
| `signingEnvelope` | owner and admins | authenticated | owner and admins | An envelope names its signers and its documents, so through OpenRegister only its sender (the owner) and admins reach it: `read`, `update` and `delete` are empty lists. Any signed-in user may send one, as with a single signing request. A signer the envelope names reads it, and the rolled-up status is written back, only through SigningEnvelopeService, which checks sender, named signer or admin first and answers anybody else with 404. |
| `legalHoldCase` | admins | **nobody** (server only) | nobody | A legal matter and the records it freezes. The REST API offers cases to admins only; Filinq serves the hold register after `LegalHoldAuthority` and writes cases with the system as owner, so a non-admin authority member does not own the case and cannot edit it past the release and its audit. |
| `selectielijstEntry` | authenticated | admins | admins | The selectielijst rows OpenRegister reads to stamp a record's retention and writes when a selectielijst is imported. Every user may read which category a record falls under and what that means; only admins change master data that decides when records may be destroyed (`archiefwet-retention-engine`). |
| `destructionList` | admins | admins | admins | The vernietigingslijsten OpenRegister draws up, reviews and executes, and the certificates it stores beside them. OpenRegister guards its `/api/archival/*` routes for archivists; the REST surface on the objects themselves stays with admins, so a list cannot be edited around the review it records (`archiefwet-retention-engine`). |
| `destructionCertificate` | admins | admins | admins | A verklaring van vernietiging, for an instance that keeps certificates apart from the lists. A statutory record: admins only, and OpenRegister marks it immutable (`archiefwet-retention-engine`). |
| `entitySearchLog` | admins | admins | nobody (update, delete) | The processing log of the entity search (AVG article 30). Only admins read it through the REST API. Nobody may change or delete a row. Filinq writes it itself, past the cascade, after `EntitySearchGate` (see the bypass table). It holds the sha256 of each query, never the query. |
| `pseudonymMap` | admins | admins | admins | The key that turns a reversibly anonymised copy back into names. Nobody but an admin reaches it through the OpenRegister API, and an admin gets the metadata only: `mappings` is `writeOnly` and encrypted with the server secret. Filinq reads and writes it itself, past the cascade, after its own checks (see the bypass table). |
| `documentContract` | `filinq-contract-managers` | `filinq-contract-managers` | `filinq-contract-managers`, delete admins | A contract carries its value and the people and companies it binds, so the whole schema belongs to the contract managers group, not to every signed-in user. The contract routes (renew, terminate, suggestions) read the contract as the caller first and answer 404 for one they cannot read. Only an admin deletes one: a contract is a record, ended by terminating or renewing it. |
| `sanitizationRecord` | authenticated | **nobody** (server only) | nobody | Evidence that a file was cleaned, read by the publication hand-off. Written only by `SanitizationRecordRepository`, owned by the system. It holds counts per category and file ids, never removed content. |
| `emailDocument` | admins | nobody (the system writes) | nobody (the system writes), delete admins | One row per email filed from a watched inbox into a dossier. It names sender, recipients and subject, so the REST API offers it to admins only: every list is empty, which leaves OpenRegister's admin bypass and nothing else. The ingestion job runs as the system and writes past the cascade; the status page and its routes are served by `EmailIngestionController` to admins and delegated admins of the filinq settings only (see the bypass table). The email itself is a file in the dossier folder and follows that folder's permissions. |
| `wizardDefinition` | signed-in users | template editors (`filinq-template-editors`) | template editors | The interview in front of a template. Clerks read it to run the wizard; the group that edits templates writes it, like the `template` schema. `WizardService` also refuses a save while another user holds the template's lock (423) and a second active wizard for the same template (409). It holds questions, never answers: the answers of a run are stored on the `generatedDocument` record. |
| `classificationResult` | admins | nobody (the system writes) | nobody (the service writes), delete admins | One suggestion per inbound file: a document type, at most one sender name and a dossier reference. It names who a document is from, so the REST API offers it to admins only: every list is empty, which leaves OpenRegister's admin bypass and nothing else. `InboundClassificationService` writes it from the enrichment path and `ClassificationDecisionService` records a person's decision; both go through `ClassificationResultRepository` (see the bypass table). A reviewer reaches a record only through `api/classification`, and only for a file they can open in their own Nextcloud folder. |

| `printJob` | the requester (`requestedBy` = `$userId`) | **nobody** (server only) | nobody | A print job holds a user's rendered letters. Only `PrintJobRepository` writes it, owned by the system, so `requestedBy` is no longer a field the requester (or anyone) can rewrite. The endpoints show a job to the person in `requestedBy` or an admin only. |

| `scanBatch` | authenticated | authenticated | admins | The batch is created by the watched-folder job on behalf of the instance and read by the clerk who sorts out what came off the scanner, so both are open. Only an admin deletes one: the batch is the trace that says which documents a delivered PDF was cut into, and a missing segment is only findable through it. |
| `managedDocument` | authenticated | authenticated | authenticated / admin | A governed document is everyday work: whoever drafts or handles one must be able to create and edit it, and the lifecycle (`x-openregister-lifecycle`) governs what may happen to its status. Deleting a record that carries archival retention is an administrator's act. |
| `managedDocumentType` | authenticated | admin | admin | The classification vocabulary every document refers to: readable by everybody who classifies, changed only by administrators because a type carries the retention and selectielijst category documents inherit. |

| `documentDraft` | its owner (`authorization.scope: private`: the clerk who made it, and admins) | authenticated, for themselves | its owner | A draft is a rendered document before it is stored and holds personal data merged from the records, so nobody but its maker reads it, not even a manager while the clerk is away. `DocumentDraftService::finish()` answers 404 unless the session user owns the draft, the same answer as for one that does not exist. `DocumentDraftExpiryJob` lists and deletes drafts past `expiresAt` with RBAC off, as the system from a cron tick with no user; it touches this schema only. |

## Deliberate RBAC bypasses

A cascade only guards callers that go through it. `ObjectService::find()` and
`findAll()` accept `_rbac: false`, and Filinq passes it at the call sites listed below. Each is paired with a compensating control rather than being an oversight,
and the coverage test pins the set: **a new bypass fails the test until it is added
here with a reason.**

Removed by multi-tenant-hardening (D2): `Service/BasesResolverService.php` (a user reading
the dossiers of a folder; dossier read is open to every user) and
`Service/PolicyRetroactiveService.php`. OpenRegister now scopes `BasesResolverService` to the
user and the active organisation. The retroactive pass of `PolicyRetroactiveService` (saving a
prohibition force-resolves the matching in-flight document consents) runs through
`SystemContextSeam` with a logged reason instead of bypass flags, as the rule load in
`PolicyMatchService` does: a prohibition applies to every anonymisation, and the prohibition
admins who may save one get no direct read or update of document consents. Also removed: `Service/PolicyCrudService.php` (the
prohibition and standing-consent endpoints; the cascade now names the groups
`requirePolicyPermission()` admits, so OpenRegister checks the same people and keeps the
reads inside the active organisation), `Service/ConsentUpdateHandler.php` (reached only
after `ConsentController::update()` read the record under the cascade, so the caller is an
admin, a policy admin or the record's owner, whom the cascade or the owner rule admits) and
`Service/PolicyMatchService.php` (the rule load runs as the system through
`SystemContextSeam`, the one logged place that relaxes enforcement, because every user's
anonymisation must apply every prohibition and standing consent).

| File | Sites | Compensating control |
|---|---|---|
| `Service/CustomDictionaryRepository.php` | 4 | Recogniser lists are read during anonymisation, which runs on behalf of a user who may not hold the maintainer group. Read-only; no caller-supplied id reaches it. |
| `Service/DossierObjectRepository.php` | 3 | Dossier contents are governed by Nextcloud folder permissions, which are checked before the repository is reached. |
| `Service/MailArchive/MailArchiveImportRepository.php` | 3 | The mail archive import job drains imports as the system from a cron tick, with no user to check, and the schema lets nobody write an import through the REST API. The `api/mail-archive-imports` routes reach the repository only through `MailArchiveImportService`, which answers an import only to the user in its `requestedBy` (404 otherwise), starts one only on a file that user can read, and refuses a mapping to a dossier they may not write to. No caller-supplied filter reaches OpenRegister beyond the session user's id. |
| `Service/EmailIngestion/EmailDocumentRepository.php` | 3 | The email ingestion job files mail as the system from a cron tick, with no user to check, and the idempotency reads must see every record of a dossier. The only other callers are the `api/email-ingestion` routes, which `EmailIngestionController` guards with `#[AuthorizedAdminSetting]` before the repository is reached. No caller-supplied filter reaches OpenRegister beyond status and dossier. |
| `Service/BatchStateRepository.php` | 4 | Batch state is Filinq's own working state, written and read only by `BatchStateService` — no OpenRegister API caller reaches this class. Ownership is enforced one layer up in `BatchStateService::getBatch()`, which returns `null` (not a distinct error) for a batch belonging to another non-admin user, so a guessed batch id is indistinguishable from an absent one. The listing (`findAll`) is scoped the same way in `BatchStateService::listBatches()`: a non-admin gets only rows whose `userId` is their own, filtered in the query and checked again on the result; the unscoped `listActiveBackground()` is called only by the cron coordinator, which has no session. The bypass is required, not convenient: the cascade restricts `update`/`delete` to `filinq-policy-admins`, which ships **empty**, so an ordinary user's own extraction run would fail closed at its first status write. |
| `Service/BridgeRecordReader.php` | 1 | The one read of the bridge records (`externalDocument`, `bridgeSource`, admin-only through the API) for two callers that each hand a user one derived value about their own document. `BridgeSourceBadges::forFiles()` reads them for a page of file ids so My Documents can show "Zaaksysteem: \{vendor\}"; before the read it drops every id the caller cannot open in their own Nextcloud files (`SessionUserFile::find()`) and caps the list at 200, and returns only the vendor name. `RetentionSurfaceService::destructionDateFor()` reads the bridge record of the one document a publication hands off and returns only its `vernietigingsdatum` and the source's name, which go onto that publication; the hand-off route has already checked the caller may act on the publication record. |
| `Service/CaseSystemDeliveryService.php` | 2 | One read helper, used to find the declared destinations and an existing delivery while a document is being generated. The caller has already been allowed to generate and store that document; the read only decides where it goes and stops a second delivery for the same document and destination. The second is the read of one delivery by id in `retry()`, reached only through `CaseSystemDeliveryController::retry()`, which the admin-setting attribute and an in-method instance-admin check both gate before the read. No OpenRegister API caller reaches this class, and nothing it reads is returned to the user beyond the delivery of their own document or, for an admin, the retried delivery. |
| `Service/CaseSystemDeliveredFiles.php` | 1 | One read of the written-back deliveries for a list of file ids, so the documents list can mark which files are in the case system. Reached only through `CaseSystemFileStatusController::index()`, which first drops every id the caller cannot open in their own Nextcloud files (`AnonymizeRequestService::verifyFileAccess()`) and caps the list. Nothing of a delivery is returned: only which of the caller's own readable file ids have one, which the caller could already see on each document. |
| `Service/Classification/ClassificationResultRepository.php` | 2 | The suggestion is written from the enrichment path, which runs as the system inside another app's save, and the one-active-record-per-file read must see every record of a file. The schema grants admins only; the people who decide reach a record through `ClassificationDecisionService` alone, which first resolves the file in the caller's own folder and answers 404 for a file they cannot open, the same answer as for a file without a suggestion. |
| `Service/Classification/ClassificationSources.php` | 1 | Reads the dossier names to propose a dossier on an exact name match. Only the matched dossier's uuid is stored on the suggestion, never its content, and confirming one moves the file only into a dossier folder the reviewer can open themselves; otherwise the filing is recorded, not done. |
| `Service/ConsentPolicyReferentValidator.php` | 1 | Validation-only; returns a boolean, never record content. |
| `Service/BaseLabelResolver.php` | 1 | Resolves a legal-basis label for display; `base` is organisation-readable anyway. |
| `Service/LegalBasisCatalog.php` | 1 | Static Woo Art. 5 catalogue. |
| `Service/LegalHold/LegalHoldCaseRepository.php` | 2 | The schema grants admins only. The app reads and writes cases only from `LegalHoldCaseService`, and every public method there starts with `LegalHoldAuthority::assertAuthority()` (admins plus `legal_hold_authority_groups`; a setting that does not parse refuses everyone). The status route reads cases only to name the matter to someone who passed the same check. |
| `Service/Extraction/ExtractionDuplicateLookup.php` | 1 | Reads `financialExtraction` rows that mention an invoice number, during an extraction the caller is already allowed to run, to tell whether the same supplier sent the same invoice before. Only a yes or no leaves the lookup, as the reason code `possible-duplicate`; no other extraction's fields reach the caller or a response. A lookup that cannot run counts as a duplicate, so the extraction goes to a person. |
| `Service/EntitySearch/EntitySearchLog.php` | 1 | Creates one `entitySearchLog` row per entity search or detail view, after `EntitySearchGate::assertMaySearch()` (admins plus `entity_search.allowed_groups`, fail closed). The searcher need not be allowed to read the log they add to, and a lookup whose row does not land is refused. Create only: no update or delete call exists. |
| `Service/LegalHold/LegalHoldRecordFreeze.php` | 1 | Loads a record in a case's scope to place or lift OpenRegister's legal hold on it, after the authority check; the case owner is not the record owner, so the read cannot be the caller's. The one read for somebody without authority (`heldAsSeenBy`) keeps RBAC on. |
| `Service/PaperOriginalFiling.php` | 2 | Runs inside the scan split, which a scanner's delivery starts with nobody signed in, so the reads and the write cannot be a caller's. It reads only the paperOriginal a separator sheet the app printed names, that original's own project and the project's target record, files the scan only in that target's folder, and writes only the scan fields of that one original (`document`, `scannedAt`, `scanBatch` and the drawn `status`/`check`). An original it cannot find is not written; the segment goes to the inbox. |
| `Service/Pseudonymisation/PseudonymMapRepository.php` | 5 | The schema grants admins only, so the REST API offers the key to nobody else. The app writes it during an anonymise the operator is already allowed to run, deletes it with its link, and reads the ciphertext only inside `PseudonymRestoreService`, after `PseudonymRestoreGate` (admins plus `pseudonymisation_restore_allowed_groups`, fail-closed) and a check that the caller can open the anonymised copy, and after the audit trail has taken the grant. `findForSource()` (the fifth) serves only `PseudonymMapService::forgetValues()`, which a subject erasure calls after `SubjectErasureAuthority`; it returns rows without `mappings` and the erasure only removes entries, never reads a value out. |
| `Service/SigningEnvelope/SigningEnvelopeRepository.php` | 3 | The schema grants the sender and admins only. The repository reads an envelope (find, list) and stores it, including the roll-up a signer's visit writes back, for SigningEnvelopeService alone, which lets the sender, a signer the envelope names or an admin read, only a named signer sign through it and only the sender or an admin cancel; anybody else gets 404. The member requests are read and signed through SigningService with their own checks. |
| `Service/Redaction/AnonymizationLinkReader.php` | 1 | `storedObject()` reads one anonymisation link only for its OpenRegister ids (id, uuid, register, schema), which `PseudonymRestoreAudit` writes the restore entry on. The object never reaches a caller or a response, so no link data is disclosed; reading past RBAC is what lets a denied caller's attempt land on the same object as a granted one. |
| `Service/Redaction/DownloadAgreementRepository.php` | 2 | `rowsFor()` reads every `downloadAgreement` row of one document, and `recordAcceptance()` writes one acceptance, both past the cascade and through `SystemContextSeam` with a literal reason (a portal subject has no Nextcloud user and no organisation; scoped, the terms read as "none" and the gated file was served unasked, and the acceptance write was refused; seen live). Compensating control: the rows never leave the repository, `DownloadAgreementGate::check()` answers only the terms in force and the asking person's own acceptance, so reading more can only make the gate stricter; the acceptance names the person the gate passes (the session user, or `portal:<subjectRef>` from portaliq's proven session, never the request) and only for a version still in force; nothing edits or deletes an acceptance. |
| `Service/Review/DocumentReviewRepository.php` | 1 | `delete()` removes the earlier review mark of a document during a re-check, and only after the new mark was saved with RBAC on, so only a caller the schema lets create a mark (woo officers, policy admins) reaches it; a refused save removes nothing. `DocumentReviewController` reaches it only after `AnonymizeRequestService::verifyFileAccess()` has found the file in the caller's own user folder. The schema lets a woo officer create a mark but not update or delete one; without this bypass an officer could not re-check a document whose findings changed. An uncheck (`DELETE /api/review/{fileId}/check`) goes through `deleteAsCaller()` with RBAC on, so the schema's delete rule decides who may remove a mark. |
| `Service/Review/ReviewRenditionRepository.php` | 1 | `saveFor()` stores the review rendition of a source file, the PDF filinq itself prepared for detection and review. It is server-only: no endpoint writes a rendition, only `ReviewRenditionService::record()` after it converted the source, and the object is saved with the system as owner. The schema grants no user a write, so a check can never be made to match a rendition the reviewer did not see. The bypass predates the move to OpenRegister's `ObjectSaveOptions`; only the call's form changed. |
| `Service/SubjectErasure/SubjectErasureStore.php` | 3 | The `subjectErasureRequest` and `erasureCertificate` schemas grant the erasure groups only. Every call follows `SubjectErasureAuthority::assertMayErase()` (admins plus `subject_erasure_groups`, default the two groups the schemas grant, fail closed on an unreadable setting), and each refusal is audited. `storedRequest()` reads the request only for the ids an audit entry sits on. |
| `Service/OrganisationSettingsService.php` | 1 | The one write of an `organisationSettings` object. The schema grants writes to instance admins; organisation admins write their own organisation's settings through this path only, after `mayEdit()` (an instance admin, or `OrganisationService::isOrganisationAdmin()` for the active organisation; a failing lookup refuses). The organisation filter stays on, so a new object is stamped with the active organisation and an existing one is found only inside it; only the schema's own fields are saved (`OrganisationSettingsInput`). |
| `Service/Waarmerk/WaarmerkStore.php` | 3 | The `waarmerk` schema grants writes to nobody. The store creates a seal only from `WaarmerkService::record()`, after the caller could read the sealed file (or, for a processing certificate or signing evidence, the anonymised file or the signing request scoped to initiator, signer or admin); it never overwrites one (create refuses a uuid). It revokes only from `WaarmerkService::revoke()`, after the admin-or-sealer guard, and changes nothing but the revocation fields. The search serves listing scoped to the sealer (all for an admin). The third site is the public verification lookup (`findByCode()`), for a visitor without an account: anyone may verify, so it reads past the cascade and runs its one exact-code search through `SystemContextSeam` with a literal reason (the visitor has no organisation, so the organisation filter would hide every seal; no `_multitenancy: false` flag is passed). Compensating control: `WaarmerkVerifier` refuses any code that is not well formed (high-entropy and checksummed) before the read, the store returns a row only on a constant-time exact code match, nothing lists seals, `WaarmerkVerifyController` is rate-limited for anonymous callers (30 per minute), and the answer carries only status, organisation, time and document name. |
| `Service/FinalDocumentRepository.php` | 0 (seam only) | `saveUnfrozen()`, called only by `FinalDocumentUnfreezeService::unfreeze()`: the `documentVersion` lifecycle gives `final` no transition out on purpose, so nobody moves a final version back through the API, and OpenRegister refused the administrator's unfreeze (REQ-FDF-05) with "No transition allows moving status from final to draft" (seen live, 29 Nov 2026). The one write runs through `SystemContextSeam` (`DocumentObjectServiceResolver::acrossOrganisations()`) with a literal reason and passes no bypass flag; finalising and correcting stay under the lifecycle. Compensating control: the service admits only an admin or a `filinq-final-document-admins` member, refuses an empty reason and a version that is not final, writes the unfrozen mark with who, when and why (the mark cannot be cleared), and writes an audit entry for every unfreeze. |
| `Service/ProcessingCertificateService.php` | 1 | Reads one `anonymizationLink` by id to certify a run, and only continues when the caller can read the anonymised file the link names (one 404 otherwise). Only the recorded fields, type counts and no value reach the certificate. |
| `Service/SigningEvidenceService.php` | 1 | Reads the signer records of a signing request that `SigningService::getRequest()` already returned for the caller (initiator, signer or admin, one 404 otherwise). Names, method, assurance and outcome reach the evidence document; IP addresses and signature data do not. |
| `Service/PrintJobRepository.php` | 3 | The schema grants writes to nobody. `PrintJobService` creates a job for the session user and the controller shows or downloads one only when `requestedBy` is the caller or the caller is an admin; `findForUser()` filters on the caller and checks again in PHP. |
| `Service/FinalDocumentRepository.php` | 1 | Writes `documentVersion` only for `FinalDocumentService`, `FinalDocumentCorrectionService`, `FinalDocumentUnfreezeService` (after `mayUnfreeze`) and `SubjectErasureEraser` (after `SubjectErasureAuthority`); each resolves the file in the caller's own folder first. Creates are owned by the system. |
| `Service/IntegrityScanService.php` | 2 | The whole-collection integrity scan reads every `dossier`, `documentVersion` and `anonymizationLink` row and writes its own `integrityScan` run. It runs only from the nightly job, the `occ filinq:integrity:scan` command and an admin-only start endpoint; it only reads files by id and never changes a file or another record. |
| `Service/HuisstijlProfileSync.php` | 2 | Finds and writes the one `huisstijl` per thematiq token set that follows the house style set in Theming (`managedBy: thematiq`). The schema lets only template editors write a house style, while the sync runs for whoever generates a letter. The read is filtered on `managedBy` and the token set the profile names, and the write carries only values mapped from thematiq's profile, never caller input. Every other update of a managed house style is refused by `ManagedHuisstijlWriteGuard`. |
| `Service/Vendor/VendorRenderOutcome.php` | 1 | Settles a vendor render when integriq reports its outcome (`DocumentRenderedEvent`, dispatched by integriq's job, with no user session). Reads only filinq's own `generatedDocument` entries, filtered to the `pending` one carrying the reported `vendorJobId`, and writes only `status` and `errorMessage` on that entry; nothing is returned to a caller. The job id is integriq's, recorded by filinq when the user's render was taken, so only an entry that render created can be touched (template-engine-renders-through-a-vendor). |
| `Service/Vendor/VendorRenderSources.php` | 1 | Reads integriq's `source` objects of type `documentGeneration` to list the render engines (`GET /api/templates/engines`, any signed-in user) and to resolve a `vendor:<slug>` render to its source. Only the id, slug, name, enabled flag and status are read and only slug and display name leave the class; no configuration, credential or other source type is returned, and nothing is written. Whether the render itself is allowed is integriq's to decide on the render command (template-engine-renders-through-a-vendor). |
| `Service/Publication/OpenCatalogiPlatform.php` | 1 | Reads OpenCatalogi's `publication` register definition to learn whether its publication schema declares `documentsoort`, just before a hand-off that `PublicationAccess::mayAct` already allowed (diwoo-documentsoort-to-opencatalogi). It returns a yes or no, never register or object content, and writes nothing; the hand-off itself writes as the system through `PublicationStore`, so the operator need not hold rights on OpenCatalogi's register for the check either. |
| `Service/Publication/PublicationStore.php` | 1 | One save for publication records and log entries, reached only after `PublicationAccess::mayAct`. Creates are owned by the system so the owner bypass cannot reopen a record. |
| `Service/ProhibitionOverrideCommitter.php` | 1 | Writes the `prohibitionOverrideAudit` entry before an override is committed; a failed write aborts the override. |
| `Service/AnonymizationPersistenceService.php` | 3 | Writes the `anonymizationLink` after an anonymise the operator was allowed to run on a file in their folder, sets its key reference, and records the run's image redaction state (`imageRedactionPending`, `burnedRegionCount`) on that same link; links are owned by the system. |
| `Service/Review/ScopeDecisionStore.php` | 1 | Writes the `anonymizationLink` of a page, range or whole-document redaction (`withheld`, `withheldBases`, or the burned output and `burnedRegionCount`), only from `ScopeRedactionController::commit`, after the file was resolved in the caller's own folder (404 otherwise). The decision itself is stored on `documentReview` with RBAC on. Links are owned by the system. |
| `Service/Sanitization/SanitizationRecordRepository.php` | 1 | Writes the record of a sanitize run on a file the caller could open; owned by the system. |
| `Service/Share/DocumentShareStore.php` | 2 | One save for share records, reached only from `DocumentShareService`: a new record after Nextcloud made the link as the session user, a revocation after the service checked the caller made the link or is an admin, and the close of a lapsed link by `ExpiredShareCloserJob`. One read of the active records, for that job only, which runs without a session and returns nothing to a caller. Owned by the system so the owner bypass cannot reopen a record. |
| `Service/SigningService.php` | 20 | Every signing request and signer record read and write. `createRequest` resolves the file in the initiator's folder (403 otherwise); `getRequest`/`listRequests` scope a non-admin to initiator or signer by the signer records; `sign`/`decline`/`accept` load the signer record through `SigningActorResolver::loadAuthorisedSigner`; `sign` then reads the records of the signers listed before it only to decide whose turn it is in sequential mode (`SigningTurn`), returning nothing but a refusal naming them, and `accept`'s sequential-order check reads the other recipients of that same request only; `cancelRequest` is initiator-or-admin in the controller; `recipientsOf` reads the recipient records of a request the caller was already allowed to read through `getRequest`, and returns only id, name, role, status, order and the time signed or accepted, never an address, IP or signature data; `mailTurn` reads every signer record of a request it has just created or signed for the caller, only to decide whose turn starts (`SigningTurn::due`), and mails each of those signers at their own address or account, returning nothing to the caller. Creates are owned by the system. |
| `Service/SigningSourceTally.php` | 1 | Counts signing requests per `sourceApp` for the admin settings list (REQ-DDSRC-004). Reached only through `SigningSourcesSettingsController::index`, which requires the filinq admin setting; the answer carries app names and counts, never a request, its document or its subject. |
| `Service/SigningActorResolver.php` | 5 | Reads signer records to check that one belongs to the request and to the caller, and `recipientRole` reads the role of the caller's own pending record for the signing folder; returns ids, booleans and that role, never record content to the caller. |
| `Service/Signing/NativeSigningProvider.php` | 2 | Reads and writes the `signingSession` of a sign act that `SigningService` already authorised. |
| `Service/Signing/LibreSignCompletion.php` | 4 | Background sync of LibreSign requests; no user session to check against, and it only moves a request to the state LibreSign reports. |
| `Service/Signing/GuardianConsentGuard.php` | 1 | Reads the signer record a guardian entry points at, inside an authorised create or sign. |
| `Service/SignerAuth/PhoneCodeProvider.php` | 1 | Reads the phone number on the signer record of the act it sends a code for, refuses a record of another request, and returns neither the number nor the code. |
| `Service/SigningAuditService.php` | 1 | Reads the signing request only to bind an audit entry to it. |
| `Service/DocumentReleaseService.php` | 2 | `release()` and `withdraw()` write after the caller proved write rights on the record and the document is on it, with the system as owner; `find()` reads one release by id, for a withdraw that then checks the release's own record, and for portaliq after it proved the release is the asking person's. |
| `Service/Audit/DocumentActionAudit.php` | 1 | Reads a document's `documentVersion` record only to bind an action's audit entry to it. Nothing read reaches a caller: the entry is written whoever acts, so an edit, share or deletion by someone outside the record's read rule still lands in the trail. Reading the trail back goes through `DocumentAuditController`, which answers 404 unless `ReadableFileResolver` opens the file for the caller. |
| `Service/DocumentCopyService.php` | 1 | Reads the source and target records only to bind the copy's audit entries to them, after the caller proved read on the source record and file and write on the target (`IntakeAuthorizationGate::mayFileOnto`). |
| `Service/SignatureVerificationLinkService.php` | 2 | `mint()` writes the record at signing completion, after the sign act `SigningService` authorised, with the system as owner. `findByToken()` reads for an anonymous verifier holding only the token: it refuses anything but 32 hex characters, runs its one exact-token search through `SystemContextSeam` (the visitor has no organisation, so the organisation filter would hide every record), returns a row only on an exact token match, and `PublicVerificationController` shows only the outcome (file name, hash, per-signature status), rate-limited and throttled on every unknown token. |
| `Service/TemplateSlugResolver.php` | 0 (seam only) | `resolveForRenderEndpoint()` looks up the template for the document render endpoint (`POST api/v1/documents/render` and its batch), a server-to-server call with no Nextcloud session that the shared secret admits (REQ-RRA-00). Scoped, the search under the `template` schema's `read: authenticated` rule found nothing, so every render answered 404 on a real install (seen live, learniq report cards, proof of enrolment, results overview). Only `ReportRenderService` calls it; it runs the same exact (namespace, slug, tenantId) lookup as `resolve()` through `SystemContextSeam` with a literal reason and passes no bypass flag, and every other caller keeps `resolve()` under the cascade. Compensating control: the shared secret (constant-time compare in `ReportRenderController`, refused when unset), the lookup answers one template by exact slug and nothing lists templates, and the template schema's read rule stays as it is (coordinator decision 29 Nov 2026, option (a)). |
| `Service/Editing/DocumentGuard.php` | 1 | Looks for a live signing request or anonymisation link on a file to REFUSE an edit; it must see every row whoever asks, or the guard fails open. Returns a refusal sentence only. |
| `Service/ConsentRecordWriter.php` | 1 | The idempotent re-request path updates an existing consent record for the same document and entity, which another user may have opened; it writes only operator fields and keeps every workflow field (`PRESERVED_FIELDS`). |
| `BackgroundJob/AttachedPdfUaCheck.php` | 0 (seam only) | `check()`, called only by `BackgroundJob/PdfUaAttachCheckJob.php`: the PDF/UA check of a PDF attached to an OpenRegister object (REQ-DDPUM-006) runs from cron with no user, so OpenRegister refused its report write as 'Anonymous' under the `accessibilityConformanceReport` create rule and every attached PDF read `pdfua-niet-gecontroleerd` (seen live, 29 Nov 2026). The check runs through `SystemContextSeam` (`DocumentObjectServiceResolver::acrossOrganisations()`) with a literal reason and passes no bypass flag; the manual check (`AccessibilityConformanceService::checkFile()` from the controller) stays under the cascade. Compensating control: only `PdfUaAttachListener` queues the job, never a request; it reads the one file id it was queued with, only when that file is still a PDF, and writes only that file's conformance report and verdict tag; without a validator nothing runs as the system. |
| `Controller/PortalSigningReceiverController.php` | 1 | The signer portal is anonymous by design and binds a `signerRecord` to a token **and** an email **and** a signing-request id, refusing with the same `null` for a wrong email, a wrong request, and an unresolvable register — so no new signal is exposed. Once that binding holds, the act itself (`sign`, `decline`, `accept` and the `viewDocument` read) runs through `Service/PortalSignerActs.php`, which calls `SystemContextSeam` (`DocumentObjectServiceResolver::acrossOrganisations()`) with a literal reason and no bypass flag, so the controller never reaches the seam: a portal signer has no Nextcloud user and no organisation, so scoped, the signing request and the signer's own record read as missing and every act answered 502 (seen live, 29 Nov 2026). Compensating control: the act runs only after the portaliq assertion verified (HMAC over the instance secret), audience `signer` and trust `substantial` were re-checked, and the asserted `signerEmail` resolved to an invited `signerRecord` on the exact request; `SigningActorResolver::loadAuthorisedSigner()` then checks the actor against that record again, and the answer carries only the act's status. |

### Organisation filter bypasses (`_multitenancy: false`)

Since multi-tenant-hardening, `SystemContextSeam` is the place that relaxes the organisation
filter: it runs an operation as the system through OpenRegister's `runAsSystem()`, with a literal
reason, and logs reason and caller on every use. The services the change cleared
(`BasesResolverService`, `ConsentService`, `PolicyCrudService`, `PolicyMatchService`,
`PolicyRetroactiveService`) pass no bypass flag at all.

`tests/unit/Service/MultiTenantGuardrailsTest.php` pins both: a bypass flag in a cleared service
fails it, and so does any change to the set of `_multitenancy: false` call sites outside the seam.
That set predates the change, and every site in it is a row of the table above with its
compensating control, plus one schema lookup: `EventListener/DocumentRegistrationWriteGuard.php`
resolves a schema id to its slug through `SchemaMapper`, which reads schema metadata, not an
object, and returns only the slug; and `Repair/RepointRefusalGrounds.php` (grondslagen-read-from-dossiq),
a repair step that runs at upgrade with no user session and rewrites only the `bases` of Filinq's
own objects to dossiq's codes, in every organisation. The set may only shrink: a new cross-organisation read goes
through the seam.

Lines that reached development while this change was open added sites of their own; they are
recorded as found rather than moved, and each is a row of the table above except
`Flow/FlowOperationRunRepository.php`: it stores and reads the `flowOperationRun` processing log,
which only the background job that runs a Flow operation writes, as the file owner it acts for
(see the `flowOperationRun` schema row). Moving these sites into the seam is follow-up work.

`Service/ConsentCrudService.php` contains the string `_rbac: false` in a comment that
**forbids** the bypass, and is not a bypass. It ends:

> *"Do not delete either as 'redundant with OpenRegister RBAC' — measured, it is not
> redundant."*

That comment exists because someone had already reasoned their way to deleting a real
control. It is why no guard in this change was added merely to make a gate green: an
unjustified guard is that control with the reasoning stripped out, and it gets deleted
the same way.

## Deploying a change to this file

A cascade edit reaches a running instance only if it is imported. `info.version` in
the register **must** be bumped; the importer additionally compares schema content
(`properties`, `required`, `authorization`) so an authorisation-only edit is not
silently skipped, but the version bump is what moves the app-level configuration
gate. Verify against the live instance — a cascade present in the file and absent
from `oc_openregister_schemas` is a fix-shaped commit, not a fix.

## `product` — the rate card

`product` carries rate-card data: what a service is called and what it costs. Its
authorization reads:

```json
{ "read": ["authenticated"],
  "create": ["filinq-template-editors"],
  "update": ["filinq-template-editors"],
  "delete": ["filinq-template-editors"] }
```

**Read is deliberately open to authenticated users.** A rate card is quoted back to
clients; a price nobody inside the organisation may read is a price nobody can quote,
and the data is not personal. Multitenancy still applies on the row, so "authenticated"
means authenticated *within this organisation*, not everyone on the instance.

**Writes are narrowed to `filinq-template-editors`**, the same group that owns
templates, because a rate card is priced content of exactly that kind: changing it
changes what every future quotation says.

⚠️ It is deliberately **not searchable**. Only `template` and `signingRequest` carry
manifest deep links, and a searchable schema without one produces Unified Search hits
that lead nowhere — a result the user can see and cannot open. The schema shipped
`searchable: true` without a deep link and three tests caught it; this records the
decision so the next person does not restore the flag on the assumption it was an
oversight in the other direction.
