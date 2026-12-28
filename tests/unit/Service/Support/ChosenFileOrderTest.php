<?php

/**
 * Tests for ChosenFileOrder
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Support
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\ChosenFileOrder;
use PHPUnit\Framework\TestCase;

/**
 * The ids a bundle takes and the order its readable files are listed in.
 *
 * @covers \OCA\Filinq\Service\Support\ChosenFileOrder
 */
class ChosenFileOrderTest extends TestCase {

	/**
	 * Each positive id is kept once, in the order first chosen; zero, negative and text ids drop out.
	 *
	 * @return void
	 */
	public function testIdsAreDistinctPositiveAndKeepTheirFirstOrder(): void {
		$ids = (new ChosenFileOrder())->distinctIds(fileIds: [7, '3', 7, 0, -4, 'abc', 3, 12]);

		$this->assertSame([7, 3, 12], $ids);

	}//end testIdsAreDistinctPositiveAndKeepTheirFirstOrder()

	/**
	 * Files sort by name, naturally and without regard to case.
	 *
	 * @return void
	 */
	public function testFilesSortByNaturalCaseInsensitiveName(): void {
		$order = new ChosenFileOrder();
		$files = [
			['fileId' => 1, 'name' => 'file10.pdf'],
			['fileId' => 2, 'name' => 'File2.pdf'],
			['fileId' => 3, 'name' => 'alpha.pdf'],
		];

		usort($files, static fn (array $a, array $b): int => $order->byNameThenId(a: $a, b: $b));

		$this->assertSame([3, 2, 1], array_column($files, 'fileId'));

	}//end testFilesSortByNaturalCaseInsensitiveName()

	/**
	 * Files with the same name sort by id.
	 *
	 * @return void
	 */
	public function testEqualNamesSortById(): void {
		$order = new ChosenFileOrder();

		$this->assertLessThan(0, $order->byNameThenId(a: ['fileId' => 4, 'name' => 'A.pdf'], b: ['fileId' => 9, 'name' => 'a.pdf']));
		$this->assertGreaterThan(0, $order->byNameThenId(a: ['fileId' => 9, 'name' => 'a.pdf'], b: ['fileId' => 4, 'name' => 'A.pdf']));

	}//end testEqualNamesSortById()
}//end class
