<?php

/**
 * Unit tests for the anonymizationLink schema
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A link for a document withheld in full has no anonymised copy, so the
 * register must not demand one.
 *
 * OpenRegister turns a property-level `"required": true` into a NOT NULL
 * column of the schema's table. With that flag on `anonymizedFileId`, the
 * document-scope commit (ScopeDecisionStore::withhold, POST
 * /api/anonymization/scope/{fileId}/commit with scope=document) answered 500
 * on PostgreSQL: the withheld link, which deliberately carries no copy, could
 * not be written.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class AnonymizationLinkSchemaTest extends TestCase {

	/**
	 * The anonymizationLink schema of the register.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
		$parsed = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$this->assertIsArray($parsed);

		return $parsed['components']['schemas']['anonymizationLink'];

	}//end schema()

	/**
	 * The link is listed on the filinq register and declares seven years of
	 * retention, so OpenRegister's archival job can pick it up.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-register/spec.md
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-schema-present-in-document-register-after-version-bump
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-anonymizationlink-archival-after-7-years
	 */
	public function testTheLinkIsOnTheRegisterWithSevenYearsOfRetention(): void {
		$parsed = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);

		$this->assertContains('anonymizationLink', $parsed['components']['registers']['filinq']['schemas']);

		$archival = $this->schema()['configuration']['x-openregister-archival'] ?? $this->schema()['x-openregister-archival'] ?? [];
		$this->assertSame('P7Y', $archival['retention']['default']);
		$this->assertSame('destroy', $archival['action']);

	}//end testTheLinkIsOnTheRegisterWithSevenYearsOfRetention()

	/**
	 * The copy's file id may be absent: a withheld document has none.
	 *
	 * @return void
	 */
	public function testAnonymizedFileIdIsNotRequired(): void {
		$schema = $this->schema();

		$this->assertNotContains('anonymizedFileId', $schema['required'] ?? []);
		$this->assertNotTrue($schema['properties']['anonymizedFileId']['required'] ?? false);

	}//end testAnonymizedFileIdIsNotRequired()

	/**
	 * The link still declares the withheld outcome it is written for, and keys on the source.
	 *
	 * @return void
	 */
	public function testWithheldOutcomeIsDeclared(): void {
		$schema = $this->schema();

		$this->assertContains('sourceFileId', $schema['required']);
		$this->assertArrayHasKey('withheld', $schema['properties']);
		$this->assertContains('withheld', $schema['properties']['status']['enum']);

	}//end testWithheldOutcomeIsDeclared()
}//end class
