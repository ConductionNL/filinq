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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The register declares search and get, read-only, on exactly eight schemas, with real filters.
 */
#[CoversNothing]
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
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-signature-material-is-unreadable
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-the-prohibition-list-cannot-be-enumerated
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
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-a-template-cannot-be-rewritten-by-an-agent
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-no-batch-tool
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

	/**
	 * Signing status is answerable from process metadata, with no signature material among the properties read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#signing-status-is-still-answerable
	 */
	public function testSigningStatusIsAnswerableFromProcessMetadata(): void {
		$schema = self::schemas()['signingRequest'];
		$dialect = self::dialects()['signingRequest'];

		foreach (['status', 'signatureLevel', 'provider', 'deadline'] as $property) {
			$this->assertArrayHasKey($property, $schema['properties'], $property);
		}

		foreach (['status', 'signatureLevel', 'provider'] as $filter) {
			$this->assertContains($filter, $dialect['tools']['search']['filters'], $filter);
		}

		$this->assertArrayNotHasKey('signerRecord', self::dialects());
		$this->assertArrayNotHasKey('signingSession', self::dialects());

	}//end testSigningStatusIsAnswerableFromProcessMetadata()

	/**
	 * Batch progress is read from the job's counts and status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#batch-progress-is-still-readable
	 */
	public function testBatchProgressIsReadableFromTheJobCounts(): void {
		$schema = self::schemas()['batchCorrespondenceJob'];

		foreach (['status', 'recipientCount', 'completedCount', 'errorCount'] as $property) {
			$this->assertArrayHasKey($property, $schema['properties'], $property);
		}

		$this->assertSame(['search', 'get'], array_keys(self::dialects()['batchCorrespondenceJob']['tools']));

	}//end testBatchProgressIsReadableFromTheJobCounts()

	/**
	 * The produced-document schemas carry references and status, never rendered bytes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#a-search-cannot-return-document-content
	 */
	public function testAProducedDocumentSchemaCarriesNoRenderedBytes(): void {
		foreach (['correspondence', 'generatedDocument'] as $name) {
			foreach (array_keys(self::schemas()[$name]['properties']) as $property) {
				$this->assertDoesNotMatchRegularExpression('/^(content|body|binary|bytes|base64|documentBinary|html)$/i', $property, $name . '.' . $property);
			}
		}

	}//end testAProducedDocumentSchemaCarriesNoRenderedBytes()

	/**
	 * No tool schema holds the path of an un-anonymised original, and the schema that does has no tool.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#redaction-cannot-be-reversed-through-mcp
	 */
	public function testNoToolSchemaCarriesTheSourceFilePathOfAnOriginal(): void {
		$this->assertArrayHasKey('sourceFilePath', self::schemas()['anonymizationLink']['properties']);

		foreach (array_keys(self::dialects()) as $name) {
			$this->assertArrayNotHasKey('sourceFilePath', self::schemas()[$name]['properties'], $name);
		}

		$this->assertArrayNotHasKey('anonymizationLink', self::dialects());

	}//end testNoToolSchemaCarriesTheSourceFilePathOfAnOriginal()
}//end class
