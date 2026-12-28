<?php

/**
 * Unit tests for SvgCircle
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
use OCA\Filinq\Service\Charts\SvgCircle;
use OCA\Filinq\Service\Charts\SvgPoint;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgCircle
 *
 * @covers \OCA\Filinq\Service\Charts\SvgCircle
 * @uses \OCA\Filinq\Service\Charts\SvgPoint
 */
class SvgCircleTest extends TestCase {

	/**
	 * The circle holds the very point it was given, and its radius.
	 *
	 * @return void
	 */
	public function testItKeepsItsCenterAndRadius(): void {
		$center = new SvgPoint(x: 10.0, y: 20.0);
		$circle = new SvgCircle(center: $center, radius: 7.5);

		$this->assertSame($center, $circle->center);
		$this->assertSame(7.5, $circle->radius);
	}//end testItKeepsItsCenterAndRadius()

	/**
	 * A written property is refused.
	 *
	 * @return void
	 */
	public function testItCannotBeChanged(): void {
		$circle = new SvgCircle(center: new SvgPoint(x: 0.0, y: 0.0), radius: 1.0);

		$this->expectException(Error::class);
		$circle->radius = 2.0;
	}//end testItCannotBeChanged()
}//end class
