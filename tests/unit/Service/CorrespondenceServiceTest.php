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
		$logger = $this->createMock(LoggerInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);

		$appManager->method('getInstalledApps')
			->willReturn(['openregister']);

		$container->method('get')
			->willReturnCallback(function ($class) use ($appConfig) {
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

		$this->pdfService->method('renderPdf')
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
	 * Test HTML output format
	 *
	 * @return void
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
			$this->assertSame(\OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend::UNAVAILABLE_REASON, $e->getMessage());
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

		$logEntity = $this->createMock(originalClassName: ObjectEntity::class);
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
		$user = $this->createMock(originalClassName: \OCP\IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(originalClassName: \OCP\IUserSession::class);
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
}//end class
