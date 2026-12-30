<?php

/**
 * The translatable surface of the register is the list in the register-i18n spec.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-req-i18n-05-translation-surface-definition-priority-must
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Fails when the register marks a property translatable that the spec does not name, or the reverse.
 */
class RegisterTranslatableSurfaceTest extends TestCase {

	/**
	 * What the register marks, schema by schema.
	 *
	 * @return array<string, list<string>> The properties, sorted.
	 */
	private function marked(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$marked   = [];
		foreach ($register['components']['schemas'] as $slug => $schema) {
			$names = [];
			foreach (($schema['properties'] ?? []) as $name => $property) {
				if (is_array($property) === true && ($property['translatable'] ?? false) === true) {
					$names[] = (string)$name;
				}
			}

			if ($names !== []) {
				sort($names);
				$marked[(string)$slug] = $names;
			}
		}

		ksort($marked);

		return $marked;
	}//end marked()

	/**
	 * What the spec lists: the bullets of the translatable surface, one schema per line.
	 *
	 * @return array<string, list<string>> The properties, sorted.
	 */
	private function listed(): array {
		$spec = (string)file_get_contents(__DIR__ . '/../../../openspec/specs/register-i18n/spec.md');
		$from = (int)strpos($spec, 'The translatable surface (');
		$to   = (int)strpos($spec, '#### Scenario: A new translatable property is noticed');
		$this->assertGreaterThan($from, $to, 'the spec states the translatable surface');

		$listed = [];
		foreach (explode("\n", substr($spec, $from, ($to - $from))) as $line) {
			if (preg_match('/^- `([A-Za-z]+)`: (.+)$/', $line, $match) === 1) {
				preg_match_all('/`([A-Za-z]+)`/', $match[2], $names);
				$names[1] === [] || sort($names[1]);
				$listed[$match[1]] = $names[1];
			}
		}

		ksort($listed);

		return $listed;
	}//end listed()

	/**
	 * The two lists are the same, schema for schema and property for property.
	 *
	 * @return void
	 */
	public function testTheSpecListsExactlyWhatTheRegisterMarks(): void {
		$this->assertSame($this->marked(), $this->listed());
	}//end testTheSpecListsExactlyWhatTheRegisterMarks()

	/**
	 * A consent record is stored once: nothing on it is translatable.
	 *
	 * @return void
	 */
	public function testAConsentRecordHasNoTranslatableProperty(): void {
		$this->assertArrayNotHasKey('publicationConsent', $this->marked());
	}//end testAConsentRecordHasNoTranslatableProperty()
}//end class
