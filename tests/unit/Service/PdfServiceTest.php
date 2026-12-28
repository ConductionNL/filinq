<?php

/**
 * Unit tests for PdfService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\PdfHouseStyle;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for PdfService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PdfServiceTest extends TestCase {

	/**
	 * @var PdfService
	 */
	private PdfService $service;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * @var TemplateRenderer|MockObject
	 */
	private TemplateRenderer|MockObject $mockRenderer;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(LoggerInterface::class);
		$this->mockRenderer = $this->createMock(TemplateRenderer::class);

		$this->service = new PdfService(
			$this->mockLogger,
			$this->mockRenderer
		);

	}//end setUp()

	/**
	 * Test renderPdf generates valid PDF content
	 *
	 * @return void
	 */
	public function testRenderPdfGeneratesValidPdf(): void {
		$this->mockRenderer->method('renderTemplate')
			->willReturn('<html><body><h1>Test</h1></body></html>');

		$result = $this->service->renderPdf('<h1>{{ title }}</h1>', ['title' => 'Test']);

		$this->assertNotEmpty($result);
		// PDF files start with %PDF.
		$this->assertStringStartsWith('%PDF', $result);

	}//end testRenderPdfGeneratesValidPdf()

	/**
	 * Test renderPdf with custom options
	 *
	 * @return void
	 */
	public function testRenderPdfWithCustomOptions(): void {
		$this->mockRenderer->method('renderTemplate')
			->willReturn('<html><body>Landscape</body></html>');

		$result = $this->service->renderPdf(
			'<p>Test</p>',
			[],
			[
				'format' => 'A3',
				'orientation' => 'L',
				'title' => 'Test Document',
			]
		);

		$this->assertNotEmpty($result);
		$this->assertStringStartsWith('%PDF', $result);

	}//end testRenderPdfWithCustomOptions()

	/**
	 * Test renderPdf with empty template
	 *
	 * @return void
	 */
	public function testRenderPdfWithEmptyTemplate(): void {
		$this->mockRenderer->method('renderTemplate')
			->willReturn('');

		$result = $this->service->renderPdf('', []);

		$this->assertNotEmpty($result);
		$this->assertStringStartsWith('%PDF', $result);

	}//end testRenderPdfWithEmptyTemplate()

	/**
	 * Test renderPdf throws on renderer failure
	 *
	 * @return void
	 */
	public function testRenderPdfThrowsOnRendererFailure(): void {
		$this->expectException(\Exception::class);

		$this->mockRenderer->method('renderTemplate')
			->willThrowException(new \Exception('Template rendering failed'));

		$this->service->renderPdf('{{ invalid', []);

	}//end testRenderPdfThrowsOnRendererFailure()

	/**
	 * The mPDF page setup defaults to A4 portrait with 15 mm margins, and each request option overrides only itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-a4-portrait-with-default-margins
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-landscape-a3-with-custom-margins
	 */
	public function testThePageSetupDefaultsAndOverrides(): void {
		$config = new \ReflectionMethod($this->service, 'buildMpdfConfig');

		$default = $config->invoke($this->service, '/tmp/x', []);
		$this->assertSame(
			['tempDir' => '/tmp/x', 'format' => 'A4', 'orientation' => 'P', 'margin_top' => 15, 'margin_right' => 15, 'margin_bottom' => 15, 'margin_left' => 15],
			$default
		);

		$custom = $config->invoke($this->service, '/tmp/y', ['format' => 'A3', 'orientation' => 'L', 'margin' => ['top' => 5, 'right' => 6, 'bottom' => 7, 'left' => 8]]);
		$this->assertSame(
			['tempDir' => '/tmp/y', 'format' => 'A3', 'orientation' => 'L', 'margin_top' => 5, 'margin_right' => 6, 'margin_bottom' => 7, 'margin_left' => 8],
			$custom
		);

		$partial = $config->invoke($this->service, '/tmp/z', ['margin' => ['left' => 30]]);
		$this->assertSame([15, 15, 15, 30], [$partial['margin_top'], $partial['margin_right'], $partial['margin_bottom'], $partial['margin_left']]);

	}//end testThePageSetupDefaultsAndOverrides()

	/**
	 * Test that pdfa=true produces genuine PDF/A-3b output — regression
	 * guard for a pre-existing bug where buildMpdfConfig() enabled
	 * PDFA/PDFAauto but never set PDFAversion, so mPDF silently defaulted
	 * to PDF/A-1B even though this class's docblock has always promised
	 * PDF/A-3b (see also Pdfa3ConversionService, which shares this
	 * requirement for real archival compliance).
	 *
	 * @return void
	 */
	public function testRenderPdfWithPdfaOptionProducesPdfA3b(): void {
		$this->mockRenderer->method('renderTemplate')
			->willReturn('<html><body><h1>Archival</h1></body></html>');

		$result = $this->service->renderPdf('<h1>{{ title }}</h1>', ['title' => 'Archival'], ['pdfa' => true]);

		$this->assertStringStartsWith('%PDF', $result);
		$this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $result);
		$this->assertStringContainsString('<pdfaid:conformance>B</pdfaid:conformance>', $result);

	}//end testRenderPdfWithPdfaOptionProducesPdfA3b()

	/**
	 * The print CSS must NOT force whole tables onto a single page.
	 *
	 * `page-break-inside: avoid` on the `table` element made mPDF cram a
	 * large data table (e.g. the 696-row grondslagen summary) onto one
	 * page, rendering it unreadable. The avoid rule must apply to atomic
	 * blocks (figure/img/pre/blockquote) but not to `table`.
	 *
	 * @return void
	 */
	public function testBuildPrintCssDoesNotKeepWholeTablesOnOnePage(): void {
		$css = $this->service->buildPrintCss('A4', 'P');

		// The old, broken selector grouped `table` with the atomic blocks.
		$this->assertStringNotContainsString(
			'table, figure',
			$css,
			'The print CSS must not apply page-break-inside: avoid to whole tables.'
		);

		// The atomic-block avoid rule must still be present.
		$this->assertStringContainsString('figure, img, pre, blockquote', $css);

	}//end testBuildPrintCssDoesNotKeepWholeTablesOnOnePage()

	/**
	 * Large tables must paginate cleanly: rows stay intact and the column
	 * header repeats on every page the table spans.
	 *
	 * @return void
	 */
	public function testBuildPrintCssPaginatesLargeTables(): void {
		$css = $this->service->buildPrintCss('A4', 'P');

		// Rows are kept whole so cells never split across a page boundary.
		$this->assertMatchesRegularExpression(
			'/tr\s*\{[^}]*page-break-inside:\s*avoid/s',
			$css,
			'Table rows must carry page-break-inside: avoid.'
		);

		// mPDF repeats <thead> on each page when display is table-header-group.
		$this->assertMatchesRegularExpression(
			'/thead\s*\{[^}]*display:\s*table-header-group/s',
			$css,
			'Table headers must repeat across pages via table-header-group.'
		);

	}//end testBuildPrintCssPaginatesLargeTables()

	/**
	 * A house style's fonts set the families of the body and the headings,
	 * with filinq's font after them (templates-house-style-from-thematiq 2.1).
	 *
	 * @return void
	 */
	public function testApplyHouseStyleSetsTheFontFamilies(): void {
		$html = (new PdfHouseStyle())->apply(
			html: '<p>Brief</p>',
			options: ['fonts' => ['heading' => ['family' => 'Fira Sans', 'url' => null], 'body' => ['family' => 'Rijksoverheid Serif', 'url' => '/x']]]
		);

		$this->assertSame(
			expected: '<style>body { font-family: "Rijksoverheid Serif", dejavusans, sans-serif; }'
				. 'h1, h2, h3, h4, h5, h6 { font-family: "Fira Sans", dejavusans, sans-serif; }</style><p>Brief</p>',
			actual: $html
		);

	}//end testApplyHouseStyleSetsTheFontFamilies()

	/**
	 * A family name cannot close the CSS declaration it sits in, and a role
	 * without a family adds nothing.
	 *
	 * @return void
	 */
	public function testApplyHouseStyleStripsUnsafeFamilyCharacters(): void {
		$html = (new PdfHouseStyle())->apply(
			html: '<p>x</p>',
			options: ['fonts' => ['body' => ['family' => 'Evil"; } body { color: red'], 'heading' => ['family' => '  ']]]
		);

		$this->assertSame(
			expected: '<style>body { font-family: "Evil  body  color red", dejavusans, sans-serif; }</style><p>x</p>',
			actual: $html
		);

	}//end testApplyHouseStyleStripsUnsafeFamilyCharacters()

	/**
	 * A cover image gets a page of its own before the content, its URL escaped.
	 *
	 * @return void
	 */
	public function testApplyHouseStylePutsTheCoverOnItsOwnPage(): void {
		$html = (new PdfHouseStyle())->apply(
			html: '<p>Brief</p>',
			options: ['coverImage' => 'https://example.org/cover.png?a=1&b="2"']
		);

		$this->assertSame(
			expected: '<div class="filinq-cover" style="page-break-after: always; text-align: center;">'
				. '<img src="https://example.org/cover.png?a=1&amp;b=&quot;2&quot;" alt="" style="max-width: 100%;" /></div><p>Brief</p>',
			actual: $html
		);

	}//end testApplyHouseStylePutsTheCoverOnItsOwnPage()

	/**
	 * Without house style assets the HTML is unchanged.
	 *
	 * @return void
	 */
	public function testApplyHouseStyleLeavesHtmlAloneWithoutAssets(): void {
		$this->assertSame(expected: '<p>x</p>', actual: (new PdfHouseStyle())->apply(html: '<p>x</p>', options: []));
		$this->assertSame(
			expected: '<p>x</p>',
			actual: (new PdfHouseStyle())->apply(html: '<p>x</p>', options: ['fonts' => 'Arial', 'coverImage' => ' '])
		);

	}//end testApplyHouseStyleLeavesHtmlAloneWithoutAssets()

	/**
	 * A PDF rendered with a house style's fonts and cover still renders.
	 *
	 * @return void
	 */
	public function testRenderPdfWithHouseStyleAssetsGeneratesAPdf(): void {
		$pdf = $this->service->renderPdf(
			templateContent: '<h1>Besluit</h1><p>Tekst</p>',
			data: [],
			options: ['fonts' => ['heading' => ['family' => 'DejaVu Sans'], 'body' => ['family' => 'Unknown Family']]]
		);

		$this->assertStringStartsWith(prefix: '%PDF', string: $pdf);

	}//end testRenderPdfWithHouseStyleAssetsGeneratesAPdf()

	/**
	 * 🔴 AN HTML LONGER THAN THE BACKTRACK LIMIT STILL RENDERS. Forty
	 * separator sheets are more than 1,000,000 bytes of HTML, which mPDF
	 * refuses under the default `pcre.backtrack_limit`; the limit is raised
	 * for the call and put back after it.
	 *
	 * @spec openspec/specs/pdf-generation/spec.md
	 *
	 * @return void
	 */
	public function testAnHtmlLongerThanTheBacktrackLimitStillRenders(): void {
		$previous = ini_get(option: 'pcre.backtrack_limit');
		ini_set(option: 'pcre.backtrack_limit', value: '100000');
		try {
			$page = '<p>'.str_repeat(string: 'Separator sheet for box 117. ', times: 400).'</p>';
			$html = implode(separator: '<pagebreak />', array: array_fill(start_index: 0, count: 12, value: $page));
			$this->assertGreaterThan(expected: 100000, actual: strlen($html));

			$pdf = $this->service->generatePdfFromHtml(html: $html);

			$this->assertStringStartsWith(prefix: '%PDF', string: $pdf);
			$this->assertSame(expected: '100000', actual: ini_get(option: 'pcre.backtrack_limit'));
		} finally {
			ini_set(option: 'pcre.backtrack_limit', value: (string)$previous);
		}

	}//end testAnHtmlLongerThanTheBacktrackLimitStillRenders()

	/**
	 * The limit is only raised when the HTML needs it, and then to twice its length.
	 *
	 * @spec openspec/specs/pdf-generation/spec.md
	 *
	 * @return void
	 */
	public function testTheBacktrackLimitIsOnlyRaisedWhenNeeded(): void {
		$this->assertNull(actual: \OCA\Filinq\Service\MpdfHtmlWriter::backtrackLimitFor(htmlLength: 999, current: 1000000));
		$this->assertSame(expected: 3000000, actual: \OCA\Filinq\Service\MpdfHtmlWriter::backtrackLimitFor(htmlLength: 1500000, current: 1000000));

	}//end testTheBacktrackLimitIsOnlyRaisedWhenNeeded()

	/**
	 * Rendering to HTML hands the template and data to the renderer.
	 *
	 * @return void
	 */
	public function testRenderTemplateToHtmlDelegatesToTheRenderer(): void {
		$this->mockRenderer->expects($this->once())->method('renderTemplate')
			->with('<p>{{ a }}</p>', ['a' => 1])
			->willReturn('<p>1</p>');

		$this->assertSame('<p>1</p>', $this->service->renderTemplateToHtml('<p>{{ a }}</p>', ['a' => 1]));

	}//end testRenderTemplateToHtmlDelegatesToTheRenderer()

	/**
	 * The preview prefixes the rendered HTML with the print CSS for its page.
	 *
	 * @return void
	 */
	public function testRenderHtmlPreviewPrefixesThePrintCss(): void {
		$this->mockRenderer->method('renderTemplate')->willReturn('<p>body</p>');

		$this->assertSame(
			$this->service->buildPrintCss(format: 'A3', orientation: 'L') . '<p>body</p>',
			$this->service->renderHtmlPreview('<p/>', [], ['format' => 'A3', 'orientation' => 'L'])
		);
		$this->assertSame(
			$this->service->buildPrintCss(format: 'A4', orientation: 'P') . '<p>body</p>',
			$this->service->renderHtmlPreview('<p/>')
		);

	}//end testRenderHtmlPreviewPrefixesThePrintCss()

	/**
	 * Font roles that are not `{family}` objects add no style block.
	 *
	 * @return void
	 */
	public function testApplyHouseStyleIgnoresMalformedFontRoles(): void {
		$this->assertSame(
			'<p>x</p>',
			(new PdfHouseStyle())->apply(html: '<p>x</p>', options: ['fonts' => ['body' => 'Arial', 'heading' => ['family' => 7]]])
		);

	}//end testApplyHouseStyleIgnoresMalformedFontRoles()

	/**
	 * An mPDF configuration it refuses is logged and rethrown as a 500.
	 *
	 * @return void
	 */
	public function testCreateMpdfInstanceWrapsAnMpdfFailure(): void {
		$this->mockLogger->expects($this->once())->method('error')
			->with($this->stringStartsWith('mPDF instantiation failed: '));

		try {
			$this->service->createMpdfInstance(['format' => 'NO-SUCH-FORMAT']);
			$this->fail('An unknown page format must be refused.');
		} catch (\Exception $e) {
			$this->assertStringStartsWith('PDF generation failed: ', $e->getMessage());
			$this->assertSame(500, $e->getCode());
			$this->assertInstanceOf(\Mpdf\MpdfException::class, $e->getPrevious());
		}

	}//end testCreateMpdfInstanceWrapsAnMpdfFailure()

	/**
	 * A titled PDF/A instance carries its title, author and creator.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-pdf-title-metadata
	 */
	public function testCreateMpdfInstanceSetsTitleAndPdfaAuthorship(): void {
		$mpdf = $this->service->createMpdfInstance(['title' => 'Besluit', 'pdfa' => true]);

		$this->assertSame('Besluit', $mpdf->title);
		$this->assertSame('Filinq', $mpdf->author);
		$this->assertSame('Filinq PDF/A Generator', $mpdf->creator);

	}//end testCreateMpdfInstanceSetsTitleAndPdfaAuthorship()

	/**
	 * Without margins in the options every page margin is 15 mm; a given margin replaces only its own side.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-no-huisstijl-configured
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-a4-portrait-with-default-margins
	 */
	public function testPageMarginsDefaultToFifteenMillimetres(): void {
		$dir = sys_get_temp_dir() . '/filinq-mpdf-' . bin2hex(random_bytes(4));
		try {
			$defaults = $this->service->mpdfConfig($dir, []);
			$custom = $this->service->mpdfConfig($dir, ['margin' => ['top' => 30]]);
		} finally {
			@rmdir($dir . '/mpdf');
			@rmdir($dir);
		}

		foreach (['margin_top', 'margin_right', 'margin_bottom', 'margin_left'] as $side) {
			$this->assertSame(15, $defaults[$side], $side);
		}

		$this->assertSame([30, 15, 15, 15], [$custom['margin_top'], $custom['margin_right'], $custom['margin_bottom'], $custom['margin_left']]);

	}//end testPageMarginsDefaultToFifteenMillimetres()
	/**
	 * A missing temp directory is created, opened to everyone, and handed to mPDF as its tempDir.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-temp-directory-creation
	 */
	public function testAMissingTempDirectoryIsCreated(): void {
		$dir = sys_get_temp_dir() . '/filinq-mpdf-new-' . bin2hex(random_bytes(4)) . '/mpdf';
		$this->assertDirectoryDoesNotExist($dir);

		try {
			$config = $this->service->mpdfConfig($dir, []);
			clearstatcache();
			$this->assertDirectoryExists($dir);
			$this->assertSame('0777', substr(sprintf('%o', fileperms($dir)), -4));
			$this->assertSame($dir, $config['tempDir']);
		} finally {
			@rmdir($dir);
			@rmdir(dirname($dir));
		}

	}//end testAMissingTempDirectoryIsCreated()

	/**
	 * An existing temp directory with tighter permissions is opened to 0777 again, and generation proceeds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-temp-directory-already-exists
	 */
	public function testAnExistingTempDirectoryGetsItsPermissionsBack(): void {
		$dir = sys_get_temp_dir() . '/filinq-mpdf-old-' . bin2hex(random_bytes(4));
		mkdir($dir, 0700);

		try {
			$config = $this->service->mpdfConfig($dir, []);
			clearstatcache();
			$this->assertSame('0777', substr(sprintf('%o', fileperms($dir)), -4));
			$this->assertSame($dir, $config['tempDir']);
		} finally {
			@rmdir($dir);
		}

	}//end testAnExistingTempDirectoryGetsItsPermissionsBack()

	/**
	 * PdfService hands the template to TemplateRenderer and returns what it renders.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-templaterenderer-separation
	 */
	public function testPdfServiceDelegatesTemplateRenderingToTheTemplateRenderer(): void {
		$this->mockRenderer->expects($this->once())
			->method('renderTemplate')
			->with('<p>{{ name }}</p>', ['name' => 'Ada'])
			->willReturn('<p>Ada</p>');

		$this->assertSame('<p>Ada</p>', $this->service->renderTemplateToHtml('<p>{{ name }}</p>', ['name' => 'Ada']));

	}//end testPdfServiceDelegatesTemplateRenderingToTheTemplateRenderer()

	/**
	 * The Letter format gives a US Letter page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-generation/spec.md#scenario-letter-format
	 */
	public function testTheLetterFormatGivesAUsLetterPage(): void {
		$mpdf = $this->service->createMpdfInstance(['format' => 'Letter']);

		$this->assertEqualsWithDelta(215.9, (float)$mpdf->w, 0.1);
		$this->assertEqualsWithDelta(279.4, (float)$mpdf->h, 0.1);

	}//end testTheLetterFormatGivesAUsLetterPage()
}//end class
