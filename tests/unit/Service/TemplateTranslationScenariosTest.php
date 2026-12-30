<?php

/**
 * Scenario tests for register-i18n: template metadata translation.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Middleware\LanguageNegotiationMiddleware;
use OCA\Filinq\Service\TemplateLanguageService;
use OCA\OpenRegister\Service\LanguageService;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the register-i18n scenarios for template title, description, field
 * label and help text through the language service the listing and detail
 * endpoints use, and the default-language rule of the negotiation middleware.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
#[CoversClass(TemplateLanguageService::class)]
#[CoversClass(LanguageNegotiationMiddleware::class)]
final class TemplateTranslationScenariosTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var TemplateLanguageService
	 */
	private TemplateLanguageService $service;

	/**
	 * Set up the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = new TemplateLanguageService(config: $this->createMock(IConfig::class));

	}//end setUp()

	/**
	 * A stored Dutch and English title is served per viewer language.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-template-title-in-dutch-and-english
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-english-as-secondary-language
	 */
	public function testTemplateTitleIsServedInTheViewersLanguage(): void {
		$title = [
			'nl' => 'Beschikking omgevingsvergunning',
			'en' => 'Environmental permit decision',
		];

		$dutch = $this->service->resolveFieldValue($title, 'nl');
		$english = $this->service->resolveFieldValue($title, 'en');

		self::assertSame('Beschikking omgevingsvergunning', $dutch['value']);
		self::assertFalse($dutch['fallback']);
		self::assertSame('Environmental permit decision', $english['value']);
		self::assertSame('en', $english['language']);
		self::assertFalse($english['fallback']);

	}//end testTemplateTitleIsServedInTheViewersLanguage()

	/**
	 * An English description shows for an English viewer, the Dutch one stays for Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-template-description-translation
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-english-as-secondary-language
	 */
	public function testTemplateDescriptionShowsTheEnglishTranslation(): void {
		$description = [
			'nl' => 'Brief voor een besluit op een aanvraag',
			'en' => 'Letter for a decision on an application',
		];

		$english = $this->service->resolveFieldValue($description, 'en');

		self::assertSame('Letter for a decision on an application', $english['value']);
		self::assertSame('en', $english['language']);
		self::assertSame(
			'Brief voor een besluit op een aanvraag',
			$this->service->resolveFieldValue($description, 'nl')['value']
		);

	}//end testTemplateDescriptionShowsTheEnglishTranslation()

	/**
	 * A placeholder field label resolves to its English translation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-field-label-translation
	 */
	public function testFieldLabelShowsTheEnglishTranslation(): void {
		$field = ['label' => ['nl' => 'Naam aanvrager', 'en' => 'Applicant name']];

		$label = $this->service->resolveFieldValue($field['label'], 'en');

		self::assertSame('Applicant name', $label['value']);
		self::assertSame(['nl', 'en'], $this->service->getAvailableLanguages($field['label']));

	}//end testFieldLabelShowsTheEnglishTranslation()

	/**
	 * Field help text resolves to the translated text, falling back to Dutch where none exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-help-text-translation
	 */
	public function testHelpTextShowsTheTranslatedText(): void {
		$helpText = ['nl' => 'Vul de volledige naam in', 'en' => 'Enter the full name'];

		self::assertSame('Enter the full name', $this->service->resolveFieldValue($helpText, 'en')['value']);

		$dutchOnly = $this->service->resolveFieldValue(['nl' => 'Vul de volledige naam in'], 'en');
		self::assertSame('Vul de volledige naam in', $dutchOnly['value']);
		self::assertTrue($dutchOnly['fallback']);

	}//end testHelpTextShowsTheTranslatedText()

	/**
	 * A listing with mixed translations returns every item, three in English and two flagged as Dutch fallback.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-listing-endpoint-language-filtering
	 */
	public function testListingResolvesEveryTemplateWithFallbackFlags(): void {
		$templates = [];
		for ($i = 1; $i <= 5; $i++) {
			$templates[] = ($i <= 3) ? ['nl' => "Sjabloon $i", 'en' => "Template $i"] : ['nl' => "Sjabloon $i"];
		}

		$resolved = array_map(
			fn (array $title): array => $this->service->resolveFieldValue($title, 'en'),
			$templates
		);

		self::assertCount(5, $resolved);
		self::assertSame(['Template 1', 'Template 2', 'Template 3'], array_column(array_slice($resolved, 0, 3), 'value'));
		self::assertSame([false, false, false], array_column(array_slice($resolved, 0, 3), 'fallback'));
		self::assertSame(['Sjabloon 4', 'Sjabloon 5'], array_column(array_slice($resolved, 3), 'value'));
		self::assertSame([true, true], array_column(array_slice($resolved, 3), 'fallback'));
		self::assertSame(['nl', 'nl'], array_column(array_slice($resolved, 3), 'language'));

	}//end testListingResolvesEveryTemplateWithFallbackFlags()

	/**
	 * A request without any language preference is served in Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-no-accept-language-header
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-dutch-as-primary-language
	 */
	public function testRequestWithoutLanguagePreferenceDefaultsToDutch(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('');
		$request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => $default
		);
		$request->method('getMethod')->willReturn('GET');

		$languageService = new LanguageService();
		$middleware = new LanguageNegotiationMiddleware(
			request: $request,
			languageService: $languageService,
			logger: $this->createMock(LoggerInterface::class)
		);

		$middleware->beforeController(controller: null, methodName: 'index');

		self::assertSame('nl', $languageService->getPreferredLanguage());
		self::assertSame('nl', $this->service->resolveUserLanguage(null));

	}//end testRequestWithoutLanguagePreferenceDefaultsToDutch()
}//end class
