<?php

/**
 * Real-output check of the PDF/A-3 conversion paths against veraPDF.
 *
 * The other unit tests mock veraPDF, so nothing proves that what mPDF writes
 * is conformant. This test converts a small fixed corpus with `convertHtml()`
 * and `convertExistingPdf()` and runs the veraPDF command line on every output
 * with the PDF/A-3b profile. It skips unless VERAPDF_BIN names the executable;
 * the `verapdf-corpus` workflow installs it and sets the variable.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\VeraPdf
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

namespace OCA\Filinq\Tests\Unit\Service\VeraPdf;

use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\Pdfa3ConversionService;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use OCP\Files\File;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/pdfa3-conversion/spec.md
 */
#[Group('verapdf')]
final class Pdfa3ConversionCorpusTest extends TestCase {

	/**
	 * The conversion service over a real mPDF, with only the Nextcloud boundary mocked.
	 *
	 * @var Pdfa3ConversionService
	 */
	private Pdfa3ConversionService $service;

	/**
	 * The PDF generator used to make a source PDF.
	 *
	 * @var PdfService
	 */
	private PdfService $pdfService;

	/**
	 * The veraPDF executable, from VERAPDF_BIN.
	 *
	 * @var string
	 */
	private string $verapdf;

	/**
	 * Skip without veraPDF and build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$bin = (string) getenv('VERAPDF_BIN');
		if ($bin === '' || is_executable($bin) === false) {
			self::markTestSkipped('VERAPDF_BIN does not name a veraPDF executable.');
		}

		$this->verapdf = $bin;
		$config        = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $default
		);
		$logger = $this->createMock(LoggerInterface::class);

		$this->pdfService = new PdfService(
			$logger,
			new TemplateRenderer($logger, new ChartSvgRenderer(), new TableHtmlRenderer())
		);
		$this->service    = new Pdfa3ConversionService($this->pdfService, $config, $logger);

	}//end setUp()

	/**
	 * Every HTML document of the corpus converts to a PDF/A-3b file that veraPDF accepts.
	 *
	 * @return void
	 */
	public function testEveryRenderedDocumentPassesVeraPdf(): void {
		$documents = glob(__DIR__ . '/../../../fixtures/verapdf/corpus/*.html');
		self::assertCount(3, $documents, 'the corpus holds three HTML documents');

		foreach ($documents as $path) {
			$result = $this->service->convertHtml(html: (string) file_get_contents($path), metadata: ['title' => basename($path)]);
			$check  = $this->check(bytes: $result['content']);
			self::assertSame(0, $check['exit'], basename($path) . ' fails PDF/A-3b: ' . $check['output']);
		}

	}//end testEveryRenderedDocumentPassesVeraPdf()

	/**
	 * An imported PDF whose fonts are embedded converts to a file veraPDF accepts.
	 *
	 * @return void
	 */
	public function testAnImportedPdfWithEmbeddedFontsPassesVeraPdf(): void {
		$source = $this->pdfService->generatePdfFromHtml(
			html: (string) file_get_contents(__DIR__ . '/../../../fixtures/verapdf/corpus/decision-letter.html'),
			options: ['title' => 'Source']
		);
		$file   = $this->createMock(File::class);
		$file->method('getSize')->willReturn(strlen($source));
		$file->method('getContent')->willReturn($source);
		$file->method('getName')->willReturn('source.pdf');

		$result = $this->service->convertExistingPdf(source: $file);
		$check  = $this->check(bytes: $result['content']);

		self::assertSame(0, $check['exit'], 'the imported conversion fails PDF/A-3b: ' . $check['output']);

	}//end testAnImportedPdfWithEmbeddedFontsPassesVeraPdf()

	/**
	 * An imported PDF converted with an archival identifier still passes veraPDF.
	 *
	 * The identifier is written into the XMP packet in a namespace of its own, so the packet
	 * must declare it in a PDF/A extension schema (rules 6.6.2.3.1-1 and 6.6.2.3.1-2).
	 *
	 * @return void
	 */
	public function testAnImportedPdfWithAnIdentifierPassesVeraPdf(): void {
		$source = $this->pdfService->generatePdfFromHtml(
			html: (string) file_get_contents(__DIR__ . '/../../../fixtures/verapdf/corpus/decision-letter.html'),
			options: ['title' => 'Source']
		);
		$file   = $this->createMock(File::class);
		$file->method('getSize')->willReturn(strlen($source));
		$file->method('getContent')->willReturn($source);
		$file->method('getName')->willReturn('source.pdf');

		$result = $this->service->convertExistingPdf(source: $file, metadata: ['identifier' => 'ZAAK-2026-001']);
		$check  = $this->check(bytes: $result['content']);

		self::assertSame(0, $check['exit'], 'the conversion with an identifier fails PDF/A-3b: ' . $check['output']);

	}//end testAnImportedPdfWithAnIdentifierPassesVeraPdf()

	/**
	 * A source whose fonts are not embedded is reported by veraPDF, not passed.
	 *
	 * The fixture is the unembedded-font source the veraPDF report parser tests use. The
	 * verdict is kept on the conformance report and `filinq.pdfa3.strict_verify` stops the
	 * conversion; both are covered with a mocked veraPDF in Pdfa3OutputVerifierTest.
	 *
	 * @return void
	 */
	public function testASourceWithoutEmbeddedFontsFailsVeraPdf(): void {
		$bytes = (string) file_get_contents(__DIR__ . '/../../../sample-documents/pdfa/pdfa3b-imported-unembedded-font.pdf');
		$check = $this->check(bytes: $bytes);

		self::assertSame(1, $check['exit'], 'veraPDF must fail a PDF whose fonts are not embedded');
		self::assertStringContainsString('FAIL', $check['output']);

	}//end testASourceWithoutEmbeddedFontsFailsVeraPdf()

	/**
	 * Run veraPDF with the PDF/A-3b profile on a PDF byte string.
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return array{exit:int,output:string} The exit status (0 conformant, 1 not) and the text report.
	 */
	private function check(string $bytes): array {
		$base = tempnam(sys_get_temp_dir(), 'filinq-vera-');
		$path = $base . '.pdf';
		rename($base, $path);
		file_put_contents($path, $bytes);
		$output = [];
		$exit   = 0;
		exec(escapeshellarg($this->verapdf) . ' --flavour 3b --format text ' . escapeshellarg($path) . ' 2>/dev/null', $output, $exit);
		unlink($path);

		return ['exit' => $exit, 'output' => implode("\n", $output)];

	}//end check()
}//end class
