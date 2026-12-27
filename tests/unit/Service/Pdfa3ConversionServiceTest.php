<?php

/**
 * Unit tests for Pdfa3ConversionService
 *
 * Exercises the real mPDF + FPDI conversion pipeline (mirroring
 * PdfServiceTest's convention of running mPDF for real rather than
 * mocking it) — only the Nextcloud-framework boundary (OCP\Files\File,
 * IAppConfig, LoggerInterface) is mocked.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\Pdfa3ConversionException;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\Pdfa3ConversionService;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use OCP\Files\File;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Unit tests for Pdfa3ConversionService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class Pdfa3ConversionServiceTest extends TestCase {

	/**
	 * @var Pdfa3ConversionService
	 */
	private Pdfa3ConversionService $service;

	/**
	 * @var PdfService
	 */
	private PdfService $pdfService;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $mockAppConfig;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Per-test config overrides, consulted by the IAppConfig mock's
	 * getValueString() callback so individual tests can tighten a cap
	 * (e.g. max_attachment_bytes) without a bespoke mock per test.
	 *
	 * @var array<string, string>
	 */
	private array $configOverrides = [];

	/**
	 * Set up test environment. PdfService is real (it only wraps
	 * TemplateRenderer + mPDF, no NC services), matching PdfServiceTest's
	 * own setup, so Pdfa3ConversionService gets the real bundled DejaVu
	 * font directory via PdfService::getFontDirectory().
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->configOverrides = [];

		$this->mockAppConfig = $this->createMock(IAppConfig::class);
		$this->mockAppConfig->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					return $this->configOverrides[$key] ?? $default;
				}
			);

		$this->mockLogger = $this->createMock(LoggerInterface::class);

		$this->pdfService = new PdfService(
			$this->mockLogger,
			new TemplateRenderer($this->mockLogger, new ChartSvgRenderer(), new TableHtmlRenderer())
		);

		$this->service = new Pdfa3ConversionService(
			$this->pdfService,
			$this->mockAppConfig,
			$this->mockLogger
		);

	}//end setUp()

	/**
	 * Test convertHtml produces a genuine PDF/A-3 document: %PDF header
	 * plus the XMP pdfaid:part=3 / pdfaid:conformance=B identification
	 * markers required for archival compliance.
	 *
	 * @return void
	 */
	public function testConvertHtmlProducesPdfa3WithXmpIdentification(): void {
		$result = $this->service->convertHtml(html: '<h1>Archival Document</h1>', metadata: ['title' => 'Test Doc']);

		$this->assertStringStartsWith('%PDF-', $result['content']);
		$this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $result['content']);
		$this->assertStringContainsString('<pdfaid:conformance>B</pdfaid:conformance>', $result['content']);
		$this->assertEquals('3-B', $result['conformance']);
		$this->assertEquals(1, $result['pages']);
		$this->assertEquals(64, strlen($result['checksumSha256']));
		$this->assertEquals(hash('sha256', $result['content']), $result['checksumSha256']);

	}//end testConvertHtmlProducesPdfa3WithXmpIdentification()

	/**
	 * Test convertExistingPdf imports an already-existing PDF's pages
	 * and re-emits it as PDF/A-3 — the "existing PDF" input path from
	 * the feature scope. The source PDF is produced by PdfService
	 * itself (real mPDF, non-PDF/A) so this exercises the real FPDI
	 * import path end to end.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-an-existing-non-archival-pdf-is-converted-to-pdfa-3
	 */
	public function testConvertExistingPdfImportsPagesAndProducesPdfa3(): void {
		$sourceBytes = $this->pdfService->generatePdfFromHtml(
			html: '<h1>Original non-archival document</h1>',
			options: ['title' => 'Original']
		);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getSize')->willReturn(strlen($sourceBytes));
		$mockFile->method('getContent')->willReturn($sourceBytes);
		$mockFile->method('getName')->willReturn('original.pdf');

		$result = $this->service->convertExistingPdf(source: $mockFile, metadata: ['identifier' => 'ZAAK-2026-001']);

		$this->assertStringStartsWith('%PDF-', $result['content']);
		$this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $result['content']);
		$this->assertStringContainsString('<pdfaid:conformance>B</pdfaid:conformance>', $result['content']);
		$this->assertEquals(1, $result['pages']);

	}//end testConvertExistingPdfImportsPagesAndProducesPdfa3()

	/**
	 * An imported PDF without a title is titled after its file name, without the extension.
	 *
	 * @return void
	 */
	public function testConvertExistingPdfTitlesAfterTheFile(): void {
		$sourceBytes = $this->pdfService->generatePdfFromHtml(html: '<h1>Source</h1>', options: []);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getSize')->willReturn(strlen($sourceBytes));
		$mockFile->method('getContent')->willReturn($sourceBytes);
		$mockFile->method('getName')->willReturn('besluit-2026.pdf');

		$result = $this->service->convertExistingPdf(source: $mockFile);

		$this->assertStringContainsString('besluit-2026', $result['content']);
		$this->assertStringNotContainsString('besluit-2026.pdf', $result['content']);

	}//end testConvertExistingPdfTitlesAfterTheFile()

	/**
	 * The orientation option reaches mPDF for rendered HTML.
	 *
	 * @return void
	 */
	public function testConvertHtmlHonoursOrientation(): void {
		$portrait  = $this->service->convertHtml(html: '<p>x</p>', metadata: ['title' => 'P']);
		$landscape = $this->service->convertHtml(html: '<p>x</p>', metadata: ['title' => 'L'], options: ['orientation' => 'L']);

		$this->assertMatchesRegularExpression('#/MediaBox \[0 0 595\.2\d+ 841\.8\d+\]#', $portrait['content']);
		$this->assertMatchesRegularExpression('#/MediaBox \[0 0 841\.8\d+ 595\.2\d+\]#', $landscape['content']);

	}//end testConvertHtmlHonoursOrientation()

	/**
	 * Test attachment embedding: a caller-supplied attachment ends up
	 * in the output as a genuine PDF/A-3 embedded file (the feature
	 * that actually distinguishes PDF/A-3 from PDF/A-1/A-2).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-a-caller-supplied-attachment-is-embedded
	 */
	public function testConvertHtmlEmbedsAttachment(): void {
		$result = $this->service->convertHtml(
			html: '<h1>Doc with attachment</h1>',
			metadata: [],
			attachments: [
				[
					'name' => 'source-record.xml',
					'mime' => 'text/xml',
					'content' => '<record><id>1</id></record>',
					'description' => 'Source system record',
					'AFRelationship' => 'Source',
				],
			]
		);

		$this->assertStringContainsString('/Type /Filespec', $result['content']);
		$this->assertStringContainsString('/Type /EmbeddedFile', $result['content']);
		$this->assertStringContainsString('source-record.xml', $result['content']);
		$this->assertStringContainsString('/AFRelationship /Source', $result['content']);

	}//end testConvertHtmlEmbedsAttachment()

	/**
	 * Test metadata mapping: standard fields go through mPDF's dedicated
	 * setters (visible in the XMP dc: block) and non-standard MDTO/archival
	 * fields are folded into the docudesk: XMP namespace AND an
	 * auto-generated metadata.xml sidecar attachment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-mdto-metadata-without-an-explicit-attachment-gets-an-auto-generated-sidecar
	 */
	public function testConvertHtmlMapsMdtoMetadataIntoXmpAndSidecar(): void {
		$result = $this->service->convertHtml(
			html: '<h1>Beschikking</h1>',
			metadata: [
				'title' => 'Archival Test Title',
				'author' => 'Gemeente Voorbeeld',
				'identifier' => 'ZAAK-2026-001',
				'caseReference' => 'BEK-42',
			]
		);

		// Standard fields land in the XMP dc: block (uncompressed, plain UTF-8 text).
		$this->assertStringContainsString('Archival Test Title', $result['content']);
		$this->assertStringContainsString('Gemeente Voorbeeld', $result['content']);

		// Non-standard MDTO fields land in the docudesk: custom XMP namespace.
		// The prefix and its namespace URI deliberately keep the pre-rename
		// spelling — an XML namespace is an identifier baked into every PDF/A-3
		// already produced, and changing it declares a different vocabulary
		// rather than renaming this one. See Pdfa3MetadataAssembler.
		$this->assertStringContainsString('<docudesk:identifier>ZAAK-2026-001</docudesk:identifier>', $result['content']);
		$this->assertStringContainsString('<docudesk:caseReference>BEK-42</docudesk:caseReference>', $result['content']);

		// And an MDTO metadata sidecar was auto-embedded (attachment differentiator).
		$this->assertStringContainsString('mdto-metadata.xml', $result['content']);

	}//end testConvertHtmlMapsMdtoMetadataIntoXmpAndSidecar()

	/**
	 * Test that a disabled converter (tenant config flag off) fails
	 * gracefully with a typed, admin-actionable error instead of a
	 * generic exception or a 500.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-a-disabled-converter-fails-gracefully-with-an-admin-hint
	 */
	public function testConvertHtmlFailsGracefullyWhenConverterDisabled(): void {
		$this->configOverrides['filinq.pdfa3.enabled'] = 'false';

		$this->expectException(Pdfa3ConversionException::class);

		try {
			$this->service->convertHtml(html: '<h1>x</h1>');
		} catch (Pdfa3ConversionException $e) {
			$this->assertEquals(Pdfa3ConversionException::REASON_CONVERTER_UNAVAILABLE, $e->getReason());
			$this->assertEquals(503, $e->getCode());
			$this->assertNotEmpty($e->getAdminHint());
			throw $e;
		}

	}//end testConvertHtmlFailsGracefullyWhenConverterDisabled()

	/**
	 * Test the source-size guardrail: a source PDF larger than the
	 * configured cap is rejected before its content is even read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-an-oversized-source-is-rejected-before-its-content-is-read
	 */
	public function testConvertExistingPdfRejectsOversizedSource(): void {
		$this->configOverrides['filinq.pdfa3.max_input_bytes'] = '100';

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getSize')->willReturn(200);
		$mockFile->method('getName')->willReturn('big.pdf');
		$mockFile->expects($this->never())->method('getContent');

		$this->expectException(Pdfa3ConversionException::class);

		try {
			$this->service->convertExistingPdf(source: $mockFile);
		} catch (Pdfa3ConversionException $e) {
			$this->assertEquals(Pdfa3ConversionException::REASON_SOURCE_TOO_LARGE, $e->getReason());
			$this->assertEquals(413, $e->getCode());
			throw $e;
		}

	}//end testConvertExistingPdfRejectsOversizedSource()

	/**
	 * Empty content and content that is no PDF are both refused as unreadable (422).
	 *
	 * @return void
	 */
	public function testConvertExistingPdfRefusesUnreadableSources(): void {
		$cases = [
			'empty' => ['', 'Source file could not be read as PDF content.', false],
			'not a pdf' => ['plain text, not a PDF', 'Source could not be parsed as PDF: ', true],
		];
		foreach ($cases as $name => [$content, $message, $hasCause]) {
			$mockFile = $this->createMock(File::class);
			$mockFile->method('getSize')->willReturn(strlen($content));
			$mockFile->method('getName')->willReturn('broken.pdf');
			$mockFile->method('getContent')->willReturn($content);

			try {
				$this->service->convertExistingPdf(source: $mockFile);
				$this->fail($name . ': expected a refusal');
			} catch (Pdfa3ConversionException $e) {
				$this->assertSame(Pdfa3ConversionException::REASON_SOURCE_UNREADABLE, $e->getReason(), $name);
				$this->assertSame(422, $e->getCode(), $name);
				$this->assertStringStartsWith($message, $e->getMessage(), $name);
				$this->assertSame($hasCause, $e->getPrevious() !== null, $name);
			}
		}

	}//end testConvertExistingPdfRefusesUnreadableSources()

	/**
	 * Test the per-attachment size guardrail.
	 *
	 * @return void
	 */
	public function testConvertHtmlRejectsOversizedAttachment(): void {
		$this->configOverrides['filinq.pdfa3.max_attachment_bytes'] = '10';

		$this->expectException(Pdfa3ConversionException::class);

		try {
			$this->service->convertHtml(
				html: '<h1>x</h1>',
				attachments: [
					[
						'name' => 'too-big.txt',
						'mime' => 'text/plain',
						'content' => 'this content is definitely longer than ten bytes',
					],
				]
			);
		} catch (Pdfa3ConversionException $e) {
			$this->assertEquals(Pdfa3ConversionException::REASON_ATTACHMENT_TOO_LARGE, $e->getReason());
			$this->assertEquals(413, $e->getCode());
			throw $e;
		}

	}//end testConvertHtmlRejectsOversizedAttachment()

	/**
	 * Test the time-budget guardrail. Uses a subclass that overrides the
	 * protected now() clock hook so the deadline is deterministically
	 * already exceeded by the time the in-loop check runs — no real
	 * sleeping, no flakiness.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-an-exceeded-time-budget-aborts-the-conversion
	 */
	public function testConvertHtmlEnforcesTimeBudget(): void {
		$timedOutService = new class($this->pdfService, $this->mockAppConfig, $this->mockLogger) extends Pdfa3ConversionService {

			private int $calls = 0;

			protected function now(): float {
				// First call computes the deadline baseline; every
				// subsequent call (the in-loop budget check) reports a
				// time far past that deadline.
				$this->calls++;
				if ($this->calls === 1) {
					return 1000.0;
				}

				return 1000000.0;
			}//end now()
		};

		$this->expectException(Pdfa3ConversionException::class);

		try {
			$timedOutService->convertHtml(html: '<h1>x</h1>');
		} catch (Pdfa3ConversionException $e) {
			$this->assertEquals(Pdfa3ConversionException::REASON_TIME_LIMIT_EXCEEDED, $e->getReason());
			$this->assertEquals(504, $e->getCode());
			throw $e;
		}

	}//end testConvertHtmlEnforcesTimeBudget()

	/**
	 * Test the no-silent-passthrough guardrail directly: validateOutput()
	 * must reject bytes that don't start with the PDF magic header, even
	 * though it is only reachable internally after a real mPDF render —
	 * invoked via reflection to prove the check itself is correct in
	 * isolation.
	 *
	 * @return void
	 */
	public function testValidateOutputRejectsMissingPdfHeader(): void {
		$this->expectException(Pdfa3ConversionException::class);

		try {
			$this->invokeValidateOutput('not a pdf at all');
		} catch (Pdfa3ConversionException $e) {
			$this->assertEquals(Pdfa3ConversionException::REASON_OUTPUT_VALIDATION_FAILED, $e->getReason());
			throw $e;
		}

	}//end testValidateOutputRejectsMissingPdfHeader()

	/**
	 * Test the no-silent-passthrough guardrail: bytes that look like a
	 * PDF but carry no PDF/A XMP identification markers must never be
	 * returned as if they were compliant — this is the guard against a
	 * future regression that drops the PDFA config flag while still
	 * emitting 200/binary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md#scenario-output-missing-the-pdfa-xmp-markers-is-rejected-not-returned
	 */
	public function testValidateOutputRejectsPdfWithoutPdfaMarkers(): void {
		$this->expectException(Pdfa3ConversionException::class);

		try {
			$this->invokeValidateOutput('%PDF-1.7 no xmp identification markers here');
		} catch (Pdfa3ConversionException $e) {
			$this->assertEquals(Pdfa3ConversionException::REASON_OUTPUT_VALIDATION_FAILED, $e->getReason());
			throw $e;
		}

	}//end testValidateOutputRejectsPdfWithoutPdfaMarkers()

	/**
	 * Test that genuinely PDF/A-3 bytes pass validateOutput() without
	 * throwing (sanity check that the guardrail isn't over-strict).
	 *
	 * @return void
	 */
	public function testValidateOutputAcceptsGenuinePdfa3Bytes(): void {
		$result = $this->service->convertHtml(html: '<p>ok</p>');

		// Re-running the already-produced, already-validated bytes through
		// the guardrail must not throw.
		$this->invokeValidateOutput($result['content']);
		$this->addToAssertionCount(1);

	}//end testValidateOutputAcceptsGenuinePdfa3Bytes()

	/**
	 * Invoke the private validateOutput() method via reflection.
	 *
	 * @param string $pdfBytes Candidate PDF bytes.
	 *
	 * @return void
	 *
	 * @throws Pdfa3ConversionException When validation fails (propagated from the real method).
	 */
	private function invokeValidateOutput(string $pdfBytes): void {
		$reflection = new ReflectionClass($this->service);
		$method = $reflection->getMethod('validateOutput');
		$method->setAccessible(true);

		try {
			$method->invoke($this->service, $pdfBytes);
		} catch (\ReflectionException $e) {
			$this->fail('validateOutput() is not reachable via reflection: ' . $e->getMessage());
		}

	}//end invokeValidateOutput()
	/**
	 * A service whose clock answers from a script: a float is the time, a Throwable is thrown.
	 *
	 * @param array<int, float|\Throwable> $ticks The answers, in call order; the last one repeats.
	 *
	 * @return Pdfa3ConversionService The service.
	 */
	private function serviceWithClock(array $ticks): Pdfa3ConversionService {
		return new class($ticks, $this->pdfService, $this->mockAppConfig, $this->mockLogger) extends Pdfa3ConversionService {

			private int $calls = 0;

			/**
			 * @param array<int, float|\Throwable> $ticks The clock's answers.
			 * @param PdfService                    $pdf   The PDF service.
			 * @param IAppConfig                    $cfg   The config.
			 * @param LoggerInterface               $log   The logger.
			 */
			public function __construct(private array $ticks, PdfService $pdf, IAppConfig $cfg, LoggerInterface $log) {
				parent::__construct($pdf, $cfg, $log);
			}//end __construct()

			protected function now(): float {
				$tick = $this->ticks[min($this->calls, count($this->ticks) - 1)];
				$this->calls++;
				if ($tick instanceof \Throwable) {
					throw $tick;
				}

				return $tick;
			}//end now()
		};

	}//end serviceWithClock()

	/**
	 * A source file holding the given bytes.
	 *
	 * @param string $bytes The PDF bytes.
	 *
	 * @return File|MockObject The file.
	 */
	private function sourceFile(string $bytes): File|MockObject {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(strlen($bytes));
		$file->method('getContent')->willReturn($bytes);
		$file->method('getName')->willReturn('source.pdf');
		$file->method('getId')->willReturn(9);
		return $file;

	}//end sourceFile()

	/**
	 * The time budget is also checked between imported pages.
	 *
	 * @return void
	 */
	public function testConvertExistingPdfEnforcesTheBudgetBetweenPages(): void {
		$source = $this->pdfService->generatePdfFromHtml(html: '<p>one page</p>', options: []);
		$service = $this->serviceWithClock(ticks: [1000.0, 1000.0, 1000000.0, 1000.0]);

		try {
			$service->convertExistingPdf(source: $this->sourceFile(bytes: $source));
			$this->fail('The budget was not enforced.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertSame(Pdfa3ConversionException::REASON_TIME_LIMIT_EXCEEDED, $e->getReason());
			$this->assertSame(504, $e->getCode());
			$this->assertStringContainsString('60 second', $e->getMessage());
		}

	}//end testConvertExistingPdfEnforcesTheBudgetBetweenPages()

	/**
	 * An mPDF failure while rendering is a 500 render failure, logged.
	 *
	 * @return void
	 */
	public function testAnMpdfFailureWhileRenderingIsARenderFailure(): void {
		$this->mockLogger->expects($this->once())->method('error')
			->with('[Pdfa3ConversionService] mPDF render failed', $this->anything());
		$cause = new \Mpdf\MpdfException('bad font');
		$service = $this->serviceWithClock(ticks: [1000.0, $cause]);

		try {
			$service->convertHtml(html: '<p>x</p>');
			$this->fail('No render failure.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertSame(Pdfa3ConversionException::REASON_RENDER_FAILED, $e->getReason());
			$this->assertSame(500, $e->getCode());
			$this->assertSame('PDF/A-3 rendering failed: bad font', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}

	}//end testAnMpdfFailureWhileRenderingIsARenderFailure()

	/**
	 * Any other failure while rendering is a 422 unreadable source, logged.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureWhileRenderingIsAnUnreadableSource(): void {
		$this->mockLogger->expects($this->once())->method('error')
			->with('[Pdfa3ConversionService] Unexpected failure during PDF/A-3 assembly', $this->anything());
		$service = $this->serviceWithClock(ticks: [1000.0, new \RuntimeException('boom')]);

		try {
			$service->convertHtml(html: '<p>x</p>');
			$this->fail('No assembly failure.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertSame(Pdfa3ConversionException::REASON_SOURCE_UNREADABLE, $e->getReason());
			$this->assertSame(422, $e->getCode());
			$this->assertSame('PDF/A-3 conversion failed while importing the source: boom', $e->getMessage());
		}

	}//end testAnyOtherFailureWhileRenderingIsAnUnreadableSource()

	/**
	 * A source PDF with no pages is refused as unreadable.
	 *
	 * @return void
	 */
	public function testASourceWithoutPagesIsRefused(): void {
		$objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [] /Count 0 >>'];
		$pdf = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
		}

		$xref = strlen($pdf);
		$pdf .= "xref\n0 3\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		$pdf .= "trailer\n<< /Size 3 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

		try {
			$this->service->convertExistingPdf(source: $this->sourceFile(bytes: $pdf));
			$this->fail('A page-less source was accepted.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertSame(Pdfa3ConversionException::REASON_SOURCE_UNREADABLE, $e->getReason());
			$this->assertSame('Source PDF reports zero pages.', $e->getMessage());
			$this->assertSame(422, $e->getCode());
		}

	}//end testASourceWithoutPagesIsRefused()

	/**
	 * An mPDF that cannot be built is a 503 converter-unavailable, logged.
	 *
	 * @return void
	 */
	public function testAnMpdfThatCannotBeBuiltIsUnavailable(): void {
		$pdfService = $this->createMock(PdfService::class);
		$pdfService->method('mpdfConfig')->willReturn(['tempDir' => sys_get_temp_dir(), 'format' => 'NO-SUCH-FORMAT']);
		$this->mockLogger->expects($this->once())->method('error')
			->with('[Pdfa3ConversionService] mPDF instantiation failed', $this->anything());
		$service = new Pdfa3ConversionService($pdfService, $this->mockAppConfig, $this->mockLogger);

		try {
			$service->convertHtml(html: '<p>x</p>');
			$this->fail('A broken mPDF config was accepted.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertSame(Pdfa3ConversionException::REASON_CONVERTER_UNAVAILABLE, $e->getReason());
			$this->assertSame(503, $e->getCode());
			$this->assertStringStartsWith('PDF/A-3 converter could not be initialised: ', $e->getMessage());
			$this->assertNotNull($e->getPrevious());
		}

	}//end testAnMpdfThatCannotBeBuiltIsUnavailable()

	/**
	 * Non-positive caps fall back to the defaults: 50 MiB and 60 seconds.
	 *
	 * @return void
	 */
	public function testNonPositiveCapsFallBackToTheDefaults(): void {
		$this->configOverrides['filinq.pdfa3.max_input_bytes'] = '0';
		$this->configOverrides['filinq.pdfa3.max_seconds'] = '-3';
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(52428801);
		$service = $this->serviceWithClock(ticks: [1000.0, 1000000.0]);

		try {
			$service->convertExistingPdf(source: $file);
			$this->fail('An oversized source was accepted.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertStringContainsString('(52428800 bytes)', $e->getMessage());
		}

		try {
			$service->convertHtml(html: '<p>x</p>');
			$this->fail('The budget was not enforced.');
		} catch (Pdfa3ConversionException $e) {
			$this->assertSame('PDF/A-3 conversion exceeded the 60 second time budget.', $e->getMessage());
		}

	}//end testNonPositiveCapsFallBackToTheDefaults()
}//end class
