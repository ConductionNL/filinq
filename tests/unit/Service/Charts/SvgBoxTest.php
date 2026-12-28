<?php

/**
 * Unit tests for SvgBox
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

use OCA\Filinq\Service\Charts\SvgBox;
use OCA\Filinq\Service\Charts\SvgPoint;
use OCA\Filinq\Service\Charts\SvgSize;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgBox
 *
 * @covers \OCA\Filinq\Service\Charts\SvgBox
 * @uses \OCA\Filinq\Service\Charts\SvgPoint
 * @uses \OCA\Filinq\Service\Charts\SvgSize
 */
class SvgBoxTest extends TestCase {

	/**
	 * The box holds the origin and the size it was given, not swapped.
	 *
	 * @return void
	 */
	public function testItKeepsItsOriginAndSize(): void {
		$origin = new SvgPoint(x: 5.0, y: 6.0);
		$size   = new SvgSize(width: 50.0, height: 60.0);
		$box    = new SvgBox(origin: $origin, size: $size);

		$this->assertSame($origin, $box->origin);
		$this->assertSame($size, $box->size);
		$this->assertSame(5.0, $box->origin->x);
		$this->assertSame(60.0, $box->size->height);
	}//end testItKeepsItsOriginAndSize()
}//end class
