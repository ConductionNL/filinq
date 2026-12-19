<?php

/**
 * Unit tests for the read-only MCP dialect declared in the Filinq register.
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
 * @spec openspec/specs/filinq-mcp-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The register declares search and get, read-only, on exactly eight schemas, with real filters.
 *
 * @coversNothing
 */
class McpReadDialectTest extends TestCase {

	/**
	 * The schemas that may carry the dialect.
	 *
	 * @var array<int, string>
	 */
	private const ALLOWLIST = ['template', 'huisstijl', 'correspondence', 'generatedDocument', 'batchCorrespondenceJob', 'signingRequest', 'dossier', 'base'];

	/**
	 * The schemas of the register.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		self::assertIsArray($register);

		return $register['components']['schemas'];

	}//end schemas()

	/**
	 * The dialect of each schema that declares one.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function dialects(): array {
		$dialects = [];
		foreach (self::schemas() as $name => $schema) {
			$block = ($schema['x-openregister-mcp'] ?? $schema['configuration']['x-openregister-mcp'] ?? null);
			if (is_array($block) === true) {
				$dialects[$name] = $block;
			}
		}

		return $dialects;

	}//end dialects()

	/**
	 * The derived tool names, as OpenRegister builds them.
	 *
	 * @return array<int, string>
	 */
	private static function toolNames(): array {
		$names = [];
		foreach (self::dialects() as $name => $dialect) {
			foreach (array_keys($dialect['tools'] ?? []) as $verb) {
				$names[] = 'filinq.' . $name . '.' . $verb;
			}
		}

		return $names;

	}//end toolNames()

	/**
	 * Exactly the eight allowlisted schemas give sixteen tools, each read-only with scope read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#the-eight-allowlisted-schemas-expose-derived-read-tools
	 */
	public function testTheEightAllowlistedSchemasGiveSixteenReadTools(): void {
		$dialects = self::dialects();
		$declared = array_keys($dialects);
		sort($declared);
		$expected = self::ALLOWLIST;
		sort($expected);

		$this->assertSame($expected, $declared);
		$this->assertCount(16, self::toolNames());
		foreach ($dialects as $name => $dialect) {
			$this->assertTrue($dialect['enabled'], $name);
			$this->assertSame(['search', 'get'], array_keys($dialect['tools']), $name);
			foreach ($dialect['tools'] as $verb => $tool) {
				$this->assertTrue($tool['readOnlyHint'], $name . '.' . $verb);
				$this->assertSame('read', $tool['scope'], $name . '.' . $verb);
			}
		}

	}//end testTheEightAllowlistedSchemasGiveSixteenReadTools()

	/**
	 * The schemas outside the allowlist expose no tool.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#a-non-allowlisted-schema-exposes-no-tool
	 */
	public function testANonAllowlistedSchemaExposesNoTool(): void {
		$dialects = self::dialects();
		foreach (['templateVersion', 'signerRecord', 'signingAuditEntry', 'signingSession', 'publicationConsent', 'publicationProhibition', 'anonymizationLink', 'financialExtraction', 'glAccountBooking', 'glAccountMappingRule'] as $name) {
			$this->assertArrayNotHasKey($name, $dialects, $name);
		}

	}//end testANonAllowlistedSchemaExposesNoTool()

	/**
	 * No derived tool ends in create, update or delete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#an-agent-cannot-create-update-or-delete-a-filinq-object
	 */
	public function testNoDerivedToolWrites(): void {
		$this->assertNotSame([], self::toolNames());
		foreach (self::toolNames() as $tool) {
			$this->assertDoesNotMatchRegularExpression('/\.(create|update|delete)$/', $tool);
		}

	}//end testNoDerivedToolWrites()

	/**
	 * Every declared search filter is a property of its schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#every-declared-filter-resolves-to-a-property
	 */
	public function testEveryDeclaredFilterIsAProperty(): void {
		$schemas = self::schemas();
		foreach (self::dialects() as $name => $dialect) {
			foreach (($dialect['tools']['search']['filters'] ?? []) as $filter) {
				$this->assertArrayHasKey($filter, $schemas[$name]['properties'], $name . ' filter ' . $filter);
			}
		}

	}//end testEveryDeclaredFilterIsAProperty()
}//end class
