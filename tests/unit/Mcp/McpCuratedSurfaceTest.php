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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Reads every #[McpTool] on the classes OpenRegister may scan, as its scanner does.
 */
#[CoversClass(FilinqScannableServices::class)]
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
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-the-curated-surface-is-audited-for-refused-capabilities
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
	 * Signing stays unexposed apart from startSigningRequest: no decline, bulk sign or cancel tool, and nothing under Service/Signing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-the-curated-surface-is-audited-for-refused-capabilities
	 */
	public function testSigningIsUnexposedApartFromStartSigningRequest(): void {
		$annotated = [];
		$classes   = (new FilinqScannableServices())->getScannableServiceClasses();
		foreach (glob(dirname(__DIR__, 3).'/lib/Service/Signing/*.php') as $file) {
			$classes[] = 'OCA\\Filinq\\Service\\Signing\\'.basename($file, '.php');
		}

		foreach ($classes as $class) {
			foreach ((new ReflectionClass($class))->getMethods() as $method) {
				if ($method->getAttributes(McpTool::class) !== []) {
					$annotated[] = $class.'::'.$method->getName();
				}
			}
		}

		$signing = array_values(array_filter($annotated, static fn (string $m): bool => str_contains($m, 'Signing') === true));
		$this->assertSame(['OCA\\Filinq\\Service\\SigningService::startSigningRequest'], $signing);
		foreach (['decline', 'bulkSign', 'cancelRequest'] as $refused) {
			$this->assertNotContains('OCA\\Filinq\\Service\\SigningService::'.$refused, $annotated);
		}

	}//end testSigningIsUnexposedApartFromStartSigningRequest()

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

	/**
	 * The editing and conversion tools sit beside generateCorrespondence on the curated surface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#the-extended-curated-surface-is-enumerated
	 */
	public function testTheExtendedCuratedSurfaceIsEnumerated(): void {
		$tools = self::tools();

		foreach (['generateCorrespondence', 'editDocument', 'convertDocumentToPdf'] as $name) {
			$this->assertArrayHasKey($name, $tools);
		}

		foreach (array_keys($tools) as $name) {
			$this->assertDoesNotMatchRegularExpression('/\.(create|update|delete)$/', $name);
		}

	}//end testTheExtendedCuratedSurfaceIsEnumerated()

	/**
	 * Editing is a destructive update and conversion a non-destructive create; neither is read-only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#a-curated-tool-is-classified-for-grants
	 */
	public function testBothDocumentToolsDeclareHonestWriteHints(): void {
		$tools = self::tools();

		$edit = $tools['editDocument'];
		$this->assertSame(
			['update', false, true, false],
			[$edit->scope, $edit->readOnlyHint, $edit->destructiveHint, $edit->idempotentHint]
		);

		$convert = $tools['convertDocumentToPdf'];
		$this->assertSame(
			['create', false, false, false],
			[$convert->scope, $convert->readOnlyHint, $convert->destructiveHint, $convert->idempotentHint]
		);

		foreach ([$edit, $convert] as $tool) {
			$this->assertNotSame('read', $tool->scope);
			$this->assertNotSame('', trim((string)$tool->description));
		}

	}//end testBothDocumentToolsDeclareHonestWriteHints()
}//end class
