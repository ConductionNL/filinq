<?php

/**
 * Unit tests for LineChartRenderer's category-label cap.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Charts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Charts;

use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use PHPUnit\Framework\TestCase;

/**
 * A line chart labels its categories up to the cap and none beyond it.
 *
 * @covers \OCA\Filinq\Service\Charts\LineChartRenderer
 * @uses \OCA\Filinq\Service\Charts\CartesianChartRenderer
 * @uses \OCA\Filinq\Service\Charts\CartesianFrame
 * @uses \OCA\Filinq\Service\Charts\ChartDataNormalizer
 * @uses \OCA\Filinq\Service\Charts\ChartInput
 * @uses \OCA\Filinq\Service\Charts\ChartLabelFormatter
 * @uses \OCA\Filinq\Service\Charts\ChartLegendRenderer
 * @uses \OCA\Filinq\Service\Charts\ChartPalette
 * @uses \OCA\Filinq\Service\Charts\ChartRequest
 * @uses \OCA\Filinq\Service\Charts\ChartScale
 * @uses \OCA\Filinq\Service\Charts\ChartSvgRenderer
 * @uses \OCA\Filinq\Service\Charts\PieChartRenderer
 * @uses \OCA\Filinq\Service\Charts\SvgCircle
 * @uses \OCA\Filinq\Service\Charts\SvgPoint
 * @uses \OCA\Filinq\Service\Charts\SvgPrimitives
 * @uses \OCA\Filinq\Service\Charts\SvgSegment
 * @uses \OCA\Filinq\Service\Charts\SvgText
 * @uses \OCA\Filinq\Service\Charts\SvgTextStyle
 * @uses \OCA\Filinq\Service\Charts\ThousandsFormatter
 */
class LineChartRendererCoverageTest extends TestCase {

	/**
	 * Line chart data with this many categories.
	 *
	 * @param int $count The number of categories.
	 *
	 * @return array<string, mixed>
	 */
	private static function data(int $count): array {
		return [
			'labels' => array_map(static fn (int $i): string => 'Week' . $i, range(1, $count)),
			'series' => [['name' => 'Zaken', 'values' => range(1, $count)]],
		];
	}//end data()

	/**
	 * At the cap every category is labelled; one past it none is, while the line is still drawn.
	 *
	 * @return void
	 */
	public function testCategoryLabelsStopPastTheCap(): void {
		$cap = ChartLabelFormatter::MAX_LABELLED_ENTRIES;
		$renderer = new ChartSvgRenderer();

		$atCap = $renderer->render(type: 'line', data: self::data($cap), options: ['showLegend' => false]);
		$pastCap = $renderer->render(type: 'line', data: self::data($cap + 1), options: ['showLegend' => false]);

		self::assertStringContainsString('>Week1<', $atCap);
		self::assertStringContainsString('>Week' . $cap . '<', $atCap);
		self::assertStringNotContainsString('>Week1<', $pastCap);
		self::assertStringNotContainsString('>Week' . ($cap + 1) . '<', $pastCap);
		self::assertStringContainsString('<circle', $pastCap);
	}//end testCategoryLabelsStopPastTheCap()

	/**
	 * Gaps in a series split it into runs: one polyline per run of values, none for a gap, a marker per value.
	 *
	 * @return void
	 */
	public function testGapsSplitTheLineIntoRunsWithoutEmptyPolylines(): void {
		$data = [
			'labels' => ['A', 'B', 'C', 'D', 'E', 'F', 'G'],
			'series' => [['name' => 'Zaken', 'values' => [null, 1, null, null, 2, 3, null]]],
		];

		$svg = (new ChartSvgRenderer())->render(type: 'line', data: $data, options: ['showLegend' => false]);

		self::assertSame(2, substr_count($svg, '<polyline'));
		self::assertSame(0, substr_count($svg, '<polyline points=""'));
		self::assertSame(3, substr_count($svg, '<circle'));
	}//end testGapsSplitTheLineIntoRunsWithoutEmptyPolylines()
}//end class
