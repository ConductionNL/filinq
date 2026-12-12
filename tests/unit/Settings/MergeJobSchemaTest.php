<?php

/**
 * Unit tests for the mergeJob declaration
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
 * @spec openspec/specs/document-merge/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Settings;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Asserts what the register declares about a merge. The import runs at boot
 * with no surface to look at, so the lifecycle and the fields are checked here
 * or nowhere.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class MergeJobSchemaTest extends TestCase {

	/**
	 * The parsed register descriptor.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function descriptor(): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json');
		$this->assertIsString($raw);

		$parsed = json_decode($raw, true);
		$this->assertIsArray($parsed);

		return $parsed;

	}//end descriptor()

	/**
	 * The merge job schema.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function mergeJob(): array {
		$schemas = $this->descriptor()['components']['schemas'];
		$this->assertArrayHasKey('mergeJob', $schemas);

		return $schemas['mergeJob'];

	}//end mergeJob()

	/**
	 * The register lists the schema, so the import reaches existing installs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function testTheRegisterListsTheMergeJob(): void {
		$descriptor = $this->descriptor();

		$this->assertContains('mergeJob', $descriptor['components']['registers']['filinq']['schemas']);
		$this->assertTrue(
			version_compare((string)$descriptor['info']['version'], '8.9.0', '>='),
			'The descriptor version must be at least the one that added the merge job.'
		);

	}//end testTheRegisterListsTheMergeJob()

	/**
	 * A merge starts queued and ends done or failed, with no way back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function testDoneAndFailedAreBothTerminal(): void {
		$lifecycle = $this->mergeJob()['x-openregister-lifecycle'];

		$this->assertSame('status', $lifecycle['field']);
		$this->assertSame('queued', $lifecycle['initial']);
		$this->assertFalse($lifecycle['states']['queued']['terminal']);
		$this->assertFalse($lifecycle['states']['running']['terminal']);
		$this->assertTrue($lifecycle['states']['done']['terminal']);
		$this->assertTrue($lifecycle['states']['failed']['terminal']);

		foreach ($lifecycle['transitions'] as $name => $transition) {
			$this->assertNotSame(
				'done',
				$transition['from'],
				'Transition ' . $name . ' leaves a terminal state.'
			);
			$this->assertNotSame(
				'failed',
				$transition['from'],
				'Transition ' . $name . ' leaves a terminal state.'
			);
		}

	}//end testDoneAndFailedAreBothTerminal()

	/**
	 * 🔴 EVERY STATUS A MERGE IS CREATED IN IS ONE OPENREGISTER ACCEPTS AT
	 * CREATE. A small selection is merged at once, so its job is created
	 * `running`; OpenRegister refuses a create outside the lifecycle's initial
	 * state unless `createStates` lists it, and every merge answered 500.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function testEveryStatusAJobIsCreatedInIsAccepted(): void {
		$lifecycle = $this->mergeJob()['x-openregister-lifecycle'];
		$accepted  = array_merge([$lifecycle['initial']], ($lifecycle['createStates'] ?? []));

		$source = (string) file_get_contents(filename: __DIR__ . '/../../../lib/Service/DocumentMergeService.php');
		preg_match_all(pattern: "/jobs->create\\(.*\\['status' => self::(STATUS_[A-Z]+)\\]/", subject: $source, matches: $created);
		$this->assertNotSame(expected: [], actual: $created[1]);
		foreach (array_unique(array: $created[1]) as $constant) {
			$status = constant(\OCA\Filinq\Service\DocumentMergeService::class . '::' . $constant);
			$this->assertContains(needle: $status, haystack: $accepted, message: $constant . ' is not accepted at create.');
			$this->assertArrayHasKey(key: $status, array: $lifecycle['states']);
		}

	}//end testEveryStatusAJobIsCreatedInIsAccepted()

	/**
	 * Every field the spec names is declared.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function testEveryFieldTheSpecNamesIsDeclared(): void {
		$properties = $this->mergeJob()['properties'];

		foreach (
			[
				'inputs',
				'options',
				'requestedBy',
				'hostObject',
				'resultFileId',
				'pageCount',
				'progress',
				'lastError',
				'status',
			] as $name
		) {
			$this->assertArrayHasKey($name, $properties, $name . ' is missing from mergeJob.');
		}

		$this->assertSame('array', $properties['inputs']['type'], 'The inputs are ORDERED; an object would lose that.');
		$this->assertTrue($this->mergeJob()['hardValidation']);

	}//end testEveryFieldTheSpecNamesIsDeclared()

	/**
	 * The job says whether the result really is PDF/A-3b.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function testTheJobSaysWhatTheResultActuallyIs(): void {
		$conformance = $this->mergeJob()['properties']['conformance'];

		$this->assertSame(['pdfa-3b', 'pdf'], $conformance['enum']);
		$this->assertSame('pdf', $conformance['default'], 'The safe default is the weaker claim.');

	}//end testTheJobSaysWhatTheResultActuallyIs()

	/**
	 * The host object the merge leaf sends validates against the declared
	 * property, so a hard-validated mergeJob accepts the leaf's job.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function testTheLeafHostObjectValidates(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json');
		$this->assertIsString($raw);
		$property = json_decode($raw)->components->schemas->mergeJob->properties->hostObject;
		unset($property->required);

		$leafSends = json_decode('{"register":"dossiq","schema":"case","id":"case-42"}');
		$result = (new Validator())->validate($leafSends, json_encode($property));

		$this->assertTrue($result->isValid());

	}//end testTheLeafHostObjectValidates()
}//end class
