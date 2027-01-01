<?php

/**
 * A generated document is a single-language artifact, not a translatable register object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The record of a generated document carries one value per property: the language is chosen
 * by the template it was generated from, and nothing on the record is stored once per language.
 */
#[CoversNothing]
class GeneratedDocumentSingleLanguageTest extends TestCase {

	/**
	 * The schemas of the register, by slug.
	 *
	 * @return array<string, array<string, mixed>> The schemas.
	 */
	private function schemas(): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);

		return $register['components']['schemas'];

	}//end schemas()

	/**
	 * No property of the generated document record is marked translatable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-generated-documents-are-not-translatable
	 */
	public function testAGeneratedDocumentHasNoTranslatableProperty(): void {
		$schemas = $this->schemas();
		$this->assertArrayHasKey(key: 'generatedDocument', array: $schemas);

		$translatable = [];
		foreach ($schemas['generatedDocument']['properties'] as $name => $property) {
			if (is_array($property) === true && ($property['translatable'] ?? false) === true) {
				$translatable[] = (string) $name;
			}
		}

		$this->assertSame(expected: [], actual: $translatable);

	}//end testAGeneratedDocumentHasNoTranslatableProperty()

	/**
	 * The template a document was generated from is translatable; its generated record is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-generated-documents-are-not-translatable
	 */
	public function testTheTemplateIsTranslatableButItsGeneratedRecordIsNot(): void {
		$schemas = $this->schemas();

		$this->assertTrue(condition: ($schemas['template']['properties']['name']['translatable'] ?? false) === true);
		$this->assertArrayNotHasKey(key: 'translatable', array: $schemas['generatedDocument']['properties']['templateName']);

	}//end testTheTemplateIsTranslatableButItsGeneratedRecordIsNot()
}//end class
