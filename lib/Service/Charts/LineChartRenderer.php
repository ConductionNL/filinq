<?php

/**
 * Line Chart Renderer
 *
 * Draws the line chart type as self-contained SVG: one polyline per series
 * with a break wherever a point was skipped, plus point markers.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Charts
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/template-charts/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Charts;

/**
 * Renders line charts as deterministic SVG.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Charts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-28-template-charts/tasks.md#task-1.1
 */
class LineChartRenderer extends CartesianChartRenderer {

	/**
	 * Render a line chart (one polyline per series, gaps for skipped values).
	 *
	 * @param ChartRequest $chart The normalized data, palette, canvas size and options.
	 *
	 * @return string SVG markup.
	 *
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-001
	 */
	public function render(ChartRequest $chart): string {
		$labels = $chart->normalized['labels'];
		$showLegend = $this->showsLegend(chart: $chart);
		$plot = $this->scaledPlot(chart: $chart, showLegend: $showLegend);
		$plot['stepX'] = $plot['plotWidth'] / max(1, ($this->lineSteps(numLabels: count($labels))));

		$parts = [];
		$parts[] = $this->frame->render(chart: $chart, plot: $plot);
		$parts[] = $this->drawSeries(chart: $chart, plot: $plot);
		$parts[] = $this->drawCategoryLabels(labels: $labels, plot: $plot);

		if ($showLegend === true) {
			$parts[] = $this->legend->render(chart: $chart, x: $plot['marginLeft']);
		}

		$parts[] = '</svg>';

		return implode('', $parts);
	}//end render()

	/**
	 * The number of x-axis intervals between the category positions.
	 *
	 * @param int $numLabels Number of category labels.
	 *
	 * @return int The interval count (at least 1).
	 */
	private function lineSteps(int $numLabels): int {
		if (($numLabels - 1) > 0) {
			return ($numLabels - 1);
		}

		return 1;
	}//end lineSteps()

	/**
	 * Draw one polyline (broken at skipped points) plus point markers per series.
	 *
	 * @param ChartRequest $chart The normalized series, labels and palette.
	 * @param array $plot Geometry from {@see CartesianFrame::layout()} plus the axis
	 *                    ceiling `niceMax` and the category distance `stepX`.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawSeries(ChartRequest $chart, array $plot): string {
		$parts = [];
		$numSeries = count($chart->normalized['series']);
		for ($s = 0; $s < $numSeries; $s++) {
			$parts[] = $this->drawOneSeries(chart: $chart, plot: ($plot + ['series' => $s]));
		}

		return implode('', $parts);
	}//end drawSeries()

	/**
	 * Draw the polyline segments and point markers of one series.
	 *
	 * @param ChartRequest $chart The normalized series, labels and palette.
	 * @param array $plot The plot from {@see drawSeries()} plus the index `series` to draw.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawOneSeries(ChartRequest $chart, array $plot): string {
		$color = $chart->color(index: $plot['series']);
		$segments = $this->segmentsOf(chart: $chart, plot: $plot);
		$parts = [];
		foreach ($segments as $segment) {
			$parts[] = $this->svg->polylineEl(points: $segment, color: $color);
		}

		foreach (array_merge([], ...$segments) as [$px, $py]) {
			$parts[] = $this->svg->circleEl(circle: new SvgCircle(center: new SvgPoint(x: $px, y: $py), radius: 2.5), color: $color);
		}

		return implode('', $parts);
	}//end drawOneSeries()

	/**
	 * The plotted points of one series, as runs of consecutive values (a missing value ends a run).
	 *
	 * @param ChartRequest $chart The normalized series and labels.
	 * @param array $plot The plot from {@see drawSeries()} plus the index `series` to draw.
	 *
	 * @return array<int, array<int, array{0: float|int, 1: float|int}>> The runs of [x, y] points.
	 */
	private function segmentsOf(ChartRequest $chart, array $plot): array {
		$values = ($chart->normalized['series'][$plot['series']]['values'] ?? []);
		$segments = [[]];
		for ($i = 0, $numLabels = count($chart->normalized['labels']); $i < $numLabels; $i++) {
			$value = $values[$i] ?? null;
			if ($value === null) {
				$segments[] = [];
				continue;
			}

			$segments[array_key_last($segments)][] = [$this->xAt(plot: $plot, index: $i), $this->yAt(plot: $plot, value: $value)];
		}

		return array_values(array_filter($segments, static fn (array $run): bool => $run !== []));
	}//end segmentsOf()

	/**
	 * The x coordinate of a category on the line.
	 *
	 * @param array $plot  The plot geometry.
	 * @param int   $index The category index.
	 *
	 * @return float|int The x coordinate.
	 */
	private function xAt(array $plot, int $index): float|int {
		return $plot['marginLeft'] + ($index * $plot['stepX']);
	}//end xAt()

	/**
	 * The y coordinate of a value on the line.
	 *
	 * @param array $plot  The plot geometry.
	 * @param mixed $value The value (a number).
	 *
	 * @return float|int The y coordinate.
	 */
	private function yAt(array $plot, mixed $value): float|int {
		return $plot['baselineY'] - (($value / $plot['niceMax']) * $plot['plotHeight']);
	}//end yAt()

	/**
	 * Draw the x-axis category labels, bounded by the label-volume cap.
	 *
	 * @param array $labels Category labels.
	 * @param array $plot Geometry from {@see CartesianFrame::layout()} plus the category distance `stepX`.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawCategoryLabels(array $labels, array $plot): string {
		$stepX = $plot['stepX'];
		$numLabels = count($labels);
		if ($numLabels > ChartLabelFormatter::MAX_LABELLED_ENTRIES) {
			return '';
		}

		$parts = [];
		for ($i = 0; $i < $numLabels; $i++) {
			$parts[] = $this->svg->textEl(
				position: new SvgPoint(x: $plot['marginLeft'] + ($i * $stepX), y: $plot['baselineY'] + 16),
				text: new SvgText(content: $this->labels->truncate(text: $labels[$i], max: 14), style: SvgTextStyle::LabelMiddle)
			);
		}

		return implode('', $parts);
	}//end drawCategoryLabels()
}//end class
