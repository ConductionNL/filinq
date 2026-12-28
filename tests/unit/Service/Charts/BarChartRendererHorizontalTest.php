<?php

/**
 * Unit tests for the horizontal bars of BarChartRenderer.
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

namespace OCA\Filinq\Tests\Unit\Service\Charts;

use OCA\Filinq\Service\Charts\BarChartRenderer;
use OCA\Filinq\Service\Charts\CartesianChartRenderer;
use OCA\Filinq\Service\Charts\CartesianFrame;
use OCA\Filinq\Service\Charts\ChartDataNormalizer;
use OCA\Filinq\Service\Charts\ChartInput;
use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartLegendRenderer;
use OCA\Filinq\Service\Charts\ChartPalette;
use OCA\Filinq\Service\Charts\ChartRequest;
use OCA\Filinq\Service\Charts\ChartScale;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\LineChartRenderer;
use OCA\Filinq\Service\Charts\PieChartRenderer;
use OCA\Filinq\Service\Charts\SvgBox;
use OCA\Filinq\Service\Charts\SvgPoint;
use OCA\Filinq\Service\Charts\SvgPrimitives;
use OCA\Filinq\Service\Charts\SvgSize;
use OCA\Filinq\Service\Charts\SvgText;
use OCA\Filinq\Service\Charts\SvgTextStyle;
use OCA\Filinq\Service\Charts\ThousandsFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A horizontal bar chart draws a labelled row per category and a bar only where a value exists.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Charts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/template-charts/spec.md
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(BarChartRenderer::class)]
#[UsesClass(CartesianChartRenderer::class)]
#[UsesClass(CartesianFrame::class)]
#[UsesClass(ChartDataNormalizer::class)]
#[UsesClass(ChartInput::class)]
#[UsesClass(ChartLabelFormatter::class)]
#[UsesClass(ChartLegendRenderer::class)]
#[UsesClass(ChartPalette::class)]
#[UsesClass(ChartRequest::class)]
#[UsesClass(ChartScale::class)]
#[UsesClass(ChartSvgRenderer::class)]
#[UsesClass(LineChartRenderer::class)]
#[UsesClass(PieChartRenderer::class)]
#[UsesClass(SvgBox::class)]
#[UsesClass(SvgPoint::class)]
#[UsesClass(SvgPrimitives::class)]
#[UsesClass(SvgSize::class)]
#[UsesClass(SvgText::class)]
#[UsesClass(SvgTextStyle::class)]
#[UsesClass(ThousandsFormatter::class)]
class BarChartRendererHorizontalTest extends TestCase {

	/**
	 * The SVG of a horizontal bar chart over the given values.
	 *
	 * @param array<int, int|null> $values The first series' values.
	 *
	 * @return string The SVG.
	 */
	private function render(array $values): string {
		$labels = array_map(static fn (int $i): string => 'Rij' . $i, array_keys($values));
		$data = ['labels' => $labels, 'series' => [['name' => 'Zaken', 'values' => $values]]];

		return (new ChartSvgRenderer())->render(type: 'bar', data: $data, options: ['orientation' => 'horizontal', 'showLegend' => false]);

	}//end render()

	/**
	 * Every category is labelled; a gap gets a label and no bar.
	 *
	 * @return void
	 */
	public function testAGapKeepsItsLabelAndDrawsNoBar(): void {
		$svg = $this->render([10, null, 5]);

		self::assertStringContainsString('>Rij0<', $svg);
		self::assertStringContainsString('>Rij1<', $svg);
		self::assertStringContainsString('>Rij2<', $svg);
		self::assertSame(3, substr_count($svg, '<rect'), 'the background and two bars');
		self::assertSame(2, substr_count($svg, 'fill="#21468B"'));

	}//end testAGapKeepsItsLabelAndDrawsNoBar()

	/**
	 * A negative value is drawn as an empty bar, never with a negative width.
	 *
	 * @return void
	 */
	public function testANegativeValueNeverGetsANegativeWidth(): void {
		$svg = $this->render([10, -4]);

		self::assertStringNotContainsString('width="-', $svg);
		self::assertStringContainsString('width="0"', $svg);

	}//end testANegativeValueNeverGetsANegativeWidth()
}//end class
