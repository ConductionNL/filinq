<?php

/**
 * Unit tests for the archiveJob schema in the Filinq register
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The archiveJob schema accepts the job CaseArchiveService records.
 *
 * A bundle is built synchronously and recorded once it is done, so the job is
 * created in `completed`. OpenRegister refuses a create outside the lifecycle's
 * initial state unless the schema lists it in `createStates`, and an integer
 * property without a declared range gets a 32-bit column, which the 2 GiB
 * default ceiling overflows on PostgreSQL.
 */
class ArchiveJobSchemaTest extends TestCase {

	/**
	 * Read the archiveJob schema from the register file.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode(json: (string) file_get_contents(filename: __DIR__ . '/../../../lib/Settings/filinq_register.json'), associative: true);
		return $register['components']['schemas']['archiveJob'];
	}//end schema()

	/**
	 * A job may be created in the states CaseArchiveService writes.
	 *
	 * @return void
	 */
	public function testAJobMayBeCreatedDone(): void {
		$lifecycle = $this->schema()['x-openregister-lifecycle'];
		$this->assertSame(expected: 'pending', actual: $lifecycle['initial']);
		$this->assertContains(needle: 'completed', haystack: $lifecycle['createStates']);
		$this->assertContains(needle: 'failed', haystack: $lifecycle['createStates']);
		foreach ($lifecycle['createStates'] as $state) {
			$this->assertArrayHasKey(key: $state, array: $lifecycle['states']);
		}

		$source = (string) file_get_contents(filename: __DIR__ . '/../../../lib/Service/CaseArchiveService.php');
		preg_match_all(pattern: "/'status' => '([a-z]+)'/", subject: $source, matches: $written);
		foreach (array_unique(array: $written[1]) as $status) {
			$this->assertContains(
				needle: $status,
				haystack: [$lifecycle['initial'], ...$lifecycle['createStates']],
				message: "CaseArchiveService creates a job in $status"
			);
		}
	}//end testAJobMayBeCreatedDone()

	/**
	 * The byte counts declare a range wide enough for a 64-bit column.
	 *
	 * @return void
	 */
	public function testByteCountsFitPastTwoGibibytes(): void {
		$properties = $this->schema()['properties'];
		foreach (['ceilingBytes', 'totalBytes'] as $name) {
			$this->assertSame(expected: 0, actual: $properties[$name]['minimum'], message: $name);
			$this->assertGreaterThan(expected: 2147483647, actual: $properties[$name]['maximum'], message: $name);
		}
	}//end testByteCountsFitPastTwoGibibytes()
}//end class
