<?php

/**
 * The ids and the order of the files chosen for a bundle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ChosenFileOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChosenFileOrder::class)]
class ChosenFileOrderTest extends TestCase {

	/**
	 * Each id comes once, in first-chosen order, and ids that are not positive are dropped.
	 *
	 * @return void
	 */
	public function testDistinctIdsKeepsFirstOrderAndDropsNonPositive(): void {
		$ids = (new ChosenFileOrder())->distinctIds(fileIds: ['7', 3, 7, 0, -2, 'x', 3, 5]);

		$this->assertSame(expected: [7, 3, 5], actual: $ids);
	}//end testDistinctIdsKeepsFirstOrderAndDropsNonPositive()

	/**
	 * Names compare naturally and without case; equal names fall back to the id.
	 *
	 * @return void
	 */
	public function testFilesAreOrderedByNaturalNameThenId(): void {
		$files = [
			['fileId' => 4, 'name' => 'report10.pdf'],
			['fileId' => 9, 'name' => 'Report2.pdf'],
			['fileId' => 8, 'name' => 'report2.pdf'],
		];

		usort($files, static fn (array $a, array $b): int => (new ChosenFileOrder())->byNameThenId(a: $a, b: $b));

		$this->assertSame(expected: [8, 9, 4], actual: array_column(array: $files, column_key: 'fileId'));
	}//end testFilesAreOrderedByNaturalNameThenId()
}//end class
