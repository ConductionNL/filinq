<?php

/**
 * Architecture test: signing audit lives in OpenRegister's audit trail, and the
 * old audit schema is only kept readable (signing-audit-via-or).
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Architecture
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/signing-audit-via-or/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What the shipped register, the code and the deployment guide say about where
 * signing audit entries are written, kept and retained.
 *
 * @coversNothing
 */
class SigningAuditStorageTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);

	}//end root()

	/**
	 * A schema of the shipped register.
	 *
	 * @param string $name The schema name.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(string $name): array {
		$register = json_decode((string) file_get_contents(self::root() . '/lib/Settings/filinq_register.json'), true);

		return $register['components']['schemas'][$name];

	}//end schema()

	/**
	 * The signing request, its signers and the old audit rows keep their records ten years.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-or-retains-signing-audit-entries-for-at-least-10-years
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-signing-retention-is-machine-readable
	 */
	public function testTheSigningSchemasDeclareTenYearsOfRetention(): void {
		foreach (['signingRequest', 'signerRecord', 'signingAuditEntry'] as $name) {
			$this->assertSame(
				'P10Y',
				self::schema(name: $name)['x-openregister-archival']['retention']['default'] ?? null,
				$name . ' must declare a ten-year retention (Archiefwet 1995)'
			);
		}

	}//end testTheSigningSchemasDeclareTenYearsOfRetention()

	/**
	 * The deployment guide names the 3650-day minimum, Archiefwet 1995 and the deploy check.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-retention-configuration-documented
	 */
	public function testTheGuideDocumentsTheRetentionSetting(): void {
		$guide = (string) file_get_contents(self::root() . '/docs/features/digital-signing.md');

		$this->assertStringContainsString('at least 3650 days (10 years)', $guide);
		$this->assertStringContainsString('Archiefwet 1995', $guide);
		$this->assertStringContainsString('filinq:signing:retention-check', $guide);

	}//end testTheGuideDocumentsTheRetentionSetting()

	/**
	 * The old audit schema stays declared, so its rows stay readable, and carries its sunset.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-existing-signingauditentry-objects-remain-readable
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-historical-signing-audit-records-readable-after-migration
	 */
	public function testTheOldAuditSchemaStaysDeclaredButIsMarkedForSunset(): void {
		$schema = self::schema(name: 'signingAuditEntry');

		$this->assertNotEmpty($schema['x-deprecated-since'] ?? null, 'the schema is deprecated, not deleted');
		$this->assertNotEmpty($schema['x-sunset'] ?? null, 'the schema says when it goes');
		$this->assertArrayHasKey('properties', $schema, 'the schema still describes the rows it holds');

	}//end testTheOldAuditSchemaStaysDeclaredButIsMarkedForSunset()

	/**
	 * No class in lib/ writes a signingAuditEntry object: the one mention is the repair that skips them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-no-new-signingauditentry-objects-created-after-migration
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-no-write-path-to-signingauditentry-after-migration
	 */
	public function testNoCodeWritesTheOldAuditSchema(): void {
		$root     = self::root();
		$mentions = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/lib')) as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php'
				&& str_contains((string) file_get_contents($file->getPathname()), 'signingAuditEntry') === true
			) {
				$mentions[] = substr($file->getPathname(), (strlen($root) + 1));
			}
		}

		$this->assertSame(['lib/Repair/BackfillDefaultOrganisation.php'], $mentions);

		$service = (string) file_get_contents($root . '/lib/Service/SigningAuditService.php');
		$this->assertStringNotContainsString('saveObject', $service);
		$this->assertStringNotContainsString('->insert(', $service);
		$this->assertStringContainsString('recordObjectEvent', $service);

	}//end testNoCodeWritesTheOldAuditSchema()
}//end class
