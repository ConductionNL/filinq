<?php

/**
 * Tests for OfficeChartFiller (office-charts-and-images REQ-DDTCH-003).
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Charts\ChartDataNormalizer;
use OCA\Filinq\Service\Charts\ChartRenderError;
use OCA\Filinq\Service\Office\OfficeChartFiller;
use PhpOffice\PhpWord\Element\Chart;
use PhpOffice\PhpWord\TemplateProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ZipArchive;

/**
 * A `${chart:key}` placeholder becomes a native Word chart part, and a bad
 * context becomes a visible marker plus a warning.
 */
#[CoversClass(OfficeChartFiller::class)]
#[UsesClass(ChartDataNormalizer::class)]
#[UsesClass(ChartRenderError::class)]
class OfficeTemplateChartTest extends TestCase {

	private const FIXTURE = __DIR__ . '/../../sample-documents/chart-template.docx';

	/**
	 * Temp files written by a test.
	 *
	 * @var string[]
	 */
	private array $tempFiles = [];

	/**
	 * Remove the files a test wrote.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->tempFiles as $file) {
			@unlink($file);
		}

		$this->tempFiles = [];
	}

	/**
	 * The shipped PhpWord has setChart() taking a Chart element, for every type we map to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-charts/spec.md#scenario-phpword-chart-capability-is-pinned
	 */
	public function testSetChartCapabilityPinned(): void {
		$this->assertTrue(method_exists(TemplateProcessor::class, 'setChart'));

		$method = new ReflectionMethod(TemplateProcessor::class, 'setChart');
		$params = $method->getParameters();
		$this->assertCount(2, $params);
		$this->assertTrue($params[1]->getType()?->allowsNull() === false);
		$this->assertTrue(is_a(Chart::class, (string)$params[1]->getType(), true));

		foreach (['column', 'bar', 'line', 'pie'] as $type) {
			$chart = new Chart($type, ['a', 'b'], [1, 2]);
			$this->assertSame($type, $chart->getType());

			$processor = new TemplateProcessor(self::FIXTURE);
			$processor->setChart('chart:bezwaren', $chart);
			$parts = $this->chartParts(parts: $this->savedParts(processor: $processor));
			$this->assertCount(1, $parts, 'one chart part for type ' . $type);
		}
	}

	/**
	 * A valid context fills the fixture with a native chart part holding the data.
	 *
	 * @return void
	 */
	public function testValidContextWritesNativeChartPart(): void {
		$processor = new TemplateProcessor(self::FIXTURE);
		$warnings  = $this->filler()->fill(
			processor: $processor,
			charts: [
				'bezwaren' => [
					'type'    => 'bar',
					'data'    => [
						'labels' => ['Q1', 'Q2', 'Q3'],
						'series' => [['name' => 'Bezwaren', 'values' => [4, 7, 2]]],
					],
					'options' => ['title' => 'Bezwaren per kwartaal'],
				],
			]
		);

		$this->assertSame([], $warnings);
		$this->assertNotContains('chart:bezwaren', $processor->getVariables());

		$parts = $this->chartParts(parts: $this->savedParts(processor: $processor));
		$this->assertCount(1, $parts);
		$chartXml = array_values($parts)[0];
		$this->assertMatchesRegularExpression('#^word/charts/chart\d+\.xml$#', array_keys($parts)[0]);
		$this->assertStringContainsString('<c:barChart>', $chartXml);
		$this->assertStringContainsString('<c:barDir val="col"/>', $chartXml);
		$this->assertStringContainsString('Q2', $chartXml);
		$this->assertStringContainsString('Bezwaren per kwartaal', $chartXml);
	}

	/**
	 * Horizontal orientation is a Word bar chart, pie keeps only the first series.
	 *
	 * @return void
	 */
	public function testBuildMapsOrientationAndPie(): void {
		$data = [
			'labels' => ['a', 'b'],
			'series' => [['name' => 'one', 'values' => [1, null]], ['name' => 'two', 'values' => [3, 4]]],
		];

		$horizontal = $this->filler()->build(type: 'bar', data: $data, options: ['orientation' => 'horizontal']);
		$this->assertInstanceOf(Chart::class, $horizontal);
		$this->assertSame('bar', $horizontal->getType());
		$this->assertCount(2, $horizontal->getSeries());
		$this->assertSame([1.0, 0.0], $horizontal->getSeries()[0]['values']);
		$this->assertTrue($horizontal->getStyle()->isShowLegend());

		$pie = $this->filler()->build(type: 'pie', data: $data);
		$this->assertInstanceOf(Chart::class, $pie);
		$this->assertSame('pie', $pie->getType());
		$this->assertCount(1, $pie->getSeries());
		$this->assertSame('one', $pie->getSeries()[0]['name']);

		$line = $this->filler()->build(type: 'line', data: ['labels' => ['a'], 'series' => [['values' => [1]]]]);
		$this->assertInstanceOf(Chart::class, $line);
		$this->assertFalse($line->getStyle()->isShowLegend());
	}

	/**
	 * An unsupported type is an error naming the type.
	 *
	 * @return void
	 */
	public function testUnsupportedTypeIsAnError(): void {
		$result = $this->filler()->build(type: 'radar', data: ['labels' => ['a'], 'series' => [['values' => [1]]]]);

		$this->assertInstanceOf(ChartRenderError::class, $result);
		$this->assertSame('chart error: unsupported chart type "%s"', $result->message);
		$this->assertSame(['radar'], $result->parameters);
	}

	/**
	 * A missing or malformed context leaves the marker text and a warning, no chart part.
	 *
	 * @return void
	 */
	public function testBadContextLeavesMarkerAndWarning(): void {
		$processor = new TemplateProcessor(self::FIXTURE);
		$warnings  = $this->filler()->fill(
			processor: $processor,
			charts: ['bezwaren' => ['type' => 'bar', 'data' => ['labels' => ['Q1']]]]
		);

		$this->assertSame(['chart error: data must include "labels" and "series"'], $warnings);
		$saved = $this->savedParts(processor: $processor);
		$this->assertSame([], $this->chartParts(parts: $saved));
		$this->assertStringContainsString(
			'[chart error: data must include "labels" and "series"]',
			$saved['word/document.xml']
		);

		$missing = new TemplateProcessor(self::FIXTURE);
		$this->assertSame(['chart error: no data'], $this->filler()->fill(processor: $missing, charts: []));
	}

	/**
	 * A chart PhpWord cannot place leaves the "could not be placed" marker and its warning.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-office-charts-and-images/specs/template-charts/spec.md#REQ-DDTCH-003
	 */
	public function testAChartThatCannotBePlacedLeavesMarkerAndWarning(): void {
		$processor = new class(self::FIXTURE) extends TemplateProcessor {
			/**
			 * Refuse every chart, as PhpWord does on a part it cannot write.
			 *
			 * @param string $search The placeholder.
			 * @param mixed  $chart  The chart.
			 *
			 * @return void
			 */
			public function setChart($search, $chart): void {
				throw new \RuntimeException('cannot place ' . $search);
			}
		};

		$warnings = $this->filler()->fill(
			processor: $processor,
			charts: [
				'bezwaren' => [
					'type' => 'bar',
					'data' => ['labels' => ['Q1'], 'series' => [['name' => 'Bezwaren', 'values' => [4]]]],
				],
			]
		);

		$this->assertSame(expected: ['chart error: the chart could not be placed'], actual: $warnings);
		$saved = $this->savedParts(processor: $processor);
		$this->assertSame(expected: [], actual: $this->chartParts(parts: $saved));
		$this->assertStringContainsString(needle: '[chart error: the chart could not be placed]', haystack: $saved['word/document.xml']);
	}

	/**
	 * Only `${chart:…}` placeholders are touched; other variables stay for the value pass.
	 *
	 * @return void
	 */
	public function testOtherPlaceholdersAreLeftAlone(): void {
		$processor = new TemplateProcessor(self::FIXTURE);
		$this->filler()->fill(processor: $processor, charts: []);

		$variables = $processor->getVariables();
		$this->assertContains('image:logo', $variables);
		$this->assertContains('zaak.nummer', $variables);
		$this->assertContains('block_besluiten', $variables);
	}

	/**
	 * Past the per-document maximum every further chart is a translated marker and warning.
	 *
	 * @return void
	 */
	public function testChartsPastTheMaximumAreTranslatedMarkers(): void {
		$variables = [];
		$charts    = [];
		for ($index = 1; $index <= OfficeChartFiller::MAX_CHARTS_PER_DOCUMENT + 1; $index++) {
			$variables[] = 'chart:c' . $index;
			$charts['c' . $index] = ['type' => 'bar', 'data' => ['labels' => ['a'], 'series' => [['values' => [1]]]]];
		}

		$processor = $this->createMock(TemplateProcessor::class);
		$processor->method('getVariables')->willReturn($variables);
		$processor->expects($this->exactly(OfficeChartFiller::MAX_CHARTS_PER_DOCUMENT))->method('setChart');
		$processor->expects($this->once())->method('setValue')->with('chart:c21', '[NL: chart error: document exceeds the maximum of %s charts/20]');
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => 'NL: ' . $text . '/' . implode(',', $parameters));

		$warnings = (new OfficeChartFiller(normalizer: new ChartDataNormalizer(), l10n: $l10n))->fill(processor: $processor, charts: $charts);

		$this->assertSame(['NL: chart error: document exceeds the maximum of %s charts/20'], $warnings);
	}

	/**
	 * Data and options of the wrong type are read as empty; without a translator parameters are filled in.
	 *
	 * @return void
	 */
	public function testWrongTypedDataAndOptionsAreReadAsEmpty(): void {
		$processor = $this->createMock(TemplateProcessor::class);
		$processor->method('getVariables')->willReturn(['chart:a', 'chart:b']);
		$processor->expects($this->never())->method('setChart');

		$warnings = $this->filler()->fill(
			processor: $processor,
			charts: [
				'a' => ['type' => 'bar', 'data' => 'labels', 'options' => 'wide'],
				'b' => ['type' => 'donut', 'data' => ['labels' => ['a'], 'series' => [['values' => [1]]]]],
			]
		);

		$this->assertSame(['chart error: data must include "labels" and "series"', 'chart error: unsupported chart type "donut"'], $warnings);
	}

	/**
	 * Whole positive sizes are applied to the chart; others are ignored.
	 *
	 * @return void
	 */
	public function testPositiveWholeSizesAreApplied(): void {
		$data = ['labels' => ['a'], 'series' => [['values' => [1]]]];

		$sized = $this->filler()->build(type: 'line', data: $data, options: ['width' => 4000000, 'height' => 2000000, 'title' => 'Trend']);
		$this->assertInstanceOf(Chart::class, $sized);
		$this->assertSame(4000000, $sized->getStyle()->getWidth());
		$this->assertSame(2000000, $sized->getStyle()->getHeight());
		$this->assertSame('Trend', $sized->getStyle()->getTitle());

		$default = $this->filler()->build(type: 'line', data: $data);
		$ignored = $this->filler()->build(type: 'line', data: $data, options: ['width' => '400', 'height' => -1]);
		$this->assertSame($default->getStyle()->getWidth(), $ignored->getStyle()->getWidth());
		$this->assertSame($default->getStyle()->getHeight(), $ignored->getStyle()->getHeight());
	}

	/**
	 * Build the filler under test with the real normalizer.
	 *
	 * @return OfficeChartFiller
	 */
	private function filler(): OfficeChartFiller {
		return new OfficeChartFiller(normalizer: new ChartDataNormalizer());
	}

	/**
	 * Save the processor (a TemplateProcessor saves once) and return every part, keyed by zip path.
	 *
	 * @param TemplateProcessor $processor The filled template.
	 *
	 * @return array<string, string>
	 */
	private function savedParts(TemplateProcessor $processor): array {
		$path = (string)tempnam(sys_get_temp_dir(), 'filinq-chart');
		$this->tempFiles[] = $path;
		$processor->saveAs($path);

		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$parts = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);
			$parts[$name] = (string)$zip->getFromName($name);
		}

		$zip->close();
		return $parts;
	}

	/**
	 * The chart parts of a saved document.
	 *
	 * @param array<string, string> $parts The saved parts.
	 *
	 * @return array<string, string>
	 */
	private function chartParts(array $parts): array {
		return array_filter($parts, static fn (string $name): bool => str_starts_with($name, 'word/charts/'), ARRAY_FILTER_USE_KEY);
	}
}
