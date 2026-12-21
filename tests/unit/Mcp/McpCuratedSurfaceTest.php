<?php

/**
 * Unit tests for what Filinq's curated #[McpTool] surface leaves out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Mcp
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

namespace OCA\Filinq\Tests\Unit\Mcp;

use OCA\Filinq\Service\Mcp\FilinqScannableServices;
use OCA\OpenRegister\Mcp\Attribute\McpTool;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Reads every #[McpTool] on the classes OpenRegister may scan, as its scanner does.
 *
 * @covers \OCA\Filinq\Service\Mcp\FilinqScannableServices
 */
class McpCuratedSurfaceTest extends TestCase {

	/**
	 * Every curated tool, keyed by its name.
	 *
	 * @return array<string, McpTool>
	 */
	private static function tools(): array {
		$tools = [];
		foreach ((new FilinqScannableServices())->getScannableServiceClasses() as $class) {
			foreach ((new ReflectionClass($class))->getMethods() as $method) {
				foreach ($method->getAttributes(McpTool::class) as $attribute) {
					$tool = $attribute->newInstance();
					$tools[(string)($tool->name ?? $method->getName())] = $tool;
				}
			}
		}

		return $tools;

	}//end tools()

	/**
	 * No curated tool reads or writes signer records, signing sessions or the signing audit trail.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#signature-material-is-unreadable
	 */
	public function testNoCuratedToolExposesSignatureMaterial(): void {
		$tools = self::tools();
		$this->assertArrayHasKey('startSigningRequest', $tools, 'the scan reaches the signing service');
		foreach ($tools as $name => $tool) {
			$this->assertNotContains($tool->subject, ['signerRecord', 'signingSession', 'signingAuditEntry'], $name);
			$this->assertDoesNotMatchRegularExpression('/signer|signingSession|auditEntry|signatureData/i', $name);
		}

	}//end testNoCuratedToolExposesSignatureMaterial()

	/**
	 * No curated tool starts a batch: the only generation tool is the one-letter generateCorrespondence.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#no-batch-tool
	 */
	public function testNoCuratedToolGeneratesInBatch(): void {
		$tools = self::tools();
		$generating = array_keys(array_filter($tools, static fn (McpTool $tool): bool => $tool->subject === 'correspondence'));

		$this->assertSame(['generateCorrespondence'], $generating);
		foreach (array_keys($tools) as $name) {
			$this->assertDoesNotMatchRegularExpression('/batch|merge/i', $name);
		}

	}//end testNoCuratedToolGeneratesInBatch()

	/**
	 * The scanner registers generateCorrespondence as a create-scoped write that is neither destructive nor idempotent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#the-generation-tool-is-discovered
	 */
	public function testTheGenerationToolIsDiscoveredWithItsHints(): void {
		$tools = self::tools();

		$this->assertArrayHasKey('generateCorrespondence', $tools);
		$tool = $tools['generateCorrespondence'];
		$this->assertSame(
			['create', false, false, false],
			[$tool->scope, $tool->readOnlyHint, $tool->destructiveHint, $tool->idempotentHint]
		);

	}//end testTheGenerationToolIsDiscoveredWithItsHints()
}//end class
