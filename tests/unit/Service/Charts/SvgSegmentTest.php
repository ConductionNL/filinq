<?php

/**
 * Unit tests for SvgSegment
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

use OCA\Filinq\Service\Charts\SvgSegment;
use OCA\Filinq\Service\Charts\SvgPoint;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SvgSegment
 *
 * @covers \OCA\Filinq\Service\Charts\SvgSegment
 * @uses   \OCA\Filinq\Service\Charts\SvgPoint
 */
class SvgSegmentTest extends TestCase {

	/**
	 * The segment goes from the first point to the second, not the reverse.
	 *
	 * @return void
	 */
	public function testItKeepsItsEndsInOrder(): void {
		$from    = new SvgPoint(x: 0.0, y: 0.0);
		$to      = new SvgPoint(x: 9.0, y: 4.0);
		$segment = new SvgSegment(from: $from, to: $to);

		$this->assertSame($from, $segment->from);
		$this->assertSame($to, $segment->to);
	}//end testItKeepsItsEndsInOrder()
}//end class
