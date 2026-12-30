<?php

/**
 * Unit tests for SvgPoint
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
use OCA\Filinq\Service\Charts\SvgPoint;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgPoint
 *
 * @covers \OCA\Filinq\Service\Charts\SvgPoint
 */
class SvgPointTest extends TestCase {

	/**
	 * The point keeps x and y as given, and a written property is refused.
	 *
	 * @return void
	 */
	public function testItKeepsItsCoordinatesAndCannotBeChanged(): void {
		$point = new SvgPoint(x: 3.5, y: -2.0);

		$this->assertSame(3.5, $point->x);
		$this->assertSame(-2.0, $point->y);
		$this->expectException(Error::class);
		$point->x = 9.0;
	}//end testItKeepsItsCoordinatesAndCannotBeChanged()
}//end class
