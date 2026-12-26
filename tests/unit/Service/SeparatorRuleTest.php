<?php

/**
 * Unit tests for SeparatorRule
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Error;
use OCA\Filinq\Service\SeparatorRule;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SeparatorRule
 *
 * @covers \OCA\Filinq\Service\SeparatorRule
 */
class SeparatorRuleTest extends TestCase {

	/**
	 * The rule keeps the separator mode and the ink threshold it was given.
	 *
	 * @return void
	 */
	public function testItKeepsItsModeAndInkThreshold(): void {
		$rule = new SeparatorRule(mode: 'blank-page', inkThreshold: 12);

		$this->assertSame('blank-page', $rule->mode);
		$this->assertSame(12, $rule->inkThreshold);
	}//end testItKeepsItsModeAndInkThreshold()

	/**
	 * A written property is refused.
	 *
	 * @return void
	 */
	public function testItCannotBeChanged(): void {
		$rule = new SeparatorRule(mode: 'barcode', inkThreshold: 0);

		$this->expectException(Error::class);
		$rule->inkThreshold = 5;
	}//end testItCannotBeChanged()
}//end class
