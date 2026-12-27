<?php

/**
 * The filinq register passes OpenRegister's MCP annotation validator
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
 * @spec openspec/specs/filinq-mcp-surface/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator;
use PHPUnit\Framework\TestCase;

/**
 * Runs every schema of lib/Settings/filinq_register.json through the
 * validator OpenRegister runs on import. A schema it refuses fails the whole
 * register import, not just one tool.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class McpRegisterImportTest extends TestCase {

	/**
	 * Load OpenRegister's validator, or its test copy when OpenRegister is absent.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		if (class_exists(McpAnnotationValidator::class) === true) {
			return;
		}

		$stubs = __DIR__ . '/../../stubs/OpenRegister/Mcp/';
		if (interface_exists('OCA\OpenRegister\Service\Capability\ToolReachLevels') === false) {
			require_once $stubs . 'ToolReachLevels.php';
		}

		require_once $stubs . 'McpVerbAnnotation.php';
		require_once $stubs . 'McpAnnotationValidator.php';

	}//end setUpBeforeClass()

	/**
	 * Every schema in the shape the validator is handed on import.
	 *
	 * @return array<string, array<string, mixed>> Schema name to annotation shape.
	 */
	private static function annotatedSchemas(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		self::assertIsArray($register);

		$shapes = [];
		foreach ($register['components']['schemas'] as $name => $schema) {
			$block = ($schema['x-openregister-mcp'] ?? $schema['configuration']['x-openregister-mcp'] ?? null);
			if ($block === null) {
				continue;
			}

			$shapes[$name] = [
				'properties' => ($schema['properties'] ?? []),
				'x-openregister-mcp' => $block,
			];
		}

		return $shapes;
	}//end annotatedSchemas()

	/**
	 * The validator returns no error for any filinq schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-the-register-imports-cleanly
	 */
	public function testTheRegisterImportsCleanly(): void {
		$schemas = self::annotatedSchemas();
		self::assertNotEmpty($schemas, 'The register declares no MCP annotation at all; the scenario would pass on nothing.');

		$validator = new McpAnnotationValidator();
		$errors = [];
		foreach ($schemas as $name => $shape) {
			foreach ($validator->validate($shape) as $error) {
				$errors[] = $name . ': ' . $error['code'] . ' ' . $error['message'];
			}
		}

		self::assertSame([], $errors);

	}//end testTheRegisterImportsCleanly()

	/**
	 * The validator really refuses the four error kinds the scenario names,
	 * so a clean result above is a verdict and not a validator that accepts anything.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-the-register-imports-cleanly
	 */
	public function testTheValidatorRefusesWhatTheScenarioNames(): void {
		$schemas = self::annotatedSchemas();
		$shape = $schemas['template'];
		$verb = array_key_first($shape['x-openregister-mcp']['tools']);

		$broken = $shape;
		$broken['x-openregister-mcp']['tools']['search'] = ['filters' => ['noSuchProperty']];
		$broken['x-openregister-mcp']['tools']['explode'] = [];
		$broken['x-openregister-mcp']['tools'][$verb]['noSuchKey'] = true;
		$broken['x-openregister-mcp']['tools'][$verb]['scope'] = 'everything';

		$codes = array_column((new McpAnnotationValidator())->validate($broken), 'code');

		// OpenRegister names the filter refusal `mcp-unknown-filter-property`;
		// the scenario names its family, so each kind is matched as a prefix.
		foreach (['mcp-unknown-filter', 'mcp-unknown-verb', 'mcp-unknown-key', 'mcp-bad-scope'] as $kind) {
			$matching = array_filter($codes, static fn (string $code): bool => str_starts_with($code, $kind));
			self::assertNotEmpty($matching, $kind . ' was not raised; codes: ' . implode(', ', $codes));
		}

	}//end testTheValidatorRefusesWhatTheScenarioNames()

}//end class
