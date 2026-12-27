<?php

/**
 * Dutch and English UI strings through Nextcloud l10n
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\L10n
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\L10n;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped catalogues the way Nextcloud serves them: the source
 * catalogue per language and the browser file that registers it.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\L10n
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class LocaleCatalogueScenariosTest extends TestCase {

	/**
	 * The translations of one source catalogue.
	 *
	 * @param string $language The language code.
	 *
	 * @return array<string, string|array<int, string>> Key to value.
	 */
	private static function catalogue(string $language): array {
		$decoded = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/' . $language . '.json'), true);
		self::assertIsArray($decoded, 'l10n/source/' . $language . '.json does not decode');

		return $decoded['translations'];
	}//end catalogue()

	/**
	 * Whether a catalogue value is a real answer: a non-empty string, or plural forms that all are.
	 *
	 * @param mixed $value The catalogue value.
	 *
	 * @return bool Whether it is filled.
	 */
	private static function filled(mixed $value): bool {
		if (is_array($value) === true) {
			return ($value !== [] && count(array_filter($value, static fn (mixed $form): bool => trim((string)$form) === '')) === 0);
		}

		return trim((string)$value) !== '';
	}//end filled()

	/**
	 * The browser catalogue registers its strings for this app with Nextcloud l10n.
	 *
	 * @param string $language The language code.
	 *
	 * @return void
	 */
	private static function assertRegisteredWithNextcloud(string $language): void {
		$browser = (string)file_get_contents(__DIR__ . '/../../../l10n/' . $language . '.js');
		self::assertMatchesRegularExpression('/OC\.L10N\.register\(\s*"filinq"/', $browser, 'l10n/' . $language . '.js must register the filinq catalogue');

	}//end assertRegisteredWithNextcloud()

	/**
	 * Every UI string has a Dutch value, served through Nextcloud l10n.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-dutch-as-primary-language
	 */
	public function testEveryUiStringIsAvailableInDutch(): void {
		$english = self::catalogue('en');
		$dutch = self::catalogue('nl');
		self::assertGreaterThan(100, count($english));

		$missing = [];
		foreach (array_keys($english) as $key) {
			if (array_key_exists($key, $dutch) === false || self::filled($dutch[$key]) === false) {
				$missing[] = $key;
			}
		}

		self::assertSame([], $missing, 'UI strings without a Dutch value');
		self::assertRegisteredWithNextcloud(language: 'nl');

	}//end testEveryUiStringIsAvailableInDutch()

	/**
	 * Every UI string has an English value, served through Nextcloud l10n.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-english-as-secondary-language
	 */
	public function testEveryUiStringIsAvailableInEnglish(): void {
		$english = self::catalogue('en');

		$empty = array_keys(array_filter($english, static fn (mixed $value): bool => self::filled($value) === false));

		self::assertSame([], $empty, 'UI strings without an English value');
		self::assertRegisteredWithNextcloud(language: 'en');

	}//end testEveryUiStringIsAvailableInEnglish()

}//end class
