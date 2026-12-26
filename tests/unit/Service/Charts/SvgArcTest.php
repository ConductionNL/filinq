<?php

/**
 * Unit tests for SvgArc
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Charts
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

namespace OCA\Filinq\Tests\Unit\Service\Charts;

use Error;
use OCA\Filinq\Service\Charts\SvgArc;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgArc
 *
 * @covers \OCA\Filinq\Service\Charts\SvgArc
 */
class SvgArcTest extends TestCase {

	/**
	 * The arc keeps the start angle and the end angle in the order given.
	 *
	 * @return void
	 */
	public function testItKeepsItsAngleOrder(): void {
		$arc = new SvgArc(startAngle: 0.25, endAngle: 3.0);

		$this->assertSame(0.25, $arc->startAngle);
		$this->assertSame(3.0, $arc->endAngle);
	}//end testItKeepsItsAngleOrder()

	/**
	 * A written property is refused.
	 *
	 * @return void
	 */
	public function testItCannotBeChanged(): void {
		$arc = new SvgArc(startAngle: 0.0, endAngle: 1.0);

		$this->expectException(Error::class);
		$arc->endAngle = 2.0;
	}//end testItCannotBeChanged()
}//end class
