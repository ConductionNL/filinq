<?php

/**
 * Filinq ChartXmlBuilder
 *
 * Builds the DrawingML chart part for a validated chart definition.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

/**
 * The chart part XML, split from ChartCodec so that class keeps to the package plumbing.
 *
 * Values are written as caches only (`<c:numCache>` / `<c:strCache>`); see ChartCodec
 * for why there is no embedded workbook.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 *
 * @spec openspec/specs/document-chart-embedding/spec.md
 */
class ChartXmlBuilder {

	/**
	 * Chart types this builder can write, mapped to their DrawingML element.
	 *
	 * @var array<string, string>
	 */
	public const TYPES = [
		'bar' => 'c:barChart',
		'line' => 'c:lineChart',
		'pie' => 'c:pieChart',
	];

	/**
	 * Types that carry a category and a value axis.
	 *
	 * A pie chart has neither, and emitting axis references for one produces a
	 * file Word opens with a repair prompt.
	 *
	 * @var array<int, string>
	 */
	private const AXIAL_TYPES = ['bar', 'line'];

	/**
	 * Category axis id.
	 *
	 * @var int
	 */
	private const CAT_AXIS_ID = 111111111;

	/**
	 * Value axis id.
	 *
	 * @var int
	 */
	private const VAL_AXIS_ID = 222222222;

	/**
	 * Build the chart part XML.
	 *
	 * @param array $chart The validated chart definition.
	 *
	 * @return string The chart XML.
	 *
	 * @spec openspec/specs/document-chart-embedding/spec.md
	 */
	public function build(array $chart): string {
		$title = $this->titleXml(title: (string)$chart['title']);

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" '
			. 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
			. 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<c:chart>' . $title . '<c:plotArea><c:layout/>' . $this->plotXml(chart: $chart) . '</c:plotArea>'
			. '<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart></c:chartSpace>';
	}//end build()

	/**
	 * The plot element for the chart type, followed by its axes when the type has any.
	 *
	 * @param array $chart The validated chart definition.
	 *
	 * @return string The plot XML.
	 */
	private function plotXml(array $chart): string {
		$element = self::TYPES[$chart['type']];

		return sprintf('<%s>', $element)
			. self::groupingXml(type: $chart['type'])
			. '<c:varyColors val="0"/>'
			. $this->allSeriesXml(chart: $chart)
			. $this->axisIdsXml(type: $chart['type'])
			. sprintf('</%s>', $element)
			. $this->axesXml(type: $chart['type']);
	}//end plotXml()

	/**
	 * The axis references inside the plot element, or '' for a type without axes.
	 *
	 * @param string $type The chart type.
	 *
	 * @return string The axis id XML.
	 */
	private function axisIdsXml(string $type): string {
		if (in_array($type, self::AXIAL_TYPES, true) === false) {
			return '';
		}

		return sprintf('<c:axId val="%d"/><c:axId val="%d"/>', self::CAT_AXIS_ID, self::VAL_AXIS_ID);
	}//end axisIdsXml()

	/**
	 * The axis definitions after the plot element, or '' for a type without axes.
	 *
	 * @param string $type The chart type.
	 *
	 * @return string The axes XML.
	 */
	private function axesXml(string $type): string {
		if (in_array($type, self::AXIAL_TYPES, true) === false) {
			return '';
		}

		return $this->buildAxes();
	}//end axesXml()

	/**
	 * Every series element of the chart, in order.
	 *
	 * @param array $chart The validated chart definition.
	 *
	 * @return string The series XML.
	 */
	private function allSeriesXml(array $chart): string {
		$series = '';
		foreach ($chart['series'] as $index => $entry) {
			$series .= $this->buildSeries(index: (int)$index, entry: $entry, categories: $chart['categories']);
		}

		return $series;
	}//end allSeriesXml()

	/**
	 * The grouping elements a chart type carries: a clustered column bar, a standard line, nothing else.
	 *
	 * @param string $type The chart type.
	 *
	 * @return string The grouping XML.
	 */
	private static function groupingXml(string $type): string {
		if ($type === 'bar') {
			return '<c:barDir val="col"/><c:grouping val="clustered"/>';
		}

		if ($type === 'line') {
			return '<c:grouping val="standard"/>';
		}

		return '';

	}//end groupingXml()

	/**
	 * The chart title XML, or '' when the chart has no title.
	 *
	 * @param string $title The chart title.
	 *
	 * @return string The title XML.
	 */
	private function titleXml(string $title): string {
		if ($title === '') {
			return '';
		}

		return sprintf(
			'<c:title><c:tx><c:rich><a:bodyPr/><a:p><a:r><a:t>%s</a:t></a:r></a:p></c:rich></c:tx>'
			. '<c:overlay val="0"/></c:title><c:autoTitleDeleted val="0"/>',
			$this->escape(value: $title)
		);

	}//end titleXml()

	/**
	 * Build one series element.
	 *
	 * @param int $index The series index.
	 * @param array $entry The series definition.
	 * @param array $categories The category labels.
	 *
	 * @return string The series XML.
	 */
	private function buildSeries(int $index, array $entry, array $categories): string {
		$column = chr((66 + $index));

		return sprintf(
			'<c:ser><c:idx val="%1$d"/><c:order val="%1$d"/>%2$s%3$s%4$s</c:ser>',
			$index,
			$this->seriesNameXml(column: $column, name: $entry['name']),
			$this->seriesCategoriesXml(categories: $categories),
			$this->seriesValuesXml(column: $column, values: $entry['values'], rows: (count($categories) + 1))
		);
	}//end buildSeries()

	/**
	 * The series name element.
	 *
	 * The `c:f` formula references a sheet that does not exist in this package,
	 * which is legal: suites render from the cache and only consult the formula
	 * when a user asks to edit the data. The reference is kept because omitting
	 * it makes some readers treat the series as having no source at all.
	 *
	 * @param string $column The worksheet column letter the series would sit in.
	 * @param string $name   The series name.
	 *
	 * @return string The name XML.
	 */
	private function seriesNameXml(string $column, string $name): string {
		return sprintf(
			'<c:tx><c:strRef><c:f>Sheet1!$%1$s$1</c:f><c:strCache><c:ptCount val="1"/>'
			. '<c:pt idx="0"><c:v>%2$s</c:v></c:pt></c:strCache></c:strRef></c:tx>',
			$column,
			$this->escape(value: $name)
		);
	}//end seriesNameXml()

	/**
	 * The series category element, with its cached labels.
	 *
	 * @param array $categories The category labels.
	 *
	 * @return string The category XML.
	 */
	private function seriesCategoriesXml(array $categories): string {
		$points = $this->pointsXml(items: $categories);

		return sprintf(
			'<c:cat><c:strRef><c:f>Sheet1!$A$2:$A$%1$d</c:f><c:strCache><c:ptCount val="%2$d"/>%3$s'
			. '</c:strCache></c:strRef></c:cat>',
			(count($categories) + 1),
			count($categories),
			$points
		);
	}//end seriesCategoriesXml()

	/**
	 * The series value element, with its cached numbers.
	 *
	 * @param string $column The worksheet column letter the series would sit in.
	 * @param array  $values The series values.
	 * @param int    $rows   The last worksheet row (the category count plus the header row).
	 *
	 * @return string The value XML.
	 */
	private function seriesValuesXml(string $column, array $values, int $rows): string {
		$points = $this->pointsXml(items: $values);

		return sprintf(
			'<c:val><c:numRef><c:f>Sheet1!$%1$s$2:$%1$s$%2$d</c:f><c:numCache>'
			. '<c:formatCode>General</c:formatCode><c:ptCount val="%3$d"/>%4$s</c:numCache></c:numRef></c:val>',
			$column,
			$rows,
			($rows - 1),
			$points
		);
	}//end seriesValuesXml()

	/**
	 * Build the category and value axes.
	 *
	 * @return string The axis XML.
	 */
	private function buildAxes(): string {
		return sprintf(
			'<c:catAx><c:axId val="%1$d"/><c:scaling><c:orientation val="minMax"/></c:scaling>'
			. '<c:delete val="0"/><c:axPos val="b"/><c:crossAx val="%2$d"/></c:catAx>'
			. '<c:valAx><c:axId val="%2$d"/><c:scaling><c:orientation val="minMax"/></c:scaling>'
			. '<c:delete val="0"/><c:axPos val="l"/><c:crossAx val="%1$d"/></c:valAx>',
			self::CAT_AXIS_ID,
			self::VAL_AXIS_ID
		);
	}//end buildAxes()

	/**
	 * The cached points for a list, one per entry.
	 *
	 * @param array $items The labels or numbers.
	 *
	 * @return string The points XML.
	 */
	private function pointsXml(array $items): string {
		return implode(
			'',
			array_map(
				fn (int|string $position, mixed $item): string => $this->pointXml(position: $position, value: (string)$item),
				array_keys($items),
				$items
			)
		);
	}//end pointsXml()

	/**
	 * One cached point.
	 *
	 * @param int|string $position The zero-based point index.
	 * @param string     $value    The point value, escaped here.
	 *
	 * @return string The point XML.
	 */
	private function pointXml(int|string $position, string $value): string {
		return sprintf('<c:pt idx="%d"><c:v>%s</c:v></c:pt>', (int)$position, $this->escape(value: $value));
	}//end pointXml()

	/**
	 * XML-escape a value.
	 *
	 * @param string $value The value.
	 *
	 * @return string The escaped value.
	 */
	private function escape(string $value): string {
		return htmlspecialchars($value, (ENT_QUOTES | ENT_XML1), 'UTF-8');
	}//end escape()
}//end class
