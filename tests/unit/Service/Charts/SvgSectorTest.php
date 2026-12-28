<?php

/**
 * Unit tests for SvgSector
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

use OCA\Filinq\Service\Charts\SvgSector;
use OCA\Filinq\Service\Charts\SvgArc;
use OCA\Filinq\Service\Charts\SvgCircle;
use OCA\Filinq\Service\Charts\SvgPoint;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgSector
 *
 * @covers \OCA\Filinq\Service\Charts\SvgSector
 * @uses \OCA\Filinq\Service\Charts\SvgArc
 * @uses \OCA\Filinq\Service\Charts\SvgCircle
 * @uses \OCA\Filinq\Service\Charts\SvgPoint
 */
class SvgSectorTest extends TestCase {

	/**
	 * The sector holds the circle and the arc it was given.
	 *
	 * @return void
	 */
	public function testItKeepsItsCircleAndArc(): void {
		$circle = new SvgCircle(center: new SvgPoint(x: 1.0, y: 1.0), radius: 4.0);
		$arc    = new SvgArc(startAngle: 0.0, endAngle: 1.5);
		$sector = new SvgSector(circle: $circle, arc: $arc);

		$this->assertSame($circle, $sector->circle);
		$this->assertSame($arc, $sector->arc);
		$this->assertSame(1.5, $sector->arc->endAngle);
	}//end testItKeepsItsCircleAndArc()
}//end class
