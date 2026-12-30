---
status: done
or_adoption_change: docudesk-adopt-or-abstractions
retrofit_extensions:
  - REQ-META-11
---

# Metadata Enrichment

## Purpose

@e2e exclude pure backend event-driven processing service — no dedicated UI surface; enrichment logic covered by PHPUnit unit tests

Provides automatic metadata enrichment for documents stored in OpenRegister. When documents are created or updated, Filinq detects language, extracts keywords, classifies topics, standardizes document types, and normalizes date fields. Enrichment outputs are declared as **`x-openregister-calculations`** annotations on the relevant schemas; the custom service is retained as the computation backend but MUST NOT write derived fields directly — OR's calculation engine invokes the service and stores the result. All processing is performed locally using heuristic algorithms — no external NLP services are required.

## OR Adoption decisions (from docudesk-adopt-or-abstractions)

- **Task 9** — Metadata enrichment is declared as a `x-openregister-calculations` annotation rather than a custom service that writes fields ad-hoc. Each enrichment output (language, keywords, documentType, topicCategory, dates) is a declared calculation whose expression calls the relevant `MetadataEnrichmentService` method. The service remains in filinq as the domain algorithm; OR's calculation engine dispatches it and persists the result.
- **Rationale** — This follows ADR-031 (schema-declarative business logic). The enrichment outputs are derived/virtual fields that fit `x-openregister-calculations` exactly. The service is NOT removed — it is the computation backend. Only the wiring changes: instead of the event listener writing `$object['language'] = $lang` directly, it declares `language` as a calculation and OR invokes the service.

The REQ-META-CAL requirement this decision produced is listed under Requirements below.

## Requirements

### Requirement: Enrichment Outputs as OR Calculations (REQ-META-CAL)

**Priority:** MUST (Phase 2 — gated on OR shipping ADR-031 calculation runtime)

Enrichment fields `language`, `keywords`, `documentType`, `topicCategory`, and normalised date fields SHALL be declared as `x-openregister-calculations` on the file-attachment schema (or the enriched object's schema). The `MetadataEnrichmentService` methods become calculation expressions.

#### Scenario: Language is a calculation

- **GIVEN** `x-openregister-calculations.language` is declared on the enriched object schema
- **WHEN** a new object is created
- **THEN** OR SHALL invoke `MetadataEnrichmentService::detectLanguage($object['text'])`
- **AND** the result SHALL be stored as `language` on the object
- **AND** the event listener SHALL NOT contain a `$object['language'] = ...` write

#### Scenario: Keyword extraction is a calculation

- **GIVEN** `x-openregister-calculations.keywords` is declared
- **WHEN** OR's calculation engine runs after object creation
- **THEN** `MetadataEnrichmentService::extractKeywords($object['text'])` SHALL be called
- **AND** the keywords array SHALL be stored by OR, not by the event listener directly

#### Scenario: Skip-if-populated preserved

- **GIVEN** an object already has `language: "nl"` set
- **WHEN** OR evaluates the `language` calculation
- **THEN** the calculation SHOULD be a no-op (OR calculation engine respects pre-populated fields)
- **AND** the existing value is preserved

#### Scenario: Feature toggle respected

- **GIVEN** `enable_language_detection` is `0` in admin settings
- **WHEN** OR's calculation engine would invoke the language calculation
- **THEN** the calculation expression SHALL call `IAppConfig::getValueBool('filinq', 'enable_language_detection', true)` before proceeding
- **AND** if disabled, the calculation returns `null` (no write)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-CAL-001 | `x-openregister-calculations` declared for: language, keywords, documentType, topicCategory, normalised dates | MUST | Implementing |
| META-CAL-002 | MetadataEnrichmentService methods called as calculation expressions, not ad-hoc event-listener writes | MUST | Apply-phase |
| META-CAL-003 | Feature toggles (`enable_*`) checked inside the calculation expression | MUST | Apply-phase |
| META-CAL-004 | Skip-if-populated logic preserved via OR calculation semantics | MUST | Apply-phase |

### Requirement: Language Detection (REQ-META-01)

**Priority:** MUST

Detect document language from text content using word frequency analysis for Dutch and English.

#### Scenario: Detect Dutch document

<!-- @e2e exclude covered by tests/unit/Service/LanguageClassifierTest.php::testDetectDutchLanguage (phpunit) — the test asserts a text full of Dutch function words is detected as "nl" -->
- GIVEN a document with text containing frequent Dutch words (de, het, een, en, van)
- AND Dutch word count exceeds 5 and is higher than English
- WHEN language detection runs
- THEN the language is detected as "nl"

#### Scenario: Detect English document

<!-- @e2e exclude covered by tests/unit/Service/LanguageClassifierTest.php::testDetectEnglishLanguage (phpunit) — the test asserts a text full of English function words is detected as "en" -->
- GIVEN a document with text containing frequent English words (the, be, to, of, and)
- AND English word count exceeds 5
- WHEN language detection runs
- THEN the language is detected as "en"

#### Scenario: Insufficient text for detection

<!-- @e2e exclude covered by tests/unit/Service/LanguageClassifierTest.php::testDetectNullForInsufficientText (phpunit) — the test asserts a two-word text returns null -->
- GIVEN a document with very short text (few words)
- AND neither Dutch nor English word counts exceed 5
- WHEN language detection runs
- THEN null is returned (language undetermined)

#### Scenario: Skip detection for pre-populated field
- GIVEN a document object already has a `language` field set to "nl"
- WHEN metadata enrichment runs
- THEN language detection is skipped
- AND the existing value is preserved
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/MetadataServiceTest.php::testEnhanceMetadataDoesNotOverrideExisting)

#### Scenario: Feature toggle disabled
- GIVEN `enable_language_detection` is set to "0" in admin settings
- WHEN an ObjectCreatedEvent fires
- THEN language detection is skipped entirely

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-001 | Detect document language from text content | MUST | Implemented |
| META-002 | Support Dutch (nl) using 10 common Dutch words | MUST | Implemented |
| META-003 | Support English (en) using 10 common English words | MUST | Implemented |
| META-004 | Require minimum threshold (>5 matches) before declaring language | MUST | Implemented |
| META-005 | Return null if language undetermined | MUST | Implemented |
| META-006 | Skip detection if object already has `language` populated | MUST | Implemented |
| META-007 | Toggle via admin settings (`enable_language_detection`) | MUST | Implemented |

### Requirement: Keyword Extraction (REQ-META-02)

**Priority:** MUST

Extract top keywords from document text using word frequency analysis with stop word filtering.

#### Scenario: Extract keywords from a legal document
- GIVEN a document about a contract with terms like "contract", "party", "obligation" appearing frequently
- WHEN keyword extraction runs
- THEN the top 10 most frequent non-stop words are returned
- AND common stop words (the, de, het, and, en, etc.) are filtered out
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/TextAnalysisServiceTest.php::testKeywordsOfALegalDocumentSkipStopWords and ::testExtractKeywordsRemovesStopWords)

#### Scenario: Keywords ranked by frequency
- GIVEN a document where "budget" appears 15 times and "plan" appears 8 times
- WHEN keywords are extracted
- THEN "budget" ranks higher than "plan" in the results
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/TextAnalysisServiceTest.php::testKeywordsAreRankedByFrequency)

#### Scenario: Maximum 10 keywords
- GIVEN a document with 50 unique non-stop words
- WHEN keywords are extracted
- THEN exactly 10 keywords are returned (the top 10 by frequency)
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/TextAnalysisServiceTest.php::testFiftyDistinctWordsGiveExactlyTenKeywords)

#### Scenario: Skip extraction for pre-populated field
- GIVEN a document object already has a `keywords` field with values
- WHEN metadata enrichment runs
- THEN keyword extraction is skipped
- AND the existing keywords are preserved
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/MetadataServiceTest.php::testExistingKeywordsAreNotExtractedAgain)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-010 | Extract top keywords from document text | MUST | Implemented |
| META-011 | Filter out Dutch and English stop words | MUST | Implemented |
| META-012 | Rank keywords by frequency (most frequent first) | MUST | Implemented |
| META-013 | Return maximum 10 keywords | MUST | Implemented |
| META-014 | Skip if `keywords` already populated | MUST | Implemented |
| META-015 | Toggle via admin settings (`enable_keyword_extraction`) | MUST | Implemented |

### Requirement: Topic Classification (REQ-META-03)

**Priority:** MUST

Classify documents into topic categories using keyword matching against predefined vocabularies.

#### Scenario: Classify a financial document

<!-- @e2e exclude covered by tests/unit/Service/LanguageClassifierTest.php::testClassifyFinancialTopic (phpunit) — the test asserts a text about invoice, payment and budget is classified as "financial" -->
- GIVEN a document containing words "invoice", "payment", "budget" frequently
- WHEN topic classification runs
- THEN the document is classified as "financial"

#### Scenario: Classify a legal document

<!-- @e2e exclude covered by tests/unit/Service/LanguageClassifierTest.php::testClassifyLegalTopic (phpunit) — the test asserts a text about contract, agreement, court and law is classified as "legal" -->
- GIVEN a document containing words "contract", "agreement", "law", "court"
- WHEN topic classification runs
- THEN the document is classified as "legal"

#### Scenario: No matching topic

<!-- @e2e exclude covered by tests/unit/Service/LanguageClassifierTest.php::testClassifyTopicReturnsNullForUnknown (phpunit) — the test asserts a text matching no topic vocabulary returns null -->
- GIVEN a document about gardening with no words matching any topic vocabulary
- WHEN topic classification runs
- THEN null is returned (no topic matches)

#### Scenario: Highest score wins
- GIVEN a document with 5 legal keywords and 3 financial keywords
- WHEN topic scores are calculated
- THEN "legal" wins because it has the highest score
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/LanguageClassifierTest.php::testTheHighestScoringTopicWins)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-020 | Classify documents into topic categories | MUST | Implemented |
| META-021 | Support topics: legal, financial, medical, technical | MUST | Implemented |
| META-022 | Classification uses keyword matching with predefined vocabularies | MUST | Implemented |
| META-023 | Return topic with highest score | MUST | Implemented |
| META-024 | Return null if no topic matches | MUST | Implemented |
| META-025 | Skip if `topic` already populated | MUST | Implemented |
| META-026 | Toggle via admin settings (`enable_topic_classification`) | MUST | Implemented |

### Requirement: Document Type Standardization (REQ-META-04)

**Priority:** MUST

Standardize document type strings to canonical categories by mapping file extensions and names.

#### Scenario: Standardize "docx" to "word"

<!-- @e2e exclude covered by tests/unit/Service/TextAnalysisServiceTest.php::testStandardizeDocumentTypeKnownTypes (phpunit) — the test asserts "docx" normalizes to "word" -->
- GIVEN a document with documentType "docx"
- WHEN type standardization runs
- THEN the type is normalized to "word"

#### Scenario: Map spreadsheet extensions
- GIVEN documents with types "xls", "xlsx", "excel"
- WHEN type standardization runs
- THEN all are normalized to "spreadsheet"
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/TextAnalysisServiceTest.php::testSpreadsheetExtensionsMapToSpreadsheet)

#### Scenario: Unknown type passed through

<!-- @e2e exclude covered by tests/unit/Service/TextAnalysisServiceTest.php::testStandardizeDocumentTypeUnknown (phpunit) — the test asserts an unmapped type comes back as given, trimmed -->
- GIVEN a document with documentType "custom_format"
- WHEN type standardization runs
- THEN "custom_format" is returned unchanged

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-030 | Standardize document type strings to canonical categories | MUST | Implemented |
| META-031 | Canonical types: pdf, word, spreadsheet, presentation, text, html, image | MUST | Implemented |
| META-032 | Map extensions: doc/docx -> word, xls/xlsx -> spreadsheet, ppt/pptx -> presentation | MUST | Implemented |
| META-033 | Unknown types passed through unchanged | MUST | Implemented |

### Requirement: Date Normalization (REQ-META-05)

**Priority:** MUST

Normalize date fields to ISO 8601 format across standard field names.

#### Scenario: Normalize created date
- GIVEN an object with `created: "March 15, 2024"`
- WHEN date normalization runs
- THEN the field is normalized to ISO 8601 format: "2024-03-15T00:00:00+00:00"
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testACreatedDateIsNormalizedToIso8601)

#### Scenario: Unparseable date skipped
- GIVEN an object with `date: "not a real date"`
- WHEN date normalization runs
- THEN the field is skipped gracefully (debug log, no exception)
- AND other date fields continue to be processed
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testAnUnparseableDateIsSkippedAndTheOthersStillProcessed)

#### Scenario: Multiple date fields normalized
- GIVEN an object with both `created` and `modified` fields
- WHEN date normalization runs
- THEN both fields are normalized independently
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testCreatedAndModifiedAreNormalizedIndependently)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-040 | Normalize date fields to ISO 8601 format | MUST | Implemented |
| META-041 | Normalize: created, modified, date, creationDate, modificationDate | MUST | Implemented |
| META-042 | Skip unparseable dates gracefully (log debug, no throw) | MUST | Implemented |

### Requirement: Event-Driven Enrichment (REQ-META-06)

**Priority:** MUST

Automatically enrich metadata when objects are created or updated in OpenRegister, with content change detection on updates.

#### Scenario: Auto-enrich on object creation
- GIVEN a document object is created in OpenRegister with text content
- AND all enrichment features are enabled
- WHEN ObjectCreatedEvent is dispatched
- THEN FilinqEventListener processes the event
- AND MetadataService enhances the metadata
- AND enriched fields are saved back to the object

#### Scenario: Re-enrich on content update
- GIVEN a document object exists in OpenRegister
- WHEN the `content` field is updated and ObjectUpdatedEvent fires
- THEN the event listener detects the content change
- AND metadata is re-enriched based on the new content

#### Scenario: Skip re-enrichment on non-content update
- GIVEN a document object exists
- WHEN a non-content field (e.g., status) is updated
- THEN the listener checks content fields: content, text, description, title
- AND finds no changes, so enrichment is skipped
- AND a debug log records the skip

#### Scenario: Object deletion logged
- GIVEN a document object is deleted from OpenRegister
- WHEN ObjectDeletedEvent fires
- THEN the deletion is logged
- AND no additional processing occurs

#### Scenario: All features disabled
- GIVEN all enrichment features are toggled off in admin settings
- WHEN an ObjectCreatedEvent fires
- THEN the listener checks settings and finds all features disabled
- AND no enrichment processing occurs

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-050 | Auto-enrich on ObjectCreatedEvent | MUST | Implemented |
| META-051 | Re-enrich on ObjectUpdatedEvent when content fields changed | MUST | Implemented |
| META-052 | Content change detection checks: content, text, description, title | MUST | Implemented |
| META-053 | Skip re-enrichment if no content fields changed | MUST | Implemented |
| META-054 | Log object deletion events without processing | MUST | Implemented |
| META-055 | Check admin settings before running enrichment | MUST | Implemented |
| META-056 | Save enriched metadata back to OpenRegister | MUST | Implemented |

### Requirement: API On-Demand Enrichment (REQ-META-07)

**Priority:** MUST

On-demand metadata enrichment via REST API for specific objects.

#### Scenario: Trigger enrichment for an object
- GIVEN a document object in OpenRegister with objectId, register, and schema
- WHEN POST /api/metadata/enrich is called with these identifiers
- THEN metadata is enhanced
- AND enriched fields are saved back to the object
- AND the response includes the list of enriched field names

#### Scenario: Enrichment with direct data
- GIVEN objectData is provided in the request body
- WHEN enrichment is triggered
- THEN the provided data is used directly (avoids extra lookup)

#### Scenario: No enrichment needed
- GIVEN an object with all metadata fields already populated
- WHEN enrichment is triggered
- THEN no fields are enriched
- AND a success message indicates nothing was needed

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-060 | On-demand enrichment via `POST /api/metadata/enrich` | MUST | Implemented |
| META-061 | Requires objectId, register, and schema in request | MUST | Implemented |
| META-062 | Optionally accepts objectData for direct enrichment | MUST | Implemented |
| META-063 | Returns enriched fields list and updated object data | MUST | Implemented |
| META-064 | Returns success if no enrichment needed | MUST | Implemented |

### Requirement: Duplicated ObjectService Resolution (REQ-META-08)

**Priority:** MUST

MetadataService has its own private getObjectService() duplicating the pattern found in other services.

#### Scenario: MetadataService resolves ObjectService
- GIVEN MetadataService needs to save enriched metadata
- WHEN it calls its private `getObjectService()`
- THEN the same `getInstalledApps()` + `container->get()` pattern is used
- AND this duplicates SettingsService::getObjectService() (public)

#### Scenario: Pattern exists in 3+ services
- GIVEN MetadataService, ConsentService, and ObjectionDeadlineChecker all have this pattern
- WHEN the code is inspected
- THEN identical code exists in each
- AND consolidation to SettingsService::getObjectService() is recommended

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-070 | MetadataService has private `getObjectService()` duplicating SettingsService | MUST | Implemented |
| META-071 | Same `getInstalledApps()` + `container->get()` pattern used | MUST | Implemented |

### Requirement: Event Listener Service Resolution (REQ-META-09)

**Priority:** MUST

The event listener resolves services via `\OC::$server->get()` at handle time rather than constructor DI to avoid circular dependencies.

#### Scenario: Lazy service resolution at handle time
- GIVEN FilinqEventListener has an empty constructor
- WHEN an event is dispatched
- THEN services are resolved via `\OC::$server->get()` inside handle()
- AND this avoids premature service resolution during app registration

#### Scenario: Error handling with nested try/catch
- GIVEN an exception occurs during event processing
- WHEN the outer catch block runs
- THEN it attempts to re-resolve the logger from `\OC::$server`
- AND if the logger resolution also fails, the error is silently swallowed

#### Scenario: Enrichment failures are non-fatal
- GIVEN metadata enrichment fails during event handling
- WHEN the exception is caught
- THEN the error is logged
- AND the event is considered "handled" (non-fatal)
- AND the system continues operating

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-072 | Event listener resolves services via `\OC::$server->get()` at handle time | MUST | Implemented |
| META-073 | Empty constructor avoids circular dependency | MUST | Implemented |
| META-074 | `\OC::$server` usage reduces testability (anti-pattern) | MUST | Bug |
| META-075 | ConsentService is NOT imported in the event listener | MUST | Verified |
| META-076 | Event handler errors caught and logged without propagating | MUST | Implemented |
| META-077 | Logger re-resolved during error handling; failures silently swallowed | MUST | Implemented |
| META-078 | Enrichment failures are non-fatal | MUST | Implemented |
| META-079 | Nested try/catch re-resolves logger for error scope safety | MUST | Implemented |

### Requirement: Text Content Extraction from Object Data (REQ-META-10)

**Priority:** MUST

MetadataService extracts text content from object data fields in a defined priority order for analysis.

#### Scenario: Extract from content field
- GIVEN an object with `content: "This is a legal contract..."`
- WHEN text extraction runs
- THEN the content field is used for analysis
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testExtractTextContentFromContentField)

#### Scenario: Fallback to text field
- GIVEN an object with no `content` field but `text: "Financial report..."`
- WHEN text extraction runs
- THEN the text field is used as fallback
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testExtractTextContentFromTextField)

#### Scenario: Fallback to description field
- GIVEN an object with no content or text but `description: "Medical document..."`
- WHEN text extraction runs
- THEN the description field is used as second fallback
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testExtractTextContentFromDescriptionField)

#### Scenario: No text content available
- GIVEN an object with no content, text, or description fields
- WHEN text extraction runs
- THEN an empty string is returned
- AND text-based enrichment (language, keywords, topic) is skipped
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/DocumentTextExtractorTest.php::testExtractTextContentReturnsEmptyForNoText and tests/unit/Service/MetadataServiceTest.php::testWithoutTextNoTextBasedEnrichmentRuns)

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| META-080 | Extract text from object fields in priority: content, text, description | MUST | Implemented |
| META-081 | Skip text-based enrichment when no text content available | MUST | Implemented |

### Requirement: Language and Topic Classifier Class Boundary (REQ-META-11)

Reverse-engineered from already-shipped code on 2026-05-24 via ghost change
`retrofit-2026-05-24-metadata-enrichment` (archived).

Filinq SHALL implement the language-detection and topic-classification algorithms in a dedicated `LanguageClassifier` service that owns the word-list vocabularies, the minimum-match threshold, and the scoring tiebreaker. Other services (`TextAnalysisService`, `MetadataService`) SHALL consume the classifier via dependency injection; they MUST NOT re-implement the vocabulary or scoring logic.

The class encapsulates three constants — `DUTCH_WORDS` (10 stop-ish high-frequency Dutch words), `ENGLISH_WORDS` (10 high-frequency English words), and `TOPIC_KEYWORDS` (4 topic categories with 6 keywords each: `legal`, `financial`, `medical`, `technical`). The detection helpers share a private `countWordOccurrences()` implementation that counts whitespace-padded `' word '` substrings (so word boundaries are required on both sides, matching what REQ-META-01 / REQ-META-03 already specify abstractly).

#### Scenario: Classifier owns the word lists

- **WHEN** REQ-META-01 / REQ-META-03 are implemented
- **THEN** the word vocabularies live in `LanguageClassifier` constants and are NOT redefined in `TextAnalysisService` or `MetadataService`
- **AND** `TextAnalysisService::detectLanguage()` / `::classifyTopic()` forward to the injected `LanguageClassifier`
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/LanguageClassifierTest.php::testTheClassifierOwnsTheWordLists, tests/unit/Service/TextAnalysisServiceTest.php::testDetectLanguageDelegatesToClassifier and ::testClassifyTopicDelegatesToClassifier)

#### Scenario: Language detection threshold

- **WHEN** `LanguageClassifier::detectLanguage(text)` is called
- **THEN** it lowercases the text, computes Dutch and English match counts via `countWordOccurrences`, and returns `"nl"` when `dutchCount > englishCount AND dutchCount > 5`
- **AND** otherwise returns `"en"` when `englishCount > 5`
- **AND** otherwise returns `null`
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/LanguageClassifierTest.php::testTheLanguageThresholdIsMoreThanFiveMatches and ::testDutchHasToBeatEnglishToWin)

#### Scenario: Topic classification scoring

- **WHEN** `LanguageClassifier::classifyTopic(text)` is called
- **THEN** for each of the four topics it computes the keyword-match count via `countWordOccurrences`
- **AND** returns the topic with the highest non-zero score (`array_search` on the max score)
- **AND** returns `null` if the highest score is `0`
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/LanguageClassifierTest.php::testTheHighestScoringTopicWins, ::testATieGoesToTheFirstTopic and ::testClassifyTopicReturnsNullForUnknown)

#### Scenario: Word-occurrence helper requires word boundaries

- **WHEN** `countWordOccurrences(text, words)` is called
- **THEN** for each target word it sums `substr_count(text, " word ")` — i.e. the word must be padded by spaces on both sides
- **AND** the running total across the list is returned
- **AND** a substring match inside a longer word (e.g. `"the"` inside `"theater"`) is NOT counted
- @e2e exclude backend enrichment logic with no screen of its own; covered by PHPUnit (tests/unit/Service/LanguageClassifierTest.php::testAWordCountsOnlyBetweenSpaces and tests/unit/Service/TextAnalysisServiceTest.php::testCountWordOccurrences)

#### Notes

- The class is stateless and has no constructor dependencies; it can be resolved either via DI or instantiated directly (used as a unit-test seam).
- `TextAnalysisService` still defines its own public `countWordOccurrences()` with byte-identical logic — that is a residual duplicate not yet consolidated. TODO: remove `TextAnalysisService::countWordOccurrences()` once no external caller relies on it (the coverage scan flagged `LanguageClassifier::countWordOccurrences` as the duplicate, but at HEAD the situation has inverted — the classifier owns the logic, the analyzer is the leftover).
- The 5-match threshold and the 10-keyword vocabularies are constants, not config — by design (REQ-META-04 calibration). Changing them requires a code change + spec revision.
- `countWordOccurrences()` is byte-naive — non-ASCII whitespace (NBSP, tabs) is not treated as a boundary. Real-world Filinq text is whitespace-normalised earlier in the pipeline; if that ever changes, detection accuracy will drop.

### Requirement: Classification extends enrichment as suggestions, not field writes (REQ-DDIAC-006)

The enrichment pipeline MUST invoke inbound classification (REQ-DDIAC-001
and -002) after `MetadataService::enhanceMetadata()` on the same triggers,
gated by `enable_inbound_classification` like the other `enable_*`
toggles. Classification outputs MUST be persisted as `classificationResult`
suggestions and MUST NOT be written onto the enriched object's fields;
the existing direct-write enrichment fields MUST keep their
skip-if-populated semantics.

#### Scenario: Enrichment triggers classification without touching fields

- GIVEN classification enabled and a new inbound document object with text content
- WHEN the ObjectCreatedEvent enrichment runs
- THEN language/keywords/topic are enriched exactly as before
- AND a `classificationResult` suggestion exists for the document
- AND the object's `documentType` was not set by classification
- @e2e tests/e2e/spec-coverage/inbound-classification.spec.ts

#### Scenario: Topic classification is unchanged

- GIVEN a document containing legal-domain vocabulary
- WHEN enrichment runs with classification enabled
- THEN `LanguageClassifier::classifyTopic()` still classifies the topic per REQ-META-03
- AND the document-type suggestion is produced independently by `DocumentTypeClassifier`
- @e2e exclude regression guard on existing classifier boundary; covered by PHPUnit (tests/unit/Service/TextAnalysisServiceTest.php, DocumentTypeClassifierTest.php)

#### Scenario: Classification disabled leaves enrichment untouched

- GIVEN `enable_inbound_classification` off and all other enrichment toggles on
- WHEN enrichment runs
- THEN all existing enrichment outputs behave exactly as at HEAD and no suggestion record is created
- @e2e exclude toggle-isolation contract; covered by PHPUnit (tests/unit/Service/InboundClassificationServiceTest.php)

#### Scenario: The triggers and the classifier boundary
- GIVEN the enrichment pipeline
- WHEN an OpenRegister object event fires or `POST /api/metadata/enrich` is called
- THEN classification runs after `enhanceMetadata()`
- AND its vocabularies and scoring live in the stateless `DocumentTypeClassifier` consumed through dependency injection, while `LanguageClassifier`'s vocabularies, thresholds and REQ-META-03 topic scoring stay unchanged
- AND the direct-write fields (language, keywords, topic, documentType standardisation, dates) keep their skip-if-populated behaviour
- @e2e exclude pipeline wiring; covered by PHPUnit (tests/unit/Service/DocumentTypeClassifierTest.php::testLanguageClassifierIsUntouched, tests/unit/Service/InboundClassificationServiceTest.php::testNoSuggestionEverAutoApplies)

## Data Model

### Enrichment Output Fields

| Field | Type | Description |
|-------|------|-------------|
| language | string | ISO language code (nl, en, or null) |
| keywords | array[string] | Top 10 keywords by frequency |
| topic | string | Topic category (legal, financial, medical, technical) |
| documentType | string | Standardized document type |
| created, modified, etc. | string (ISO 8601) | Normalized date fields |

### Topic Vocabularies

| Topic | Keywords |
|-------|----------|
| legal | contract, agreement, law, legal, court, judge |
| financial | invoice, payment, budget, financial, account, money |
| medical | patient, diagnosis, treatment, medical, health, doctor |
| technical | system, software, technical, code, development, api |

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/metadata/enrich` | Trigger metadata enrichment for an object |

## Dependencies

- **OpenRegister ObjectService**: Find and save document objects
- **OpenRegister Events**: ObjectCreatedEvent, ObjectUpdatedEvent, ObjectDeletedEvent
- **SettingsService**: Feature toggle checking
- **TextAnalysisService**: Language detection, keyword extraction, topic classification
- **LanguageClassifier**: Word frequency-based language and topic analysis
- **DocumentTextExtractor**: Text extraction from object fields and date normalization

### Current Implementation Status
- **Fully implemented** with file paths:
  - `lib/Service/MetadataService.php` -- core enrichment orchestration
  - `lib/Service/TextAnalysisService.php` -- keyword extraction and type standardization
  - `lib/Service/LanguageClassifier.php` -- language detection and topic classification
  - `lib/Service/DocumentTextExtractor.php` -- text extraction and date normalization
  - `lib/Controller/MetadataController.php` -- REST API endpoint
  - `lib/EventListener/FilinqEventListener.php` -- event handling
  - `lib/EventListener/FilinqEventHandler.php` -- event dispatch logic
  - `lib/EventListener/EnrichmentRunner.php` -- enrichment execution

### Standards & References
- **ISO 639-1**: Language codes (nl, en)
- **Dublin Core (ISO 15836)**: Metadata fields align with Dublin Core
- **ISO 8601**: Date normalization format
- **DCAT-AP**: EU metadata requirements
- **OWMS**: Dutch government metadata standard
