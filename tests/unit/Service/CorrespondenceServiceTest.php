<?php

/**
 * Unit tests for CorrespondenceService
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

use Exception;
use OCA\Filinq\BackgroundJob\JobQueue;
use OCA\Filinq\Service\CorrespondenceService;
use OCA\Filinq\Service\DataResolverService;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\Support\PdfRendering;
use OCA\Filinq\Service\Support\TemplateSources;
use OCA\Filinq\Service\TemplateRenderer;
use OCA\Filinq\Service\TemplateService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Unit tests for CorrespondenceService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 * @phpstan-extends TestCase
 */
class CorrespondenceServiceTest extends TestCase {

	/**
	 * What the container answers for the shared office converter.
	 *
	 * @var \OCA\Filinq\Service\Conversion\HtmlToOfficeConverter|null
	 */
	private ?\OCA\Filinq\Service\Conversion\HtmlToOfficeConverter $officeConverter = null;


	/**
	 * The service under test
	 *
	 * @var CorrespondenceService
	 */
	private CorrespondenceService $service;

	/**
	 * Mock template service
	 *
	 * @var TemplateService&MockObject
	 */
	private TemplateService $templateSvc;

	/**
	 * Mock data resolver
	 *
	 * @var DataResolverService&MockObject
	 */
	private DataResolverService $dataResolver;

	/**
	 * Mock template renderer
	 *
	 * @var TemplateRenderer&MockObject
	 */
	private TemplateRenderer $renderer;

	/**
	 * The rasterizer the DOCX path calls.
	 *
	 * @var \OCA\Filinq\Service\Charts\SvgRasterizer&MockObject
	 */
	private \OCA\Filinq\Service\Charts\SvgRasterizer $rasterizer;

	/**
	 * Mock PDF service
	 *
	 * @var PdfService&MockObject
	 */
	private PdfService $pdfService;

	/**
	 * Mock job list
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * Mock object service
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectSvc;

	/**
	 * Set up test fixtures
	 *
	 * @return void
	 */
	/**
	 * The session the generation reads its acting user from; null outside a request.
	 *
	 * @var \OCP\IUserSession|null
	 */
	private ?\OCP\IUserSession $userSession = null;

	/**
	 * Where generateIntoFiles() saves the letter.
	 *
	 * @var \OCA\Filinq\Service\DocumentStorageService&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $storage;

	/**
	 * The app config the service and the container share.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The service's logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Classes the container refuses to build.
	 *
	 * @var array<int, string>
	 */
	private array $unbuildable = [];

	/**
	 * What the container answers for the house style sync.
	 *
	 * @var \OCA\Filinq\Service\HuisstijlProfileSync|null
	 */
	private ?\OCA\Filinq\Service\HuisstijlProfileSync $huisstijlSync = null;

	protected function setUp(): void {
		parent::setUp();

		$this->templateSvc = $this->createMock(TemplateService::class);
		$this->dataResolver = $this->createMock(DataResolverService::class);
		$this->renderer = $this->createMock(TemplateRenderer::class);
		$this->pdfService = $this->createMock(PdfService::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->objectSvc = $this->createMock(ObjectService::class);

		$container = $this->createMock(ContainerInterface::class);
		$appManager = $this->createMock(IAppManager::class);
		$logger = $this->logger = $this->createMock(LoggerInterface::class);
		$appConfig = $this->appConfig = $this->createMock(IAppConfig::class);

		$appManager->method('getInstalledApps')
			->willReturn(['openregister']);

		$container->method('get')
			->willReturnCallback(function ($class) use ($appConfig) {
				if (in_array($class, $this->unbuildable, true) === true) {
					throw new \RuntimeException('cannot build ' . $class);
				}

				if ($class === \OCA\Filinq\Service\HuisstijlProfileSync::class) {
					return $this->huisstijlSync;
				}

				if ($class === 'OCA\OpenRegister\Service\ObjectService') {
					return $this->objectSvc;
				}

				if ($class === IAppConfig::class) {
					return $appConfig;
				}

				if ($class === \OCA\Filinq\Service\Conversion\HtmlToOfficeConverter::class) {
					return $this->officeConverter;
				}

				if ($class === \OCA\Filinq\Service\Charts\SvgRasterizer::class) {
					return $this->rasterizer;
				}

				if ($class === \OCP\IUserSession::class) {
					return $this->userSession;
				}

				if ($class === \OCA\Filinq\Service\DocumentStorageService::class) {
					return $this->storage;
				}

				return null;
			});

		$this->rasterizer = $this->createMock(\OCA\Filinq\Service\Charts\SvgRasterizer::class);
		$this->storage = $this->createMock(\OCA\Filinq\Service\DocumentStorageService::class);

		$this->service = new CorrespondenceService(
			new TemplateSources(templates: $this->templateSvc, data: $this->dataResolver),
			new PdfRendering(renderer: $this->renderer, pdf: $this->pdfService),
			new OpenRegisterAccess(apps: $appManager, container: $container),
			new JobQueue(jobList: $this->jobList),
			$logger,
			$appConfig
		);

	}//end setUp()

	/**
	 * Test single PDF generation
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-pdf-output-default
	 */
	public function testGeneratePdf(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Test Brief',
			'content' => '<h1>{{ naam }}</h1>',
			'format' => 'A4',
		];

		$this->templateSvc->method('getTemplate')
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn([
				'data' => ['persoon' => ['naam' => 'Jan']],
				'errors' => [],
				'warnings' => [],
			]);

		$this->renderer->method('renderTemplate')
			->willReturn('<h1>Jan</h1>');

		$this->pdfService->expects($this->once())->method('renderPdf')
			->with('<h1>Jan</h1>')
			->willReturn('%PDF-binary-content%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generate(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'brp', 'schema' => 'persoon', 'id' => 'abc']],
			options: []
		);

		$this->assertEquals('pdf', $result['format']);
		$this->assertEquals('%PDF-binary-content%', $result['content']);
		$this->assertEmpty($result['warnings']);

	}//end testGeneratePdf()

	/**
	 * A single letter is composed from the fetched template and the resolved case data.
	 *
	 * The template is fetched by its id, the data references go to the data
	 * resolver, the template is rendered with the merged data, and the
	 * rendered letter is what becomes the PDF.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md
	 */
	public function testASingleLetterIsComposedFromTheTemplateAndTheResolvedData(): void {
		$refs     = [['register' => 'brp', 'schema' => 'ingeschreven-persoon', 'id' => 'abc']];
		$merged   = ['persoon' => ['naam' => 'Jan', 'adres' => ['straat' => 'Kade 1']]];
		$template = ['id' => 'tmpl-1', 'name' => 'Brief', 'content' => '<p>{{ persoon.naam }} {{ persoon.adres.straat }}</p>', 'format' => 'A4'];

		$this->templateSvc->expects($this->once())->method('getTemplate')->with('tmpl-1')->willReturn($template);
		$this->dataResolver->expects($this->once())->method('resolve')
			->with($refs, [], [])
			->willReturn(['data' => $merged, 'errors' => [], 'warnings' => []]);
		$this->renderer->expects($this->once())->method('renderTemplate')
			->with($template['content'], $merged)
			->willReturn('<p>Jan Kade 1</p>');
		$this->pdfService->expects($this->once())->method('renderPdf')
			->with('<p>Jan Kade 1</p>')
			->willReturn('%PDF-letter%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')->willReturn($logEntity);

		$result = $this->service->generate(templateId: 'tmpl-1', dataRefs: $refs, options: []);

		$this->assertSame('pdf', $result['format']);
		$this->assertSame('%PDF-letter%', $result['content']);

	}//end testASingleLetterIsComposedFromTheTemplateAndTheResolvedData()

	/**
	 * Test HTML output format
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-html-preview-output
	 */
	public function testGenerateHtml(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Test',
			'content' => '<p>Hello</p>',
		];

		$this->templateSvc->method('getTemplate')
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>Hello</p>');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generate(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'brp', 'schema' => 'x', 'id' => 'y']],
			options: ['format' => 'html']
		);

		$this->assertEquals('html', $result['format']);
		$this->assertEquals('<p>Hello</p>', $result['content']);

	}//end testGenerateHtml()

	/**
	 * Email output drops the page-specific CSS and keeps the template's inline styles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-email-body-generation
	 */
	public function testGenerateEmailStripsPageStylingAndKeepsInlineStyles(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Test', 'content' => 'x']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn(
			'<style>@page { size: A4; margin: 20mm; } body { width: 210mm; height: 297mm; color: #000; }</style>'
			. '<p style="color: #123456">Hello</p>'
		);
		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')->willReturn($logEntity);

		$result = $this->service->generate(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'brp', 'schema' => 'x', 'id' => 'y']],
			options: ['format' => 'email']
		);

		$this->assertSame('email', $result['format']);
		$this->assertStringNotContainsString('@page', $result['content']);
		$this->assertStringNotContainsString('210mm', $result['content']);
		$this->assertStringNotContainsString('297mm', $result['content']);
		$this->assertStringContainsString('<p style="color: #123456">Hello</p>', $result['content']);

	}//end testGenerateEmailStripsPageStylingAndKeepsInlineStyles()

	/**
	 * A letter's table is filled from two related records: the listRefs reach
	 * the resolver and the resolved list reaches the renderer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#3-generation-and-finality
	 */
	public function testATemplateTableIsFilledFromTwoRelatedRecords(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Besluit', 'content' => '{% for b in besluiten %}<tr>{{ b.title }}</tr>{% endfor %}']);

		$listRefs = [['register' => 'zaken', 'schema' => 'besluit', 'as' => 'besluiten', 'filter' => ['zaak' => 'z-1']]];
		$besluiten = [['title' => 'Vergunning verleend'], ['title' => 'Bezwaar ongegrond']];
		$this->dataResolver->expects($this->once())->method('resolve')
			->with([['register' => 'brp', 'schema' => 'x', 'id' => 'y']], $listRefs, ['naam' => 'Jan'])
			->willReturn(['data' => ['naam' => 'Jan', 'besluiten' => $besluiten], 'errors' => [], 'warnings' => []]);

		$this->renderer->expects($this->once())->method('renderTemplate')
			->with($this->anything(), $this->callback(static fn (array $data): bool => ($data['besluiten'] ?? null) === $besluiten))
			->willReturn('<tr>Vergunning verleend</tr><tr>Bezwaar ongegrond</tr>');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')->willReturn($logEntity);

		$result = $this->service->generate(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'brp', 'schema' => 'x', 'id' => 'y']],
			options: ['format' => 'html', 'listRefs' => $listRefs, 'adHocData' => ['naam' => 'Jan']]
		);

		$this->assertStringContainsString('Bezwaar ongegrond', $result['content']);
	}//end testATemplateTableIsFilledFromTwoRelatedRecords()

	/**
	 * A DOCX letter goes through the shared converter; without LibreOffice it
	 * is a 503 with the matrix's reason, as before the extraction.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-correspondence-docx-behaviour-survives-the-extraction
	 */
	public function testDocxGoesThroughTheSharedConverter(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Test', 'content' => '<p>Hello</p>']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<p>Hello</p>');
		$this->rasterizer->method('rasterizeInlineSvg')->willReturn(['html' => '<p>Hello</p>', 'warnings' => []]);
		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')->willReturn($logEntity);

		$office = $this->createMock(\OCA\Filinq\Service\Conversion\HtmlToOfficeConverter::class);
		$office->method('isAvailable')->willReturn(true);
		$office->expects($this->once())->method('toDocx')->with('<p>Hello</p>')->willReturn('PK letter');
		$this->officeConverter = $office;

		$result = $this->service->generate(templateId: 'tmpl-1', dataRefs: [['register' => 'brp', 'schema' => 'x', 'id' => 'y']], options: ['format' => 'docx']);
		$this->assertSame('PK letter', $result['content']);

		try {
			$this->officeConverter = null;
			$this->service->generate(templateId: 'tmpl-1', dataRefs: [['register' => 'brp', 'schema' => 'x', 'id' => 'y']], options: ['format' => 'docx']);
			$this->fail('A DOCX letter was made without LibreOffice.');
		} catch (\Exception $e) {
			$this->assertSame(503, $e->getCode());
			$this->assertSame('LibreOffice is not available on this server', $e->getMessage());
		}

	}//end testDocxGoesThroughTheSharedConverter()


	/**
	 * Test invalid format throws exception
	 *
	 * @return void
	 */
	public function testInvalidFormatThrowsException(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service->generate(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['format' => 'invalid']
		);

	}//end testInvalidFormatThrowsException()

	/**
	 * Test synchronous batch for small recipient list
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-synchronous-batch-for-small-recipient-list
	 */
	public function testBatchSyncForSmallList(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Brief',
			'content' => '<p>{{ naam }}</p>',
		];

		$this->templateSvc->method('getTemplate')
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>Test</p>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generateBatch(
			templateId: 'tmpl-1',
			recipientIds: ['r1', 'r2', 'r3'],
			options: ['register' => 'brp', 'schema' => 'persoon']
		);

		$this->assertArrayHasKey('results', $result);
		$this->assertEquals(3, $result['total']);
		$this->assertEquals(3, $result['completed']);
		$this->assertEquals(0, $result['errors']);

	}//end testBatchSyncForSmallList()

	/**
	 * Test async batch for large recipient list
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-asynchronous-batch-for-large-recipient-list
	 */
	public function testBatchAsyncForLargeList(): void {
		$this->jobList->expects($this->once())
			->method('add');

		$recipientIds = array_fill(0, 15, 'recipient-id');

		$result = $this->service->generateBatch(
			templateId: 'tmpl-1',
			recipientIds: $recipientIds,
			options: []
		);

		$this->assertArrayHasKey('jobId', $result);
		$this->assertEquals('queued', $result['status']);
		$this->assertEquals(15, $result['totalRecipients']);

	}//end testBatchAsyncForLargeList()

	/**
	 * Test register logging on generation
	 *
	 * @return void
	 */
	public function testCorrespondenceLogging(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Brief',
			'content' => '<p>test</p>',
		];

		$this->templateSvc->method('getTemplate')
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>test</p>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-entry']);
		$this->objectSvc->expects($this->once())
			->method('saveObject')
			->with(...LegacyObjectArgs::with(method: 'saveObject', expected: [
					'object' => $this->callback(function ($entry) {
					return $entry['templateId'] === 'tmpl-1'
						&& $entry['status'] === 'generated'
						&& $entry['format'] === 'pdf';
				}),
					'register' => $this->equalTo('filinq'),
					'schema' => $this->equalTo('correspondence'),
				]))
			->willReturn($logEntity);

		$result = $this->service->generate(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'brp', 'schema' => 'p', 'id' => 'abc']],
			options: []
		);

		$this->assertArrayHasKey('registerEntry', $result);

	}//end testCorrespondenceLogging()

	/**
	 * A DOCX letter sends its HTML through the rasterizer first, so a chart
	 * reaches LibreOffice as a PNG instead of an SVG it would drop.
	 *
	 * @return void
	 */
	public function testDocxOutputRasterizesChartsBeforeConversion(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => 'x']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<h1>Jan</h1><svg width="1" height="1"></svg>');

		$this->rasterizer->expects($this->once())
			->method('rasterizeInlineSvg')
			->with('<h1>Jan</h1><svg width="1" height="1"></svg>', 'docx')
			->willReturn(['html' => '<h1>Jan</h1><img src="data:image/png;base64,AA" alt="" />', 'warnings' => []]);

		try {
			$this->service->generate(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'docx']);
		} catch (\Exception $e) {
			// The conversion itself needs LibreOffice and answers 503 or 500 on a
			// host without a working one. The rasterizer was asked before that,
			// which is what the expectation above pins.
			$this->assertContains($e->getCode(), [500, 503]);
		}

	}//end testDocxOutputRasterizesChartsBeforeConversion()

	/**
	 * A PDF letter keeps its SVG: mPDF draws it, so no rasterizing happens.
	 *
	 * @return void
	 */
	public function testPdfOutputLeavesChartsAsSvg(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => 'x']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<svg></svg>');
		$this->pdfService->method('renderPdf')->willReturn('%PDF%');
		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')->willReturn($logEntity);

		$this->rasterizer->expects($this->never())->method('rasterizeInlineSvg');

		$result = $this->service->generate(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf']);

		$this->assertSame('%PDF%', $result['content']);

	}//end testPdfOutputLeavesChartsAsSvg()

	/**
	 * Arrange one PDF letter whose register entry is captured.
	 *
	 * @param array<string, mixed> $logged Receives the saved correspondence entry.
	 *
	 * @return void
	 */
	private function captureLoggedEntry(array &$logged): void {
		$this->templateSvc->method('getTemplate')
			->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => '<p>x</p>', 'format' => 'A4']);
		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<p>x</p>');
		$this->pdfService->method('renderPdf')->willReturn('%PDF%');

		$logEntity = $this->createMock(type: ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-entry']);
		$this->objectSvc->method('saveObject')->willReturnCallback(
			function (...$args) use (&$logged, $logEntity) {
				$logged = (array)($args['object'] ?? $args[0]);
				return $logEntity;
			}
		);

	}//end captureLoggedEntry()

	/**
	 * A session with one signed-in user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return \OCP\IUserSession
	 */
	private function sessionOf(string $uid): \OCP\IUserSession {
		$user = $this->createMock(type: \OCP\IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(type: \OCP\IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;

	}//end sessionOf()

	/**
	 * An agent's call carries no userId; the signed-in user is recorded as the
	 * generator, so the correspondence row has its principal.
	 *
	 * @spec openspec/specs/mcp-generation-tools/spec.md#requirement-invocations-are-grant-gated-and-attributably-logged-req-ddmgt-005
	 *
	 * @return void
	 */
	public function testAnAgentCallRecordsTheSignedInUserAsGenerator(): void {
		$this->userSession = $this->sessionOf(uid: 'alice');
		$logged = [];
		$this->captureLoggedEntry(logged: $logged);

		$this->service->generate(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf']);

		$this->assertSame(expected: 'alice', actual: $logged['generatedBy'] ?? null);

	}//end testAnAgentCallRecordsTheSignedInUserAsGenerator()

	/**
	 * Options cannot name another generator while a user is signed in.
	 *
	 * @spec openspec/specs/mcp-generation-tools/spec.md#requirement-invocations-are-grant-gated-and-attributably-logged-req-ddmgt-005
	 *
	 * @return void
	 */
	public function testOptionsCannotClaimAnotherGenerator(): void {
		$this->userSession = $this->sessionOf(uid: 'alice');
		$logged = [];
		$this->captureLoggedEntry(logged: $logged);

		$this->service->generate(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf', 'userId' => 'mallory']);

		$this->assertSame(expected: 'alice', actual: $logged['generatedBy'] ?? null);

	}//end testOptionsCannotClaimAnotherGenerator()

	/**
	 * A background job has no session and names the user it works for.
	 *
	 * @return void
	 */
	public function testASessionlessCallerKeepsItsUserId(): void {
		$logged = [];
		$this->captureLoggedEntry(logged: $logged);

		$this->service->generate(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf', 'userId' => 'bob']);

		$this->assertSame(expected: 'bob', actual: $logged['generatedBy'] ?? null);

	}//end testASessionlessCallerKeepsItsUserId()

	/**
	 * An agent's letter is saved in the signed-in user's DocuDesk folder and the
	 * answer names the file, never the rendered bytes.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-no-dispatch
	 */
	public function testAnAgentLetterIsSavedInFilesAndAnsweredByFileId(): void {
		$this->userSession = $this->sessionOf(uid: 'alice');
		$logged = [];
		$this->captureLoggedEntry(logged: $logged);
		$this->storage->expects($this->once())->method('store')
			->with(
				$this->equalTo('alice'),
				$this->equalTo(CorrespondenceService::AGENT_LETTER_FOLDER),
				$this->matchesRegularExpression('/^Brief \d{4}-\d{2}-\d{2} \d{6}\.pdf$/'),
				$this->equalTo('%PDF%')
			)
			->willReturn(['fileId' => 4711, 'path' => '/alice/files/DocuDesk/Brief.pdf', 'name' => 'Brief 2026-12-06 101500.pdf', 'size' => 5]);

		$answer = $this->service->generateIntoFiles(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf']);

		$this->assertSame(expected: 4711, actual: $answer['fileId']);
		$this->assertSame(expected: 'DocuDesk/Brief 2026-12-06 101500.pdf', actual: $answer['path']);
		$this->assertSame(expected: 'pdf', actual: $answer['format']);
		$this->assertArrayNotHasKey(key: 'content', array: $answer);
		$this->assertSame(expected: 'alice', actual: $logged['generatedBy'] ?? null);

	}//end testAnAgentLetterIsSavedInFilesAndAnsweredByFileId()

	/**
	 * An agent's letter is additive and not idempotent: the same call twice
	 * writes two files and two new correspondence entries, and touches no
	 * existing object.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-generation-is-additive-never-destructive
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-generation-is-not-idempotent
	 */
	public function testTheSameAgentCallTwiceWritesTwoNewFilesAndTwoNewEntries(): void {
		$this->userSession = $this->sessionOf(uid: 'alice');
		$this->templateSvc->method('getTemplate')
			->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => '<p>x</p>', 'format' => 'A4']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<p>x</p>');
		$this->pdfService->method('renderPdf')->willReturn('%PDF%');

		$saved = [];
		$entity = $this->createMock(type: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'log-entry']);
		$this->objectSvc->method('saveObject')->willReturnCallback(
			function (...$args) use (&$saved, $entity) {
				$saved[] = (array)($args['object'] ?? $args[0]);
				return $entity;
			}
		);
		$this->objectSvc->expects($this->never())->method('deleteObject');

		$stored = [];
		$this->storage->method('store')->willReturnCallback(
			function (string $userId, string $targetPath, string $filename, string $content) use (&$stored): array {
				$stored[] = [$targetPath, $filename];
				return ['fileId' => (4700 + count($stored)), 'path' => '/alice/files/' . $filename, 'name' => $filename, 'size' => strlen($content)];
			}
		);

		$first  = $this->service->generateIntoFiles(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf']);
		$second = $this->service->generateIntoFiles(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf']);

		$this->assertCount(expectedCount: 2, haystack: $stored);
		$this->assertNotSame(expected: $first['fileId'], actual: $second['fileId']);
		$this->assertCount(expectedCount: 2, haystack: $saved);
		foreach ($saved as $entry) {
			$this->assertArrayNotHasKey(key: 'id', array: $entry, message: 'A new entry, never an update of an existing one.');
			$this->assertArrayNotHasKey(key: 'uuid', array: $entry);
		}

	}//end testTheSameAgentCallTwiceWritesTwoNewFilesAndTwoNewEntries()

	/**
	 * The letter service holds no mailer and no signing collaborator, so an
	 * agent's letter can neither be sent to the recipient nor start a signing.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-no-dispatch
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#scenario-no-signature-side-effect
	 */
	public function testTheLetterServiceHasNoWayToSendOrToSign(): void {
		$types = [];
		foreach ((new \ReflectionClass(CorrespondenceService::class))->getConstructor()->getParameters() as $parameter) {
			$types[] = (string)$parameter->getType();
		}

		$this->assertNotEmpty(actual: $types);
		foreach ($types as $type) {
			$this->assertDoesNotMatchRegularExpression('/Mailer|IMessage|Sign|Notification/i', $type, 'collaborator ' . $type);
		}

		// Nor can it pull one out of the container.
		$source = (string)file_get_contents((string)(new \ReflectionClass(CorrespondenceService::class))->getFileName());
		preg_match_all('/container->get\((\\\\?[\w\\\\]+)::class\)/', $source, $resolved);
		$this->assertNotEmpty(actual: $resolved[1]);
		foreach ($resolved[1] as $class) {
			$this->assertDoesNotMatchRegularExpression('/Mailer|IMessage|Sign|Notification/i', $class, 'resolved ' . $class);
		}

	}//end testTheLetterServiceHasNoWayToSendOrToSign()

	/**
	 * Without a signed-in user there are no Files to save in: nothing is generated.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 *
	 * @return void
	 */
	public function testAnAgentLetterNeedsASignedInUser(): void {
		$this->templateSvc->expects($this->never())->method('getTemplate');
		$this->storage->expects($this->never())->method('store');

		$this->expectExceptionCode(code: 401);
		$this->service->generateIntoFiles(templateId: 'tmpl-1', dataRefs: [], options: ['userId' => 'mallory']);

	}//end testAnAgentLetterNeedsASignedInUser()

	/**
	 * Data references an agent wrote as strings are refused with the shape to
	 * use, before anything is generated or saved.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 *
	 * @return void
	 */
	public function testMalformedDataRefsAreRefusedWithTheShapeToUse(): void {
		$this->userSession = $this->sessionOf(uid: 'alice');
		$this->templateSvc->expects($this->never())->method('getTemplate');
		$this->storage->expects($this->never())->method('store');

		$this->expectExceptionCode(code: 400);
		$this->expectExceptionMessage(message: '"register"');
		$this->service->generateIntoFiles(templateId: 'tmpl-1', dataRefs: ['register filinq', 'id 123'], options: []);

	}//end testMalformedDataRefsAreRefusedWithTheShapeToUse()

	/**
	 * A configured sync limit sends a larger batch to the job queue, its
	 * status is stored and read back, and an unknown job has no status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-asynchronous-batch-for-large-recipient-list
	 */
	public function testConfiguredBatchLimitQueuesAndJobStatusRoundTrips(): void {
		$stored = [];
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored) {
				$stored[$key] = $value;
				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) use (&$stored) {
				if ($key === 'correspondence.sync_batch_limit') {
					return '2';
				}

				return $stored[$key] ?? '';
			}
		);
		$this->jobList->expects($this->once())->method('add');

		$queued = $this->service->generateBatch(templateId: 'tmpl-1', recipientIds: ['a', 'b', 'c'], options: ['userId' => 'bob']);

		$this->assertSame('queued', $queued['status']);
		$status = $this->service->getJobStatus(jobId: $queued['jobId']);
		$this->assertSame('queued', $status['status']);
		$this->assertSame(3, $status['total']);
		$this->assertSame('bob', $status['ownerUserId']);
		$this->assertNull($this->service->getJobStatus(jobId: 'unknown'));

	}//end testConfiguredBatchLimitQueuesAndJobStatusRoundTrips()

	/**
	 * A config store that fails is logged; reading answers null.
	 *
	 * @return void
	 */
	public function testJobStatusStorageFailuresAreLogged(): void {
		$this->appConfig->method('setValueString')->willThrowException(new Exception('write refused'));
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				if (str_starts_with($key, 'correspondence_job_') === true) {
					throw new Exception('read refused');
				}

				return '';
			}
		);
		$messages = [];
		$this->logger->method('error')->willReturnCallback(
			function (string $message) use (&$messages) {
				$messages[] = $message;
			}
		);

		$this->service->storeJobStatus(jobId: 'j1', data: ['status' => 'x']);
		$this->assertNull($this->service->getJobStatus(jobId: 'j1'));

		$this->assertSame(['Failed to store job status: write refused', 'Failed to load job status: read refused'], $messages);

	}//end testJobStatusStorageFailuresAreLogged()

	/**
	 * A named house style wraps the letter in its header and footer, sets
	 * the margins, and data-resolution errors come back as warnings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-huisstijl-applied-to-letter
	 */
	public function testANamedHuisstijlWrapsTheLetterAndSetsMargins(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => 'BODY']);
		$this->dataResolver->method('resolve')->willReturn(
			[
				'data' => [],
				'errors' => [['register' => 'brp', 'schema' => 'persoon', 'id' => 'x1', 'message' => 'gone']],
				'warnings' => [],
			]
		);
		$style = $this->createMock(ObjectEntity::class);
		$style->method('jsonSerialize')->willReturn(['headerHtml' => 'HEAD', 'footerHtml' => 'FOOT', 'defaultMargins' => ['top' => 30]]);
		$this->objectSvc->method('find')->willReturn($style);
		$this->renderer->method('renderTemplate')->willReturnCallback(
			static function (string $templateContent, array $data): string {
				return '[' . $templateContent . (isset($data['huisstijl']) === true ? '+style' : '') . ']';
			}
		);

		$result = $this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html', 'huisstijlId' => 'hs-1']);

		$this->assertSame('[HEAD+style][BODY][FOOT+style]', $result['content']);
		$this->assertSame(['Data resolution failed for brp/persoon/x1: gone'], $result['warnings']);

		$this->pdfService->expects($this->once())->method('renderPdf')
			->with($this->anything(), [], $this->callback(static fn (array $options): bool => ($options['margin'] ?? null) === ['top' => 30] && $options['orientation'] === 'L'))
			->willReturn('%PDF%');
		$this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf', 'huisstijlId' => 'hs-1', 'pdfOptions' => ['orientation' => 'L']]);

	}//end testANamedHuisstijlWrapsTheLetterAndSetsMargins()

	/**
	 * Without a house style the letter is the bare rendered template and the PDF options carry no margin or header.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-no-huisstijl-configured
	 */
	public function testALetterWithoutAHuisstijlHasNoHeaderFooterOrMargin(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => 'BODY']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturnCallback(static fn (string $content): string => '[' . $content . ']');

		$html = $this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html']);
		$this->assertSame('[BODY]', $html['content']);

		$this->pdfService->expects($this->once())->method('renderPdf')
			->with('[BODY]', [], $this->callback(static fn (array $options): bool => array_key_exists('margin', $options) === false))
			->willReturn('%PDF%');
		$this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'pdf']);

	}//end testALetterWithoutAHuisstijlHasNoHeaderFooterOrMargin()

	/**
	 * A house style that is not found, is a plain row, or cannot be read.
	 *
	 * @return void
	 */
	public function testANamedHuisstijlThatIsMissingRawOrFailing(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => 'BODY']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturnCallback(static fn (string $templateContent): string => '[' . $templateContent . ']');
		$calls = 0;
		$this->objectSvc->method('find')->willReturnCallback(
			function () use (&$calls) {
				$calls++;
				if ($calls === 1) {
					return null;
				}

				if ($calls === 2) {
					return ['headerHtml' => 'RAWHEAD'];
				}

				throw new Exception('register down');
			}
		);
		$this->logger->expects($this->once())->method('warning')
			->with('Failed to load huisstijl: register down', ['huisstijlId' => 'hs-1']);

		$options = ['format' => 'html', 'huisstijlId' => 'hs-1'];
		$this->assertSame('[BODY]', $this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: $options)['content']);
		$this->assertSame('[RAWHEAD][BODY]', $this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: $options)['content']);
		$this->assertSame('[BODY]', $this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: $options)['content']);

	}//end testANamedHuisstijlThatIsMissingRawOrFailing()

	/**
	 * Without a named style the managed style applies; a container that cannot
	 * build the sync means no style, and no session means no acting user.
	 *
	 * @return void
	 */
	public function testManagedHuisstijlAndUnbuildableServices(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Brief', 'content' => 'BODY']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturnCallback(static fn (string $templateContent): string => '[' . $templateContent . ']');
		$sync = $this->createMock(\OCA\Filinq\Service\HuisstijlProfileSync::class);
		$sync->expects($this->once())->method('syncFor')->with('carol')->willReturn(['footerHtml' => 'MANAGED']);
		$this->huisstijlSync = $sync;

		$this->assertSame('[BODY][MANAGED]', $this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html', 'userId' => 'carol'])['content']);

		$this->unbuildable = [\OCA\Filinq\Service\HuisstijlProfileSync::class, \OCP\IUserSession::class];
		$logged = [];
		$this->objectSvc->method('saveObject')->willReturnCallback(
			function (...$args) use (&$logged) {
				$logged = (array)($args['object'] ?? $args[0]);
				$entity = $this->createMock(ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn(['id' => 'log']);
				return $entity;
			}
		);
		$result = $this->service->generate(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html', 'userId' => 'dave']);
		$this->assertSame('[BODY]', $result['content']);
		$this->assertSame('dave', $logged['generatedBy'] ?? null);

	}//end testManagedHuisstijlAndUnbuildableServices()

	/**
	 * A template name with nothing usable for a file name saves as "Brief".
	 *
	 * @return void
	 */
	public function testAnAgentLetterWithAnUnusableNameIsCalledBrief(): void {
		$this->userSession = $this->sessionOf(uid: 'alice');
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => '!!! ***', 'content' => '<p>x</p>']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->objectSvc->method('saveObject')->willReturn(['id' => 'log-1', 'templateName' => '!!! ***']);
		$this->storage->expects($this->once())->method('store')
			->with(
				$this->equalTo('alice'),
				$this->equalTo(CorrespondenceService::AGENT_LETTER_FOLDER),
				$this->matchesRegularExpression('/^Brief \d{4}-\d{2}-\d{2} \d{6}\.html$/'),
				$this->anything()
			)
			->willReturn(['fileId' => 1, 'name' => 'Brief.html', 'size' => 1]);
		$this->renderer->method('renderTemplate')->willReturn('<p>x</p>');

		$answer = $this->service->generateIntoFiles(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html']);
		$this->assertSame('log-1', $answer['correspondenceId']);

	}//end testAnAgentLetterWithAnUnusableNameIsCalledBrief()

	/**
	 * A converter that fails answers 500 with the cause.
	 *
	 * @return void
	 */
	public function testDocxConversionFailureIsA500(): void {
		$this->templateSvc->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'name' => 'Test', 'content' => '<p>Hello</p>']);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<p>Hello</p>');
		$this->rasterizer->method('rasterizeInlineSvg')->willReturn(['html' => '<p>Hello</p>', 'warnings' => []]);
		$office = $this->createMock(\OCA\Filinq\Service\Conversion\HtmlToOfficeConverter::class);
		$office->method('isAvailable')->willReturn(true);
		$office->method('toDocx')->willThrowException(new Exception('soffice crashed'));
		$this->officeConverter = $office;

		$this->expectExceptionCode(500);
		$this->expectExceptionMessage('DOCX conversion failed: soffice crashed');
		$this->service->compose(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'docx']);

	}//end testDocxConversionFailureIsA500()
}//end class
