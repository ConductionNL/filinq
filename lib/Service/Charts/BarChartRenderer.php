<?php

/**
 * Bar Chart Renderer
 *
 * Draws the bar chart type as self-contained SVG in both orientations:
 * vertical (grouped by series) and horizontal (the ranked-list orientation,
 * first series only).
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
 * Renders bar charts as deterministic SVG.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Charts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-28-template-charts/tasks.md#task-1.1
 */
class BarChartRenderer extends CartesianChartRenderer {

	/**
	 * Render a bar chart (vertical, grouped by series; or horizontal, first
	 * series only — the ranked-list orientation).
	 *
	 * @param ChartRequest $chart The normalized data, palette, canvas size and options.
	 *
	 * @return string SVG markup.
	 *
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-001
	 */
	public function render(ChartRequest $chart): string {
		if (($chart->options['orientation'] ?? 'vertical') === 'horizontal') {
			return $this->renderHorizontal(chart: $chart);
		}

		$showLegend = $this->showsLegend(chart: $chart);
		$plot = $this->scaledPlot(chart: $chart, showLegend: $showLegend);

		$parts = [];
		$parts[] = $this->frame->render(chart: $chart, plot: $plot);
		$parts[] = $this->drawBars(chart: $chart, plot: $plot);

		if ($showLegend === true) {
			$parts[] = $this->legend->render(chart: $chart, x: $plot['marginLeft']);
		}

		$parts[] = '</svg>';

		return implode('', $parts);
	}//end render()

	/**
	 * Draw the grouped bars plus their value and category labels.
	 *
	 * @param ChartRequest $chart The normalized data, palette and value format.
	 * @param array $plot Geometry from {@see CartesianFrame::layout()} plus the axis ceiling `niceMax`.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawBars(ChartRequest $chart, array $plot): string {
		$labels = $chart->normalized['labels'];
		$numLabels = count($labels);
		$groupWidth = $plot['plotWidth'] / max(1, $numLabels);
		$group = $this->groupGeometry(chart: $chart, plot: $plot, groupWidth: $groupWidth);

		$parts = [];
		for ($i = 0; $i < $numLabels; $i++) {
			$group['index'] = $i;
			$group['groupX'] = $plot['marginLeft'] + ($i * $groupWidth);
			$parts[] = $this->drawGroup(chart: $chart, group: $group);

			if ($group['labelled'] === true) {
				$parts[] = $this->categoryLabel(text: $labels[$i], centerX: $group['groupX'] + ($groupWidth / 2), baselineY: $group['baselineY']);
			}
		}

		return implode('', $parts);
	}//end drawBars()

	/**
	 * Derive the bar geometry shared by every category group.
	 *
	 * @param ChartRequest $chart The normalized data (category and series counts).
	 * @param array $plot Geometry from {@see CartesianFrame::layout()} plus the axis ceiling `niceMax`.
	 * @param float $groupWidth The width of one category group.
	 *
	 * @return array The axis ceiling, plot height, baseline, bar gap and width, and whether labels fit.
	 */
	private function groupGeometry(ChartRequest $chart, array $plot, float $groupWidth): array {
		$barGap = $groupWidth * 0.18;

		return [
			'niceMax' => $plot['niceMax'],
			'plotHeight' => $plot['plotHeight'],
			'baselineY' => $plot['baselineY'],
			'barGap' => $barGap,
			'barWidth' => ($groupWidth - (2 * $barGap)) / max(1, count($chart->normalized['series'])),
			'labelled' => (count($chart->normalized['labels']) <= ChartLabelFormatter::MAX_LABELLED_ENTRIES),
		];
	}//end groupGeometry()

	/**
	 * Draw one category label under its group.
	 *
	 * @param string $text The category label.
	 * @param float $centerX The x of the group's centre.
	 * @param float $baselineY The y of the axis baseline.
	 *
	 * @return string SVG markup fragment.
	 */
	private function categoryLabel(string $text, float $centerX, float $baselineY): string {
		return $this->svg->textEl(
			position: new SvgPoint(x: $centerX, y: $baselineY + 16),
			text: new SvgText(content: $this->labels->truncate(text: $text, max: 14), style: SvgTextStyle::LabelMiddle)
		);
	}//end categoryLabel()

	/**
	 * Draw the bars of one category, each with its value label when there is room.
	 *
	 * @param ChartRequest $chart The normalized data, palette and value format.
	 * @param array $group The category index and x, plus the bar geometry drawBars() derived.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawGroup(ChartRequest $chart, array $group): string {
		$parts = [];
		foreach ($chart->normalized['series'] as $s => $oneSeries) {
			$value = $oneSeries['values'][$group['index']] ?? null;
			if ($value === null) {
				continue;
			}

			$barHeight = max(0.0, (($value / $group['niceMax']) * $group['plotHeight']));
			$x = $group['groupX'] + $group['barGap'] + ($s * $group['barWidth']);
			$y = $group['baselineY'] - $barHeight;

			$parts[] = $this->svg->rectEl(
				box: new SvgBox(origin: new SvgPoint(x: $x, y: $y), size: new SvgSize(width: $group['barWidth'] * 0.86, height: $barHeight)),
				color: $chart->color(index: $s)
			);

			if ($group['labelled'] === true && $barHeight > 12) {
				$parts[] = $this->svg->textEl(
					position: new SvgPoint(x: $x + (((float)$group['barWidth'] * 0.86) / 2.0), y: (float)$y - 4.0),
					text: new SvgText(content: $this->labels->formatValue(value: $value, format: $chart->valueFormat()), style: SvgTextStyle::LabelMiddle)
				);
			}
		}

		return implode('', $parts);
	}//end drawGroup()

	/**
	 * Render a horizontal bar chart (ranked-list orientation, first series only).
	 *
	 * @param ChartRequest $chart The normalized data, palette, canvas size and options.
	 *
	 * @return string SVG markup.
	 */
	private function renderHorizontal(ChartRequest $chart): string {
		$width = $chart->width;
		$title = $chart->title();

		$parts = [];
		$parts[] = $this->svg->svgOpenTag(width: $width, height: $chart->height);

		if ($title !== '') {
			$parts[] = $this->svg->textEl(position: new SvgPoint(x: $width / 2, y: 18), text: new SvgText(content: $title, style: SvgTextStyle::Title));
		}

		$parts[] = $this->drawRows(chart: $chart, geometry: $this->horizontalGeometry(chart: $chart));

		$parts[] = '</svg>';

		return implode('', $parts);
	}//end renderHorizontal()

	/**
	 * The geometry of a horizontal bar chart: margins, plot width, row height and the axis ceiling.
	 *
	 * @param ChartRequest $chart The normalized data and canvas size.
	 *
	 * @return array<string, float|int> marginTop, marginLeft, plotWidth, rowHeight, niceMax.
	 */
	private function horizontalGeometry(ChartRequest $chart): array {
		$marginTop = 14;
		if ($chart->title() !== '') {
			$marginTop = 34;
		}

		$marginLeft = 130;
		$plotHeight = (float)max(1, $chart->height - $marginTop - 12);

		$numericValues = array_filter($chart->normalized['series'][0]['values'], static fn ($v) => $v !== null);
		if ($numericValues === []) {
			$numericValues = [0];
		}

		return [
			'marginTop' => $marginTop,
			'marginLeft' => $marginLeft,
			'plotWidth' => (float)max(1, $chart->width - $marginLeft - 50),
			'rowHeight' => ((float)$plotHeight / (float)max(1, count($chart->normalized['labels']))),
			'niceMax' => $this->scale->axisCeiling(value: (float)max($numericValues)),
		];

	}//end horizontalGeometry()

	/**
	 * Draw one labelled horizontal bar row per category.
	 *
	 * Draws the first series (null marks a gap) in the first palette color.
	 *
	 * @param ChartRequest $chart The labels, first-series values, palette and value format.
	 * @param array $geometry `{marginTop, marginLeft, plotWidth, rowHeight, niceMax}`.
	 *
	 * @return string SVG markup fragment.
	 */
	private function drawRows(ChartRequest $chart, array $geometry): string {
		$numLabels = count($chart->normalized['labels']);
		$parts = [];
		for ($i = 0; $i < $numLabels; $i++) {
			$row = ($geometry + ['row' => $i]);
			$parts[] = $this->rowLabel(chart: $chart, row: $row);
			$parts[] = $this->rowBar(chart: $chart, row: $row);
		}

		return implode('', $parts);
	}//end drawRows()

	/**
	 * Draw the category label of one horizontal bar row.
	 *
	 * @param ChartRequest $chart The labels.
	 * @param array $row The geometry plus the `row` index.
	 *
	 * @return string SVG markup fragment.
	 */
	private function rowLabel(ChartRequest $chart, array $row): string {
		$rowY = $row['marginTop'] + ($row['row'] * $row['rowHeight']);

		return $this->svg->textEl(
			position: new SvgPoint(x: (float)$row['marginLeft'] - 8.0, y: (float)$rowY + ((float)$row['rowHeight'] / 2.0) + 3.0),
			text: new SvgText(content: $this->labels->truncate(text: $chart->normalized['labels'][$row['row']], max: 22), style: SvgTextStyle::LabelEnd)
		);
	}//end rowLabel()

	/**
	 * Draw the bar and value label of one row; nothing for a gap.
	 *
	 * @param ChartRequest $chart The first-series values, palette and value format.
	 * @param array $row The geometry plus the `row` index.
	 *
	 * @return string SVG markup fragment, empty when the row has no value.
	 */
	private function rowBar(ChartRequest $chart, array $row): string {
		$value = ($chart->normalized['series'][0]['values'][$row['row']] ?? null);
		if ($value === null) {
			return '';
		}

		$marginLeft = $row['marginLeft'];
		$barHeight = $row['rowHeight'] * 0.6;
		$barWidth = max(0.0, (($value / $row['niceMax']) * $row['plotWidth']));
		$barY = ($row['marginTop'] + ($row['row'] * $row['rowHeight'])) + (($row['rowHeight'] - $barHeight) / 2);
		$bar = new SvgBox(origin: new SvgPoint(x: $marginLeft, y: $barY), size: new SvgSize(width: $barWidth, height: $barHeight));

		return $this->svg->rectEl(box: $bar, color: $chart->palette[0]) . $this->svg->textEl(
			position: new SvgPoint(x: (float)$marginLeft + (float)$barWidth + 6.0, y: (float)$barY + ((float)$barHeight / 2.0) + 3.0),
			text: new SvgText(content: $this->labels->formatValue(value: $value, format: $chart->valueFormat()), style: SvgTextStyle::LabelStart)
		);
	}//end rowBar()
}//end class
