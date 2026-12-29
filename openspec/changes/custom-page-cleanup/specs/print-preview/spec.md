## REMOVED Requirements

### Requirement: Vue PrintPreview Component (REQ-PRINT-03)
**Reason**: Nothing in the app opened the `/print-preview/:templateId?` page. Print jobs
and the template detail page use the preview and PDF/A endpoints directly.
**Migration**: None. `POST /api/print/preview` and `POST /api/print/pdf-a` are unchanged.
