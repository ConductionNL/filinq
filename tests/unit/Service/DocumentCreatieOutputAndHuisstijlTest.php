<?php

/**
 * Document creation output: a beschikking merged from a zaak's data, the PDF
 * default and the huisstijl that is applied without the template author
 * hardcoding it (document-creatie-sjablonen REQ-DCS-02, REQ-DCS-03, REQ-DCS-04).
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

use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\SvgRasterizer;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\Conversion\HtmlToOfficeConverter;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\DocumentRenderPipeline;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\Support\PdfRendering;
use OCA\Filinq\Service\TemplateRenderer;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The render pipeline over the real Twig renderer and the real mPDF service.
 */
class DocumentCreatieOutputAndHuisstijlTest extends TestCase {

	/**
	 * A template body that carries no brand element of its own.
	 */
	private const BODY = '<p>Geachte {{ aanvrager.naam }},</p><p>Uw aanvraag is ontvangen.</p>';

	/**
	 * The pipeline over a real renderer and a real PdfService; the office
	 * converter and the rasterizer must never be reached on a PDF or HTML run.
	 *
	 * @return DocumentRenderPipeline
	 */
	private function pipeline(): DocumentRenderPipeline {
		$container = $this->createMock(ContainerInterface::class);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn([]);
		$renderer = new TemplateRenderer(new NullLogger(), new ChartSvgRenderer(), new TableHtmlRenderer());

		$rasterizer = $this->createMock(SvgRasterizer::class);
		$rasterizer->expects($this->never())->method('rasterizeInlineSvg');
		$office = $this->createMock(HtmlToOfficeConverter::class);
		$office->expects($this->never())->method('toOdt');
		$office->expects($this->never())->method('toDocx');

		return new DocumentRenderPipeline(
			new PdfRendering(renderer: $renderer, pdf: new PdfService(new NullLogger(), $renderer)),
			new DocumentObjectServiceResolver($container, $appManager),
			new NullLogger(),
			$rasterizer,
			null,
			$office
		);
	}//end pipeline()

	/**
	 * The format "pdf" is produced by PdfService through mPDF: the bytes that
	 * come back are a PDF, and no office conversion runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-pdf-output-default
	 */
	public function testThePdfFormatIsRenderedByMpdfAndReturnedAsAPdfBinary(): void {
		$pipeline = $this->pipeline();
		$rendered = $pipeline->renderWithHuisstijl(templateContent: self::BODY, data: ['aanvrager' => ['naam' => 'Jan Jansen']], huisstijl: null);

		$pdf = $pipeline->produceOutput(htmlContent: $rendered['html'], format: 'pdf', pdfOptions: ['format' => 'A4', 'orientation' => 'P']);

		$this->assertStringStartsWith('%PDF-', $pdf);
		// mPDF names itself as the producer, UTF-16BE encoded.
		$this->assertStringContainsString("/Producer (\xfe\xff\x00m\x00P\x00D\x00F", $pdf);
		$this->assertSame(1, $pipeline->describeOutput(content: $pdf, format: 'pdf')['pageCount']);
	}//end testThePdfFormatIsRenderedByMpdfAndReturnedAsAPdfBinary()

	/**
	 * A huisstijl brings its logo, colour, fonts, margins, header and footer
	 * into the document while the template body names none of them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-huisstijl-applied-to-letter
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-automatic-huisstijl-application
	 */
	public function testAHuisstijlAppliesLogoColoursFontsHeaderAndFooterWithoutTheTemplateNamingThem(): void {
		$pipeline = $this->pipeline();
		$huisstijl = [
			'id' => 'hs-1',
			'logoUrl' => 'https://gemeente.example/logo.png',
			'primaryColor' => '#01689b',
			'headerHtml' => '<header style="color: {{ huisstijl.primaryColor }}"><img src="{{ huisstijl.logoUrl }}" alt="Gemeente"></header>',
			'footerHtml' => '<footer>Gemeente Voorbeeld, Postbus 1</footer>',
			'defaultMargins' => ['top' => 30, 'right' => 20, 'bottom' => 25, 'left' => 20],
			'fonts' => [
				'heading' => ['family' => 'Fira Sans', 'url' => null],
				'body' => ['family' => 'Source Sans', 'url' => null],
			],
		];

		$rendered = $pipeline->renderWithHuisstijl(templateContent: self::BODY, data: ['aanvrager' => ['naam' => 'Jan Jansen']], huisstijl: $huisstijl);
		$options = $pipeline->buildPdfOptions(template: ['name' => 'Ontvangstbevestiging', 'content' => self::BODY], huisstijl: $huisstijl, options: []);

		$this->assertStringNotContainsString('huisstijl', self::BODY);
		$this->assertStringStartsWith('<header style="color: #01689b"><img src="https://gemeente.example/logo.png"', $rendered['html']);
		$this->assertStringContainsString('<p>Geachte Jan Jansen,</p>', $rendered['html']);
		$this->assertStringEndsWith('<footer>Gemeente Voorbeeld, Postbus 1</footer>', $rendered['html']);
		$this->assertSame(['top' => 30, 'right' => 20, 'bottom' => 25, 'left' => 20], $options['margin']);
		$this->assertSame('Fira Sans', $options['fonts']['heading']['family']);
		$this->assertSame('Source Sans', $options['fonts']['body']['family']);
	}//end testAHuisstijlAppliesLogoColoursFontsHeaderAndFooterWithoutTheTemplateNamingThem()

	/**
	 * Without a huisstijl the body is rendered alone with the default page
	 * settings, and the result is still a readable one-page PDF.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-no-huisstijl-configured
	 */
	public function testWithoutAHuisstijlDefaultStylingStillGivesAValidReadablePdf(): void {
		$pipeline = $this->pipeline();

		$rendered = $pipeline->renderWithHuisstijl(templateContent: self::BODY, data: ['aanvrager' => ['naam' => 'Jan Jansen']], huisstijl: null);
		$options = $pipeline->buildPdfOptions(template: ['content' => self::BODY], huisstijl: null, options: []);
		$pdf = $pipeline->produceOutput(htmlContent: $rendered['html'], format: 'pdf', pdfOptions: $options);

		$this->assertSame('<p>Geachte Jan Jansen,</p><p>Uw aanvraag is ontvangen.</p>', $rendered['html']);
		$this->assertSame([], $rendered['warnings']);
		$this->assertSame(['format' => 'A4', 'orientation' => 'P'], $options);
		$this->assertStringStartsWith('%PDF-', $pdf);
		$this->assertStringContainsString('%%EOF', $pdf);
		$this->assertSame(1, $pipeline->describeOutput(content: $pdf, format: 'pdf')['pageCount']);
	}//end testWithoutAHuisstijlDefaultStylingStillGivesAValidReadablePdf()

	/**
	 * A beschikking template merges the zaak's aanvrager, loops its activiteiten and
	 * shows only the section for the zaak's type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-generate-a-beschikking-from-a-zaak
	 */
	public function testABeschikkingIsMergedFromTheZaaksData(): void {
		$template = '<h1>Beschikking</h1><p>Aan {{ zaak.aanvrager.naam }}</p>'
			. '<ul>{% for activiteit in zaak.activiteiten %}<li>{{ activiteit.omschrijving }}</li>{% endfor %}</ul>'
			. '{% if zaak.zaaktype == \'omgevingsvergunning\' %}<p>Besluit: {{ zaak.besluit.uitkomst }}</p>{% endif %}'
			. '{% if zaak.zaaktype == \'subsidie\' %}<p>Subsidiebedrag</p>{% endif %}';
		$zaak = [
			'zaaktype' => 'omgevingsvergunning',
			'aanvrager' => ['naam' => 'Jan Jansen'],
			'activiteiten' => [['omschrijving' => 'Bouwen'], ['omschrijving' => 'Kappen']],
			'besluit' => ['uitkomst' => 'verleend'],
		];

		$rendered = $this->pipeline()->renderWithHuisstijl(templateContent: $template, data: ['zaak' => $zaak], huisstijl: null);

		$this->assertSame(
			'<h1>Beschikking</h1><p>Aan Jan Jansen</p><ul><li>Bouwen</li><li>Kappen</li></ul><p>Besluit: verleend</p>',
			$rendered['html']
		);
		$this->assertSame([], $rendered['warnings']);
	}//end testABeschikkingIsMergedFromTheZaaksData()
}//end class
