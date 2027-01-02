---
status: done
---

# register-i18n Specification

## Purpose
Enables multi-language content for Filinq-specific register fields using OpenRegister's `translatable` flag, so template titles, descriptions, field labels, and help text can be stored and displayed in the viewing user's language. Generated documents are explicitly single-language artifacts, not translatable register objects. This lets Filinq present its templates and forms in Dutch or English while keeping each produced document in one language.
## Requirements
### Requirement: REQ-I18N-01 Language-Tagged Fields (Priority: Must)

Filinq-specific fields MUST support multi-language content via OpenRegister's `translatable` flag.

#### Scenario: Template title in Dutch and English
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testTemplateTitleIsServedInTheViewersLanguage (phpunit) — language resolution is a service rule with no rendered surface; the test asserts a stored nl and en title is served per viewer language with no fallback flag -->
- GIVEN a template with title "Beschikking omgevingsvergunning"
- AND a Dutch and English translation are stored
- WHEN a Dutch user views the template
- THEN the Dutch title is displayed
- AND an English user sees "Environmental permit decision"

#### Scenario: Template description translation
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testTemplateDescriptionShowsTheEnglishTranslation (phpunit) — language resolution is a service rule with no rendered surface; the test asserts an English viewer gets the English description and a Dutch viewer the Dutch one -->
- GIVEN a template with a Dutch description
- AND an English translation exists
- WHEN the user's language is English
- THEN the English description is shown

#### Scenario: Field label translation
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testFieldLabelShowsTheEnglishTranslation (phpunit) — language resolution is a service rule with no rendered surface; the test asserts the field label resolves to Applicant name for an English viewer and both languages are listed -->
- GIVEN a template with placeholder field label "Naam aanvrager"
- AND English translation "Applicant name" exists
- WHEN the user fills in the template in English
- THEN the field label shows "Applicant name"

#### Scenario: Help text translation
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testHelpTextShowsTheTranslatedText (phpunit) — language resolution is a service rule with no rendered surface; the test asserts the help text resolves to the English text, and to the Dutch text with the fallback flag set when no translation exists -->
- GIVEN a template field with helpText "Vul de volledige naam in"
- AND English translation "Enter the full name" exists
- WHEN the user views the field help text
- THEN the translated help text is shown

#### Scenario: Generated documents are NOT translatable
- GIVEN a template exists in Dutch and English
- WHEN a document is generated from the Dutch version
- THEN the output document is in Dutch only
- AND it is a single-language artifact, not a translatable register object
<!-- @e2e exclude covered by tests/unit/Settings/GeneratedDocumentSingleLanguageTest.php::testAGeneratedDocumentHasNoTranslatableProperty and ::testTheTemplateIsTranslatableButItsGeneratedRecordIsNot (phpunit) — a register-file rule with no rendered surface; the tests assert no property of the generatedDocument record is marked translatable while the template's name is, and go red when one is -->

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| I18N-001 | Template `title` supports multi-language content | MUST | Planned |
| I18N-002 | Template `description` supports multi-language content | MUST | Planned |
| I18N-003 | Template field `label` supports multi-language content | MUST | Planned |
| I18N-004 | Template field `helpText` supports multi-language content | MUST | Planned |
| I18N-005 | Generated documents are single-language artifacts (NOT translatable) | MUST | Planned |

### Requirement: REQ-I18N-02 Language Fallback Chain (Priority: Must)

The system MUST follow Nextcloud user language preference with a defined fallback chain.

#### Scenario: User language available

<!-- @e2e exclude covered by tests/unit/Service/TemplateLanguageServiceTest.php::testResolveUserLanguageWithSupportedLanguage + tests/unit/Service/TemplateLanguageServiceTest.php::testResolveFieldValueReturnsPreferredLanguage (phpunit) — language resolution is a service rule; the tests assert a user whose language is en resolves to en and that a field with an English translation returns it in en without a fallback flag -->
- GIVEN a user with language preference "en"
- AND the template has an English translation
- WHEN the template is displayed
- THEN the English version is shown

#### Scenario: User language not available, fallback to nl

<!-- @e2e exclude covered by tests/unit/Service/TemplateLanguageServiceTest.php::testResolveFieldValueFallsBackToNl + tests/unit/Service/TemplateLanguageServiceTest.php::testResolveUserLanguageWithUnsupportedLanguageFallsBack (phpunit) — language resolution is a service rule; the tests assert a German preference over a nl and en field returns the Dutch value with language nl and the fallback flag set that the UI shows as the indicator -->
- GIVEN a user with language preference "de" (German)
- AND the template has no German translation but has Dutch
- WHEN the template is displayed
- THEN the Dutch version is shown (fallback: nl)
- AND a fallback indicator is displayed

#### Scenario: Full fallback chain

<!-- @e2e exclude covered by tests/unit/Service/TemplateLanguageServiceTest.php::testResolveFieldValueFallsBackToFirstAvailable (phpunit) — language resolution is a service rule; the test asserts a French preference over a field with only Spanish returns the Spanish value with language es and the fallback flag set that the UI shows as the displayed-language indicator -->
- GIVEN a user with language preference "fr"
- AND the template has no French, Dutch, or English translations
- AND the only available translation is Spanish
- WHEN the template is displayed
- THEN the Spanish version is shown (first available)
- AND a fallback indicator shows the displayed language

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| I18N-010 | Follow Nextcloud user language preference | MUST | Planned |
| I18N-011 | Fallback chain: user language -> app default -> nl -> en -> first available | MUST | Planned |
| I18N-012 | Display fallback indicator when showing non-preferred language | MUST | Planned |

### Requirement: REQ-I18N-03 Frontend Language Switching (Priority: Must)

Users MUST be able to switch between available translations on detail pages without page reload.

#### Scenario: Language selector on detail page
- GIVEN a template with Dutch and English translations
- WHEN the user opens the template detail page
- THEN a language selector dropdown appears
- AND Dutch and English are listed as options

#### Scenario: Switch language without reload
- GIVEN a template detail page is open in Dutch
- WHEN the user selects English from the language selector
- THEN the template content updates to English immediately
- AND no page reload occurs

#### Scenario: Language selection persists across navigation
- GIVEN the user selects English on a template detail page
- WHEN they navigate to another template
- THEN the English language selection is preserved
- AND the new template is shown in English (if available)
- @e2e exclude covered by tests/vitest/templateStore.spec.js::keeps the chosen language when the next template is opened (vitest): the store keeps the chosen language while another template is fetched and asks for it with an Accept-Language header that puts English first, so the next template comes back in English when the register has it

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| I18N-020 | Language selector on detail pages when translations exist | MUST | Planned |
| I18N-021 | Preserve language selection across navigation | MUST | Planned |
| I18N-022 | Language switching without page reload | MUST | Planned |

### Requirement: REQ-I18N-04 API Language Support (Priority: Must)

API responses MUST respect language preferences via headers and query parameters.

#### Scenario: Accept-Language header

<!-- @e2e exclude covered by tests/unit/Middleware/LanguageNegotiationMiddlewareTest.php::testAcceptLanguageHeaderResolvesWhenNoQueryOverride + tests/unit/Middleware/LanguageNegotiationMiddlewareTest.php::testAfterControllerAddsContentLanguageHeader (phpunit) — negotiation is a middleware rule with no rendered surface; the tests assert the Accept-Language header selects the language with the accepted list kept, and that the response carries a Content-Language header for the language served -->
- GIVEN an API request with `Accept-Language: en`
- WHEN GET /api/templates is called
- THEN template content is returned in English (if available)
- AND the response includes `Content-Language: en` header

#### Scenario: Query parameter override

<!-- @e2e exclude covered by tests/unit/Middleware/LanguageNegotiationMiddlewareTest.php::testQueryLangOverridesAcceptLanguage + tests/unit/Middleware/LanguageNegotiationMiddlewareTest.php::testLanguageQueryParameterAliasResolves (phpunit) — negotiation is a middleware rule with no rendered surface; the tests assert a language query parameter wins over the Accept-Language header and is recorded as the query source (the parameter is _lang, with language as an alias) -->
- GIVEN an API request with `Accept-Language: nl` and `?lang=en`
- WHEN the API processes the request
- THEN the `?lang=en` parameter takes precedence
- AND English content is returned

#### Scenario: Listing endpoint language filtering
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testListingResolvesEveryTemplateWithFallbackFlags (phpunit) — language resolution is a service rule with no rendered surface; the test asserts five templates all come back, three in English and two in Dutch with the fallback flag -->
- GIVEN 5 templates with Dutch content and 3 with English translations
- WHEN GET /api/templates?lang=en is called
- THEN all 5 templates are returned
- AND 3 show English content, 2 fall back to Dutch with fallback indicator

#### Scenario: No Accept-Language header
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testRequestWithoutLanguagePreferenceDefaultsToDutch (phpunit) — language resolution is a service rule with no rendered surface; the test asserts a request with no header and no query parameter resolves to nl -->
- GIVEN an API request with no language preference
- WHEN the request is processed
- THEN the default language (nl) is used

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| I18N-030 | Accept `Accept-Language` header on API requests | MUST | Planned |
| I18N-031 | Include `Content-Language` header in API responses | MUST | Planned |
| I18N-032 | `?lang=` query parameter overrides Accept-Language | MUST | Planned |
| I18N-033 | Listing endpoints return content in requested language with fallback | MUST | Planned |

### Requirement: REQ-I18N-05 Translation Surface Definition (Priority: Must)

Filinq MUST have a well-defined translation surface, listed once in this spec and matching the register.

#### Scenario: The translatable surface is stated once
<!-- @e2e exclude covered by tests/unit/Settings/RegisterTranslatableSurfaceTest.php (phpunit) - the surface is a property of the register file, not a screen; the test fails when the register marks a property the list below does not name, or the list names one the register does not mark -->
- GIVEN the register marks properties `translatable`
- WHEN this spec is read
- THEN it lists exactly the schemas and properties the register marks, in the list below
- AND a consent record (`publicationConsent`) marks none: it is what one person stated, so it is stored once
- AND `filinq` register report data is NOT translatable

The translatable surface (the register is the intent; `template.content` is translatable too, while a
generated document stays a single-language artifact):

- `base`: `name`, `description`
- `batchCorrespondenceJob`: `templateName`
- `correspondence`: `templateName`
- `customDictionary`: `label`, `description`
- `customDictionaryTerm`: `label`
- `documentFinalityRule`: `reasonTemplate`
- `documentRelease`: `documentName`
- `documentVersion`: `documentName`, `finalReason`, `unfrozenReason`
- `dossier`: `name`, `description`
- `huisstijl`: `name`
- `intakeDefaultRule`: `name`
- `intakeDocument`: `subject`, `rejectReason`, `detachReason`
- `pageLayout`: `name`, `header`, `footer`, `firstPageHeader`, `firstPageFooter`
- `periodicDocument`: `name`
- `prohibitionOverrideAudit`: `reason`
- `publicationProhibition`: `primaryName`, `reason`, `notes`
- `signerRecord`: `displayName`, `declineReason`
- `signingRequest`: `documentName`
- `signingSession`: `documentName`
- `template`: `name`, `description`, `content`, `category`
- `templateVersion`: `name`, `description`, `changelog`
- `uploadPolicy`: `name`

#### Scenario: A new translatable property is noticed
<!-- @e2e exclude covered by tests/unit/Settings/RegisterTranslatableSurfaceTest.php (phpunit) - a register-file rule with no rendered surface -->
- GIVEN a property gains `translatable: true`
- WHEN the unit tests run
- THEN a test fails until the list above names it

#### Scenario: Template content language variants
- GIVEN a template needs to generate documents in Dutch and English
- WHEN multi-language support is implemented
- THEN two separate templates are created (one per language)
- AND each template has its own content in the target language
- AND the template metadata (title, description) is translated via i18n

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| I18N-040 | The translatable surface is the list above, and the register matches it exactly | MUST | Planned |
| I18N-041 | Template content (HTML/Twig) NOT translatable via register-i18n | MUST | Planned |
| I18N-042 | Consent records and report data NOT translatable | MUST | Planned |

### Requirement: REQ-I18N-06 Minimum Language Support (Priority: Must)

All apps MUST support Dutch and English as minimum languages.

#### Scenario: Dutch as primary language
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testRequestWithoutLanguagePreferenceDefaultsToDutch and tests/unit/L10n/LocaleCatalogueScenariosTest.php::testEveryUiStringIsAvailableInDutch (phpunit) — the default language and the shipped catalogue are rules and files, not a screen; the first asserts a request without a preference is served in Dutch, the second that every UI string has a non-empty Dutch value and l10n/nl.js registers it with Nextcloud l10n, and goes red when a Dutch value is blanked -->
- GIVEN Filinq is deployed in a Dutch municipality
- WHEN all templates are created
- THEN Dutch is the primary language for all content
- AND all UI strings are available in Dutch via Nextcloud l10n

#### Scenario: English as secondary language
<!-- @e2e exclude covered by tests/unit/Service/TemplateTranslationScenariosTest.php::testTemplateTitleIsServedInTheViewersLanguage, ::testTemplateDescriptionShowsTheEnglishTranslation and tests/unit/L10n/LocaleCatalogueScenariosTest.php::testEveryUiStringIsAvailableInEnglish (phpunit) — the first two assert an English viewer gets the English template title and description, the third that every UI string has an English value and l10n/en.js registers the catalogue with Nextcloud l10n -->
- GIVEN an English-speaking user accesses Filinq
- WHEN template metadata is displayed
- THEN English translations are available for template titles and descriptions
- AND UI strings are available in English via Nextcloud l10n

#### Scenario: Distinction between register-i18n and l10n
- GIVEN Filinq uses both Nextcloud l10n and register-i18n
- WHEN the systems are compared
- THEN l10n handles UI strings (buttons, labels, error messages) via gettext
- AND register-i18n handles register object content (template titles, descriptions) via OpenRegister
<!-- @e2e exclude covered by tests/unit/Settings/RegisterTranslatableSurfaceTest.php::testTheSpecListsExactlyWhatTheRegisterMarks (register-i18n side: content is the register's translatable properties) and tests/unit/L10n/LocaleCatalogueScenariosTest.php::testEveryUiStringIsAvailableInDutch (l10n side: UI strings are the gettext catalogues) (phpunit) — a comparison of two mechanisms with no rendered surface; each mechanism is asserted by its own test -->

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| I18N-050 | Dutch (nl) as primary/default language | MUST | Planned |
| I18N-051 | English (en) as minimum secondary language | MUST | Planned |
| I18N-052 | Register-i18n is separate from Nextcloud l10n | MUST | Planned |

