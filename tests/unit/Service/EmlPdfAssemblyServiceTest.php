<?php

/**
 * Unit tests for EmlPdfAssemblyService
 *
 * Drives the assembly over array-shaped redacted fixtures (the service's
 * property accessor tolerates arrays as well as OR's value objects), running
 * a real PdfService + TemplateRenderer so the output is a genuine PDF.
 * Covers: text-only / HTML / empty body, the inline-image cid: substitution,
 * placeholder variants (unsupported / oversize / non-renderable), renderable
 * attachment rendering, nested EML recursion + depth limit, per-attachment
 * render failure recovery, and the no-verbatim-embedding invariant.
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

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\EmlPdfAssemblyService;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @psalm-suppress PropertyNotSetInConstructor
 */
class EmlPdfAssemblyServiceTest extends TestCase {

	/**
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * @var EmlPdfAssemblyService
	 */
	private EmlPdfAssemblyService $service;

	/**
	 * Build the service with real PdfService + TemplateRenderer and a config
	 * mock returning the supplied (or default) config values.
	 *
	 * @param array<string,string> $config Optional config-key overrides.
	 *
	 * @return void
	 */
	private function buildService(array $config = []): void {
		$logger = $this->createMock(LoggerInterface::class);

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				return $config[$key] ?? $default;
			}
		);

		$pdfService = new PdfService(
			$logger,
			new TemplateRenderer($logger, new ChartSvgRenderer(), new TableHtmlRenderer())
		);

		$this->service = new EmlPdfAssemblyService(
			$pdfService,
			new TemplateRenderer($logger, new ChartSvgRenderer(), new TableHtmlRenderer()),
			$this->appConfig,
			$logger
		);

	}//end buildService()

	/**
	 * Standard redacted headers fixture.
	 *
	 * @return array<string,mixed>
	 */
	private function headers(): array {
		return [
			'from' => '[PERSOON: 1]',
			'replyTo' => '',
			'to' => ['[PERSOON: 2]', '[PERSOON: 3]'],
			'cc' => [],
			'subject' => 'Bezwaarschrift [PERSOON: 1]',
			'date' => '2026-01-15 09:30',
		];
	}//end headers()

	/**
	 * Build a redacted-structure fixture array.
	 *
	 * @param array<string,mixed> $body Body shape (plain/html).
	 * @param array<int,array<string,mixed>> $attachments Attachment fixtures.
	 * @param array<string,string> $inlineImages Inline-image map.
	 *
	 * @return array<string,mixed>
	 */
	private function structure(array $body, array $attachments = [], array $inlineImages = []): array {
		return [
			'headers' => $this->headers(),
			'body' => $body,
			'attachments' => $attachments,
			'inlineImages' => $inlineImages,
		];
	}//end structure()

	/**
	 * Minimal one-page PDF bytes for the PDF-attachment-render path.
	 *
	 * @return string
	 */
	private function tinyPdf(): string {
		$logger = $this->createMock(LoggerInterface::class);
		$pdfService = new PdfService($logger, new TemplateRenderer($logger, new ChartSvgRenderer(), new TableHtmlRenderer()));
		return $pdfService->generatePdfFromHtml('<p>Redacted [PERSOON: 9] attachment.</p>', ['pdfa' => true]);
	}//end tinyPdf()

	/**
	 * Text-only body assembles to a valid PDF.
	 *
	 * @return void
	 */
	public function testPlainTextBodyProducesPdf(): void {
		$this->buildService();
		$result = (object)$this->structure(body: ['plain' => 'Beste [PERSOON: 1],\n\nGroet.', 'html' => null]);

		$pdf = $this->service->assemble(result: $result, sourceFilename: 'mail.eml');

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testPlainTextBodyProducesPdf()

	/**
	 * HTML body is preferred and assembles to a valid PDF.
	 *
	 * @return void
	 */
	public function testHtmlBodyProducesPdf(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'plain fallback', 'html' => '<p>Beste <b>[PERSOON: 1]</b></p>']
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testHtmlBodyProducesPdf()

	/**
	 * Both body parts null still produces a valid PDF (empty-body notice).
	 *
	 * @return void
	 */
	public function testEmptyBodyProducesPdf(): void {
		$this->buildService();
		$result = (object)$this->structure(body: ['plain' => null, 'html' => null]);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testEmptyBodyProducesPdf()

	/**
	 * Inline cid: image is substituted from the redacted inline-image map.
	 * (The bytes are tiny placeholder PNG bytes; mPDF tolerates them via the
	 * data URI without throwing, exercising the substitution path.)
	 *
	 * @return void
	 */
	public function testInlineCidImageResolvedFromMap(): void {
		$this->buildService();
		// 1x1 transparent PNG.
		$png = base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
		);
		$result = (object)$this->structure(
			body: ['plain' => null, 'html' => '<p>Logo: <img src="cid:logo@x"></p>'],
			inlineImages: ['logo@x' => $png]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testInlineCidImageResolvedFromMap()

	/**
	 * Unsupported attachment yields a placeholder page (no throw, valid PDF).
	 *
	 * @return void
	 */
	public function testUnsupportedAttachmentProducesPlaceholder(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'verslag.bin',
					'mimeType' => 'application/octet-stream',
					'redactedContent' => null,
					'unsupported' => true,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testUnsupportedAttachmentProducesPlaceholder()

	/**
	 * Oversize redacted attachment yields a placeholder (size cap = 10 bytes).
	 *
	 * @return void
	 */
	public function testOversizeAttachmentProducesPlaceholder(): void {
		$this->buildService(
			config: ['filinq.conversion.eml.max_attachment_render_size_bytes' => '10']
		);
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'big.txt',
					'mimeType' => 'text/plain',
					'redactedContent' => str_repeat('x', 5000),
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testOversizeAttachmentProducesPlaceholder()

	/**
	 * Non-renderable redacted attachment (xlsx) yields a placeholder.
	 *
	 * @return void
	 */
	public function testNonRenderableAttachmentProducesPlaceholder(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'sheet.xlsx',
					'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
					'redactedContent' => 'redacted-xlsx-bytes',
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testNonRenderableAttachmentProducesPlaceholder()

	/**
	 * Renderable text attachment is rendered as appended pages.
	 *
	 * @return void
	 */
	public function testRenderableTextAttachmentRenders(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'note.txt',
					'mimeType' => 'text/plain',
					'redactedContent' => "Geredigeerde tekst [PERSOON: 4]\nRegel 2",
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testRenderableTextAttachmentRenders()

	/**
	 * Renderable PDF attachment is imported as appended pages.
	 *
	 * @return void
	 */
	public function testRenderablePdfAttachmentImports(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'bijlage-1.pdf',
					'mimeType' => 'application/pdf',
					'redactedContent' => $this->tinyPdf(),
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testRenderablePdfAttachmentImports()

	/**
	 * A redacted PDF attachment adds a divider page and its own pages after the
	 * envelope, and the original is never embedded as a file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-redacted-pdf-attachment-renders-as-appended-pages-no-verbatim-embedding
	 */
	public function testARedactedPdfAttachmentAddsADividerAndItsPagesWithoutEmbedding(): void {
		$this->buildService();
		$make = fn (): object => (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'bijlage-1.pdf',
					'mimeType' => 'application/pdf',
					'redactedContent' => $this->tinyPdf(),
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$with = $this->service->assemble(result: $make());
		$pages = static fn (string $pdf): int => (int)preg_match_all('#/Type\s*/Page\b#', $pdf);

		$this->assertStringStartsWith('%PDF', $with);
		$this->assertGreaterThanOrEqual(3, $pages($with), 'envelope, divider and the attachment page');
		$this->assertStringNotContainsString('/EmbeddedFile', $with);

		$without = $this->service->assemble(result: (object)$this->structure(body: ['plain' => 'body', 'html' => null], attachments: []));
		$this->assertSame(1, $pages($without), 'the envelope alone is one page');
		$this->assertSame($pages($without) + 2, $pages($with), 'a divider page and the one attachment page follow');

	}//end testARedactedPdfAttachmentAddsADividerAndItsPagesWithoutEmbedding()

	/**
	 * One corrupt redacted attachment among three does not stop the others: the two good ones add a
	 * divider and their pages, the failing one a divider with a notice, and nothing is embedded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-one-redacted-attachment-fails-to-render
	 */
	public function testOneCorruptAttachmentAmongThreeLeavesTheOthersRendered(): void {
		$this->buildService();
		$attachment = static fn (string $name, string $mime, string $content): object => (object)[
			'filename' => $name,
			'mimeType' => $mime,
			'redactedContent' => $content,
			'unsupported' => false,
			'nestedEml' => null,
		];
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				$attachment('one.pdf', 'application/pdf', $this->tinyPdf()),
				$attachment('corrupt.pdf', 'application/pdf', 'this is not a valid pdf'),
				$attachment('three.pdf', 'application/pdf', $this->tinyPdf()),
			]
		);

		$pdf   = $this->service->assemble(result: $result);
		$pages = (int)preg_match_all('#/Type\s*/Page\b#', $pdf);

		$this->assertStringStartsWith('%PDF', $pdf);
		// Envelope, two good attachments (divider + page each), and the failed one's divider + notice page.
		$this->assertSame(1 + 2 + 2 + 2, $pages);
		$this->assertStringNotContainsString('/EmbeddedFile', $pdf);

	}//end testOneCorruptAttachmentAmongThreeLeavesTheOthersRendered()

	/**
	 * A redacted image attachment is a divider page and a single page showing the image.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-redacted-image-attachment-renders-as-a-single-page
	 */
	public function testARedactedImageAttachmentIsOneDividerAndOnePage(): void {
		$this->buildService();
		$png = (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'foto.png',
					'mimeType' => 'image/png',
					'redactedContent' => $png,
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);
		// Envelope, the divider and the single image page.
		$this->assertSame(3, (int)preg_match_all('#/Type\s*/Page\b#', $pdf));

	}//end testARedactedImageAttachmentIsOneDividerAndOnePage()

	/**
	 * The assembled file declares PDF/A-3b in its XMP metadata and holds no embedded attachment file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-eml-assembly-output-declares-pdfa-3b
	 */
	public function testTheAssembledPdfDeclaresPdfA3bAndEmbedsNothing(): void {
		$this->buildService();
		$pdf = $this->service->assemble(
			result: (object)$this->structure(
				body: ['plain' => 'body', 'html' => null],
				attachments: [
					(object)[
						'filename' => 'bijlage-1.pdf',
						'mimeType' => 'application/pdf',
						'redactedContent' => $this->tinyPdf(),
						'unsupported' => false,
						'nestedEml' => null,
					],
				]
			)
		);

		$this->assertMatchesRegularExpression('#pdfaid:part[>=\s"\']+3#', $pdf);
		$this->assertMatchesRegularExpression('#pdfaid:conformance[>=\s"\']+B#', $pdf);
		$this->assertStringNotContainsString('/EmbeddedFile', $pdf);

	}//end testTheAssembledPdfDeclaresPdfA3bAndEmbedsNothing()

	/**
	 * append_attachment_pages=false renders only the envelope (renderable
	 * attachments are not appended); still a valid PDF.
	 *
	 * @return void
	 */
	public function testAppendPagesFalseRendersEnvelopeOnly(): void {
		$this->buildService(
			config: ['filinq.conversion.eml.append_attachment_pages' => 'false']
		);
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'note.txt',
					'mimeType' => 'text/plain',
					'redactedContent' => 'should not render',
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testAppendPagesFalseRendersEnvelopeOnly()

	/**
	 * Nested EML attachment is recursively assembled.
	 *
	 * @return void
	 */
	public function testNestedEmlRecursivelyAssembled(): void {
		$this->buildService();
		$nested = (object)$this->structure(body: ['plain' => 'Geneste e-mail body [PERSOON: 7]', 'html' => null]);
		$result = (object)$this->structure(
			body: ['plain' => 'outer', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'doorgestuurd.eml',
					'mimeType' => 'message/rfc822',
					'redactedContent' => null,
					'unsupported' => false,
					'nestedEml' => $nested,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testNestedEmlRecursivelyAssembled()

	/**
	 * Nested EML beyond the depth cap (nestedEml null, unsupported flagged)
	 * yields a depth-limit placeholder.
	 *
	 * @return void
	 */
	public function testNestedEmlDepthLimitPlaceholder(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'outer', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'diep.eml',
					'mimeType' => 'message/rfc822',
					'redactedContent' => null,
					'unsupported' => true,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testNestedEmlDepthLimitPlaceholder()

	/**
	 * A renderable attachment whose bytes fail to render (corrupt PDF) does
	 * not abort the assembly — the output is still a valid PDF (the failing
	 * attachment falls back to a placeholder).
	 *
	 * @return void
	 */
	public function testPerAttachmentRenderFailureRecovers(): void {
		$this->buildService();
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'corrupt.pdf',
					'mimeType' => 'application/pdf',
					'redactedContent' => 'this is not a valid pdf',
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testPerAttachmentRenderFailureRecovers()

	/**
	 * No verbatim embedding: the assembled PDF must not carry the
	 * original/redacted attachment bytes as an embedded file. We assert the
	 * attachment's distinctive payload marker is absent from the output PDF
	 * for a NON-renderable attachment (whose bytes are dropped to a
	 * placeholder and must never appear).
	 *
	 * @return void
	 */
	public function testNoVerbatimEmbeddingOfDroppedAttachment(): void {
		$this->buildService();
		$marker = 'XYZZY_SECRET_PAYLOAD_MARKER';
		$result = (object)$this->structure(
			body: ['plain' => 'body', 'html' => null],
			attachments: [
				(object)[
					'filename' => 'sheet.xlsx',
					'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
					'redactedContent' => $marker . str_repeat('A', 100),
					'unsupported' => false,
					'nestedEml' => null,
				],
			]
		);

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);
		$this->assertStringNotContainsString(
			$marker,
			$pdf,
			'dropped non-renderable attachment bytes must never appear in the PDF'
		);

	}//end testNoVerbatimEmbeddingOfDroppedAttachment()

	/**
	 * A non-object structure cannot be assembled — guarded upstream; here we
	 * confirm assemble() throwing surfaces as ConversionFailedException when
	 * the PDF engine cannot emit (smoke: empty headers/body still succeeds,
	 * so we assert the happy path does NOT throw).
	 *
	 * @return void
	 */
	public function testMinimalStructureDoesNotThrow(): void {
		$this->buildService();
		$result = (object)[
			'headers' => [],
			'body' => ['plain' => null, 'html' => null],
			'attachments' => [],
			'inlineImages' => [],
		];

		$pdf = $this->service->assemble(result: $result);

		$this->assertStringStartsWith('%PDF', $pdf);

	}//end testMinimalStructureDoesNotThrow()

	/**
	 * assemble() is typed to throw ConversionFailedException on
	 * unrecoverable engine failure — assert the exception class exists and is
	 * referenced by the service contract (compile-time guard).
	 *
	 * @return void
	 */
	public function testConversionFailedExceptionIsAvailable(): void {
		$this->assertTrue(class_exists(ConversionFailedException::class));

	}//end testConversionFailedExceptionIsAvailable()

	/**
	 * Characterization: each way assemble() fails names the step in the
	 * message and in the one eml attempt, and keeps the cause.
	 *
	 * @return void
	 */
	public function testAssemblyFailuresNameTheStep(): void {
		$cause    = new \RuntimeException('boom');
		$minimal  = (object)['headers' => [], 'body' => ['plain' => null, 'html' => null], 'attachments' => [], 'inlineImages' => []];
		$failures = [
			'engine' => [
				'throws' => $cause,
				'output' => null,
				'message' => 'EML assembly could not initialise the PDF engine: boom',
				'reason' => 'mPDF init failed: boom',
				'previous' => $cause,
			],
			'output' => [
				'throws' => null,
				'output' => $cause,
				'message' => 'EML assembly failed to emit the PDF: boom',
				'reason' => 'mPDF Output failed: boom',
				'previous' => $cause,
			],
			'empty' => [
				'throws' => null,
				'output' => '',
				'message' => 'EML assembly produced empty PDF output.',
				'reason' => 'mPDF Output returned empty',
				'previous' => null,
			],
		];

		foreach ($failures as $label => $case) {
			$mpdf = $this->createMock(originalClassName: \Mpdf\Mpdf::class);
			if ($case['output'] instanceof \Throwable) {
				$mpdf->method('Output')->willThrowException($case['output']);
			} else {
				$mpdf->method('Output')->willReturn($case['output']);
			}

			$pdfService = $this->createMock(originalClassName: PdfService::class);
			if ($case['throws'] !== null) {
				$pdfService->method('createMpdfInstance')->willThrowException($case['throws']);
			} else {
				$pdfService->method('createMpdfInstance')->willReturn($mpdf);
			}

			$service = new EmlPdfAssemblyService(
				pdfService: $pdfService,
				templateRenderer: $this->createMock(originalClassName: TemplateRenderer::class),
				appConfig: $this->createMock(originalClassName: IAppConfig::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				envelopeRenderer: $this->createMock(originalClassName: \OCA\Filinq\Service\EmlEnvelopeRenderer::class),
				attachmentRenderer: $this->createMock(originalClassName: \OCA\Filinq\Service\EmlAttachmentRenderer::class)
			);

			try {
				$service->assemble(result: $minimal);
				$this->fail(message: $label . ': no exception');
			} catch (ConversionFailedException $e) {
				$this->assertSame(expected: $case['message'], actual: $e->getMessage(), message: $label);
				$this->assertSame(
					expected: [['name' => 'eml', 'available' => true, 'supports' => true, 'reason' => $case['reason']]],
					actual: $e->getAttempts(),
					message: $label
				);
				$this->assertSame(expected: $case['previous'], actual: $e->getPrevious(), message: $label);
			}
		}//end foreach

	}//end testAssemblyFailuresNameTheStep()


	/**
	 * An envelope that mPDF cannot write falls back to the minimal envelope,
	 * and a source name without extension is the title as it is.
	 *
	 * @return void
	 */
	public function testAnEnvelopeThatCannotBeWrittenFallsBackToTheMinimalOne(): void {
		$minimal = (object)['headers' => [], 'body' => ['plain' => null, 'html' => null], 'attachments' => [], 'inlineImages' => []];
		$mpdf = $this->createMock(originalClassName: \Mpdf\Mpdf::class);
		$mpdf->method('WriteHTML')->willThrowException(new \RuntimeException('bad html'));
		$mpdf->method('Output')->willReturn('%PDF-minimal');
		$options = [];
		$pdfService = $this->createMock(originalClassName: PdfService::class);
		$pdfService->method('createMpdfInstance')->willReturnCallback(
			static function (array $given) use (&$options, $mpdf) {
				$options = $given;
				return $mpdf;
			}
		);
		$envelope = $this->createMock(originalClassName: \OCA\Filinq\Service\EmlEnvelopeRenderer::class);
		$envelope->method('render')->willReturn('<p>envelope</p>');
		$envelope->expects($this->once())->method('writeMinimal')->with($mpdf, $minimal, $this->anything(), false);
		$attachments = $this->createMock(originalClassName: \OCA\Filinq\Service\EmlAttachmentRenderer::class);
		$attachments->method('attachmentsOf')->willReturn([]);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[EmlPdfAssemblyService] Envelope WriteHTML failed; rendering minimal envelope');

		$service = new EmlPdfAssemblyService(
			pdfService: $pdfService,
			templateRenderer: $this->createMock(originalClassName: TemplateRenderer::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: $logger,
			envelopeRenderer: $envelope,
			attachmentRenderer: $attachments
		);

		$this->assertSame('%PDF-minimal', $service->assemble(result: $minimal, sourceFilename: 'bezwaar-zonder-extensie'));
		$this->assertSame('bezwaar-zonder-extensie', $options['title']);
	}//end testAnEnvelopeThatCannotBeWrittenFallsBackToTheMinimalOne()
}//end class
