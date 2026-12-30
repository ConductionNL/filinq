<?php

/**
 * The order rules for files chosen for an archive: distinct positive ids in
 * first-chosen order, and readable files by name, then by id.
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

/**
 * Tests for ChosenFileOrder.
 */
#[CoversClass(ChosenFileOrder::class)]
class ChosenFileOrderTest extends TestCase {

	/**
	 * Duplicates, zero, negatives and non-numeric ids drop out; order is kept.
	 *
	 * @return void
	 */
	public function testDistinctIdsKeepsPositiveIdsOnceInFirstChosenOrder(): void {
		$ids = (new ChosenFileOrder())->distinctIds(fileIds: [7, '3', 7, 0, -2, 'x', '12', 3]);

		$this->assertSame(expected: [7, 3, 12], actual: $ids);

	}//end testDistinctIdsKeepsPositiveIdsOnceInFirstChosenOrder()

	/**
	 * No usable id gives an empty list.
	 *
	 * @return void
	 */
	public function testDistinctIdsOfNothingUsableIsEmpty(): void {
		$this->assertSame(expected: [], actual: (new ChosenFileOrder())->distinctIds(fileIds: [0, -1, 'none']));

	}//end testDistinctIdsOfNothingUsableIsEmpty()

	/**
	 * Names sort naturally and case-insensitively; equal names fall back to the id.
	 *
	 * @return void
	 */
	public function testByNameThenIdSortsNaturallyThenById(): void {
		$files = [
			['fileId' => 9, 'name' => 'doc10.pdf'],
			['fileId' => 4, 'name' => 'Doc2.pdf'],
			['fileId' => 8, 'name' => 'same.txt'],
			['fileId' => 2, 'name' => 'same.txt'],
		];

		usort($files, fn (array $a, array $b): int => (new ChosenFileOrder())->byNameThenId(a: $a, b: $b));

		$this->assertSame(expected: [4, 9, 2, 8], actual: array_column(array: $files, column_key: 'fileId'));

	}//end testByNameThenIdSortsNaturallyThenById()

	/**
	 * The comparison is signed: before, after and equal.
	 *
	 * @return void
	 */
	public function testByNameThenIdComparisonSign(): void {
		$a = ['fileId' => 1, 'name' => 'a'];
		$b = ['fileId' => 2, 'name' => 'b'];

		$this->assertLessThan(expected: 0, actual: (new ChosenFileOrder())->byNameThenId(a: $a, b: $b));
		$this->assertGreaterThan(expected: 0, actual: (new ChosenFileOrder())->byNameThenId(a: $b, b: $a));
		$this->assertSame(expected: 0, actual: (new ChosenFileOrder())->byNameThenId(a: $a, b: $a));

	}//end testByNameThenIdComparisonSign()
}//end class
