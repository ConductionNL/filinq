<?php

/**
 * The pdf-generation scenarios that need the real template renderer under PdfService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/pdf-generation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Renders through PdfService with the real TemplateRenderer, so the data context really reaches the HTML.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\PdfService
 * @covers \OCA\Filinq\Service\TemplateRenderer
 * @uses   \OCA\Filinq\Service\Charts\CartesianChartRenderer
 * @uses   \OCA\Filinq\Service\Charts\CartesianFrame
 * @uses   \OCA\Filinq\Service\Charts\ChartLabelFormatter
 * @uses   \OCA\Filinq\Service\Charts\ChartLegendRenderer
 * @uses   \OCA\Filinq\Service\Charts\ChartSvgRenderer
 * @uses   \OCA\Filinq\Service\Charts\PieChartRenderer
 * @uses   \OCA\Filinq\Service\Charts\TableCellFormatter
 * @uses   \OCA\Filinq\Service\Charts\TableHtmlRenderer
 * @uses   \OCA\Filinq\Service\MpdfHtmlWriter
 * @uses   \OCA\Filinq\Service\PdfHouseStyle
 *
 * @spec openspec/specs/pdf-generation/spec.md
 */
class PdfGenerationScenariosTest extends TestCase {

	/**
	 * A template and its data become HTML with the data filled in, and then a PDF.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-render-pdf-from-template-and-data
	 */
	public function testATemplateAndItsDataBecomeAPdf(): void {
		$service = $this->service(logger: $this->createMock(originalClassName: LoggerInterface::class));

		$html = $service->renderTemplateToHtml(templateContent: '<h1>{{ title }}</h1>', data: ['title' => 'Hello']);
		$pdf  = $service->renderPdf(templateContent: '<h1>{{ title }}</h1>', data: ['title' => 'Hello']);

		$this->assertSame(expected: '<h1>Hello</h1>', actual: $html);
		$this->assertStringStartsWith(prefix: '%PDF', string: $pdf);

	}//end testATemplateAndItsDataBecomeAPdf()

	/**
	 * An if around a for renders every item of the list, and nothing for an empty list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-conditional-and-loop-rendering
	 */
	public function testAnIfAroundAForRendersEveryItem(): void {
		$template = '{% if items %}{% for item in items %}{{ item }}{% endfor %}{% endif %}';
		$renderer = $this->renderer(logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: 'abc', actual: $renderer->renderTemplate(templateContent: $template, data: ['items' => ['a', 'b', 'c']]));
		$this->assertSame(expected: '', actual: $renderer->renderTemplate(templateContent: $template, data: ['items' => []]));

	}//end testAnIfAroundAForRendersEveryItem()

	/**
	 * An mPDF failure while writing the PDF is logged as a generation failure and reaches the caller as a 500.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-mpdf-generation-failure
	 */
	public function testAnMpdfFailureDuringGenerationIsLoggedAndA500(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with($this->stringStartsWith(prefix: 'mPDF generation failed: '));

		try {
			$this->service(logger: $logger)->renderPdf(templateContent: '<p>x</p>', data: [], options: ['format' => 'NO-SUCH-FORMAT']);
			$this->fail(message: 'An unknown page format must fail the generation.');
		} catch (Exception $e) {
			$this->assertSame(expected: 500, actual: $e->getCode());
			$this->assertStringStartsWith(prefix: 'PDF generation failed: ', string: $e->getMessage());
		}

	}//end testAnMpdfFailureDuringGenerationIsLoggedAndA500()

	/**
	 * The PDF service over the real template renderer.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return PdfService
	 */
	private function service(LoggerInterface $logger): PdfService {
		return new PdfService(logger: $logger, templateRenderer: $this->renderer(logger: $logger));

	}//end service()

	/**
	 * The real template renderer.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return TemplateRenderer
	 */
	private function renderer(LoggerInterface $logger): TemplateRenderer {
		return new TemplateRenderer(logger: $logger, chartRenderer: new ChartSvgRenderer(), tableRenderer: new TableHtmlRenderer());

	}//end renderer()
}//end class
