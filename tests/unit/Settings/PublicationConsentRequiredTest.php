<?php

/**
 * What the register declares as required on a publication consent.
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
 * @spec none, schema fix (ConductionNL/filinq#3184)
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The publicationConsent schema names its three status fields in `required`, the place OpenRegister reads.
 */
class PublicationConsentRequiredTest extends TestCase {

	private const STATUS_FIELDS = ['notificationStatus', 'consentStatus', 'publicationDecision'];

	/**
	 * The publicationConsent schema of a settings file.
	 *
	 * @param string $file The file under lib/Settings.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(string $file): array {
		$parsed = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/' . $file), true);
		$this->assertIsArray($parsed);

		return $parsed['components']['schemas']['publicationConsent'];

	}//end schema()

	/**
	 * The files that define the schema.
	 *
	 * @return array<string, array{string}>
	 */
	public static function files(): array {
		return [
			'register' => ['filinq_register.json'],
			'mock register' => ['filinq_mock_register.json'],
		];

	}//end files()

	/**
	 * The three fields are in the schema's required array and no property carries the flag.
	 *
	 * @param string $file The file under lib/Settings.
	 *
	 * @return void
	 */
	#[DataProvider('files')]
	public function testTheThreeFieldsAreRequiredWhereOpenRegisterReadsIt(string $file): void {
		$schema = $this->schema($file);

		foreach (self::STATUS_FIELDS as $field) {
			$this->assertContains($field, $schema['required'], $field . ' must be in the required array');
		}

		foreach ($schema['properties'] as $name => $property) {
			$this->assertNotTrue($property['required'] ?? false, $name . ' carries a per-property required flag that OpenRegister ignores');
		}

	}//end testTheThreeFieldsAreRequiredWhereOpenRegisterReadsIt()

	/**
	 * Each field defaults to pending, so a save without them still works.
	 *
	 * @param string $file The file under lib/Settings.
	 *
	 * @return void
	 */
	#[DataProvider('files')]
	public function testASaveWithoutThemFallsBackToPending(string $file): void {
		$properties = $this->schema($file)['properties'];

		foreach (self::STATUS_FIELDS as $field) {
			$this->assertSame('pending', $properties[$field]['default'], $field . ' must default to pending');
		}

	}//end testASaveWithoutThemFallsBackToPending()

	/**
	 * An empty value is not a member of any field's enum, so it is refused.
	 *
	 * @param string $file The file under lib/Settings.
	 *
	 * @return void
	 */
	#[DataProvider('files')]
	public function testAnEmptyValueIsNotAllowed(string $file): void {
		$properties = $this->schema($file)['properties'];

		foreach (self::STATUS_FIELDS as $field) {
			$this->assertNotContains('', $properties[$field]['enum'], $field . ' must not accept an empty value');
			$this->assertNotContains(null, $properties[$field]['enum'], $field . ' must not accept null');
		}

	}//end testAnEmptyValueIsNotAllowed()
}//end class
