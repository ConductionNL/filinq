<?php

/**
 * Unit tests for ClaimedRanges.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-23-custom-dictionary-recognition/specs/custom-dictionary-recognition/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ClaimedRanges;
use PHPUnit\Framework\TestCase;

/**
 * A range is claimed once; anything that overlaps it is refused.
 */
class ClaimedRangesTest extends TestCase {

	/**
	 * The first range is always free.
	 *
	 * @return void
	 */
	public function testFirstClaimSucceeds(): void {
		$this->assertTrue(condition: (new ClaimedRanges())->claim(start: 5, end: 10));
	}//end testFirstClaimSucceeds()

	/**
	 * The same range cannot be claimed twice.
	 *
	 * @return void
	 */
	public function testSameRangeIsRefused(): void {
		$ranges = new ClaimedRanges();
		$ranges->claim(start: 5, end: 10);

		$this->assertFalse(condition: $ranges->claim(start: 5, end: 10));
	}//end testSameRangeIsRefused()

	/**
	 * Overlap on either side, and containment either way, is refused.
	 *
	 * @return void
	 */
	public function testOverlapIsRefused(): void {
		$ranges = new ClaimedRanges();
		$ranges->claim(start: 10, end: 20);

		$this->assertFalse(condition: $ranges->claim(start: 5, end: 11));
		$this->assertFalse(condition: $ranges->claim(start: 19, end: 25));
		$this->assertFalse(condition: $ranges->claim(start: 12, end: 15));
		$this->assertFalse(condition: $ranges->claim(start: 0, end: 30));
	}//end testOverlapIsRefused()

	/**
	 * Ranges that only touch are free: the end is exclusive.
	 *
	 * @return void
	 */
	public function testRangesThatOnlyTouchAreFree(): void {
		$ranges = new ClaimedRanges();
		$ranges->claim(start: 10, end: 20);

		$this->assertTrue(condition: $ranges->claim(start: 20, end: 25));
		$this->assertTrue(condition: $ranges->claim(start: 5, end: 10));
	}//end testRangesThatOnlyTouchAreFree()

	/**
	 * A refused range is not remembered, so a later free range next to it still works.
	 *
	 * @return void
	 */
	public function testARefusedRangeClaimsNothing(): void {
		$ranges = new ClaimedRanges();
		$ranges->claim(start: 10, end: 20);
		$ranges->claim(start: 15, end: 40);

		$this->assertTrue(condition: $ranges->claim(start: 25, end: 30));
	}//end testARefusedRangeClaimsNothing()
}//end class
