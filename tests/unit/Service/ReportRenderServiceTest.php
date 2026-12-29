<?php

/**
 * Unit tests for ReportRenderService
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

use Exception;
use OCA\Filinq\Service\DocumentRenderPipeline;
use OCA\Filinq\Service\DocumentStorageService;
use OCA\Filinq\Service\Pdfa3ConversionService;
use OCA\Filinq\Service\ReportRenderService;
use OCA\Filinq\Service\TemplateSlugResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ReportRenderService::render() and ::renderBatch(), added
 * for openspec/changes/filinq-configurable-report-templates.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ReportRenderServiceTest extends TestCase {

	/**
	 * Mocked template service.
	 *
	 * @var TemplateSlugResolver&MockObject
	 */
	private TemplateSlugResolver $slugResolver;

	/**
	 * Mocked render pipeline.
	 *
	 * @var DocumentRenderPipeline&MockObject
	 */
	private DocumentRenderPipeline $renderPipeline;

	/**
	 * Mocked PDF/A-3 conversion service.
	 *
	 * @var Pdfa3ConversionService&MockObject
	 */
	private Pdfa3ConversionService $pdfa3Service;

	/**
	 * Mocked storage service.
	 *
	 * @var DocumentStorageService&MockObject
	 */
	private DocumentStorageService $storageService;

	/**
	 * Mocked app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The service under test.
	 *
	 * @var ReportRenderService
	 */
	private ReportRenderService $service;

	/**
	 * Fixture template used by most tests.
	 *
	 * @var array<string, mixed>
	 */
	private const TEMPLATE = [
		'id' => 'tpl-1',
		'name' => 'Report Card',
		'content' => '<h1>{{ leerling.naam }}</h1>',
		'format' => 'A4',
		'orientation' => 'P',
	];

	/**
	 * Set up mocks and the service under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->slugResolver = $this->createMock(TemplateSlugResolver::class);
		$this->renderPipeline = $this->createMock(DocumentRenderPipeline::class);
		$this->pdfa3Service = $this->createMock(Pdfa3ConversionService::class);
		$this->storageService = $this->createMock(DocumentStorageService::class);
		$this->appConfig = $this->createMock(IAppConfig::class);

		$this->renderPipeline->method('loadHuisstijl')->willReturn(null);
		$this->renderPipeline->method('renderWithHuisstijl')
			->willReturn(['html' => '<h1>Rendered</h1>', 'warnings' => []]);
		$this->renderPipeline->method('buildPdfOptions')->willReturn(['format' => 'A4', 'orientation' => 'P']);
		$this->renderPipeline->method('produceOutput')->willReturn('%PDF-screen-bytes%');

		$this->service = new ReportRenderService(
			$this->slugResolver,
			$this->renderPipeline,
			$this->pdfa3Service,
			$this->storageService,
			$this->appConfig,
			$this->createMock(LoggerInterface::class)
		);

	}//end setUp()

	/**
	 * A successful render resolves the template by slug, renders at screen
	 * quality by default, stores it, and returns a documentRef.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-successful-render-returns-a-document-reference
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-successful-render-returns-a-document-reference
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-default-quality-is-screen
	 */
	public function testRenderReturnsDocumentRef(): void {
		$this->slugResolver->expects($this->once())
			->method('resolveForRenderEndpoint')
			->with('learniq', 'report-card', 'school-a')
			->willReturn(self::TEMPLATE);

		$this->storageService->expects($this->once())
			->method('store')
			->with(
				$this->equalTo('admin'),
				$this->anything(),
				$this->anything(),
				$this->equalTo('%PDF-screen-bytes%')
			)
			->willReturn(['fileId' => 42, 'path' => '/x', 'name' => 'x.pdf', 'size' => 10]);

		$this->pdfa3Service->expects($this->never())->method('convertHtml');

		$result = $this->service->render(
			'report-card',
			'school-a',
			['leerling' => ['naam' => 'Test']],
			['userId' => 'admin']
		);

		$this->assertEquals('42', $result['documentRef']);
		$this->assertEquals('report-card', $result['templateSlug']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $result['renderedAt']));

	}//end testRenderReturnsDocumentRef()

	/**
	 * A caller that asks for `output: "pdf"` gets the PDF itself as base64
	 * `content`, and the document is still stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#scenario-a-caller-asks-for-the-pdf-itself
	 */
	public function testAskingForThePdfAddsItAsBase64Content(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')->willReturn(self::TEMPLATE);
		$this->storageService->expects($this->once())
			->method('store')
			->willReturn(['fileId' => 7, 'path' => '/x', 'name' => 'x.pdf', 'size' => 10]);

		$result = $this->service->render('proof-of-enrolment', null, [], ['userId' => 'admin', 'output' => 'pdf']);

		$this->assertSame(expected: '7', actual: $result['documentRef']);
		$this->assertSame(expected: '%PDF-screen-bytes%', actual: base64_decode($result['content'], true));

	}//end testAskingForThePdfAddsItAsBase64Content()

	/**
	 * Without `output: "pdf"` the answer carries the reference only.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#scenario-a-caller-that-does-not-ask-gets-the-reference-only
	 */
	public function testWithoutAskingTheAnswerHasNoContent(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')->willReturn(self::TEMPLATE);
		$this->storageService->method('store')
			->willReturn(['fileId' => 7, 'path' => '/x', 'name' => 'x.pdf', 'size' => 10]);

		$result = $this->service->render('report-card', null, [], ['userId' => 'admin', 'output' => 'docx']);

		$this->assertArrayNotHasKey(key: 'content', array: $result);

	}//end testWithoutAskingTheAnswerHasNoContent()

	/**
	 * outputQuality "print" routes through Pdfa3ConversionService instead
	 * of the default mPDF path.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-print-quality-routes-through-pdfa-3-conversion
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-print-quality-routes-through-pdfa-3-conversion
	 */
	public function testRenderWithPrintQualityUsesPdfa3Conversion(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')->willReturn(self::TEMPLATE);

		$this->pdfa3Service->expects($this->once())
			->method('convertHtml')
			->willReturn(['content' => '%PDFA3-bytes%', 'checksumSha256' => 'x', 'pages' => 1, 'conformance' => 'PDF/A-3b']);

		$this->renderPipeline->expects($this->never())->method('produceOutput');

		$this->storageService->expects($this->once())
			->method('store')
			->with(
				$this->anything(),
				$this->anything(),
				$this->anything(),
				$this->equalTo('%PDFA3-bytes%')
			)
			->willReturn(['fileId' => 43, 'path' => '/x', 'name' => 'x.pdf', 'size' => 10]);

		$result = $this->service->render(
			'report-card',
			null,
			[],
			['userId' => 'admin', 'outputQuality' => 'print']
		);

		$this->assertEquals('43', $result['documentRef']);

	}//end testRenderWithPrintQualityUsesPdfa3Conversion()

	/**
	 * The print conversion receives the rendered HTML, the template name as title and the template's page setup.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-print-quality-routes-through-pdfa-3-conversion
	 */
	public function testPrintConversionCarriesHtmlTitleAndPageSetup(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')
			->willReturn(array_merge(self::TEMPLATE, ['name' => 'Jaarrapport', 'format' => 'A3', 'orientation' => 'L']));

		$this->pdfa3Service->expects($this->once())
			->method('convertHtml')
			->with(
				'<h1>Rendered</h1>',
				['title' => 'Jaarrapport'],
				[],
				['format' => 'A3', 'orientation' => 'L']
			)
			->willReturn(['content' => '%PDFA3%', 'checksumSha256' => 'x', 'pages' => 1, 'conformance' => 'PDF/A-3b']);

		$this->storageService->method('store')
			->willReturn(['fileId' => 44, 'path' => '/x', 'name' => 'x.pdf', 'size' => 10]);

		$this->service->render('report-card', null, [], ['userId' => 'admin', 'outputQuality' => 'print']);

	}//end testPrintConversionCarriesHtmlTitleAndPageSetup()

	/**
	 * No userId in the request and no configured default is a 400.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-no-storage-user-available-is-rejected
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-no-storage-user-available-is-rejected
	 */
	public function testRenderThrowsWhenNoStorageUserAvailable(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$this->storageService->expects($this->never())->method('store');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);
		$this->expectExceptionMessage('filinq.report_render_storage_user');

		$this->service->render('report-card', null, [], []);

	}//end testRenderThrowsWhenNoStorageUserAvailable()

	/**
	 * The app-config storage-user default is used when the request omits
	 * userId.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-the-request-does-not-choose-the-storage-user
	 */
	public function testRenderFallsBackToConfiguredStorageUser(): void {
		$this->appConfig->method('getValueString')->willReturn('report-service-account');
		$this->slugResolver->method('resolveForRenderEndpoint')->willReturn(self::TEMPLATE);

		$this->storageService->expects($this->once())
			->method('store')
			->with($this->equalTo('report-service-account'), $this->anything(), $this->anything(), $this->anything())
			->willReturn(['fileId' => 1, 'path' => '/x', 'name' => 'x.pdf', 'size' => 1]);

		$this->service->render('report-card', null, [], []);

	}//end testRenderFallsBackToConfiguredStorageUser()

	/**
	 * A 404 from slug resolution propagates unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-unknown-slug-returns-404
	 */
	public function testRenderPropagates404FromSlugResolution(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')
			->willThrowException(new Exception('No template found for namespace "learniq" and slug "x".', 404));

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$this->service->render('x', null, [], ['userId' => 'admin']);

	}//end testRenderPropagates404FromSlugResolution()

	/**
	 * An empty items array is rejected before any template resolution.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-empty-items-array-is-rejected
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-empty-items-array-is-rejected
	 */
	public function testRenderBatchRejectsEmptyItems(): void {
		$this->slugResolver->expects($this->never())->method('resolveForRenderEndpoint');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service->renderBatch('report-card', null, [], ['userId' => 'admin']);

	}//end testRenderBatchRejectsEmptyItems()

	/**
	 * All-success batch: every item renders, one ZIP is stored, count
	 * matches, no failures.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-batch-render-produces-one-zip
	 */
	public function testRenderBatchAllSuccess(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')->willReturn(self::TEMPLATE);

		$this->storageService->expects($this->once())
			->method('store')
			->willReturn(['fileId' => 99, 'path' => '/x', 'name' => 'x.zip', 'size' => 100]);

		$result = $this->service->renderBatch(
			'report-card',
			'school-a',
			[['data' => ['a' => 1]], ['data' => ['a' => 2]]],
			['userId' => 'admin']
		);

		$this->assertEquals('99', $result['documentRef']);
		$this->assertEquals(2, $result['count']);
		$this->assertEmpty($result['failures']);

	}//end testRenderBatchAllSuccess()

	/**
	 * One item's render failure does not abort the batch: the remaining
	 * items are still rendered and the failure is reported alongside the
	 * ZIP, not thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-one-items-render-failure-does-not-abort-the-batch
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-one-items-render-failure-does-not-abort-the-batch
	 */
	public function testRenderBatchContinuesAfterOneItemFails(): void {
		$this->slugResolver->method('resolveForRenderEndpoint')->willReturn(self::TEMPLATE);

		// First call succeeds, second throws, third succeeds.
		$this->renderPipeline->method('renderWithHuisstijl')
			->willReturnCallback(function (string $templateContent, array $data, ?array $huisstijl) {
				if (($data['fail'] ?? false) === true) {
					throw new Exception('bad data for this item');
				}

				return ['html' => '<h1>OK</h1>', 'warnings' => []];
			});

		$this->storageService->expects($this->once())
			->method('store')
			->willReturn(['fileId' => 7, 'path' => '/x', 'name' => 'x.zip', 'size' => 20]);

		$result = $this->service->renderBatch(
			'report-card',
			null,
			[
				['data' => ['a' => 1]],
				['data' => ['fail' => true]],
				['data' => ['a' => 3]],
			],
			['userId' => 'admin']
		);

		$this->assertEquals(2, $result['count']);
		$this->assertCount(1, $result['failures']);
		$this->assertEquals(1, $result['failures'][0]['index']);

	}//end testRenderBatchContinuesAfterOneItemFails()
	/**
	 * The stored ZIP holds one PDF per rendered item, named after the slug and
	 * the item's position, under the requested user and the report folder; a
	 * failed item is logged and reported with its error, and no temp file stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-batch-render-produces-one-zip
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-one-items-render-failure-does-not-abort-the-batch
	 */
	public function testRenderBatchStoresOneZipWithOnePdfPerRenderedItem(): void {
		$this->slugResolver->expects($this->once())
			->method('resolveForRenderEndpoint')
			->with('learniq', 'report card!', 'school-a')
			->willReturn(self::TEMPLATE);
		$this->renderPipeline = $this->createMock(DocumentRenderPipeline::class);
		$this->renderPipeline->method('renderWithHuisstijl')
			->willReturnCallback(static function (string $templateContent, array $data): array {
				if (($data['fail'] ?? false) === true) {
					throw new Exception('bad data for this item');
				}

				return ['html' => '<h1>' . $data['a'] . '</h1>', 'warnings' => []];
			});
		$this->renderPipeline->method('buildPdfOptions')->willReturn([]);
		$this->renderPipeline->method('produceOutput')
			->willReturnCallback(static fn (string $htmlContent): string => '%PDF ' . $htmlContent);

		$stored = [];
		$this->storageService->method('store')
			->willReturnCallback(static function (string $userId, string $targetPath, string $filename, string $content) use (&$stored): array {
				$stored = [$userId, $targetPath, $filename, $content];
				return ['fileId' => 5, 'path' => '/x', 'name' => $filename, 'size' => strlen($content)];
			});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('Batch item'), ['index' => 1, 'msg' => 'bad data for this item']);
		$service = new ReportRenderService(
			$this->slugResolver,
			$this->renderPipeline,
			$this->pdfa3Service,
			$this->storageService,
			$this->appConfig,
			$logger
		);
		$tempBefore = glob(sys_get_temp_dir() . '/filinq_report_batch_*');

		$result = $service->renderBatch(
			'report card!',
			'school-a',
			[['data' => ['a' => 'one']], ['data' => ['fail' => true]], ['data' => ['a' => 'three']]],
			['userId' => 'teacher']
		);

		$this->assertSame(['documentRef' => '5', 'count' => 2, 'failures' => [['index' => 1, 'error' => 'bad data for this item']]], $result);
		$this->assertSame(['teacher', 'DocuDesk/Rendered Reports'], [$stored[0], $stored[1]]);
		$this->assertMatchesRegularExpression('/^report-card--[0-9a-f]+\.zip$/', $stored[2]);
		$this->assertSame($tempBefore, glob(sys_get_temp_dir() . '/filinq_report_batch_*'));

		$zipPath = tempnam(sys_get_temp_dir(), 'rrs-test');
		file_put_contents($zipPath, $stored[3]);
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($zipPath));
		$entries = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);
			$entries[preg_replace('/-[0-9a-f]+\.pdf$/', '.pdf', $name)] = $zip->getFromName($name);
		}
		$zip->close();
		unlink($zipPath);
		$this->assertSame(['report-card--1.pdf' => '%PDF <h1>one</h1>', 'report-card--3.pdf' => '%PDF <h1>three</h1>'], $entries);

	}//end testRenderBatchStoresOneZipWithOnePdfPerRenderedItem()
}//end class
