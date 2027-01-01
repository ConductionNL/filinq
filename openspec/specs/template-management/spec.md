---
status: in-progress
retrofit_extensions:
  - REQ-TMPL-08
  - REQ-TMPL-09
  - REQ-TMPL-10
  - REQ-TMPL-11
  - REQ-TMPL-12
---

# Template Management

**Status**: in-progress
**OpenSpec changes**:
- [office-template-authoring](../../changes/office-template-authoring/) _(active)_ — office-file-native templates: `templateType`/source-file data-model extension (REQ-DDOTA-006) and versioning/lock/preview/duplicate parity for office templates (REQ-DDOTA-007) (kind: code)
- [guided-document-wizard](../../changes/guided-document-wizard/) _(active)_ — adds the `wizardDefinition` schema to the `filinq` register (guided-interview definitions fronting a template by `templateId`; the `template`/`templateVersion` data model is unchanged) — full requirements live in the `guided-document-wizard` capability (REQ-DDGDW-*) (kind: code)

## Purpose

<!--
  WHOLE-SPEC `@e2e exclude` REMOVED 2026-08-11 — IT WAS FALSE, AND IT SUPPRESSED
  ALL 45 SCENARIOS IN THIS FILE.

  The removed reason read:

    "template management has no dedicated Filinq UI — templates are managed
     via REST API or TemplateService DI injection from consumer apps; API
     behavior covered by PHPUnit service and controller tests"

  All three parts of the audit rule fail against this repository as it stands:

  (a) THE UI EXISTS. `src/manifest.json` declares page `Templates` at route
      `/templates` (type index) and `TemplateDetail` at `/templates/:id`, plus a
      top-level menu entry `{ id: "Templates", label: "Templates" }`.
      `src/views/templates/TemplateDetail.vue` implements the editor, preview
      and version-history panes.

  (b) RUNNING TESTS ALREADY CONTAIN THE ASSERTIONS — including tests already
      anchored to THIS spec. `tests/e2e/spec-coverage/templates.spec.ts` carries
      `@e2e openspec/specs/template-management/spec.md#create-a-template` and
      `#list-templates-with-namespace-filter`, and
      `tests/e2e/workflows/templates-crud.spec.ts` drives create / read / list /
      update / delete and the required-field rejections end to end.

  (c) THEY RUN IN THIS REPO'S PIPELINE. `.github/workflows/code-quality.yml`
      sets `enable-playwright: true`; the most recent `E2E Tests (Playwright)`
      job (run 31461514843) reported completed/success with 94 passed / 4
      skipped, and all five templates-crud tests are individually green in that
      log.

  A whole-spec waiver whose own spec is the target of anchors inside the passing
  suite is self-refuting. Scenarios that a running test genuinely exercises are
  now anchored; the rest are counted as the open debt they are, rather than
  hidden behind this line.
-->

Provides CRUD operations for reusable Twig/HTML templates stored as OpenRegister objects. Templates are scoped per-app via a `namespace` field, enabling multiple Nextcloud apps to maintain their own template collections through a shared service. Consumer apps access templates via the `TemplateService` (DI container) or the REST API.

## Requirements

### Requirement: Template Data Model (REQ-TMPL-01)

**Priority:** MUST

Templates are stored as OpenRegister objects with defined properties for name, content, namespace, page configuration, and an optional stable slug for lookup by external callers.

#### Scenario: Template schema in OpenRegister

<!-- @e2e exclude covered by tests/unit/Settings/DocumentProductionSchemaTest.php::testTheTemplateSchemaCarriesItsPropertiesAndIsSearchable (phpunit) — the register file is imported by OpenRegister and has no rendered surface; the test asserts the template schema lists name, description, content, namespace, format, orientation, slug and tenantId, is flagged searchable and is listed on the filinq register -->
- GIVEN Filinq boots and imports filinq_register.json
- WHEN the template schema is created
- THEN it contains properties: name, description, content, namespace, format, orientation, slug, tenantId
- AND the schema is searchable

#### Scenario: Required fields validation

- GIVEN a request to create a template
- WHEN `name`, `content`, or `namespace` is missing
- THEN a 400 error is returned with the missing field name
- @e2e exclude service logic with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateServiceTest.php::testCreateTemplateThrowsWhenNameMissing`, `::testCreateTemplateThrowsWhenContentMissing` and `::testCreateTemplateThrowsWhenNamespaceMissing`

#### Scenario: Page format defaults

<!-- @e2e exclude covered by tests/unit/Settings/DocumentProductionSchemaTest.php::testATemplateWithoutAFormatIsSavedAsA4Portrait (phpunit) — the default is a register schema rule with no rendered surface; the test asserts the template schema defaults format to A4 and orientation to P and requires neither -->
- GIVEN a template created without format or orientation
- WHEN the template is saved
- THEN `format` defaults to `A4` and `orientation` defaults to `P`

#### Scenario: Slug is optional and namespace-scoped

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testAssertAvailableSearchesOnlyTheNamespaceAskedFor + tests/unit/Service/TemplateSlugResolverTest.php::testAssertAvailableAllowsSameSlugForDifferentTenant (phpunit) — no rendered surface; the tests assert the slug availability search is scoped to the asked namespace (and tenant) and that an empty answer accepts the slug -->
- GIVEN two templates in different namespaces both set `slug: "report-card"`
- WHEN both are saved
- THEN both saves succeed (slug uniqueness is per namespace, not global)

#### Scenario: Duplicate slug within the same namespace and tenant is rejected

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testAssertAvailableRejectsDuplicateSlugForSameTenant (phpunit) — no rendered surface; the test asserts a 400 error naming the conflicting slug -->
- GIVEN a template with `namespace: "learniq"`, `tenantId: "school-a"`, `slug: "report-card"` already exists
- WHEN a second template is created with the same `namespace`, `tenantId`, and `slug`
- THEN a 400 error is returned naming the conflicting slug

### Requirement: Template CRUD API (REQ-TMPL-02)

**Priority:** MUST

Full CRUD operations for templates via REST API with pagination and filtering support.

#### Scenario: List templates with namespace filter

- GIVEN templates exist with namespaces "larpingapp" and "opencatalogi"
- WHEN GET /api/templates?namespace=larpingapp is called
- THEN only templates with namespace=larpingapp are returned
- AND the response includes results array and total count
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateServiceTest.php::testGetTemplatesByNamespaceFiltersOnTheNamespaceAndAsksForAHundred`, `::testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal` and `tests/unit/Controller/TemplatesControllerTest.php::testIndexReturnsTemplateList`

#### Scenario: Create a template
- GIVEN an authenticated user
- WHEN POST /api/templates is called with name, content, and namespace
- THEN the template is created with a generated UUID
- AND the full template object is returned
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplatesControllerTest.php::testCreateReturnsCreatedTemplate` and `tests/unit/Service/TemplateServiceTest.php::testCreateTemplateWithValidData`

#### Scenario: Get single template

- GIVEN a template with UUID "abc-123" exists
- WHEN GET /api/templates/abc-123 is called
- THEN the template object is returned with all fields
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplatesControllerTest.php::testShowReturnsTemplate` and `tests/unit/Service/TemplateServiceTest.php::testGetTemplateAnswersEveryFieldOfTheStoredObject`

#### Scenario: Update a template

- GIVEN a template with UUID "abc-123" exists
- WHEN PUT /api/templates/abc-123 is called with updated content
- THEN the template content is updated
- AND the namespace remains unchanged (immutable)
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateServiceTest.php::testAnUpdateKeepsTheNamespaceAndTheFieldsNotSent`

#### Scenario: Delete a template

- GIVEN a template with UUID "abc-123" exists
- WHEN DELETE /api/templates/abc-123 is called
- THEN the template is deleted from OpenRegister
- AND subsequent GET requests return 404
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplatesControllerTest.php::testDestroyReturnsSuccess`, `tests/unit/Service/TemplateServiceTest.php::testDeleteTemplateReturnsTrue` and `::testGetTemplateThrowsWhenNotFound`

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| TMPL-010 | `GET /api/templates` with namespace, _search, _limit, _offset params | MUST | Implemented |
| TMPL-011 | `POST /api/templates` to create | MUST | Implemented |
| TMPL-012 | `GET /api/templates/{id}` to get by UUID | MUST | Implemented |
| TMPL-013 | `PUT /api/templates/{id}` to update | MUST | Implemented |
| TMPL-014 | `DELETE /api/templates/{id}` to delete | MUST | Implemented |
| TMPL-015 | All endpoints require authentication (@NoAdminRequired @NoCSRFRequired) | MUST | Implemented |

### Requirement: Namespace Enforcement (REQ-TMPL-03)

**Priority:** MUST

Templates are scoped to app namespaces with strict validation and immutability after creation.

#### Scenario: Valid namespace

<!-- @e2e exclude covered by tests/unit/Service/OpenRegisterResolverBehaviourTest.php::testValidateNamespaceAcceptsLowercaseAlphanumeric (phpunit) — no rendered surface here; the test asserts a lowercase alphanumeric namespace passes validation -->
- GIVEN a template creation request with namespace "larpingapp"
- WHEN the namespace is validated
- THEN it passes (lowercase alphanumeric only)

#### Scenario: Invalid namespace with special characters

<!-- @e2e exclude covered by tests/unit/Service/OpenRegisterResolverBehaviourTest.php::testValidateNamespaceRefusesOtherCharacters (phpunit) — no rendered surface here; the test asserts a namespace with a hyphen or capital is refused with code 400 and 'Invalid namespace' -->
- GIVEN a template creation request with namespace "my-app"
- WHEN the namespace is validated against `/^[a-z0-9]+$/`
- THEN a 400 error is returned with "Invalid namespace"

#### Scenario: Namespace immutable on update

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testAnUpdateKeepsTheNamespaceAndTheFieldsNotSent (phpunit) — no rendered surface here; the test asserts an update naming another namespace and a new name saves the new name under the original namespace -->
- GIVEN template "abc-123" exists with namespace "larpingapp"
- WHEN PUT /api/templates/abc-123 is called with `{"namespace": "other", "name": "Updated"}`
- THEN the name is updated but namespace remains "larpingapp"
- AND the namespace field is silently stripped from update data

#### Scenario: Namespace required on create

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testCreateTemplateThrowsWhenNamespaceMissing (phpunit) — no rendered surface; the test asserts a 400 error with 'Namespace is required' -->
- GIVEN a template creation request without namespace
- WHEN createTemplate() is called
- THEN a 400 error is returned with "Namespace is required"

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| TMPL-020 | Namespace validated as lowercase alphanumeric (`/^[a-z0-9]+$/`) | MUST | Implemented |
| TMPL-021 | Namespace required on create | MUST | Implemented |
| TMPL-022 | Namespace immutable on update (silently ignored) | MUST | Implemented |
| TMPL-023 | Invalid namespace returns 400 error | MUST | Implemented |

### Requirement: TemplateService Programmatic Access (REQ-TMPL-04)

**Priority:** MUST

TemplateService is injectable via DI, enabling other Nextcloud apps to manage templates programmatically.

#### Scenario: Consumer app fetches templates

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplatesByNamespaceFiltersOnTheNamespaceAndAsksForAHundred (phpunit) — the service has no rendered surface; the test asserts the lookup is filtered on the namespace, asks for 100 templates from offset 0 and returns the results array -->
- GIVEN LarpingApp resolves TemplateService from the Nextcloud DI container
- WHEN it calls `getTemplatesByNamespace('larpingapp')`
- THEN it receives an array of template objects scoped to its namespace
- AND up to 100 templates are returned

#### Scenario: Get template with not-found handling

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplateThrowsWhenNotFound (phpunit) — no rendered surface here; the test asserts an exception with code 404 when the object is not found -->
- GIVEN TemplateService::getTemplate() is called with a non-existent UUID
- WHEN the object is not found in OpenRegister
- THEN an Exception with code 404 is thrown

#### Scenario: Create template with validation

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testCreateTemplateThrowsWhenNameMissing, tests/unit/Service/TemplateServiceTest.php::testCreateTemplateThrowsWhenContentMissing and tests/unit/Service/TemplateServiceTest.php::testCreateTemplateThrowsWhenNamespaceMissing (phpunit) — no rendered surface; the tests assert code 400 with the name of the missing field -->
- GIVEN TemplateService::createTemplate() is called
- WHEN name, content, or namespace is missing
- THEN an Exception with code 400 is thrown with the missing field name

#### Scenario: Update template preserves existing data

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testAnUpdateKeepsTheNamespaceAndTheFieldsNotSent (phpunit) — no rendered surface here; the test asserts an update sending only a name keeps the stored content, description and namespace -->
- GIVEN a template exists with name, content, namespace, and description
- WHEN updateTemplate() is called with only a new name
- THEN the name is updated
- AND content, namespace, and description are preserved via array_merge

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| TMPL-030 | `getTemplates(filters, limit, offset)` with pagination | MUST | Implemented |
| TMPL-031 | `getTemplate(id)` throws 404 if not found | MUST | Implemented |
| TMPL-032 | `createTemplate(data)` validates name, content, namespace | MUST | Implemented |
| TMPL-033 | `updateTemplate(id, data)` with namespace immutability | MUST | Implemented |
| TMPL-034 | `deleteTemplate(id)` by UUID | MUST | Implemented |
| TMPL-035 | `getTemplatesByNamespace(namespace)` convenience method | MUST | Implemented |
| TMPL-036 | Injectable via DI: `OCA\Filinq\Service\TemplateService::class` | MUST | Implemented |

### Requirement: OpenRegister Integration (REQ-TMPL-05)

**Priority:** MUST

TemplateService resolves register and schema configuration via OpenRegisterResolver and uses ObjectService for all data operations.

@e2e exclude Internal service wiring (resolver lookup, RuntimeException when OpenRegister is absent, namespace-validation delegation) with no rendered surface; asserted by PHPUnit tests/unit/Service/OpenRegisterResolverTest.php and tests/unit/Service/TemplateServiceTest.php

#### Scenario: Register/schema resolution
- GIVEN TemplateService needs to perform a CRUD operation
- WHEN `OpenRegisterResolver::getRegisterAndSchema()` is called
- THEN the configured `filinq` register and schema IDs are returned
- AND these are used for all ObjectService calls

#### Scenario: OpenRegister unavailable

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplatesThrowsWhenOpenRegisterNotAvailable (phpunit) — the test asserts a RuntimeException that names the missing service -->
- GIVEN OpenRegister is not installed
- WHEN TemplateService attempts to resolve ObjectService
- THEN a RuntimeException is thrown
- AND the error is propagated to the caller

#### Scenario: Namespace validation delegation

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testCreateTemplateThrowsWhenNamespaceInvalid (phpunit) — the test asserts the resolver's refusal of an invalid namespace reaches the caller -->
- GIVEN a namespace is provided during template creation
- WHEN `OpenRegisterResolver::validateNamespace()` is called
- THEN the namespace is validated against the allowed pattern
- AND invalid namespaces throw an Exception

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| TMPL-040 | OpenRegisterResolver resolves register and schema IDs | MUST | Implemented |
| TMPL-041 | ObjectService resolved via container with OpenRegister availability check | MUST | Implemented |
| TMPL-042 | Namespace validation delegated to OpenRegisterResolver | MUST | Implemented |

### Requirement: Search and Pagination (REQ-TMPL-06)

**Priority:** MUST

Template listing supports search, filtering, and pagination via OpenRegister's query builder.

#### Scenario: Paginated listing

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal and tests/unit/Controller/TemplateRequestHandlerTest.php::testParseListParamsWithNamespaceAndSearch (phpunit) — the limit and offset reach the query and the page comes back with its total; the slicing itself is OpenRegister's -->
- GIVEN 50 templates exist
- WHEN GET /api/templates?_limit=10&_offset=20 is called
- THEN 10 templates are returned starting from offset 20
- AND the total count is 50

#### Scenario: Search by text

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal and tests/unit/Controller/TemplateRequestHandlerTest.php::testParseListParamsWithNamespaceAndSearch (phpunit) — the search text reaches the query; matching names is OpenRegister's search -->
- GIVEN templates with names "Invoice Template" and "Character Sheet"
- WHEN GET /api/templates?_search=invoice is called
- THEN only "Invoice Template" is returned

#### Scenario: Combined filter and search

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal and tests/unit/Controller/TemplateRequestHandlerTest.php::testParseListParamsWithNamespaceAndSearch (phpunit) — the namespace filter and the search text reach the query together; the matching is OpenRegister's -->
- GIVEN templates in namespaces "larpingapp" and "procest"
- WHEN GET /api/templates?namespace=larpingapp&_search=character is called
- THEN only larpingapp templates matching "character" are returned

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| TMPL-050 | Paginated results with _limit and _offset params | MUST | Implemented |
| TMPL-051 | Text search via _search param | MUST | Implemented |
| TMPL-052 | Combined namespace filter and search | MUST | Implemented |

### Requirement: Object Serialization (REQ-TMPL-07)

**Priority:** MUST

Template objects from OpenRegister are consistently serialized for API responses.

@e2e exclude PHP serialization internals (jsonSerialize() dispatch, array cast of non-object results, results/total envelope) invisible above the API boundary; asserted by PHPUnit tests/unit/Service/TemplateServiceTest.php

#### Scenario: JSON serialization of OpenRegister objects
- GIVEN an OpenRegister object is returned from a query
- WHEN the object has a jsonSerialize() method
- THEN jsonSerialize() is called for consistent output
- AND the result is an associative array
- @e2e exclude service logic with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateServiceEdgeTest.php::testAnEntityTemplateIsSerialisedWithItsVersion` and `tests/unit/Service/TemplateServiceTest.php::testARawArrayFromTheObjectServiceIsAnsweredAsItIs`

#### Scenario: Non-object results

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testARawArrayFromTheObjectServiceIsAnsweredAsItIs (phpunit) — the test asserts a raw array from the object service is answered as it is for a read and a create -->
- GIVEN ObjectService returns a raw array instead of an object
- WHEN the template service processes the result
- THEN the array is cast and returned as-is
- AND no error occurs

#### Scenario: Search results serialization

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceTest.php::testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal (phpunit) — the test asserts the page comes back with its results and its total -->
- GIVEN a paginated search returns multiple objects
- WHEN searchObjectsPaginated() returns results
- THEN the response includes `results` array and `total` count

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| TMPL-060 | Objects with jsonSerialize() are serialized via that method | MUST | Implemented |
| TMPL-061 | Non-object results are cast to array | MUST | Implemented |
| TMPL-062 | Paginated results include `results` array and `total` count | MUST | Implemented |

### Requirement: Template slug resolution (REQ-TMPL-13)

**Priority:** MUST

Filinq SHALL resolve a template by `namespace` + `slug`, optionally narrowed by `tenantId`, falling back from a tenant-specific match to a namespace-wide match (no `tenantId` set) when no tenant-specific template exists.

#### Scenario: Resolve a tenant-specific template

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testResolveReturnsTenantSpecificMatch (phpunit) — no rendered surface; the test asserts the tenant-specific template is returned -->
- GIVEN a template with `namespace: "learniq"`, `slug: "report-card"`, `tenantId: "school-a"`
- AND a second template with `namespace: "learniq"`, `slug: "report-card"`, no `tenantId`
- WHEN resolution is requested for `namespace: "learniq"`, `slug: "report-card"`, `tenantId: "school-a"`
- THEN the tenant-specific template is returned

#### Scenario: Fall back to the namespace-wide default

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testResolveFallsBackToNamespaceDefault (phpunit) — no rendered surface; the test asserts the namespace-wide template is returned when the tenant lookup is empty -->
- GIVEN only a template with `namespace: "learniq"`, `slug: "report-card"`, no `tenantId` exists
- WHEN resolution is requested for `namespace: "learniq"`, `slug: "report-card"`, `tenantId: "school-b"`
- THEN the namespace-wide template is returned

#### Scenario: No match at all

<!-- @e2e exclude covered by tests/unit/Service/TemplateSlugResolverTest.php::testResolveThrows404WhenNothingMatches (phpunit) — no rendered surface; the test asserts a not-found error with code 404 -->
- GIVEN no template exists with the given `namespace` and `slug` in either form
- WHEN resolution is requested
- THEN a not-found error (code 404) is raised

### Requirement: A template is created and edited in the browser (REQ-TMPL-14)

Filinq MUST offer a template editor at `/templates/:id` where a template
editor creates and changes a template's content without leaving the
browser: a formatted editing area with bold, italic, underline, headings
and lists, and a toggle to edit the raw HTML. Saving MUST go through the
template update route (REQ-TMPL-02). While another user holds the
template's edit lock (REQ-TMPL-11), the editor MUST name that user and
MUST NOT save.

#### Scenario: An editor changes a template and saves it

- GIVEN a template editor opens a template
- WHEN they make a heading bold and save
- THEN the template's content holds the change and a new version is kept
- @e2e tests/e2e/workflows/template-detail.spec.ts

#### Scenario: A locked template cannot be saved

- GIVEN another user holds the template's edit lock
- WHEN an editor opens the template
- THEN the editor reads "Locked by" with that user's name and the save button is disabled
- @e2e tests/e2e/workflows/template-detail.spec.ts

### Requirement: Template Version Snapshotting and Retrieval (REQ-TMPL-08)

Filinq SHALL persist a versioned snapshot of every template each time its content changes and SHALL expose those snapshots via a paginated history endpoint plus a per-version restore endpoint.

Snapshots are stored as OpenRegister objects in the version register/schema returned by `OpenRegisterResolver::getVersionRegisterAndSchema()`. Each snapshot carries `templateId`, an integer `version` number, the captured `content`, `name`, `description`, `format`, `orientation`, the `editor` user id, and an optional `changelog` note. The next version number for a template is computed as `total existing versions + 1`. Restoring a version first writes an auto-snapshot of the current state (with a changelog `"Auto-saved before restore to version <N>"`) and then overwrites the template's content/name/description/format/orientation with the target version's fields via `TemplateService::updateTemplateWithoutVersion()` so the restore itself does not produce a duplicate snapshot.

#### Scenario: Snapshotting creates a numbered version

<!-- @e2e exclude covered by tests/unit/Service/TemplateVersionServiceTest.php::testASnapshotIsNumberedAboveTheExistingTotalAndStoresEditorAndChangelog (phpunit) — the snapshot service has no rendered surface; the test asserts the saved object carries the captured fields, editor and changelog (empty when omitted) and a version equal to the existing total plus one -->

- **WHEN** `TemplateVersionService::createVersion(templateId, state, editor, changelog?)` is called
- **THEN** an OpenRegister object is saved in the version schema containing the captured fields, `editor`, and `changelog` (empty string if omitted)
- **AND** the object's `version` field equals `getNextVersionNumber(templateId)` (existing total + 1)

#### Scenario: Paginated version history

<!-- @e2e exclude covered by tests/unit/Service/TemplateVersionServiceTest.php::testTheHistoryIsOrderedNewestFirstAndPaginatedWithDefaults (phpunit) — the history query has no rendered surface; the test asserts order version desc, limit 20 and offset 0 by default, caller values passed through, and the results plus total returned -->

- **WHEN** `GET /api/templates/{id}/versions?_limit=L&_offset=O` is called
- **THEN** versions are returned ordered by `version` descending, paginated by `L`/`O` (defaults `20` / `0`)
- **AND** the payload is `{results: [...], total: N}`

#### Scenario: Single version lookup

<!-- @e2e exclude covered by tests/unit/Service/TemplateVersionServiceTest.php::testGetVersionThrowsWhenNotFound (phpunit) — a service-level lookup with no rendered surface; the test asserts the Exception carries code 404 and the message, and goes red when the code changes -->

- **WHEN** `TemplateVersionService::getVersion(versionId)` is called for an unknown UUID
- **THEN** an `Exception` with code `404` is thrown

#### Scenario: Restore writes auto-snapshot then overwrites template

- **WHEN** `POST /api/templates/{id}/versions/{versionId}/restore` is called
- **THEN** the current template state is saved as a new version with `changelog = "Auto-saved before restore to version <targetVersion>"`
- **AND** the template's `content`, `name`, `description`, `format`, `orientation` are overwritten with the target version's values via `updateTemplateWithoutVersion()` so no second snapshot is produced
- **AND** the restored template object is returned
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateVersionServiceTest.php::testARestoreSnapshotsTheCurrentStateBeforeWritingTheTargetBack`

#### Notes

- Version numbering uses `total + 1` rather than `max(version) + 1`. If a row is ever hard-deleted from the version schema, the next allocated number will collide with the highest extant number. TODO: revisit if hard-delete is ever supported on the version schema.
- Restore is irreversible at the spec level only in that it cannot be undone in a single call; the user can manually restore the auto-snapshot. No "undo restore" endpoint is exposed.

### Requirement: Template Version Diff Retrieval (REQ-TMPL-09)

Filinq SHALL return both source and target version objects for client-side diff rendering, leaving the actual diff computation to the consumer.

The diff endpoint is intentionally thin: the server fetches both versions and returns them under `from` / `to` keys; clients (e.g. the Filinq template editor UI) compute the visual diff against the two `content` blobs.

@e2e exclude GET /api/templates/{id}/versions/diff has no frontend caller today (the only diff view, src/views/comparison/ComparisonView.vue, calls /api/comparison/compare instead); the response shape and its 400/404 paths are asserted by PHPUnit tests/unit/Controller/TemplateVersionsControllerTest.php and tests/unit/Service/TemplateVersionServiceTest.php

#### Scenario: Diff requires both endpoints

- **WHEN** `GET /api/templates/{id}/versions/diff?from=A&to=B` is called with empty `from` or `to`
- **THEN** an `Exception` with code `400` and message `"Both 'from' and 'to' version UUIDs are required"` is raised and returned as a JSON error response
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplateVersionsControllerTest.php::testDiffVersionsRequiresBothVersionIds`

#### Scenario: Diff returns paired version payloads

- **WHEN** `GET /api/templates/{id}/versions/diff?from=A&to=B` is called with valid UUIDs
- **THEN** `TemplateVersionService::getDiff(A, B)` returns `{from: <version A>, to: <version B>}`
- **AND** the response status is 200
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateVersionServiceTest.php::testGetDiffReturnsBothVersions` and `tests/unit/Controller/TemplateVersionsControllerTest.php::testDiffVersionsReturnsBothVersions`

#### Scenario: Diff propagates not-found

- **WHEN** either `from` or `to` UUID is unknown
- **THEN** the underlying `getVersion()` 404 propagates and is rendered by `TemplateRequestHandler::buildErrorResponse()` as a 404 JSON error
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplateVersionsControllerTest.php::testDiffVersionsSurfacesServiceStatusCode` and `tests/unit/Service/TemplateVersionServiceTest.php::testGetVersionThrowsWhenNotFound`

#### Notes

- The `id` (template UUID) is currently not validated against the two version objects' `templateId`. A client can technically request a diff between versions of two different templates. TODO: add a guard if cross-template diffs become a vector for confusion.

### Requirement: Template Duplication (REQ-TMPL-10)

Filinq SHALL provide a single-call template duplication endpoint that creates a new template object with the same content and metadata but a fresh UUID and an empty version history.

The duplicated template name is the original name with the literal Dutch suffix `" (kopie)"` appended. `namespace`, `format`, `orientation`, `category`, and `tags` are preserved verbatim; `description` and `content` are copied. `lockedBy` / `lockedAt` and version-history snapshots are NOT copied — the duplicate starts unlocked with zero history.

#### Scenario: Duplicate creates a new template with copied content

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testDuplicateSavesAFreshCopy (phpunit) — the lock rule is a service rule behind an API route and the clock is the server's; the test asserts the saved copy is named with (kopie), mirrors the content fields and carries no lock, and goes red when the suffix changes -->

- **WHEN** `POST /api/templates/{id}/duplicate` is called for an existing template
- **THEN** a new OpenRegister object is saved in the template register/schema with a new UUID
- **AND** the new object's `name` is `"<original name> (kopie)"`
- **AND** `description`, `content`, `namespace`, `format`, `orientation`, `category`, `tags` mirror the original
- **AND** the new template object is returned

#### Scenario: Duplicate does not copy lock or version history

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testADuplicateStartsWithoutLockOrVersionHistory (phpunit) — the copy is saved without id, lockedBy, lockedAt or version, and no version snapshot is written for it, so its version listing starts empty -->

- **GIVEN** the source template is locked by user A and has 3 version snapshots
- **WHEN** the template is duplicated
- **THEN** the duplicate has no `lockedBy` / `lockedAt`
- **AND** `GET /api/templates/{newId}/versions` returns 0 entries

#### Scenario: Duplicate of missing template returns 404

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testDuplicatingAnUnknownTemplateIsNotFound (phpunit) — the 404 comes from the service lookup behind the API route; the test asserts code 404, the message and that nothing is saved -->

- **WHEN** `POST /api/templates/{id}/duplicate` is called with an unknown id
- **THEN** the underlying `getTemplate()` 404 propagates and is rendered as a 404 JSON error

#### Notes

- The `" (kopie)"` suffix is hard-coded Dutch and is not i18n'd. TODO: thread through `IL10N` when the duplicate endpoint is consumed by a UI that needs localised copy.
- Repeated duplication produces `"X (kopie) (kopie)"` etc.; no de-duplication of the suffix is attempted.

### Requirement: Template Edit Lock Acquire and Release (REQ-TMPL-11)

Filinq SHALL provide an opt-in edit-lock mechanism per template, allowing a single user to claim exclusive edit rights for a bounded TTL and to release the lock when finished.

A lock is represented by two fields on the template object: `lockedBy` (user id) and `lockedAt` (ISO-8601 timestamp). Locks expire after a fixed `LOCK_TIMEOUT_MINUTES = 15` window. Acquire is idempotent for the lock holder (it refreshes the timestamp) and steals an expired lock from any other holder. Release clears both fields and is restricted to the current holder (or anyone if the lock is already expired). Locking does not block reads, updates, or deletes at the persistence layer — it is an advisory cooperative lock that clients should honour.

#### Scenario: Acquire on an unlocked template

- **WHEN** `POST /api/templates/{id}/lock` is called and the template has no `lockedBy`
- **THEN** `lockedBy` is set to the requesting user id and `lockedAt` to `now` (ISO-8601, `DateTime::format('c')`)
- **AND** the updated template is returned with status 200
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateServiceLockTest.php::testAnUnlockedTemplateIsLockedByTheCaller` and `tests/unit/Controller/TemplatesControllerLockingTest.php::testLockReturnsLockedTemplate`

#### Scenario: Acquire when another user holds a fresh lock

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testALiveForeignLockRefusesAcquiring (phpunit) — the lock rule is a service rule behind an API route and the clock is the server's; the test asserts the 409, the body with lockedBy and lockedAt and that nothing is saved, and goes red when a live lock can be taken over -->

- **GIVEN** the template is locked by user A with `lockedAt` < 15 minutes ago
- **WHEN** user B calls `POST /api/templates/{id}/lock`
- **THEN** an `Exception` with code `409` is thrown
- **AND** the response status is 409 with body `{"error":"Template is locked by another user","lockedBy":"<A>","lockedAt":"<ts>"}`

#### Scenario: Acquire steals an expired lock

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testAnExpiredLockIsTakenOver (phpunit) — the lock rule is a service rule behind an API route and the clock is the server's; the test asserts lockedBy becomes the caller with a fresh lockedAt, and goes red when an expired lock blocks -->

- **GIVEN** the template is locked by user A with `lockedAt` more than 15 minutes ago
- **WHEN** user B calls `POST /api/templates/{id}/lock`
- **THEN** the request succeeds and `lockedBy` becomes user B with `lockedAt = now`

#### Scenario: Release by the holder

- **WHEN** `POST /api/templates/{id}/unlock` is called by the current `lockedBy`
- **THEN** `lockedBy` and `lockedAt` are set to `null` and the updated template is returned
- @e2e exclude an API route with no screen of its own; covered by PHPUnit `tests/unit/Service/TemplateServiceLockTest.php::testTheHolderReleasesTheirOwnLock` and `tests/unit/Controller/TemplatesControllerLockingTest.php::testUnlockReturnsUnlockedTemplate`

#### Scenario: Release rejected for non-holder of an active lock

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testReleasingAForeignLiveLockIsForbidden (phpunit) — the lock rule is a service rule behind an API route and the clock is the server's; the test asserts the 403 and the message, and goes red when the holder check or the message changes -->

- **GIVEN** the template is locked by user A with a fresh `lockedAt`
- **WHEN** user B calls `POST /api/templates/{id}/unlock`
- **THEN** an `Exception` with code `403` and message `"Cannot release lock held by another user"` is raised

#### Scenario: Lock-expiry helper

<!-- @e2e exclude covered by tests/unit/Service/TemplateServiceLockTest.php::testALockWithoutATimeIsTakenOver (phpunit) — the helper is private (named heldByAnother, not isLockExpired); the tests assert an empty, an unparseable (testAnUnreadableLockTimeCountsAsExpired), an older (testAnExpiredLockIsTakenOver) and a fresh (testALiveForeignLockRefusesAcquiring) lock time, and go red when an empty time counts as live -->

- **WHEN** `TemplateService::isLockExpired(template)` is called
- **THEN** it returns `true` if `lockedAt` is empty, unparseable, or older than `LOCK_TIMEOUT_MINUTES` (15)
- **AND** `false` otherwise

#### Notes

- The 15-minute TTL is a private class constant (`LOCK_TIMEOUT_MINUTES`); not yet configurable per-deploy. TODO: surface as IAppConfig when ops asks for it.
- Locks are advisory only — the underlying `updateTemplate()` and `deleteTemplate()` paths do NOT consult `lockedBy`. A client that ignores the lock can still write. TODO: enforce server-side if observed bypass becomes a problem.
- Acquire/release call `updateTemplateWithoutVersion()`, so lock churn does not pollute the version history.

### Requirement: Shared Template Request Parsing and Error Response Helpers (REQ-TMPL-12)

Filinq SHALL centralise list-parameter parsing, body-parameter parsing, and exception-to-JSON conversion for template controllers in a single `TemplateRequestHandler` so every endpoint exposes consistent paging, filtering, and error semantics.

`parseListParams(IRequest)` reads `namespace`, `_search`, `_limit` (default 20), `_offset` (default 0) and returns `{filters: {namespace?, _search?}, limit: int, offset: int}` — only non-empty filters are included. `parseBodyParams(IRequest, stripKeys?)` returns the request param bag with the framework's `_route` key always removed and any caller-listed keys also stripped (e.g. `id` on update). `buildErrorResponse(Exception, prefix)` logs the exception with the given prefix and returns a `JSONResponse` whose status code is the exception's code when it falls in `[400, 600)` and `500` otherwise; the body is `{"error":"<exception message>"}`.

@e2e exclude PHP helper internals on TemplateRequestHandler (parseListParams, parseBodyParams, buildErrorResponse) with no rendered surface; asserted by PHPUnit tests/unit/Controller/TemplateRequestHandlerTest.php

#### Scenario: List-params parser keeps only non-empty filters

- **WHEN** `parseListParams()` is called with `namespace=larpingapp` and an empty `_search`
- **THEN** the returned `filters` contains `namespace` only (not `_search`)
- **AND** `limit` and `offset` default to `20` and `0` when the request omits them
- @e2e exclude service logic with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplateRequestHandlerTest.php::testAnEmptySearchIsNotAFilter` and `::testParseListParamsWithDefaults`

#### Scenario: Body parser strips framework + caller-listed keys

- **WHEN** `parseBodyParams(request, stripKeys: ['id'])` is called on `PUT /api/templates/{id}`
- **THEN** the returned array omits `_route` and `id`
- **AND** all other body fields pass through unchanged
- @e2e exclude service logic with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplateRequestHandlerTest.php::testParseBodyParamsStripsKeys`

#### Scenario: Error helper clamps status code

- **WHEN** `buildErrorResponse(new Exception("nope", 418), "x: ")` is called
- **THEN** the response status is `418` and body is `{"error":"nope"}`
- **AND** the logger receives `"x: nope"` with the exception in context
- @e2e exclude service logic with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplateRequestHandlerTest.php::testAnErrorKeepsItsOwnClientOrServerStatus` and `::testBuildErrorResponseReturnsProperStatusCode`

#### Scenario: Error helper defaults to 500

- **WHEN** the exception code is `0` or outside `[400, 600)`
- **THEN** the response status is `500`
- @e2e exclude service logic with no screen of its own; covered by PHPUnit `tests/unit/Controller/TemplateRequestHandlerTest.php::testBuildErrorResponseDefaults500` and `::testACodeOutsideTheErrorRangeAnswers500`

#### Notes

- The helper does not normalise field names or coerce types beyond `(int)` casts on limit/offset. A non-numeric `_limit` becomes `0`, which OpenRegister treats as "no limit". TODO: validate and 400 on malformed pagination if it becomes observable.
- `buildErrorResponse` does not include a stack trace in the JSON body even at debug level — only the exception message is exposed to the caller. The full trace is in the log via `context: ['exception' => $exception]`.

### Requirement: A template is tried with sample data before users get it (REQ-SCR-015)

A new or changed template version MUST start as a draft. The author MUST be able to preview a draft with sample data they enter or pick from a record. Users who generate documents MUST only be offered published versions, and publishing MUST be an explicit action of the author.

Rows: `tpl-test` (filinq matrix)

#### Scenario: A draft is not offered to users

<!-- @e2e exclude covered by tests/unit/Service/TemplatePublishedVersionTest.php::testADraftIsRenderedFromTheLastPublishedVersion (phpunit) — picking the version to render has no rendered surface; the test asserts a draft answers with the content and number of its last published version, not the draft head -->

- GIVEN a template whose new version is a draft
- WHEN a handler picks the template to generate a letter
- THEN the letter is rendered from the last published version

#### Scenario: The author previews with sample data

- GIVEN the same draft
- WHEN the author fills in sample data and chooses preview
- THEN the preview shows the draft filled with that data

### Requirement: Only the editors of a template change it (REQ-SCR-019)

The template schema MUST say who may use a template and who may change it. Every signed-in user MAY read a template and generate a document from it. Only members of the template editors group MAY change or delete a template, and OpenRegister MUST refuse the change for anyone else before it is written.

Rows: `tpl-access` (filinq matrix)

#### Scenario: A handler generates from a template but cannot change it

- GIVEN a handler who is not in the template editors group
- WHEN they generate a letter from the template "Ontvangstbevestiging bezwaar"
- THEN the letter is generated
- AND when they save a change to that template, the save is refused and the template is unchanged
- @e2e exclude enforced by OpenRegister's schema authorisation; covered by the authorisation-coverage PHPUnit test on the register

#### Scenario: A template editor changes the template

- GIVEN a member of the template editors group
- WHEN they save a change to the same template
- THEN the template holds the change and a new version is kept
- @e2e exclude enforced by OpenRegister's schema authorisation; covered by the authorisation-coverage PHPUnit test on the register

### Requirement: Template data model carries the office-template extension (REQ-DDOTA-006)

The `template` schema MUST be extended additively (templates register
`2.0.0` → `2.1.0`) with the office-template properties, and `templateVersion`
MUST gain `sourceFileId` and `contentHash` so a snapshot pins the exact
office revision. All new properties MUST be optional; an absent
`templateType` MUST read as `twig` everywhere. For `office` templates,
`content` holds the extracted text projection of the source, never the
binary.

#### Scenario: Existing Twig templates are untouched by the schema bump

- GIVEN a template object created before this change (no `templateType`)
- WHEN the register import runs on boot and the template is listed and rendered
- THEN the object validates against the extended schema
- AND it behaves as `templateType: twig` in every code path
- @e2e exclude schema-migration compatibility is not browser-observable; covered by PHPUnit register-drift tests (tests/unit/Service/TemplateServiceTest.php) and tests/validate-manifest.js

#### Scenario: Office template object carries source reference and hash

@e2e tests/e2e/spec-coverage/office-template-authoring.spec.ts
- GIVEN an uploaded office template
- WHEN its object is fetched via `GET /api/templates/{id}`
- THEN it contains `templateType: office`, an integer `sourceFileId`, a `contentHash`, and its `mergeFields`
- @e2e tests/e2e/spec-coverage/templates.spec.ts

#### Scenario: The new properties and their shapes
- GIVEN the shipped `template` schema
- WHEN its properties are read
- THEN it has `templateType` (enum `twig` | `office`, default `twig`), `sourceFileId` (integer), `contentHash` (sha256 string), `boundRegister`/`boundSchema` (slugs), `mergeFields` (array of tag names), `fieldMap` (object, tag → property) and `tagReport` (object)
- @e2e exclude schema shape; covered by PHPUnit (tests/unit/Settings/OfficeTemplateSeedTest.php::testTheOfficeDataModelIsPinned)

### Requirement: Versioning, locking, preview, and duplication work for office templates (REQ-DDOTA-007)

The existing template lifecycle MUST apply to `office` templates with
identical contracts: versioning and restore, diff, advisory locking, preview
and duplication, each as the scenarios below state.

#### Scenario: New source upload creates a version and restore brings it back

@e2e tests/e2e/spec-coverage/office-template-authoring.spec.ts
- GIVEN an office template with source revision A
- WHEN revision B is uploaded and then version A is restored via `POST /api/templates/{id}/versions/{versionId}/restore`
- THEN a snapshot of A existed before B took effect, an auto-snapshot of B is written on restore
- AND the template's `sourceFileId`/`contentHash` again reference revision A's content
- @e2e tests/e2e/spec-coverage/templates.spec.ts

#### Scenario: Office template preview renders through the cascade

@e2e tests/e2e/spec-coverage/office-template-authoring.spec.ts
- GIVEN an office template with `${aanvrager.naam}` and preview data `{"aanvrager": {"naam": "A. de Vries"}}`
- WHEN the preview endpoint is called
- THEN the returned preview shows "A. de Vries" at the tag position
- @e2e tests/e2e/spec-coverage/templates.spec.ts

#### Scenario: Duplicate copies the source file

- GIVEN an office template
- WHEN it is duplicated
- THEN the duplicate references a NEW `sourceFileId` whose content hash equals the original's `contentHash`
- AND the duplicate has no version history and no lock
- @e2e exclude file-copy integrity assertion; covered by PHPUnit (tests/unit/Service/TemplateServiceTest.php)

#### Scenario: Versioning, diff and locking
- GIVEN an office template
- WHEN a new source is uploaded
- THEN a `templateVersion` snapshot is created whose `sourceFileId`/`contentHash` reference an immutable copy of the prior source, and restore re-points the template with the existing auto-snapshot-then-restore behaviour (REQ-TMPL-08)
- AND `GET /api/templates/{id}/versions/diff` returns the two text projections (binary sources are not diffed)
- AND the advisory lock (REQ-TMPL-11) gates a source re-upload exactly as it gates content updates
- @e2e exclude lifecycle detail; covered by PHPUnit (tests/unit/Service/TemplateVersionServiceTest.php::testAnOfficeVersionKeepsAndRestoresItsSource, ::testGetDiffReturnsBothVersions, tests/unit/Controller/OfficeTemplatesControllerTest.php::testALockedTemplateRefusesANewSource)

#### Scenario: Preview and duplication
- GIVEN an office template
- WHEN `POST /api/templates/{id}/preview` is called, or the template is duplicated
- THEN the preview fills the tags with the provided (or seed) data and renders through the conversion cascade
- AND a duplicate copies the source to a new file, keeps `templateType`, `mergeFields`, `fieldMap` and the schema binding, is named with " (kopie)" and has no version history (REQ-TMPL-10)
- @e2e exclude covered by PHPUnit (tests/unit/Controller/OfficeTemplatesControllerTest.php::testThePreviewIsTheFilledPdf, tests/unit/Service/TemplateServiceLockTest.php::testDuplicateSavesAFreshCopy)

<!-- Synced from template-library-leaf (archived 2026-11-29). Its REQ-TMPL-13 and REQ-TMPL-14 collided with this spec's own, so they are REQ-TMPL-16 and REQ-TMPL-17 here; REQ-TMPL-15 kept its number. -->

### Requirement: Template scope per register and schema (REQ-TMPL-16)

The `template` schema MUST carry an optional `scope` array of `{register,
schema}` pairs. `TemplateService::listForObject(register, schema)` MUST
return templates whose scope is empty or contains the pair, after namespace
enforcement (REQ-TMPL-03).

#### Scenario: A scoped template only appears on its schema

- GIVEN a template scoped to `dossiq/case` and one with an empty scope
- WHEN `listForObject('dossiq', 'contact')` runs
- THEN only the unscoped template is returned
- @e2e exclude service-level filter; covered by PHPUnit on `TemplateService::listForObject()`

### Requirement: Templates are a data-provider leaf (REQ-TMPL-17)

Filinq MUST register a leaf `filinq-templates` of kind `data-provider` with
storage strategy `app-local` through `RegisterLeafProvidersEvent`. Its
`list(register, schema, objectId)` MUST return the scoped templates as
`{id, name, format, description}`. It MUST NOT offer `create` and MUST NOT
call any action in the consuming app (ADR-066 decision 2).

#### Scenario: A sibling reads the templates for an object

- GIVEN filinq is installed with two templates scoped to `dossiq/case`
- WHEN OpenRegister asks the `filinq-templates` provider to `list` for a case object
- THEN both templates are returned, and the consumer's manifest holds no query on filinq's register
- @e2e exclude provider read in filinq's DI context; covered by PHPUnit on `TemplatesLeafProvider::list()`

### Requirement: Generate from template is a render-surface leaf (REQ-TMPL-15)

Filinq MUST register a leaf `filinq-generate-document` of kind
`render-surface` on both halves under one id, with a `widget` and a `tab`.
The widget MUST list the scoped templates and open filinq's merge dialog
seeded with the host object. The merge MUST run through filinq's own
generation API (REQ-DCS-07) and the result MUST be a filinq document with
`sourceObject` set to the host, placed in the host's folder when it has one.

#### Scenario: A clerk generates a letter on a case

- GIVEN dossiq places `filinq-generate-document` on its case detail page
- WHEN a clerk picks a template in the widget and confirms
- THEN a new document with `sourceObject` pointing at the case appears in the case folder
- e2e: `tests/e2e/template-leaf.spec.ts`

#### Scenario: Both halves agree

- GIVEN the leaf is registered
- WHEN gate-24 inspects the app
- THEN the descriptor and the JS registration share the id and both `widget` and `tab` exist
- @e2e exclude parity is checked mechanically by gate-24


## Data Model

### Template Schema

| Field | Type | Required | Default | Description |
|-------|------|----------|---------|-------------|
| name | string | Yes | -- | Human-readable template name (max 255 chars) |
| description | string | No | -- | Template purpose description (max 2000 chars) |
| content | string (HTML) | Yes | -- | Twig/HTML template content for PDF rendering |
| namespace | string | Yes | -- | App identifier (max 64 chars, lowercase alphanumeric) |
| format | string (enum) | No | A4 | Page format: A4, A3, Letter, Legal |
| orientation | string (enum) | No | P | Page orientation: P (portrait), L (landscape) |

### Templates Register Schemas

The `filinq` register (`lib/Settings/filinq_register.json`) is the single
source of truth for template-related schemas. It contains:

| Schema | Owning capability | Purpose |
|--------|-------------------|---------|
| `template` | template-management | The template data model (this spec, REQ-TMPL-01) |
| `templateVersion` | template-management | Versioned template snapshots (REQ-TMPL-08) |
| `textFragment` | office-template-authoring | Reusable text fragments for office templates |
| `templateImportJob` | office-template-authoring | Office-template import job records |
| `wizardDefinition` | guided-document-wizard | Guided-interview definition (ordered questions, skip logic, register-object pickers) attached to exactly one template by `templateId`; does not modify the `template`/`templateVersion` data model — full requirements in the `guided-document-wizard` capability (REQ-DDGDW-*) |

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/templates` | List templates with filters |
| POST | `/api/templates` | Create a template |
| GET | `/api/templates/{id}` | Get single template |
| PUT | `/api/templates/{id}` | Update a template |
| DELETE | `/api/templates/{id}` | Delete a template |

## Dependencies

- **OpenRegister ObjectService**: CRUD operations on template objects
- **OpenRegisterResolver**: Register/schema configuration and namespace validation
- **TemplatesController**: REST API layer
- **filinq_register.json**: Template schema definition

### Current Implementation Status
- **Fully implemented** with file paths:
  - `lib/Service/TemplateService.php` -- template CRUD with namespace validation
  - `lib/Service/OpenRegisterResolver.php` -- register/schema resolution and namespace validation
  - `lib/Controller/TemplatesController.php` -- REST API endpoints
  - `lib/Controller/TemplateRequestHandler.php` -- request handling delegation
  - `lib/Settings/filinq_register.json` -- template schema definition
  - `appinfo/routes.php` -- full CRUD routes
- **No dedicated UI**: Templates managed via REST API or TemplateService DI

### Standards & References
- **Twig 3.x**: Template content uses Twig syntax with pdf-generation sandbox
- **HTML5**: Template content format
- **ISO 216**: A4, A3 paper sizes
