<?php

/**
 * Unit tests for SvgSize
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
use OCA\Filinq\Service\Charts\SvgSize;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgSize
 *
 * @covers \OCA\Filinq\Service\Charts\SvgSize
 */
class SvgSizeTest extends TestCase {

	/**
	 * The size keeps width and height apart, not swapped.
	 *
	 * @return void
	 */
	public function testItKeepsItsWidthAndHeight(): void {
		$size = new SvgSize(width: 120.0, height: 40.5);

		$this->assertSame(120.0, $size->width);
		$this->assertSame(40.5, $size->height);
		$this->assertNotSame($size->width, $size->height);
	}//end testItKeepsItsWidthAndHeight()

	/**
	 * A written property is refused.
	 *
	 * @return void
	 */
	public function testItCannotBeChanged(): void {
		$size = new SvgSize(width: 1.0, height: 2.0);

		$this->expectException(Error::class);
		$size->height = 3.0;
	}//end testItCannotBeChanged()
}//end class
