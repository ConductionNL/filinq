<?php

/**
 * Golden tests for the SVG of every chart type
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

use OCA\Filinq\Service\Charts\BarChartRenderer;
use OCA\Filinq\Service\Charts\CartesianChartRenderer;
use OCA\Filinq\Service\Charts\CartesianFrame;
use OCA\Filinq\Service\Charts\ChartDataNormalizer;
use OCA\Filinq\Service\Charts\ChartInput;
use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartLegendRenderer;
use OCA\Filinq\Service\Charts\ChartPalette;
use OCA\Filinq\Service\Charts\ChartRenderError;
use OCA\Filinq\Service\Charts\ChartRequest;
use OCA\Filinq\Service\Charts\ChartScale;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\LineChartRenderer;
use OCA\Filinq\Service\Charts\PieChartRenderer;
use OCA\Filinq\Service\Charts\SvgArc;
use OCA\Filinq\Service\Charts\SvgBox;
use OCA\Filinq\Service\Charts\SvgCircle;
use OCA\Filinq\Service\Charts\SvgPoint;
use OCA\Filinq\Service\Charts\SvgPrimitives;
use OCA\Filinq\Service\Charts\SvgSector;
use OCA\Filinq\Service\Charts\SvgSegment;
use OCA\Filinq\Service\Charts\SvgSize;
use OCA\Filinq\Service\Charts\SvgText;
use OCA\Filinq\Service\Charts\SvgTextStyle;
use OCA\Filinq\Service\Charts\ThousandsFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the exact SVG each chart type and option set renders, byte for byte.
 *
 * Set FILINQ_WRITE_GOLDEN=1 to (re)write the fixtures.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Charts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(ChartSvgRenderer::class)]
#[CoversClass(BarChartRenderer::class)]
#[CoversClass(LineChartRenderer::class)]
#[CoversClass(PieChartRenderer::class)]
#[CoversClass(CartesianFrame::class)]
#[CoversClass(ChartLegendRenderer::class)]
#[CoversClass(ChartRequest::class)]
#[UsesClass(ChartDataNormalizer::class)]
#[UsesClass(ChartLabelFormatter::class)]
#[UsesClass(ChartPalette::class)]
#[UsesClass(ChartRenderError::class)]
#[UsesClass(ChartScale::class)]
#[UsesClass(SvgArc::class)]
#[UsesClass(SvgBox::class)]
#[UsesClass(SvgCircle::class)]
#[UsesClass(SvgPoint::class)]
#[UsesClass(SvgPrimitives::class)]
#[UsesClass(SvgSector::class)]
#[UsesClass(SvgSegment::class)]
#[UsesClass(SvgSize::class)]
#[UsesClass(SvgText::class)]
#[UsesClass(SvgTextStyle::class)]
#[UsesClass(ThousandsFormatter::class)]
#[UsesClass(CartesianChartRenderer::class)]
#[UsesClass(ChartInput::class)]
class ChartRenderGoldenTest extends TestCase {

	/**
	 * Every chart case: fixture name => [type, data, options].
	 *
	 * @return array<string, array{0: string, 1: array, 2: array}>
	 */
	public static function charts(): array {
		$two = [
			'labels' => ['Q1', 'Q2', 'Q3', 'A very long category name'],
			'series' => [
				['name' => 'Revenue', 'values' => [120, 340.5, null, 90]],
				['name' => 'Cost', 'values' => [80, 100, 60, 0]],
			],
		];
		$one = ['labels' => ['North', 'South', 'East'], 'series' => [['name' => 'Share', 'values' => [50, 30, 20]]]];
		$many = ['labels' => array_map(static fn (int $i): string => 'L' . $i, range(1, 14)), 'series' => [['name' => 'n', 'values' => range(1, 14)]]];

		return [
			'bar-vertical'      => ['bar', $two, ['title' => 'Revenue and cost', 'valueFormat' => 'currency']],
			'bar-vertical-bare' => ['bar', $one, ['width' => 320, 'height' => 200]],
			'bar-many-labels'   => ['bar', $many, ['title' => 'Many']],
			'bar-horizontal'    => ['bar', $two, ['orientation' => 'horizontal', 'title' => 'Ranked', 'valueFormat' => 'decimal:1']],
			'bar-horizontal-bare' => ['bar', $one, ['orientation' => 'horizontal', 'palette' => ['#112233']]],
			'line'              => ['line', $two, ['title' => 'Trend', 'valueFormat' => 'percent', 'showLegend' => true]],
			'line-bare'         => ['line', $one, ['showLegend' => false]],
			'pie'               => ['pie', $one, ['title' => 'Split']],
			'pie-donut'         => ['pie', $one, ['donut' => true, 'width' => 300, 'height' => 300]],
			'pie-many'          => ['pie', $many, []],
			'unsupported'       => ['radar', $one, []],
			'empty'             => ['bar', ['labels' => [], 'series' => []], []],
		];
	}//end charts()

	/**
	 * The rendered SVG equals the golden fixture.
	 *
	 * @param string $type    Chart type
	 * @param array  $data    Chart data
	 * @param array  $options Rendering options
	 *
	 * @return void
	 */
	#[DataProvider('charts')]
	public function testRenderMatchesGolden(string $type, array $data, array $options): void {
		$name = (string)$this->dataName();
		$path = dirname(__DIR__, 3) . '/fixtures/charts/' . $name . '.svg';
		$svg  = (new ChartSvgRenderer())->render(type: $type, data: $data, options: $options);

		if (getenv('FILINQ_WRITE_GOLDEN') === '1') {
			file_put_contents($path, $svg);
		}

		$this->assertFileExists($path);
		$this->assertSame((string)file_get_contents($path), $svg);

	}//end testRenderMatchesGolden()
}//end class
