<?php

/**
 * Application route definitions for Filinq.
 *
 * @category  AppInfo
 * @package   OCA\Filinq\AppInfo
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// The mechanical boilerplate routes — `dashboard#page` (`/`) and the SPA
// catch-all (`/{path}`, `dashboard#catchAll`) — are supplied by
// `Routes::standard()`; both resolve to filinq's `DashboardController`, so
// the route name `filinq.dashboard.page` that the navigation (info.xml) and
// the dashboard widgets link to is defined. The app-specific API routes below
// are passed through as `$extra` and inserted before the catch-all.
//
// ⚠️ The AppHost builder is invoked through a `class_exists()` guard. Nextcloud
// `include`s this file for EVERY filinq request, so an unguarded static call
// to a class in another app makes every route in the app fatal with HTTP 500
// when openregister is absent — not just the AppHost ones. Filinq does not
// declare `<app>openregister</app>`, so an admin can create exactly that
// configuration. Fixing only the controllers MOVES the fatal here rather than
// removing it. The `$fallback` branch below reproduces `Routes::standard()`'s
// output locally so filinq still routes (and degrades per-endpoint) without
// openregister. See decidesk#377 / #388.
$extra = [
        // Metrics and health.
        // First-time setup wizard (ADR-042) - the standard CnSetupWizard contract.
        ['name' => 'setup#status',    'url' => '/api/setup/status',            'verb' => 'GET'],
        ['name' => 'setup#runAction', 'url' => '/api/setup/action/{actionId}', 'verb' => 'POST', 'requirements' => ['actionId' => '[a-z0-9\\-]+']],
        ['name' => 'setup#saveConfig', 'url' => '/api/setup/config',           'verb' => 'POST'],
        ['name' => 'metrics#index', 'url' => 'api/metrics', 'verb' => 'GET'],
        ['name' => 'health#index', 'url' => 'api/health', 'verb' => 'GET'],
        // The OpenAPI document, public (spec api-contract).
        ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],

        // Settings routes.
        ['name' => 'settings#index', 'url' => 'api/settings', 'verb' => 'GET'],
        ['name' => 'settings#create', 'url' => 'api/settings', 'verb' => 'POST'],
        // Whole-collection integrity scan (admin only): the last run, and start one now.
        ['name' => 'settings#integrityScanLast', 'url' => 'api/settings/integrity-scan', 'verb' => 'GET'],
        ['name' => 'settings#integrityScanStart', 'url' => 'api/settings/integrity-scan', 'verb' => 'POST'],

        // Consent routes.
        ['name' => 'consent#index', 'url' => 'api/consents', 'verb' => 'GET'],
        ['name' => 'consent#create', 'url' => 'api/consents', 'verb' => 'POST'],
        ['name' => 'consentOverview#index', 'url' => 'api/consents/overview', 'verb' => 'GET'],
        ['name' => 'consent#show', 'url' => 'api/consents/{id}', 'verb' => 'GET'],
        ['name' => 'consent#update', 'url' => 'api/consents/{id}', 'verb' => 'PUT'],
        ['name' => 'consent#byDocument', 'url' => 'api/consents/document/{documentId}', 'verb' => 'GET'],

        // Metadata enrichment route.
        ['name' => 'metadata#enrich', 'url' => 'api/metadata/enrich', 'verb' => 'POST'],

        // Document validation route.
        ['name' => 'validation#validate', 'url' => 'api/validation/validate', 'verb' => 'POST'],
        // PDF/A conformance reports (veraPDF).
        ['name' => 'conformance#status', 'url' => 'api/validation/conformance-status', 'verb' => 'GET'],
        ['name' => 'conformance#show', 'url' => 'api/validation/conformance/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\d+']],
        ['name' => 'conformance#check', 'url' => 'api/validation/conformance/{fileId}', 'verb' => 'POST', 'requirements' => ['fileId' => '\d+']],
        // PDF/UA-1 accessibility conformance (veraPDF ua1), stored apart from the PDF/A report.
        ['name' => 'accessibilityConformance#check', 'url' => 'api/validation/accessibility/{fileId}', 'verb' => 'POST', 'requirements' => ['fileId' => '\d+']],
        ['name' => 'accessibilityConformance#show', 'url' => 'api/validation/accessibility/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\d+']],
        ['name' => 'accessibilityConformance#regenerate', 'url' => 'api/validation/accessibility/{fileId}/regenerate', 'verb' => 'POST', 'requirements' => ['fileId' => '\d+']],

        // Document comparison route.
        ['name' => 'comparison#compare', 'url' => 'api/comparison/compare', 'verb' => 'POST'],

        // Document version routes (Versies detail tab — thin files_versions consumer).
        ['name' => 'version#index', 'url' => 'api/documents/{fileId}/versions', 'verb' => 'GET'],
        ['name' => 'version#download', 'url' => 'api/documents/{fileId}/versions/{versionTimestamp}/download', 'verb' => 'GET'],
        ['name' => 'version#restore', 'url' => 'api/documents/{fileId}/versions/{versionTimestamp}/restore', 'verb' => 'POST'],

        // Final document routes (final-documents-frozen).
        // intake-pdf-password-removal: unlock a password-protected PDF into a copy beside it.
        ['name' => 'pdfPassword#remove', 'url' => 'api/documents/{fileId}/remove-password', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        // ...and the same for a waiting intake document, which then names the copy (REQ-PPR-004).
        ['name' => 'pdfPassword#removeForIntake', 'url' => 'api/intake/documents/{uuid}/remove-password', 'verb' => 'POST'],
        ['name' => 'finalDocument#show', 'url' => 'api/documents/{fileId}/final', 'verb' => 'GET'],
        ['name' => 'finalDocument#finalise', 'url' => 'api/documents/{fileId}/final', 'verb' => 'POST'],
        ['name' => 'finalDocument#correct', 'url' => 'api/documents/{fileId}/final/correction', 'verb' => 'POST'],
        ['name' => 'finalDocument#unfreeze', 'url' => 'api/documents/{fileId}/final', 'verb' => 'DELETE'],
        ['name' => 'finalDocument#declareRule', 'url' => 'api/document-finality-rules', 'verb' => 'POST'],
        ['name' => 'finalDocument#applyStateChange', 'url' => 'api/document-finality-rules/apply', 'verb' => 'POST'],

        // Document intake inbox routes (document-intake-inbox).
        ['name' => 'intake#index', 'url' => 'api/intake/documents', 'verb' => 'GET'],
        ['name' => 'intake#assign', 'url' => 'api/intake/documents/{uuid}/assign', 'verb' => 'POST'],
        ['name' => 'intake#reject', 'url' => 'api/intake/documents/{uuid}/reject', 'verb' => 'POST'],
        ['name' => 'intake#changeDeadline', 'url' => 'api/intake/documents/{uuid}/deadline', 'verb' => 'POST'],

        // Inbound worklist, party suggestions and routing (inbound-documents-and-the-worklist).
        ['name' => 'intake#detached', 'url' => 'api/intake/detached', 'verb' => 'GET'],
        ['name' => 'intake#detach', 'url' => 'api/intake/documents/detach', 'verb' => 'POST'],
        ['name' => 'intake#decideParty', 'url' => 'api/intake/party-decisions', 'verb' => 'POST'],
        ['name' => 'intake#decideRegistry', 'url' => 'api/intake/documents/{uuid}/registry-decisions', 'verb' => 'POST'],
        ['name' => 'intake#declareRouting', 'url' => 'api/intake/routing-rules', 'verb' => 'POST'],

        // Case documents: the flat list, the domains and the upload policy
        // (case-documents-and-the-flat-list).
        ['name' => 'caseDocuments#files', 'url' => 'api/case-documents/files', 'verb' => 'GET'],
        ['name' => 'caseDocuments#linkDomain', 'url' => 'api/case-documents/{uuid}/domains', 'verb' => 'POST'],
        ['name' => 'caseDocuments#unlinkDomain', 'url' => 'api/case-documents/{uuid}/domains', 'verb' => 'DELETE'],
        ['name' => 'caseDocuments#mine', 'url' => 'api/case-documents/mine', 'verb' => 'GET'],
        // Release a document to the person who requested its record; the portal serves it (specify-capability-rows task 5.1).
        // Copy a document to another record the user may write (specify-capability-rows task 6.1).
        ['name' => 'documentCopy#copy', 'url' => 'api/case-documents/copy', 'verb' => 'POST'],
        ['name' => 'documentRelease#release', 'url' => 'api/case-documents/{uuid}/releases', 'verb' => 'POST'],
        ['name' => 'documentRelease#withdraw', 'url' => 'api/document-releases/{releaseId}', 'verb' => 'DELETE'],
        ['name' => 'waitingWork#index', 'url' => 'api/documents/waiting', 'verb' => 'GET'],
        // A form surface checks the document reference a field holds and files a submitted form (forms-as-documents, REQ-DFT-05).
        ['name' => 'formDocument#checkReference', 'url' => 'api/forms/document-reference', 'verb' => 'POST'],
        ['name' => 'formDocument#submit', 'url' => 'api/forms/submissions', 'verb' => 'POST'],
        // Which of the caller's listed documents hold some words (My documents, REQ-WCS-001).
        ['name' => 'caseDocuments#searchFiles', 'url' => 'api/documents/content-search', 'verb' => 'POST'],
        ['name' => 'personalDataReport#index', 'url' => 'api/reports/personal-data', 'verb' => 'GET'],
        ['name' => 'documentAudit#index', 'url' => 'api/documents/{fileId}/audit', 'verb' => 'GET'],
        // The editor page reads a document back after an agent edit (edit-through-the-open-editor).
        ['name' => 'documentText#read', 'url' => 'api/documents/{fileId}/text', 'verb' => 'GET'],
        ['name' => 'documentAudit#opened', 'url' => 'api/documents/{fileId}/opened', 'verb' => 'POST'],
        ['name' => 'caseDocuments#uploadPolicy', 'url' => 'api/case-documents/upload-policy', 'verb' => 'GET'],

        // The post register's derived reads. The open post list is offered here
        // rather than as an ADR-066 leaf because filinq ships no `leaves`
        // webpack entry yet; a leaf registered without one is DARK, and the
        // list is real behaviour that should not wait for the surface.
        ['name' => 'postRegister#openPost', 'url' => 'api/post-register/open', 'verb' => 'GET'],
        ['name' => 'postRegister#answers', 'url' => 'api/post-register/answers', 'verb' => 'GET'],
        ['name' => 'postRegister#series', 'url' => 'api/post-register/series', 'verb' => 'GET'],

        // Layouts, bundles, periodic documents and reviews
        // (documents-from-a-template).
        ['name' => 'documentProduction#layoutVersions', 'url' => 'api/page-layouts', 'verb' => 'GET'],
        ['name' => 'documentProduction#editLayout', 'url' => 'api/page-layouts', 'verb' => 'POST'],
        ['name' => 'documentProduction#createLayout', 'url' => 'api/page-layouts/new', 'verb' => 'POST'],
        ['name' => 'documentProduction#archivePreflight', 'url' => 'api/case-archive/preflight', 'verb' => 'GET'],
        ['name' => 'documentProduction#archiveManifest', 'url' => 'api/case-archive/manifest', 'verb' => 'POST'],
        // Share documents outside the organisation by a link that runs out (share-document-links).
        ['name' => 'documentShare#index', 'url' => 'api/shares', 'verb' => 'GET'],
        ['name' => 'documentShare#create', 'url' => 'api/shares', 'verb' => 'POST'],
        ['name' => 'documentShare#preflight', 'url' => 'api/shares/preflight', 'verb' => 'POST'],
        ['name' => 'documentShare#revoke', 'url' => 'api/shares/{id}', 'verb' => 'DELETE'],
        ['name' => 'documentProduction#runPeriodic', 'url' => 'api/periodic-documents/run', 'verb' => 'POST'],
        ['name' => 'documentProduction#dueForReview', 'url' => 'api/documents/due-for-review', 'verb' => 'GET'],
        ['name' => 'documentProduction#markReviewed', 'url' => 'api/documents/{uuid}/reviewed', 'verb' => 'POST'],

        // Merge to PDF (merge-documents-to-pdf).
        ['name' => 'merge#create', 'url' => 'api/merge', 'verb' => 'POST'],
        ['name' => 'merge#show', 'url' => 'api/merge/{id}', 'verb' => 'GET'],

        // Paper intake: separator sheets, scan profiles and batch splitting
        // (scan-intake-with-separator-sheets).
        ['name' => 'scanIntake#separators', 'url' => 'api/scan/separators', 'verb' => 'POST'],
        ['name' => 'scanIntake#listProfiles', 'url' => 'api/scan/profiles', 'verb' => 'GET'],
        ['name' => 'scanIntake#declareProfiles', 'url' => 'api/scan/profiles', 'verb' => 'POST'],
        ['name' => 'scanIntake#split', 'url' => 'api/scan/batches/{fileId}/split', 'verb' => 'POST'],

        // A digitisation project: per-box progress, the separator sheets of
        // one box, a CSV box list and the check of a scan
        // (intake-paper-archive-digitisation).
        ['name' => 'digitisation#boxes', 'url' => 'api/digitisation/projects/{id}/boxes', 'verb' => 'GET'],
        ['name' => 'digitisation#separators', 'url' => 'api/digitisation/projects/{id}/separators', 'verb' => 'GET'],
        ['name' => 'digitisation#importOriginals', 'url' => 'api/digitisation/projects/{id}/originals/import', 'verb' => 'POST'],
        ['name' => 'digitisation#check', 'url' => 'api/digitisation/originals/{id}/check', 'verb' => 'POST'],

        // What leaves the building: the review mark, the composed publication
        // list and the conditions a gated download waits on
        // (redaction-and-what-leaves-the-building).
        // Anonymisation review workbench: the per-document checked mark.
        ['name' => 'documentReview#show', 'url' => 'api/review/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'documentReview#check', 'url' => 'api/review/{fileId}/check', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'documentReview#uncheck', 'url' => 'api/review/{fileId}/check', 'verb' => 'DELETE', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'redactionOutput#checkedStatus', 'url' => 'api/redaction/documents/checked', 'verb' => 'GET'],
        ['name' => 'redactionOutput#markChecked', 'url' => 'api/redaction/documents/{fileId}/checked', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'redactionOutput#composeList', 'url' => 'api/redaction/publication-list', 'verb' => 'POST'],
        ['name' => 'redactionOutput#agreement', 'url' => 'api/redaction/agreement', 'verb' => 'GET'],
        ['name' => 'redactionOutput#acceptAgreement', 'url' => 'api/redaction/agreement/accept', 'verb' => 'POST'],

        // Anonymization routes.
        ['name' => 'anonymization#files', 'url' => 'api/anonymization/files', 'verb' => 'GET'],
        ['name' => 'anonymization#upload', 'url' => 'api/anonymization/upload', 'verb' => 'POST'],
        ['name' => 'anonymization#extract', 'url' => 'api/anonymization/extract/{fileId}', 'verb' => 'POST'],
        ['name' => 'anonymization#anonymize', 'url' => 'api/anonymization/anonymize/{fileId}', 'verb' => 'POST'],
        ['name' => 'anonymization#updateRelation', 'url' => 'api/anonymization/relations/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '\\d+']],
        // A page, a range of pages or a whole document redacted in one action (image-redaction REQ-DDIMR-009).
        ['name' => 'scopeRedaction#show', 'url' => 'api/anonymization/scope/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'scopeRedaction#decide', 'url' => 'api/anonymization/scope/{fileId}', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'scopeRedaction#commit', 'url' => 'api/anonymization/scope/{fileId}/commit', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],

        // Original-EML preview (renders the source message to a PDF for the viewer).
        ['name' => 'emlPreview#preview', 'url' => 'api/anonymization/eml-preview/{fileId}', 'verb' => 'GET'],

        // Dossier anonymization routes.
        ['name' => 'dossier#generateGrondslagenSummary', 'url' => 'api/anonymization/dossier/{dossierId}/grondslagen-pdf', 'verb' => 'POST'],

        // Dossier management: index, detail, membership and lifecycle.
        ['name' => 'dossierManagement#index', 'url' => 'api/dossiers', 'verb' => 'GET'],
        ['name' => 'dossierManagement#create', 'url' => 'api/dossiers', 'verb' => 'POST'],
        ['name' => 'dossierManagement#show', 'url' => 'api/dossiers/{dossierId}', 'verb' => 'GET'],
        ['name' => 'dossierManagement#rename', 'url' => 'api/dossiers/{dossierId}/name', 'verb' => 'PUT'],
        ['name' => 'dossierManagement#transition', 'url' => 'api/dossiers/{dossierId}/status', 'verb' => 'PUT'],
        ['name' => 'dossierManagement#linkDocument', 'url' => 'api/dossiers/{dossierId}/documents', 'verb' => 'POST'],
        ['name' => 'dossierManagement#removeDocument', 'url' => 'api/dossiers/{dossierId}/documents/{fileId}', 'verb' => 'DELETE'],
        ['name' => 'dossierManagement#removalMode', 'url' => 'api/dossiers/{dossierId}/documents/{fileId}/removal-mode', 'verb' => 'GET'],

        // Batch anonymization routes.
        ['name' => 'batchAnonymization#folderBatch', 'url' => 'api/anonymization/batch/folder', 'verb' => 'POST'],
        ['name' => 'batchAnonymization#batchUpload', 'url' => 'api/anonymization/batch/upload', 'verb' => 'POST'],
        ['name' => 'batchAnonymization#batchExtract', 'url' => 'api/anonymization/batch/{batchId}/extract', 'verb' => 'POST'],
        ['name' => 'batchAnonymization#batchStatus', 'url' => 'api/anonymization/batch/{batchId}/status', 'verb' => 'GET'],
        ['name' => 'batchAnonymization#batchEntities', 'url' => 'api/anonymization/batch/{batchId}/entities', 'verb' => 'GET'],
        ['name' => 'batchAnonymization#batchAnonymize', 'url' => 'api/anonymization/batch/{batchId}/anonymize', 'verb' => 'POST'],
        ['name' => 'batchAnonymization#batchReport', 'url' => 'api/anonymization/batch/{batchId}/report', 'verb' => 'GET'],
        ['name' => 'batchLifecycle#cancel', 'url' => 'api/anonymization/batch/{batchId}/cancel', 'verb' => 'POST'],
        ['name' => 'batchLifecycle#resume', 'url' => 'api/anonymization/batch/{batchId}/resume', 'verb' => 'POST'],

        // WOO entity profile routes.
        ['name' => 'batchAnonymization#getProfiles', 'url' => 'api/anonymization/profiles', 'verb' => 'GET'],
        ['name' => 'batchAnonymization#updateProfiles', 'url' => 'api/anonymization/profiles', 'verb' => 'PUT'],
        ['name' => 'anonymizationTypeProfile#save', 'url' => 'api/anonymization/profiles/types/{documentType}', 'verb' => 'PUT'],
        ['name' => 'anonymizationTypeProfile#remove', 'url' => 'api/anonymization/profiles/types/{documentType}', 'verb' => 'DELETE'],

        // Policy — prohibition routes.
        ['name' => 'policy#indexProhibitions', 'url' => 'api/policy/prohibitions', 'verb' => 'GET'],
        ['name' => 'policy#createProhibition', 'url' => 'api/policy/prohibitions', 'verb' => 'POST'],
        ['name' => 'policy#showProhibition', 'url' => 'api/policy/prohibitions/{id}', 'verb' => 'GET'],
        ['name' => 'policy#updateProhibition', 'url' => 'api/policy/prohibitions/{id}', 'verb' => 'PUT'],
        ['name' => 'policy#deleteProhibition', 'url' => 'api/policy/prohibitions/{id}', 'verb' => 'DELETE'],

        // Policy — standing consent routes (StandingConsentController).
        ['name' => 'standingConsent#index', 'url' => 'api/policy/standing-consents', 'verb' => 'GET'],
        ['name' => 'standingConsent#create', 'url' => 'api/policy/standing-consents', 'verb' => 'POST'],
        ['name' => 'standingConsent#show', 'url' => 'api/policy/standing-consents/{id}', 'verb' => 'GET'],
        ['name' => 'standingConsent#update', 'url' => 'api/policy/standing-consents/{id}', 'verb' => 'PUT'],
        ['name' => 'standingConsent#destroy', 'url' => 'api/policy/standing-consents/{id}', 'verb' => 'DELETE'],

        // Custom dictionaries — organisation-managed term-list CRUD + import
        // (custom-dictionary-recognition).
        ['name' => 'customDictionary#index', 'url' => 'api/custom-dictionaries', 'verb' => 'GET'],
        ['name' => 'customDictionaryCapabilities#show', 'url' => 'api/custom-dictionaries/capabilities', 'verb' => 'GET'],
        // Office suite WOPI availability (office-suite-portability).
        ['name' => 'officeCapabilities#show', 'url' => 'api/office/capabilities', 'verb' => 'GET'],
        ['name' => 'customDictionary#create', 'url' => 'api/custom-dictionaries', 'verb' => 'POST'],
        ['name' => 'customDictionary#show', 'url' => 'api/custom-dictionaries/{id}', 'verb' => 'GET'],
        ['name' => 'customDictionary#update', 'url' => 'api/custom-dictionaries/{id}', 'verb' => 'PUT'],
        ['name' => 'customDictionary#destroy', 'url' => 'api/custom-dictionaries/{id}', 'verb' => 'DELETE'],
        ['name' => 'customDictionary#indexTerms', 'url' => 'api/custom-dictionaries/{id}/terms', 'verb' => 'GET'],
        ['name' => 'customDictionary#createTerm', 'url' => 'api/custom-dictionaries/{id}/terms', 'verb' => 'POST'],
        ['name' => 'customDictionary#deleteTerm', 'url' => 'api/custom-dictionaries/{id}/terms/{termId}', 'verb' => 'DELETE'],
        ['name' => 'customDictionary#import', 'url' => 'api/custom-dictionaries/{id}/import', 'verb' => 'POST'],

        // PDF generation routes.
        ['name' => 'pdf#render', 'url' => 'api/pdf/render', 'verb' => 'POST'],
        ['name' => 'pdf#renderPdfA', 'url' => 'api/pdf/render-pdfa', 'verb' => 'POST'],

        // PDF/A-3 archival conversion route (MDTO/e-depot; consumed by
        // procest's beschikking pipeline and OpenRegister's TMLO/MDTO SIP builder).
        ['name' => 'pdfa3Conversion#convert', 'url' => 'api/pdfa3/convert', 'verb' => 'POST'],

        // Print preview and PDF/A download routes.
        ['name' => 'print#preview', 'url' => 'api/print/preview', 'verb' => 'POST'],
        ['name' => 'print#downloadPdfA', 'url' => 'api/print/pdf-a', 'verb' => 'POST'],

        // Print job queue routes (for external print services).
        // OCR (ocr-trigger-surface): run on a file the caller can open, read its result.
        ['name' => 'ocr#index', 'url' => 'api/ocr', 'verb' => 'GET'],
        ['name' => 'ocr#run', 'url' => 'api/ocr/{fileId}', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'ocr#show', 'url' => 'api/ocr/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
        // Reversible pseudonymisation: does a redacted copy keep a key, and restore it (gated, audited).
        ['name' => 'pseudonymisation#status', 'url' => 'api/pseudonymisation/status/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'pseudonymisation#restore', 'url' => 'api/pseudonymisation/{linkId}/restore', 'verb' => 'POST'],
        // Legal hold cases (e-discovery-legal-hold): the hold register, gated on hold authority in the service.
        // Contracts (contract-lifecycle-management): only the actions; CRUD is OpenRegister's object API.
        ['name' => 'contract#renew', 'url' => 'api/contracts/{id}/renew', 'verb' => 'POST'],
        ['name' => 'contract#terminate', 'url' => 'api/contracts/{id}/terminate', 'verb' => 'POST'],
        ['name' => 'contract#suggest', 'url' => 'api/contracts/{id}/suggestions', 'verb' => 'POST'],
        ['name' => 'contract#decideSuggestion', 'url' => 'api/contracts/{id}/suggestions/{index}', 'verb' => 'PUT', 'requirements' => ['index' => '\\d+']],
        ['name' => 'contract#linkSigning', 'url' => 'api/contracts/{id}/signing', 'verb' => 'POST'],
        ['name' => 'contract#parties', 'url' => 'api/contracts/{id}/parties', 'verb' => 'GET'],
        // Document sanitization: a clean copy beside the file, and what earlier runs removed.
        ['name' => 'sanitization#sanitize', 'url' => 'api/sanitization/{fileId}', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'sanitization#status', 'url' => 'api/sanitization/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
        // Email ingestion (email-ingestion): the filed and failed emails, a re-scan, a conversion retry and the inbox mapping. Admins only.
        ['name' => 'emailIngestion#index', 'url' => 'api/email-ingestion', 'verb' => 'GET'],
        ['name' => 'emailIngestion#scan', 'url' => 'api/email-ingestion/scan', 'verb' => 'POST'],
        ['name' => 'emailIngestion#settings', 'url' => 'api/email-ingestion/settings', 'verb' => 'GET'],
        ['name' => 'emailIngestion#updateSettings', 'url' => 'api/email-ingestion/settings', 'verb' => 'PUT'],
        ['name' => 'emailIngestion#retry', 'url' => 'api/email-ingestion/{uuid}/convert', 'verb' => 'POST'],
        // Mail archive import (intake-mailbox-archive-import): start an import from a file the user can read, read their own, map the folders and start, cancel; the per-run limit and readpst status for admins.
        ['name' => 'mailArchiveImport#settings', 'url' => 'api/mail-archive-imports/settings', 'verb' => 'GET'],
        ['name' => 'mailArchiveImport#updateSettings', 'url' => 'api/mail-archive-imports/settings', 'verb' => 'PUT'],
        ['name' => 'mailArchiveImport#index', 'url' => 'api/mail-archive-imports', 'verb' => 'GET'],
        ['name' => 'mailArchiveImport#create', 'url' => 'api/mail-archive-imports', 'verb' => 'POST'],
        ['name' => 'mailArchiveImport#show', 'url' => 'api/mail-archive-imports/{uuid}', 'verb' => 'GET'],
        ['name' => 'mailArchiveImport#start', 'url' => 'api/mail-archive-imports/{uuid}/start', 'verb' => 'POST'],
        ['name' => 'mailArchiveImport#cancel', 'url' => 'api/mail-archive-imports/{uuid}/cancel', 'verb' => 'POST'],
        // Guided document wizard (guided-document-wizard): author the wizard of a template, find the wizards for an object, prefill a run. Generation stays on api/documents/generate.
        ['name' => 'wizard#index', 'url' => 'api/wizards', 'verb' => 'GET'],
        ['name' => 'wizard#create', 'url' => 'api/wizards', 'verb' => 'POST'],
        ['name' => 'wizard#show', 'url' => 'api/wizards/{id}', 'verb' => 'GET'],
        ['name' => 'wizard#update', 'url' => 'api/wizards/{id}', 'verb' => 'PUT'],
        ['name' => 'wizard#destroy', 'url' => 'api/wizards/{id}', 'verb' => 'DELETE'],
        ['name' => 'wizard#prefill', 'url' => 'api/wizards/{id}/prefill', 'verb' => 'POST'],
        ['name' => 'wizard#forTemplate', 'url' => 'api/templates/{id}/wizard', 'verb' => 'GET'],
        // Inbound classification (inbound-auto-classification): suggestions wait for a person; only a confirmation changes the document.
        ['name' => 'classification#pending', 'url' => 'api/classification/pending', 'verb' => 'GET'],
        ['name' => 'classification#confirm', 'url' => 'api/classification/{fileId}/confirm', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'classification#reject', 'url' => 'api/classification/{fileId}/reject', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
        ['name' => 'classification#show', 'url' => 'api/classification/{fileId}', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
        // MDTO metadata (tmlo-mdto-metadata): completeness verdict, sidecar download, e-depot transfer through OpenRegister.
        ['name' => 'mdto#status', 'url' => 'api/mdto/{id}', 'verb' => 'GET'],
        ['name' => 'mdto#export', 'url' => 'api/mdto/{id}/export', 'verb' => 'GET'],
        ['name' => 'mdto#transfer', 'url' => 'api/mdto/{id}/transfer', 'verb' => 'POST'],
        ['name' => 'legalHoldCase#index', 'url' => 'api/legal-holds', 'verb' => 'GET'],
        ['name' => 'legalHoldCase#create', 'url' => 'api/legal-holds', 'verb' => 'POST'],
        ['name' => 'legalHoldCase#status', 'url' => 'api/legal-holds/status/{objectId}', 'verb' => 'GET'],
        ['name' => 'legalHoldCase#show', 'url' => 'api/legal-holds/{id}', 'verb' => 'GET'],
        ['name' => 'legalHoldCase#addScope', 'url' => 'api/legal-holds/{id}/scope', 'verb' => 'POST'],
        ['name' => 'legalHoldCase#retry', 'url' => 'api/legal-holds/{id}/retry', 'verb' => 'POST'],
        ['name' => 'legalHoldCase#release', 'url' => 'api/legal-holds/{id}/release', 'verb' => 'POST'],
        // Entity search (entity-search): gate, log and enrichment in EntitySearchService; access before {entityUuid}.
        ['name' => 'entitySearch#access', 'url' => 'api/entity-search/access', 'verb' => 'GET'],
        ['name' => 'entitySearch#index', 'url' => 'api/entity-search', 'verb' => 'GET'],
        ['name' => 'entitySearch#show', 'url' => 'api/entity-search/{entityUuid}', 'verb' => 'GET'],
        // Subject erasure (erase-a-person-while-the-records-stay): authority checked in the services.
        ['name' => 'subjectErasure#index', 'url' => 'api/subject-erasures', 'verb' => 'GET'],
        ['name' => 'subjectErasure#create', 'url' => 'api/subject-erasures', 'verb' => 'POST'],
        ['name' => 'subjectErasure#show', 'url' => 'api/subject-erasures/{id}', 'verb' => 'GET'],
        ['name' => 'subjectErasure#preview', 'url' => 'api/subject-erasures/{id}/preview', 'verb' => 'POST'],
        ['name' => 'subjectErasure#exclude', 'url' => 'api/subject-erasures/{id}/exclusions', 'verb' => 'PUT'],
        ['name' => 'subjectErasure#run', 'url' => 'api/subject-erasures/{id}/run', 'verb' => 'POST'],
        ['name' => 'subjectErasure#certificate', 'url' => 'api/subject-erasures/{id}/certificate', 'verb' => 'GET'],
        ['name' => 'printJob#index', 'url' => 'api/print/jobs', 'verb' => 'GET'],
        ['name' => 'printJob#create', 'url' => 'api/print/jobs', 'verb' => 'POST'],
        ['name' => 'printJob#batch', 'url' => 'api/print/batch', 'verb' => 'POST'],
        ['name' => 'printJob#show', 'url' => 'api/print/jobs/{id}', 'verb' => 'GET'],
        ['name' => 'printJob#download', 'url' => 'api/print/jobs/{id}/download', 'verb' => 'GET'],
        ['name' => 'printJob#updateStatus', 'url' => 'api/print/jobs/{id}/status', 'verb' => 'PUT'],

        // Woo publication pipeline (woo-publicatie-pipeline). The log has no
        // update or delete route: an entry is written once.
        ['name' => 'publication#index', 'url' => 'api/publications', 'verb' => 'GET'],
        ['name' => 'publication#create', 'url' => 'api/publications', 'verb' => 'POST'],
        ['name' => 'publicationCatalog#categories', 'url' => 'api/publications/categories', 'verb' => 'GET'],
        ['name' => 'publicationCatalog#active', 'url' => 'api/publications/active', 'verb' => 'GET'],
        ['name' => 'publication#bulkMetadata', 'url' => 'api/publications/metadata', 'verb' => 'PUT'],
        ['name' => 'publication#show', 'url' => 'api/publications/{id}', 'verb' => 'GET'],
        ['name' => 'publication#readiness', 'url' => 'api/publications/{id}/readiness', 'verb' => 'POST'],
        ['name' => 'publication#metadata', 'url' => 'api/publications/{id}/metadata', 'verb' => 'PUT'],
        ['name' => 'publication#handoff', 'url' => 'api/publications/{id}/handoff', 'verb' => 'POST'],
        ['name' => 'publication#withdraw', 'url' => 'api/publications/{id}/withdraw', 'verb' => 'POST'],
        ['name' => 'publication#destructionDate', 'url' => 'api/publications/{id}/destruction-date', 'verb' => 'POST'],
        ['name' => 'publicationDelivery#download', 'url' => 'api/publications/{id}/download', 'verb' => 'GET'],

        // Document generation routes (document-creatie-sjablonen).
        ['name' => 'document#generate', 'url' => 'api/documents/generate', 'verb' => 'POST'],
        ['name' => 'format#instance', 'url' => 'api/documents/formats', 'verb' => 'GET'],
        ['name' => 'format#template', 'url' => 'api/templates/{id}/formats', 'verb' => 'GET'],
        ['name' => 'document#preview', 'url' => 'api/documents/generate/preview', 'verb' => 'POST'],
        ['name' => 'document#mergePreview', 'url' => 'api/documents/generate/merge-preview', 'verb' => 'POST'],
        ['name' => 'document#generateBulk', 'url' => 'api/documents/generate/bulk', 'verb' => 'POST'],
        ['name' => 'document#jobStatus', 'url' => 'api/documents/jobs/{jobId}', 'verb' => 'GET'],

        // Document drafts (generate-draft-and-attended-edit): open a generation for editing, finish it.
        ['name' => 'documentDraft#create', 'url' => 'api/documents/drafts', 'verb' => 'POST'],
        ['name' => 'documentDraft#finish', 'url' => 'api/documents/drafts/{id}/finish', 'verb' => 'POST'],

        // External render contract (filinq-configurable-report-templates): a
        // stable, slug-addressed endpoint for server-to-server callers (e.g.
        // learniq's ReportCardPdfDelegationService) that already hold their
        // data and only need a school-styled PDF back, not filinq's
        // register/schema data-resolution model.
        ['name' => 'reportRender#render', 'url' => 'api/v1/documents/render', 'verb' => 'POST'],
        ['name' => 'reportRender#renderBatch', 'url' => 'api/v1/documents/render/batch', 'verb' => 'POST'],

        // Correspondence routes.
        ['name' => 'correspondence#generate', 'url' => 'api/correspondence/generate', 'verb' => 'POST'],
        ['name' => 'correspondence#generateBatch', 'url' => 'api/correspondence/generate/batch', 'verb' => 'POST'],
        // letter-email-sending: send a composed letter by email, and the dialog's preview of it.
        ['name' => 'correspondence#send', 'url' => 'api/correspondence/send', 'verb' => 'POST'],
        ['name' => 'correspondence#sendPreview', 'url' => 'api/correspondence/send/preview', 'verb' => 'POST'],
        ['name' => 'correspondence#jobStatus', 'url' => 'api/correspondence/jobs/{jobId}', 'verb' => 'GET'],

        // Template routes.
        ['name' => 'templates#index', 'url' => 'api/templates', 'verb' => 'GET'],
        // template-library-leaf 2.2: the templates that apply to one host object, for the generate-document leaf. Before api/templates/{id}.
        ['name' => 'templates#forObject', 'url' => 'api/templates/for-object', 'verb' => 'GET'],
        // Template-engine-renders-through-a-vendor 2.4: the engines a template can render with. Before api/templates/{id}.
        ['name' => 'templateEngines#index', 'url' => 'api/templates/engines', 'verb' => 'GET'],
        ['name' => 'templates#create', 'url' => 'api/templates', 'verb' => 'POST'],
        ['name' => 'officeTemplates#create', 'url' => 'api/templates/office', 'verb' => 'POST'],
        // Bulk import of office templates and fragments (office-template-authoring REQ-DDOTA-005).
        ['name' => 'templateImports#create', 'url' => 'api/templates/import', 'verb' => 'POST'],
        ['name' => 'templateImports#show', 'url' => 'api/templates/import/{jobId}', 'verb' => 'GET'],
        ['name' => 'templatePreview#preview', 'url' => 'api/templates/preview', 'verb' => 'POST'],
        ['name' => 'templates#show', 'url' => 'api/templates/{id}', 'verb' => 'GET'],
        ['name' => 'templates#update', 'url' => 'api/templates/{id}', 'verb' => 'PUT'],
        ['name' => 'templates#destroy', 'url' => 'api/templates/{id}', 'verb' => 'DELETE'],
        ['name' => 'templateVersions#versions', 'url' => 'api/templates/{id}/versions', 'verb' => 'GET'],
        ['name' => 'templateVersions#diffVersions', 'url' => 'api/templates/{id}/versions/diff', 'verb' => 'GET'],
        ['name' => 'templateVersions#restoreVersion', 'url' => 'api/templates/{id}/versions/{versionId}/restore', 'verb' => 'POST'],
        ['name' => 'templatePreview#previewTemplate', 'url' => 'api/templates/{id}/preview', 'verb' => 'POST'],
        ['name' => 'templates#publish', 'url' => 'api/templates/{id}/publish', 'verb' => 'POST'],
        ['name' => 'templates#duplicate', 'url' => 'api/templates/{id}/duplicate', 'verb' => 'POST'],
        ['name' => 'templateLock#lock', 'url' => 'api/templates/{id}/lock', 'verb' => 'POST'],
        ['name' => 'templateLock#unlock', 'url' => 'api/templates/{id}/lock', 'verb' => 'DELETE'],
        // Office template source, preview and field mapping (office-template-authoring).
        ['name' => 'officeTemplates#newSource', 'url' => 'api/templates/{id}/office', 'verb' => 'POST'],
        ['name' => 'officeTemplates#source', 'url' => 'api/templates/{id}/office/source', 'verb' => 'GET'],
        ['name' => 'officeTemplates#preview', 'url' => 'api/templates/{id}/office/preview', 'verb' => 'GET'],
        ['name' => 'officeTemplates#preview', 'url' => 'api/templates/{id}/office/preview', 'verb' => 'POST', 'postfix' => 'withData'],
        ['name' => 'officeTemplates#fieldMap', 'url' => 'api/templates/{id}/field-map', 'verb' => 'PUT'],

        // Text fragments (bouwstenen), office-template-authoring REQ-DDOTA-004.
        ['name' => 'textFragments#index', 'url' => 'api/text-fragments', 'verb' => 'GET'],
        ['name' => 'textFragments#create', 'url' => 'api/text-fragments', 'verb' => 'POST'],
        ['name' => 'textFragments#show', 'url' => 'api/text-fragments/{id}', 'verb' => 'GET'],
        ['name' => 'textFragments#update', 'url' => 'api/text-fragments/{id}', 'verb' => 'PUT'],
        ['name' => 'textFragments#destroy', 'url' => 'api/text-fragments/{id}', 'verb' => 'DELETE'],

        // Waarmerk: organisation seal (document-waarmerk-certification). Specific paths before {id}.
        ['name' => 'waarmerkSettings#show', 'url' => 'api/waarmerk/settings', 'verb' => 'GET'],
        ['name' => 'waarmerkSettings#update', 'url' => 'api/waarmerk/settings', 'verb' => 'PUT'],
        ['name' => 'waarmerkSettings#testSeal', 'url' => 'api/waarmerk/settings/test', 'verb' => 'POST'],
        ['name' => 'waarmerkVerify#verify', 'url' => 'api/waarmerk/verify', 'verb' => 'POST'],
        // The verify/{...} address serves two pages. A signature token (32 hex,
        // no dashes) opens the signature page a signed PDF's QR stamp points at
        // (signature-verification-portal REQ-DDSVP-001); everything else, a
        // waarmerk code (UUIDv4 plus a check part) above all, opens the waarmerk
        // page. The token route comes first and only matches the token shape,
        // so neither page shadows the other and no printed link changes.
        ['name' => 'publicVerification#page', 'url' => 'verify/{token}', 'verb' => 'GET', 'requirements' => ['token' => '[0-9a-f]{32}']],
        ['name' => 'waarmerkVerify#verifyPage', 'url' => '/verify/{code}', 'verb' => 'GET'],
        ['name' => 'waarmerk#seal', 'url' => 'api/waarmerk/seal', 'verb' => 'POST'],
        ['name' => 'waarmerk#certify', 'url' => 'api/waarmerk/anonymization/{linkId}', 'verb' => 'POST'],
        ['name' => 'waarmerk#index', 'url' => 'api/waarmerk', 'verb' => 'GET'],
        ['name' => 'waarmerk#show', 'url' => 'api/waarmerk/{id}', 'verb' => 'GET'],
        ['name' => 'waarmerk#revoke', 'url' => 'api/waarmerk/{id}/revoke', 'verb' => 'POST'],
        ['name' => 'signingEvidence#download', 'url' => 'api/signing/{id}/evidence', 'verb' => 'GET'],
        ['name' => 'signingEvidence#copy', 'url' => 'api/signing/{id}/evidence/copy', 'verb' => 'POST'],

        // Signing routes.
        ['name' => 'signing#createRequest', 'url' => 'api/signing/requests', 'verb' => 'POST'],
        ['name' => 'signing#listRequests', 'url' => 'api/signing/requests', 'verb' => 'GET'],
        ['name' => 'signing#showRequest', 'url' => 'api/signing/requests/{id}', 'verb' => 'GET'],
        ['name' => 'signing#cancelRequest', 'url' => 'api/signing/requests/{id}', 'verb' => 'DELETE'],
        ['name' => 'signing#sign', 'url' => 'api/signing/requests/{id}/sign', 'verb' => 'POST'],
        ['name' => 'signing#decline', 'url' => 'api/signing/requests/{id}/decline', 'verb' => 'POST'],
        // signing-accept-only-recipient: an accept-only recipient accepts without signing.
        ['name' => 'signing#accept', 'url' => 'api/signing/requests/{id}/accept', 'verb' => 'POST'],
        ['name' => 'signing#bulkSign', 'url' => 'api/signing/bulk', 'verb' => 'POST'],
        ['name' => 'signing#verify', 'url' => 'api/signing/verify/{fileId}', 'verb' => 'GET'],
        // Public, account-free signature verification by token (signature-verification-portal REQ-DDSVP-001/004).
        ['name' => 'publicVerification#verify', 'url' => 'api/verify/{token}', 'verb' => 'GET'],
        // The signature page (publicVerification#page, REQ-DDSVP-001) is registered above the waarmerk page: both live at verify/{...}.
        ['name' => 'signing#getAudit', 'url' => 'api/signing/requests/{id}/audit', 'verb' => 'GET'],
        // Bulk send (bulk-signing-field-builder REQ-DDBSF-002): upload + report, confirm, progress, cancel.
        ['name' => 'bulkSigning#index', 'url' => 'api/signing/batches', 'verb' => 'GET'],
        ['name' => 'bulkSigning#create', 'url' => 'api/signing/batches', 'verb' => 'POST'],
        ['name' => 'bulkSigning#show', 'url' => 'api/signing/batches/{id}', 'verb' => 'GET'],
        ['name' => 'bulkSigning#confirm', 'url' => 'api/signing/batches/{id}/confirm', 'verb' => 'POST'],
        ['name' => 'bulkSigning#cancel', 'url' => 'api/signing/batches/{id}/cancel', 'verb' => 'POST'],
        // Envelopes (bulk-signing-field-builder REQ-DDBSF-004): several documents, one ceremony.
        ['name' => 'signingEnvelope#index', 'url' => 'api/signing/envelopes', 'verb' => 'GET'],
        ['name' => 'signingEnvelope#create', 'url' => 'api/signing/envelopes', 'verb' => 'POST'],
        ['name' => 'signingEnvelope#show', 'url' => 'api/signing/envelopes/{id}', 'verb' => 'GET'],
        ['name' => 'signingEnvelope#signAll', 'url' => 'api/signing/envelopes/{id}/sign', 'verb' => 'POST'],
        ['name' => 'signingEnvelope#cancel', 'url' => 'api/signing/envelopes/{id}/cancel', 'verb' => 'POST'],

        // Signer identity rails (signer-identity-rails): the step-up start
        // (signing ownership check in the service) and the broker callback
        // (state-bound, no CSRF token), then the admin panel's settings,
        // reference-only; admin gated by #[AuthorizedAdminSetting].
        ['name' => 'signerIdentity#start', 'url' => 'api/signing/requests/{id}/identity', 'verb' => 'POST'],
        ['name' => 'signerIdentity#callback', 'url' => 'api/signing/identity/callback', 'verb' => 'GET'],
        // Organisation settings (multi-tenant-hardening REQ-DDMTH-007): every
        // member reads their own organisation's; the service lets only an
        // admin of that organisation or an instance admin write.
        ['name' => 'organisationSettings#index', 'url' => 'api/organisation-settings', 'verb' => 'GET'],
        ['name' => 'organisationSettings#update', 'url' => 'api/organisation-settings', 'verb' => 'PUT'],
        ['name' => 'signerIdentitySettings#index', 'url' => 'api/settings/signer-identity', 'verb' => 'GET'],
        ['name' => 'signerIdentitySettings#update', 'url' => 'api/settings/signer-identity', 'verb' => 'PUT'],
        // one-signing-rail-for-the-fleet REQ-DDSRC-004: which apps raise signing requests, admin only.
        ['name' => 'signingSourcesSettings#index', 'url' => 'api/settings/signing-sources', 'verb' => 'GET'],

        // Woo refusal grounds for the pickers, read through the one resolver
        // (grondslagen-read-from-dossiq REQ-GRD-002). Read only.
        ['name' => 'grounds#index', 'url' => 'api/grounds', 'verb' => 'GET'],

        // Detection provider (llm-entity-detection-provider): per-organisation
        // provider choice and the local hermiq agentflow. Admin only: the
        // attribute and an in-method guard both refuse anyone else.
        ['name' => 'detectionProviderSettings#index', 'url' => 'api/detection-provider/settings', 'verb' => 'GET'],
        ['name' => 'detectionProviderSettings#update', 'url' => 'api/detection-provider/settings', 'verb' => 'PUT'],
        ['name' => 'detectionProviderSettings#test', 'url' => 'api/detection-provider/test', 'verb' => 'POST'],

        // Case-system deliveries (generate-store-in-case-system REQ-GSC-003):
        // the admin bridge panel's destinations and open deliveries, and the
        // retry that puts a failed delivery back in the queue. Admin only: the
        // attribute and an in-method guard both refuse anyone else.
        ['name' => 'caseSystemDelivery#index', 'url' => 'api/bridge/case-system', 'verb' => 'GET'],
        ['name' => 'caseSystemDelivery#saveDestination', 'url' => 'api/bridge/destinations', 'verb' => 'POST'],
        ['name' => 'caseSystemDelivery#retry', 'url' => 'api/bridge/deliveries/{id}/retry', 'verb' => 'POST'],
        ['name' => 'caseSystemFileStatus#index', 'url' => 'api/bridge/case-system/files', 'verb' => 'GET'],

        // Signing folder routes (signing-folder-across-cases): everything
        // pending for one signer across every record, and the pass that signs
        // a selection of it through the per-request path above. The mandate
        // declarations are instance configuration, so they are admin-only.
        ['name' => 'signingFolder#folder', 'url' => 'api/signing/folder', 'verb' => 'GET'],
        ['name' => 'signingFolder#signFolder', 'url' => 'api/signing/folder/sign', 'verb' => 'POST'],
        ['name' => 'signingFolder#mandates', 'url' => 'api/signing/mandates', 'verb' => 'GET'],
        ['name' => 'signingFolder#declareMandate', 'url' => 'api/signing/mandates', 'verb' => 'POST'],
        ['name' => 'signingFolder#withdrawMandate', 'url' => 'api/signing/mandates/{typeApp}/{typeSchema}', 'verb' => 'DELETE'],
        ['name' => 'signingFolder#delegations', 'url' => 'api/signing/delegations', 'verb' => 'GET'],
        ['name' => 'signingFolder#declareDelegation', 'url' => 'api/signing/delegations', 'verb' => 'POST'],
        ['name' => 'signingFolder#withdrawDelegation', 'url' => 'api/signing/delegations/{id}', 'verb' => 'DELETE'],

        // Portal signing receiver routes (portal-signing-actions,
        // portal-signing-surface): the A6 endpoint-forward targets portaliq
        // calls server-to-server on behalf of an external, accountless
        // signer — #[PublicPage] because the caller is portaliq's backend,
        // never a browser; the X-Portal-Subject assertion IS the auth.
        //
        // ⚠️ The controller segment is CASE-SENSITIVE. Nextcloud builds the
        // class name with `ucfirst()` only — it does NOT re-case the rest — so
        // `portalsigningreceiver#…` resolved to `PortalsigningreceiverController`,
        // a class that does not exist, and all three endpoints were dead. Keep
        // the segment spelled exactly as the class: `portalSigningReceiver`.
        ['name' => 'portalSigningReceiver#signDocument', 'url' => 'api/portal/signing/sign', 'verb' => 'POST'],
        ['name' => 'portalSigningReceiver#declineDocument', 'url' => 'api/portal/signing/decline', 'verb' => 'POST'],
        ['name' => 'portalSigningReceiver#acceptDocument', 'url' => 'api/portal/signing/accept', 'verb' => 'POST'],
        ['name' => 'portalSigningReceiver#viewDocument', 'url' => 'api/portal/signing/viewDocument', 'verb' => 'GET'],
        // Portal consent receiver (portal-consent-actions): a data subject gives
        // consent or objects on their own publication consent. Same A6 forward,
        // same X-Portal-Subject assertion; the segment is spelled as the class.
        ['name' => 'portalConsentReceiver#consent', 'url' => 'api/portal/consent/consent', 'verb' => 'POST'],
        ['name' => 'portalConsentReceiver#object', 'url' => 'api/portal/consent/object', 'verb' => 'POST'],

        // Financial extraction routes (scan-en-herken).
        // Schema field suggestions (extraction-model-filled-fields). The literal
        // `fields` and `field-profiles` paths come before the `{id}` routes.
        ['name' => 'fieldFill#fields', 'url' => 'api/extraction/fields', 'verb' => 'POST'],
        ['name' => 'fieldFill#status', 'url' => 'api/extraction/fields/status', 'verb' => 'GET'],
        ['name' => 'fieldFill#setEnabled', 'url' => 'api/extraction/fields/status', 'verb' => 'PUT'],
        ['name' => 'fieldFill#decide', 'url' => 'api/extraction/fields/{id}/decide', 'verb' => 'POST'],
        ['name' => 'fieldFill#profiles', 'url' => 'api/extraction/field-profiles', 'verb' => 'GET'],
        ['name' => 'fieldFill#saveProfile', 'url' => 'api/extraction/field-profiles', 'verb' => 'POST'],
        ['name' => 'fieldFill#saveProfile', 'url' => 'api/extraction/field-profiles/{id}', 'verb' => 'PUT', 'postfix' => 'update'],
        ['name' => 'extraction#financial', 'url' => 'api/extraction/financial', 'verb' => 'POST'],
        ['name' => 'extraction#capture', 'url' => 'api/extraction/capture', 'verb' => 'POST'],
        ['name' => 'extraction#corrections', 'url' => 'api/extraction/{id}/corrections', 'verb' => 'POST'],

        // GL-account ("grootboekrekening") suggestion route (ai-gl-account-suggestion).
        ['name' => 'glAccountSuggestion#suggestAccount', 'url' => 'api/extraction/{id}/suggest-account', 'verb' => 'POST'],

        // Anonymiser warning dismissal routes (admin-only, per-user).
        ['name' => 'anonymiserWarning#dismiss', 'url' => 'api/admin/anonymiser-warning/dismiss', 'verb' => 'POST'],
        ['name' => 'anonymiserWarning#reset', 'url' => 'api/admin/anonymiser-warning/reset', 'verb' => 'POST'],

        // Generic per-user preferences (used by shared nextcloud-vue widgets, e.g.
        // CnSupportDialog) — served by OpenRegister's AppHost
        // GenericPreferencesController (aliased in Application::register).
        // Served by lib/Controller/PreferencesController (a local OCP-only
        // implementation of OpenRegister's GenericPreferencesController). The
        // route name MUST stay `preferences#…`: Nextcloud resolves `foo#bar` to
        // OCA\Filinq\Controller\FooController, so a namespaced name here
        // resolves to a class that does not exist and 500s.
        ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
        ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
        // zgw-document-bridge 2.4: sources (admin), staged documents, dossier pick-up, release and retry.
        ['name' => 'caseSystemDelivery#sources', 'url' => '/api/bridge/sources', 'verb' => 'GET'],
        ['name' => 'bridge#externalDocuments', 'url' => '/api/bridge/external-documents', 'verb' => 'GET'],
        // zgw-document-bridge 3.2: the source badge of a listing page's files, in one lookup.
        ['name' => 'bridge#badges', 'url' => '/api/bridge/badges', 'verb' => 'GET'],
        ['name' => 'bridge#attach', 'url' => '/api/bridge/dossiers/{dossierId}/attach', 'verb' => 'POST'],
        ['name' => 'bridge#release', 'url' => '/api/bridge/external-documents/{id}/release', 'verb' => 'POST'],
        ['name' => 'bridge#retry', 'url' => '/api/bridge/external-documents/{id}/retry', 'verb' => 'POST'],
];

// Preferred path: the OpenRegister AppHost owns the canonical route table.
// `class_exists()` autoloads without fatalling when the class is unavailable.
if (class_exists('OCA\OpenRegister\AppHost\Routes') === true) {
    // Every unversioned API route is also served under /api/v1/; see ApiPathAliases.
    return \OCA\Filinq\Middleware\Support\ApiPathAliases::withVersionedAliases(\OCA\OpenRegister\AppHost\Routes::standard($extra));
}

// Fallback: openregister is not installed. Reproduce `Routes::standard()`
// locally — canonical routes first (minus any name `$extra` overrides), then
// `$extra`, then the SPA catch-all LAST so it never shadows a real route.
$canonicalRoutes = [
    ['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
    ['name' => 'settings#index', 'url' => '/api/settings', 'verb' => 'GET'],
    ['name' => 'settings#create', 'url' => '/api/settings', 'verb' => 'POST'],
    ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
    ['name' => 'settings#load', 'url' => '/api/settings/load', 'verb' => 'POST'],
    ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
    ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
    ['name' => 'metrics#index', 'url' => '/api/metrics', 'verb' => 'GET'],
    ['name' => 'health#index', 'url' => '/api/health', 'verb' => 'GET'],
];

$catchAllRoute = [
    'name'         => 'dashboard#catchAll',
    'url'          => '/{path}',
    'verb'         => 'GET',
    'requirements' => ['path' => '.+'],
    'defaults'     => ['path' => ''],
];

$extraNames = [];
foreach ($extra as $extraRoute) {
    if (isset($extraRoute['name']) === true) {
        $extraNames[(string) $extraRoute['name']] = true;
    }
}

$mergedRoutes = [];
foreach ($canonicalRoutes as $canonicalRoute) {
    if (isset($extraNames[$canonicalRoute['name']]) === true) {
        continue;
    }

    $mergedRoutes[] = $canonicalRoute;
}

$mergedRoutes   = array_merge($mergedRoutes, $extra);
$mergedRoutes[] = $catchAllRoute;

return \OCA\Filinq\Middleware\Support\ApiPathAliases::withVersionedAliases(['routes' => $mergedRoutes]);
