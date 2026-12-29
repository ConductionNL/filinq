<?php

/**
 * Unit tests for the rule match types of the policy schemas.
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
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The register accepts exactly four rule match types on both policy schemas, so a regex rule is refused at the write.
 */
class PolicyMatchTypeSchemaTest extends TestCase {

	/**
	 * The match types a schema allows on its matchRules entries.
	 *
	 * @param string $schema The schema key.
	 *
	 * @return array<int, string>
	 */
	private function allowedTypes(string $schema): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$rules = $register['components']['schemas'][$schema]['properties']['matchRules'];

		$this->assertSame('array', $rules['type']);
		$this->assertSame(['type', 'value'], $rules['items']['required']);

		return $rules['items']['properties']['type']['enum'];
	}//end allowedTypes()

	/**
	 * Prohibitions and standing consents accept exact, normalized, bsn and kvk, and nothing else, regex included.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-unknown-match-types-are-rejected
	 */
	public function testOnlyTheFourDocumentedMatchTypesAreAllowed(): void {
		foreach (['publicationProhibition', 'publicationConsent'] as $schema) {
			$types = $this->allowedTypes($schema);
			$this->assertSame(['exact', 'normalized', 'bsn', 'kvk'], $types, $schema);
			$this->assertNotContains('regex', $types, $schema);
		}
	}//end testOnlyTheFourDocumentedMatchTypesAreAllowed()

}//end class
