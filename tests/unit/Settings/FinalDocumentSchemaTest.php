<?php

/**
 * Unit tests for the documentVersion lifecycle declaration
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
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts what the register declares about a final version.
 *
 * The lifecycle is the mechanism, not a boolean somebody sets, so the one
 * guarded way back is a property of the descriptor and is checked there. Any
 * other transition out of `final`, or that one without its authorization,
 * fails here, which is the only place it would be visible before it shipped.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class FinalDocumentSchemaTest extends TestCase {

	/**
	 * The parsed register descriptor.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function descriptor(): array {
		$path = __DIR__ . '/../../../lib/Settings/filinq_register.json';
		$raw = file_get_contents($path);
		$this->assertIsString($raw, 'The register descriptor must be readable.');

		$parsed = json_decode($raw, true);
		$this->assertIsArray($parsed, 'The register descriptor must be valid JSON.');

		return $parsed;

	}//end descriptor()

	/**
	 * The documentVersion schema.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function documentVersion(): array {
		$schemas = $this->descriptor()['components']['schemas'];
		$this->assertArrayHasKey('documentVersion', $schemas);

		return $schemas['documentVersion'];

	}//end documentVersion()

	/**
	 * A version is draft or final, and the only way out of final is the
	 * unfreeze transition, authorised for the unfreeze right holders alone
	 * (decision 30 Nov 2026, REQ-FDF-01 and REQ-FDF-05).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-versions/spec.md
	 */
	public function testTheOnlyWayOutOfFinalIsTheGuardedUnfreeze(): void {
		$lifecycle = $this->documentVersion()['x-openregister-lifecycle'];

		$this->assertSame(expected: 'status', actual: $lifecycle['field']);
		$this->assertSame(expected: 'draft', actual: $lifecycle['initial']);
		$this->assertSame(expected: ['draft', 'final'], actual: array_keys($lifecycle['states']));

		$out = [];
		foreach ($lifecycle['transitions'] as $name => $transition) {
			$from = $transition['from'];
			if (is_array($from) === false) {
				$from = [$from];
			}

			if (in_array('final', $from, true) === true) {
				$out[$name] = $transition;
			}
		}

		$this->assertSame(expected: ['unfreeze'], actual: array_keys($out), message: 'final has exactly one way out');
		$this->assertSame(expected: 'draft', actual: $out['unfreeze']['to']);
		$this->assertSame(
			expected: [\OCA\Filinq\Kernel\Contracts\FinalDocumentUnfreezeServiceInterface::UNFREEZE_GROUP],
			actual: $out['unfreeze']['authorization'],
			message: 'unfreeze is authorised for the unfreeze right holders only'
		);

	}//end testTheOnlyWayOutOfFinalIsTheGuardedUnfreeze()

	/**
	 * Reaching final records who, when, why and the file's checksum.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testTheSchemaCarriesTheFactsAFinalVersionMustRecord(): void {
		$properties = $this->documentVersion()['properties'];

		foreach (['finalisedBy', 'finalisedAt', 'finalReason', 'fileChecksum', 'supersedes', 'unfrozen'] as $field) {
			$this->assertArrayHasKey($field, $properties, sprintf('A final version records "%s".', $field));
		}

		$this->assertSame(['draft', 'final'], $properties['status']['enum']);
		$this->assertSame('draft', $properties['status']['default']);

	}//end testTheSchemaCarriesTheFactsAFinalVersionMustRecord()

	/**
	 * The descriptor version is bumped, or the import never reaches an install.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testTheDescriptorVersionIsAtLeastTheOneThatShipsThisSchema(): void {
		$this->assertGreaterThanOrEqual(
			0,
			version_compare((string)$this->descriptor()['info']['version'], '8.3.0'),
			'A schema shipped without a descriptor bump never reaches an existing install.'
		);

	}//end testTheDescriptorVersionIsAtLeastTheOneThatShipsThisSchema()

	/**
	 * A consuming app's declaration has somewhere to live.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testTheFinalityRuleSchemaExists(): void {
		$schemas = $this->descriptor()['components']['schemas'];
		$this->assertArrayHasKey('documentFinalityRule', $schemas);

		$properties = $schemas['documentFinalityRule']['properties'];
		foreach (['declaringApp', 'typeReference', 'finalStates'] as $field) {
			$this->assertArrayHasKey($field, $properties);
		}

	}//end testTheFinalityRuleSchemaExists()
}//end class
