<?php

/**
 * Pie Chart Renderer
 *
 * Draws the pie (and donut) chart type as self-contained SVG from the first
 * series of a normalized chart payload.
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
 * Renders pie and donut charts as deterministic SVG.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Charts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-28-template-charts/tasks.md#task-1.1
 */
class PieChartRenderer {

	/**
	 * SVG element builders.
	 *
	 * @var SvgPrimitives
	 */
	private readonly SvgPrimitives $svg;

	/**
	 * Label text formatter.
	 *
	 * @var ChartLabelFormatter
	 */
	private readonly ChartLabelFormatter $labels;

	/**
	 * Constructor.
	 *
	 * Collaborators are pure, stateless helpers with no I/O, so they are
	 * composed here rather than injected — this keeps the public constructor
	 * argument-free for both the DI container and direct instantiation.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->svg = new SvgPrimitives();
		$this->labels = new ChartLabelFormatter();

	}//end __construct()

	/**
	 * Render a pie (or donut) chart from the first series.
	 *
	 * @param ChartRequest $chart The normalized data, palette, canvas size and options.
	 *
	 * @return string|ChartRenderError SVG markup, or the reason no chart could
	 *                                 be drawn (the caller renders a placeholder).
	 *
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-001
	 */
	public function render(ChartRequest $chart): string|ChartRenderError {
		$pie = $this->collectSlices(labels: $chart->normalized['labels'], values: $chart->normalized['series'][0]['values']);
		if ($pie['total'] <= 0.0 || $pie['slices'] === []) {
			return new ChartRenderError(message: 'chart error: no data');
		}

		$showLegend = (bool)($chart->options['showLegend'] ?? true);

		$pie['geometry'] = $this->geometry(chart: $chart, showLegend: $showLegend);

		$parts = [$this->svg->svgOpenTag(width: $chart->width, height: $chart->height)];
		$parts[] = $this->drawTitle(chart: $chart);
		$parts[] = $this->drawSlices(pie: $pie, chart: $chart);
		$parts[] = $this->drawHole(geometry: $pie['geometry']);

		if ($showLegend === true) {
			$parts[] = $this->drawLegend(pie: $pie, chart: $chart);
		}

		$parts[] = '</svg>';

		return implode('', $parts);
	}//end render()

	/**
	 * Render the chart title, or nothing when the chart has none.
	 *
	 * @param ChartRequest $chart The chart whose title and width place the text.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawTitle(ChartRequest $chart): string {
		$title = $chart->title();
		if ($title === '') {
			return '';
		}

		return $this->svg->textEl(position: new SvgPoint(x: $chart->width / 2, y: 18), text: new SvgText(content: $title, style: SvgTextStyle::Title));
	}//end drawTitle()

	/**
	 * Render the white donut hole, or nothing for a plain pie.
	 *
	 * @param array $geometry The geometry from {@see geometry()}.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawHole(array $geometry): string {
		if ($geometry['innerRadius'] <= 0.0) {
			return '';
		}

		return $this->svg->circleEl(
			circle: new SvgCircle(center: new SvgPoint(x: $geometry['cx'], y: $geometry['cy']), radius: $geometry['innerRadius']),
			color: '#FFFFFF'
		);
	}//end drawHole()

	/**
	 * The width reserved for the legend column.
	 *
	 * @param int $width Canvas width.
	 * @param bool $showLegend Whether a legend column is drawn.
	 *
	 * @return int Pixels, 0 without a legend.
	 */
	private function legendWidth(int $width, bool $showLegend): int {
		if ($showLegend === false) {
			return 0;
		}

		return min(220, (int)((float)$width * 0.4));

	}//end legendWidth()

	/**
	 * Collect the drawable (positive) slices and their total.
	 *
	 * @param array $labels Category labels.
	 * @param array $values First-series values.
	 *
	 * @return array{slices: array<int, array{label: string, value: float}>, total: float}
	 */
	private function collectSlices(array $labels, array $values): array {
		$slices = [];
		$total = 0.0;
		foreach ($values as $i => $value) {
			if ($value === null || $value <= 0.0) {
				continue;
			}

			$slices[] = [
				'label' => $labels[$i],
				'value' => $value,
			];
			$total += $value;
		}

		return [
			'slices' => $slices,
			'total' => $total,
		];

	}//end collectSlices()

	/**
	 * Compute the pie geometry: plot area, center, radius, and donut hole.
	 *
	 * A title widens the top margin; the `donut` option punches out a hole.
	 *
	 * @param ChartRequest $chart The chart: its title, donut option and canvas size.
	 * @param bool $showLegend Whether a legend column is drawn.
	 *
	 * @return array{marginTop: int, plotWidth: float, cx: float, cy: float, radius: float, innerRadius: float}
	 */
	private function geometry(ChartRequest $chart, bool $showLegend): array {
		$width = $chart->width;
		$marginTop = 14;
		if ($chart->title() !== '') {
			$marginTop = 34;
		}

		$plotWidth = (float)($width - $this->legendWidth(width: $width, showLegend: $showLegend));
		$plotHeight = (float)($chart->height - $marginTop - 14);
		$radius = max(10.0, ((min($plotWidth, $plotHeight) / 2.0) - 8.0));

		$innerRadius = 0.0;
		if ((bool)($chart->options['donut'] ?? false) === true) {
			$innerRadius = $radius * 0.55;
		}

		return [
			'marginTop' => $marginTop,
			'plotWidth' => $plotWidth,
			'cx' => ($plotWidth / 2.0),
			'cy' => ((float)$marginTop + ($plotHeight / 2.0)),
			'radius' => $radius,
			'innerRadius' => $innerRadius,
		];

	}//end geometry()

	/**
	 * Render the pie/donut slice shapes: a single non-zero slice as a full
	 * `<circle>` (the 360° sweep arc-math edge case), otherwise one `<path>`
	 * arc sector per slice.
	 *
	 * @param array $pie `{slices, total, geometry}`: the slices (already filtered
	 *                   to non-zero, positive values), their sum, and the
	 *                   geometry from {@see geometry()}.
	 * @param ChartRequest $chart The chart whose palette colors the slices.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawSlices(array $pie, ChartRequest $chart): string {
		$slices = $pie['slices'];
		$total = $pie['total'];
		$geometry = $pie['geometry'];
		$circle = new SvgCircle(center: new SvgPoint(x: $geometry['cx'], y: $geometry['cy']), radius: $geometry['radius']);

		if (count($slices) === 1) {
			return $this->svg->circleEl(circle: $circle, color: $chart->palette[0]);
		}

		$parts = [];
		$angle = -90.0;
		foreach ($slices as $index => $slice) {
			$endAngle = $angle + ((($slice['value'] / $total) * 360.0));
			$parts[] = $this->svg->pieSliceEl(
				sector: new SvgSector(circle: $circle, arc: new SvgArc(startAngle: $angle, endAngle: $endAngle)),
				color: $chart->color(index: (int)$index)
			);
			$angle = $endAngle;
		}

		return implode('', $parts);
	}//end drawSlices()

	/**
	 * Render the slice legend column with per-slice percentage shares.
	 *
	 * @param array $pie `{slices, total, geometry}` as built by {@see render()}.
	 * @param ChartRequest $chart The chart whose palette colors the legend.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawLegend(array $pie, ChartRequest $chart): string {
		$total = $pie['total'];
		$legendX = $pie['geometry']['plotWidth'] + 12;
		$legendY = $pie['geometry']['marginTop'] + 6;

		$parts = [];
		$shown = 0;
		foreach ($pie['slices'] as $index => $slice) {
			if ($shown >= ChartLabelFormatter::MAX_LABELLED_ENTRIES) {
				break;
			}

			$percent = round(($slice['value'] / $total) * 100);
			$rowY = $legendY + ($shown * 16);

			$parts[] = $this->svg->rectEl(
				box: new SvgBox(origin: new SvgPoint(x: $legendX, y: $rowY - 8), size: new SvgSize(width: 10, height: 10)),
				color: $chart->color(index: (int)$index)
			);
			$parts[] = $this->svg->textEl(
				position: new SvgPoint(x: (float)$legendX + 14.0, y: (float)$rowY + 1.0),
				text: new SvgText(content: $this->labels->truncate(text: $slice['label'], max: 20) . ' (' . (int)$percent . '%)', style: SvgTextStyle::LabelStart)
			);
			$shown++;
		}//end foreach

		return implode('', $parts);
	}//end drawLegend()
}//end class
