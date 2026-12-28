<?php

/**
 * Unit tests for DocumentService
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
 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\BackgroundJob\JobQueue;
use OCA\Filinq\Service\DataResolverService;
use OCA\Filinq\Service\DocumentJobStore;
use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\DocumentStorageService;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\Support\DocumentOutput;
use OCA\Filinq\Service\Support\DocumentProduction;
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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for DocumentService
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
class DocumentServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var DocumentService
	 */
	private DocumentService $service;

	/**
	 * Mock template service.
	 *
	 * @var TemplateService&MockObject
	 */
	private TemplateService $templateSvc;

	/**
	 * Mock data resolver.
	 *
	 * @var DataResolverService&MockObject
	 */
	private DataResolverService $dataResolver;

	/**
	 * Mock template renderer.
	 *
	 * @var TemplateRenderer&MockObject
	 */
	private TemplateRenderer $renderer;

	/**
	 * Mock PDF service.
	 *
	 * @var PdfService&MockObject
	 */
	private PdfService $pdfService;

	/**
	 * Mock job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * The app config the job store writes job statuses to.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * Mock object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectSvc;

	/**
	 * Mock document storage service.
	 *
	 * @var DocumentStorageService&MockObject
	 */
	private DocumentStorageService $storageService;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->templateSvc = $this->createMock(TemplateService::class);
		$this->dataResolver = $this->createMock(DataResolverService::class);
		$this->renderer = $this->createMock(TemplateRenderer::class);
		$this->pdfService = $this->createMock(PdfService::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->objectSvc = $this->createMock(ObjectService::class);
		$this->storageService = $this->createMock(DocumentStorageService::class);

		$container = $this->createMock(ContainerInterface::class);
		$appManager = $this->createMock(IAppManager::class);
		$logger = $this->createMock(LoggerInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig = $appConfig;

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

				return null;
			});

		$objectResolver = new \OCA\Filinq\Service\DocumentObjectServiceResolver(
			$container,
			$appManager
		);

		$this->service = new DocumentService(
			new TemplateSources(templates: $this->templateSvc, data: $this->dataResolver),
			new DocumentProduction(pipeline: new \OCA\Filinq\Service\DocumentRenderPipeline(
				new \OCA\Filinq\Service\Support\PdfRendering(renderer: $this->renderer, pdf: $this->pdfService),
				$objectResolver,
				$logger,
				$this->passThroughRasterizer()
			), jobs: new DocumentJobStore(appConfig: $appConfig, jobList: new JobQueue(jobList: $this->jobList), logger: $logger)),
			new DocumentOutput(storage: $this->storageService, log: new \OCA\Filinq\Service\GeneratedDocumentLogger(
				$objectResolver,
				$logger
			))
		);

	}//end setUp()

	/**
	 * Test single PDF document generation (DCS-010, DCS-020).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-pdf-output-default
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-single-document-generation
	 */
	public function testGenerateDocumentPdf(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Beschikking',
			'content' => '<h1>{{ aanvrager }}</h1>',
			'format' => 'A4',
			'version' => 2,
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn([
				'data' => ['zaak' => ['aanvrager' => 'Jan Jansen']],
				'errors' => [],
				'warnings' => [],
			]);

		$this->renderer->method('renderTemplate')
			->willReturn('<h1>Jan Jansen</h1>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF-binary%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'zaken', 'schema' => 'zaak', 'id' => 'abc-123']],
			options: ['userId' => 'test-user']
		);

		$this->assertEquals('pdf', $result['format']);
		$this->assertEquals('%PDF-binary%', $result['content']);
		$this->assertEmpty($result['warnings']);
		$this->assertIsArray($result['metadata']);

	}//end testGenerateDocumentPdf()

	/**
	 * Test HTML preview generation (DCS-022).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-html-preview
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-html-preview-document-generation-api
	 */
	public function testGeneratePreviewReturnsHtml(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Preview',
			'content' => '<p>{{ naam }}</p>',
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn([
				'data' => ['naam' => 'Test'],
				'errors' => [],
				'warnings' => [],
			]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>Test</p>');
		$this->pdfService->expects($this->never())->method('renderPdf');

		$result = $this->service->generatePreview(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: []
		);

		$this->assertArrayHasKey('html', $result);
		$this->assertArrayHasKey('warnings', $result);
		$this->assertEquals('<p>Test</p>', $result['html']);

	}//end testGeneratePreviewReturnsHtml()

	/**
	 * The merge preview returns the preview and the fields the data fills.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 *
	 * @return void
	 */
	public function testMergePreviewNamesTheFieldsItFills(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn([
				'id' => 'tmpl-1',
				'name' => 'Uitnodiging',
				'content' => '<p>{{ aanhef }}</p><p>{{ client.address }}</p>',
				'mergeFields' => [['path' => 'aanhef', 'label' => 'Aanhef', 'source' => 'op basis van het opgegeven geslacht']],
			]);
		$this->dataResolver->method('resolve')
			->willReturn([
				'data' => ['aanhef' => 'Geachte mevrouw De Vries,', 'client' => ['address' => '']],
				'errors' => [],
				'warnings' => [],
			]);
		$this->renderer->method('renderTemplate')->willReturn('<p>Geachte mevrouw De Vries,</p>');

		$result = $this->service->generateMergePreview(templateId: 'tmpl-1', dataRefs: [], options: []);

		$this->assertSame(expected: '<p>Geachte mevrouw De Vries,</p>', actual: $result['html']);
		$this->assertSame(expected: ['aanhef', 'client.address'], actual: array_column($result['fields'], 'path'));
		$this->assertSame(expected: 'Aanhef', actual: $result['fields'][0]['label']);
		$this->assertTrue(condition: $result['fields'][0]['filled']);
		$this->assertFalse(condition: $result['fields'][1]['filled']);
		$this->assertFalse(condition: $result['complete']);
	}//end testMergePreviewNamesTheFieldsItFills()

	/**
	 * Test that generateDocument() forwards options.listRefs to
	 * DataResolverService::resolve() unchanged.
	 *
	 * @return void
	 */
	public function testGenerateDocumentForwardsListRefs(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Rapport',
			'content' => '<ul>{% for c in competitors %}<li>{{ c.name }}</li>{% endfor %}</ul>',
			'format' => 'A4',
			'version' => 1,
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$listRefs = [
			[
				'register' => 'spectr-live',
				'schema' => 'v-app-competitors',
				'filter' => ['app_id' => 6],
				'limit' => 5,
				'as' => 'competitors',
			],
		];

		$this->dataResolver->expects($this->once())
			->method('resolve')
			->with(
				$this->anything(),
				$this->equalTo($listRefs),
				$this->anything()
			)
			->willReturn([
				'data' => ['competitors' => [['name' => 'Acme']]],
				'errors' => [],
				'warnings' => [],
			]);

		$this->renderer->method('renderTemplate')
			->willReturn('<ul><li>Acme</li></ul>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF-binary%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'test-user', 'listRefs' => $listRefs]
		);

		$this->assertEquals('%PDF-binary%', $result['content']);

	}//end testGenerateDocumentForwardsListRefs()

	/**
	 * Test that generatePreview() forwards options.listRefs to
	 * DataResolverService::resolve() unchanged.
	 *
	 * @return void
	 */
	public function testGeneratePreviewForwardsListRefs(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Preview',
			'content' => '{% for c in competitors %}{{ c.name }}{% endfor %}',
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$listRefs = [
			['register' => 'spectr-live', 'schema' => 'v-app-competitors', 'as' => 'competitors'],
		];

		$this->dataResolver->expects($this->once())
			->method('resolve')
			->with(
				$this->anything(),
				$this->equalTo($listRefs),
				$this->anything()
			)
			->willReturn([
				'data' => ['competitors' => [['name' => 'Acme']]],
				'errors' => [],
				'warnings' => [],
			]);

		$this->renderer->method('renderTemplate')
			->willReturn('Acme');

		$result = $this->service->generatePreview(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['listRefs' => $listRefs]
		);

		$this->assertEquals('Acme', $result['html']);

	}//end testGeneratePreviewForwardsListRefs()

	/**
	 * Test synchronous bulk generation for small batch (DCS-040).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-small-batch-synchronous-processing
	 */
	public function testGenerateBulkSyncForSmallBatch(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Brief',
			'content' => '<p>{{ naam }}</p>',
			'format' => 'A4',
			'version' => 1,
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>test</p>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: ['o1', 'o2', 'o3'],
			options: ['register' => 'brp', 'schema' => 'persoon']
		);

		$this->assertArrayHasKey('results', $result);
		$this->assertEquals(3, $result['total']);
		$this->assertEquals(3, $result['completed']);
		$this->assertEquals(0, $result['errors']);

	}//end testGenerateBulkSyncForSmallBatch()

	/**
	 * Test async bulk dispatch for large batch (DCS-041).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-bulk-document-generation
	 */
	public function testGenerateBulkAsyncForLargeBatch(): void {
		$this->jobList->expects($this->once())
			->method('add');

		$objectIds = array_fill(0, 15, 'object-id');

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: $objectIds,
			options: ['output' => ['mode' => 'files'], 'userId' => 'user1']
		);

		$this->assertArrayHasKey('jobId', $result);
		$this->assertEquals('queued', $result['status']);
		$this->assertEquals(15, $result['total']);

	}//end testGenerateBulkAsyncForLargeBatch()

	/**
	 * Test async bulk without output.mode "files" is rejected (REQ-DDOB-005).
	 *
	 * @return void
	 */
	public function testAsyncBulkWithoutFilesModeIsRejected(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: array_fill(0, 15, 'object-id'),
			options: []
		);

	}//end testAsyncBulkWithoutFilesModeIsRejected()

	/**
	 * Test async bulk with output.mode "both" is rejected (REQ-DDOB-005) —
	 * there is no HTTP response left to attach a binary to once queued.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-a-large-bulk-request-with-outputmodeboth-is-rejected
	 */
	public function testAsyncBulkRejectsBothMode(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: array_fill(0, 15, 'object-id'),
			options: ['output' => ['mode' => 'both']]
		);

	}//end testAsyncBulkRejectsBothMode()

	/**
	 * Test async bulk with output.mode "files" computes a per-job targetPath
	 * and forwards it to the dispatched job (REQ-DDOB-006).
	 *
	 * @return void
	 */
	public function testAsyncBulkComputesPerJobTargetPath(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn(['id' => 'tmpl-1', 'namespace' => 'procest']);

		$capturedArgument = null;
		$this->jobList->expects($this->once())
			->method('add')
			->willReturnCallback(
				function (string $job, array $argument) use (&$capturedArgument): void {
					$capturedArgument = $argument;
				}
			);

		$this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: array_fill(0, 15, 'object-id'),
			options: ['output' => ['mode' => 'files'], 'userId' => 'user1']
		);

		$this->assertNotNull($capturedArgument);
		$targetPath = $capturedArgument['options']['output']['targetPath'];
		$this->assertStringStartsWith('DocuDesk/procest/', $targetPath);
		$this->assertStringEndsNotWith('/', $targetPath);

	}//end testAsyncBulkComputesPerJobTargetPath()

	/**
	 * An async bulk job is queued with exactly the template, objects and options, its target path suffixed by the job id.
	 *
	 * @return void
	 */
	public function testAsyncBulkQueuesTheFullArgument(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))->willReturn(['id' => 'tmpl-1', 'namespace' => 'ns']);

		$captured = null;
		$this->jobList->expects($this->once())->method('add')->willReturnCallback(
			function (string $job, array $argument) use (&$captured): void {
				$captured = $argument;
			}
		);

		$objectIds = array_map(static fn (int $i): string => 'o' . $i, range(1, 12));
		$result    = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: $objectIds,
			options: ['output' => ['mode' => 'files', 'targetPath' => 'Custom/dir/'], 'userId' => 'u1']
		);

		$this->assertSame(['jobId', 'status', 'total'], array_keys($result));
		$this->assertSame(12, $result['total']);
		$this->assertSame(
			[
				'jobId' => $result['jobId'],
				'templateId' => 'tmpl-1',
				'objectIds' => $objectIds,
				'options' => ['output' => ['mode' => 'files', 'targetPath' => 'Custom/dir/' . $result['jobId']], 'userId' => 'u1'],
			],
			$captured
		);

	}//end testAsyncBulkQueuesTheFullArgument()

	/**
	 * An async bulk job stores its queued status, with the per-job options, before the job is queued.
	 *
	 * @return void
	 */
	public function testAsyncBulkStoresTheQueuedStatus(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))->willReturn(['id' => 'tmpl-1', 'namespace' => 'ns']);

		$stored = [];
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[] = [$app, $key, json_decode($value, true)];
				return true;
			}
		);
		$this->jobList->expects($this->once())->method('add')->willReturnCallback(
			function () use (&$stored): void {
				$stored[] = 'queued';
			}
		);

		$objectIds = array_map(static fn (int $i): string => 'o' . $i, range(1, 11));
		$result    = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: $objectIds,
			options: ['output' => ['mode' => 'files', 'targetPath' => 'Custom/dir'], 'userId' => 'u1']
		);

		$this->assertSame(
			[
				[
					'filinq',
					'document_job_' . $result['jobId'],
					[
						'jobId' => $result['jobId'],
						'status' => 'queued',
						'total' => 11,
						'completed' => 0,
						'errors' => 0,
						'results' => [],
						'options' => ['output' => ['mode' => 'files', 'targetPath' => 'Custom/dir/' . $result['jobId']], 'userId' => 'u1'],
					],
				],
				'queued',
			],
			$stored
		);
		$this->assertSame(['jobId' => $result['jobId'], 'status' => 'queued', 'total' => 11], $result);

	}//end testAsyncBulkStoresTheQueuedStatus()

	/**
	 * A preview turns failed data references into warnings, before the renderer's own.
	 *
	 * @return void
	 */
	public function testPreviewReportsFailedReferencesAsWarnings(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))->willReturn(['id' => 'tmpl-1', 'content' => '<p>x</p>']);
		$this->dataResolver->method('resolve')->willReturn(
			[
				'data' => ['a' => 1],
				'errors' => [['register' => 'r', 'schema' => 's', 'id' => 'i', 'message' => 'gone']],
				'warnings' => ['first'],
			]
		);
		$this->renderer->method('renderTemplate')->willReturn('<p>x</p>');

		$result = $this->service->generatePreview(templateId: 'tmpl-1', dataRefs: [['register' => 'r']], options: []);

		$this->assertSame('<p>x</p>', $result['html']);
		$this->assertSame(['first', 'Data resolution failed for r/s/i: gone'], array_slice($result['warnings'], 0, 2));

	}//end testPreviewReportsFailedReferencesAsWarnings()

	/**
	 * Test that invalid format raises exception (DCS-023).
	 *
	 * @return void
	 */
	public function testInvalidFormatThrowsException(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn(['id' => 'tmpl-1', 'content' => '<p>test</p>']);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['format' => 'unsupported']
		);

	}//end testInvalidFormatThrowsException()

	/**
	 * Test that document metadata includes template version (DCS-051).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-document-references-template-version
	 */
	public function testDocumentMetadataIncludesTemplateVersion(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Vergunningbrief',
			'content' => '<p>test</p>',
			'format' => 'A4',
			'version' => 3,
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>test</p>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$capturedEntry = null;
		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1', 'templateVersion' => 3]);

		$this->objectSvc->expects($this->once())
			->method('saveObject')
			->willReturnCallback(
				function ($entry) use ($logEntity, &$capturedEntry) {
					$capturedEntry = $entry;
					return $logEntity;
				}
			);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1']
		);

		$this->assertNotNull($capturedEntry);
		$this->assertEquals(3, $capturedEntry['templateVersion']);
		$this->assertEquals('tmpl-1', $capturedEntry['templateId']);
		$this->assertEquals('generatedDocument', 'generatedDocument');

	}//end testDocumentMetadataIncludesTemplateVersion()

	/**
	 * A generation without options.wizardContext never reaches the wizard gate and logs no wizardContext.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-non-wizard-generations-are-unaffected
	 */
	public function testGenerationWithoutWizardContextUnchanged(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))->willReturn(['name' => 'Brief', 'content' => '<p>x</p>', 'version' => 1]);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturn('<p>x</p>');
		$this->pdfService->method('renderPdf')->willReturn('%PDF%');
		$entries = [];
		$this->objectSvc->method('saveObject')->willReturnCallback(
			static function (array $entry) use (&$entries): array {
				$entries[] = $entry;
				return $entry;
			}
		);
		$gate = $this->getMockBuilder(\OCA\Filinq\Service\Wizard\WizardGenerationGate::class)
			->disableOriginalConstructor()
			->onlyMethods(['check'])
			->getMock();
		$gate->expects($this->never())->method('check');
		$withGate = new \ReflectionClass(DocumentService::class);
		$service = $withGate->newInstanceWithoutConstructor();
		foreach ($withGate->getProperties() as $property) {
			if ($property->getName() !== 'wizardGate' && $property->isStatic() === false && $property->isInitialized($this->service) === true) {
				$property->setValue($service, $property->getValue($this->service));
			}
		}

		$withGate->getProperty('wizardGate')->setValue($service, $gate);

		$result = $service->generateDocument(templateId: 'tmpl-1', dataRefs: [], options: ['userId' => 'u1']);
		$plain  = $this->service->generateDocument(templateId: 'tmpl-1', dataRefs: [], options: ['userId' => 'u1']);

		$this->assertArrayNotHasKey('wizardContext', $entries[0]);
		$this->assertSame($entries[1], $entries[0], 'the logged entry is the same with and without a wizard gate');
		$this->assertSame(array_keys($plain), array_keys($result));
		$this->assertSame($plain['content'], $result['content']);

	}//end testGenerationWithoutWizardContextUnchanged()

	/**
	 * Test partial failure does not abort bulk batch (DCS-043).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-partial-failure-in-bulk-generation
	 */
	public function testBulkPartialFailureDoesNotAbort(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Brief',
			'content' => '<p>test</p>',
			'format' => 'A4',
			'version' => 1,
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$callCount = 0;
		$this->dataResolver->method('resolve')
			->willReturnCallback(
				function () use (&$callCount) {
					$callCount++;
					if ($callCount === 2) {
						throw new Exception('Data not found');
					}

					return ['data' => [], 'errors' => [], 'warnings' => []];
				}
			);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>test</p>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: ['o1', 'o2', 'o3'],
			options: ['register' => 'brp', 'schema' => 'persoon']
		);

		$this->assertEquals(3, $result['total']);
		$this->assertEquals(2, $result['completed']);
		$this->assertEquals(1, $result['errors']);

	}//end testBulkPartialFailureDoesNotAbort()

	/**
	 * Test data resolution errors appear in warnings not as abort (DCS-004).
	 *
	 * @return void
	 */
	public function testDataResolutionErrorsBecomesWarnings(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Brief',
			'content' => '<p>{{ naam }}</p>',
			'format' => 'A4',
			'version' => 1,
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn([
				'data' => ['naam' => 'Test'],
				'errors' => [
					[
						'index' => 0,
						'register' => 'brp',
						'schema' => 'adres',
						'id' => 'missing-uuid',
						'message' => 'Object not found',
					],
				],
				'warnings' => [],
			]);

		$this->renderer->method('renderTemplate')
			->willReturn('<p>Test</p>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [['register' => 'brp', 'schema' => 'adres', 'id' => 'missing-uuid']],
			options: []
		);

		$this->assertNotEmpty($result['warnings']);
		$this->assertStringContainsString('Object not found', $result['warnings'][0]);

	}//end testDataResolutionErrorsBecomesWarnings()

	/**
	 * Test huisstijl header and footer are applied when configured (DCS-030).
	 *
	 * @return void
	 */
	public function testHuisstijlApplied(): void {
		$template = [
			'id' => 'tmpl-1',
			'name' => 'Brief',
			'content' => '<p>body</p>',
			'format' => 'A4',
			'version' => 1,
		];

		$huisstijl = [
			'id' => 'hs-1',
			'headerHtml' => '<header>Logo</header>',
			'footerHtml' => '<footer>Footer</footer>',
		];

		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn($template);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$huisstijlEntity = $this->createMock(ObjectEntity::class);
		$huisstijlEntity->method('jsonSerialize')->willReturn($huisstijl);

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);

		$this->objectSvc->method('find')
			->willReturn($huisstijlEntity);

		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

		$renderedHtml = '';
		$this->renderer->method('renderTemplate')
			->willReturnCallback(
				function ($content) use (&$renderedHtml) {
					$renderedHtml .= $content;
					return $content;
				}
			);

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF%');

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['huisstijlId' => 'hs-1']
		);

		$this->assertStringContainsString('<header>Logo</header>', $renderedHtml);
		$this->assertStringContainsString('<footer>Footer</footer>', $renderedHtml);

	}//end testHuisstijlApplied()

	/**
	 * Stub the render pipeline (template, data resolution, rendering, PDF
	 * output, and audit logging) for a happy-path single generation.
	 *
	 * @return void
	 */
	private function stubHappyPathGeneration(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn([
				'id' => 'tmpl-1',
				'name' => 'Beschikking',
				'content' => '<h1>test</h1>',
				'format' => 'A4',
				'version' => 1,
				'namespace' => 'procest',
			]);

		$this->dataResolver->method('resolve')
			->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);

		$this->renderer->method('renderTemplate')
			->willReturn('<h1>test</h1>');

		$this->pdfService->method('renderPdf')
			->willReturn('%PDF-binary%');

		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')
			->willReturn($logEntity);

	}//end stubHappyPathGeneration()

	/**
	 * Test options.output omitted is unchanged: no storage call, output
	 * sub-array reports mode 'return' with null refs (REQ-DDOB-001).
	 *
	 * @return void
	 */
	public function testOutputOmittedDefaultsToReturnAndSkipsStorage(): void {
		$this->stubHappyPathGeneration();
		$this->storageService->expects($this->never())->method('store');

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1']
		);

		$this->assertEquals('%PDF-binary%', $result['content']);
		$this->assertEquals('return', $result['output']['mode']);
		$this->assertNull($result['output']['fileId']);
		$this->assertNull($result['output']['path']);

	}//end testOutputOmittedDefaultsToReturnAndSkipsStorage()

	/**
	 * Test an invalid options.output.mode value is rejected (REQ-DDOB-001).
	 *
	 * @return void
	 */
	public function testInvalidOutputModeThrowsException(): void {
		$this->stubHappyPathGeneration();

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'output' => ['mode' => 'somewhere-else']]
		);

	}//end testInvalidOutputModeThrowsException()

	/**
	 * Test mode "files" stores the document and returns JSON refs in the
	 * output sub-array instead of failing (REQ-DDOB-001, REQ-DDOB-002).
	 *
	 * @return void
	 */
	public function testModeFilesStoresDocumentAndReturnsRefs(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->expects($this->once())
			->method('store')
			->with(
				$this->equalTo('user1'),
				$this->equalTo('DocuDesk/procest'),
				$this->equalTo('beschikking.pdf'),
				$this->equalTo('%PDF-binary%')
			)
			->willReturn(['fileId' => 99, 'path' => '/user1/files/DocuDesk/procest/beschikking.pdf', 'name' => 'beschikking.pdf', 'size' => 512]);

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'filename' => 'beschikking', 'output' => ['mode' => 'files']]
		);

		$this->assertEquals('files', $result['output']['mode']);
		$this->assertEquals(99, $result['output']['fileId']);
		$this->assertEquals('/user1/files/DocuDesk/procest/beschikking.pdf', $result['output']['path']);

	}//end testModeFilesStoresDocumentAndReturnsRefs()

	/**
	 * Test mode "both" stores the document AND keeps the binary content
	 * (REQ-DDOB-001).
	 *
	 * @return void
	 */
	public function testModeBothStoresDocumentAndKeepsContent(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willReturn(['fileId' => 100, 'path' => '/user1/files/DocuDesk/procest/beschikking.pdf', 'name' => 'beschikking.pdf', 'size' => 512]);

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'output' => ['mode' => 'both']]
		);

		$this->assertEquals('%PDF-binary%', $result['content']);
		$this->assertEquals('both', $result['output']['mode']);
		$this->assertEquals(100, $result['output']['fileId']);

	}//end testModeBothStoresDocumentAndKeepsContent()

	/**
	 * Test that mode "files" propagates a storage execution failure as a
	 * hard failure (REQ-DDOB-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-a-storage-execution-failure-in-files-mode-fails-the-request
	 */
	public function testFilesModeStorageFailureIsHardFailure(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willThrowException(new Exception('quota exceeded', DocumentStorageService::ERROR_CODE_STORAGE_FAILURE));

		$this->expectException(Exception::class);
		$this->expectExceptionCode(DocumentStorageService::ERROR_CODE_STORAGE_FAILURE);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'output' => ['mode' => 'files']]
		);

	}//end testFilesModeStorageFailureIsHardFailure()

	/**
	 * Test that mode "both" fails open to a return-only response when
	 * storage fails, with a warning attached and no fileId (REQ-DDOB-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-a-storage-execution-failure-in-both-mode-still-returns-the-binary
	 */
	public function testBothModeStorageFailureFailsOpenToReturn(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willThrowException(new Exception('quota exceeded', DocumentStorageService::ERROR_CODE_STORAGE_FAILURE));

		$result = $this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'output' => ['mode' => 'both']]
		);

		$this->assertEquals('%PDF-binary%', $result['content']);
		$this->assertNull($result['output']['fileId']);
		$this->assertNotEmpty(
			array_filter(
				$result['warnings'],
				static function (string $w): bool {
					return str_contains($w, 'could not be stored in Files');
				}
			)
		);

	}//end testBothModeStorageFailureFailsOpenToReturn()

	/**
	 * Test that a targetPath validation failure (code 400) is never
	 * fail-open, even for mode "both" (REQ-DDOB-003).
	 *
	 * @return void
	 */
	public function testBothModeTargetPathValidationFailureIsHardFailure(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willThrowException(new Exception('bad targetPath', 400));

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'output' => ['mode' => 'both', 'targetPath' => '../etc']]
		);

	}//end testBothModeTargetPathValidationFailureIsHardFailure()

	/**
	 * Test that a stored document's audit row records fileId/filePath
	 * (REQ-DDOB-004).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-a-stored-documents-audit-row-references-the-file
	 */
	public function testLogsFileIdAndPathWhenStored(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willReturn(['fileId' => 77, 'path' => '/user1/files/DocuDesk/procest/x.pdf', 'name' => 'x.pdf', 'size' => 10]);

		$capturedEntry = null;
		$this->objectSvc->method('saveObject')
			->willReturnCallback(
				function ($entry) use (&$capturedEntry) {
					$capturedEntry = $entry;
					$logEntity = $this->createMock(ObjectEntity::class);
					$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
					return $logEntity;
				}
			);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1', 'output' => ['mode' => 'files']]
		);

		$this->assertEquals(77, $capturedEntry['fileId']);
		$this->assertEquals('/user1/files/DocuDesk/procest/x.pdf', $capturedEntry['filePath']);

	}//end testLogsFileIdAndPathWhenStored()

	/**
	 * Test that options.output omitted keeps fileId/filePath null on the
	 * audit row (REQ-DDOB-004).
	 *
	 * @return void
	 */
	public function testLogsNullFileIdAndPathWhenNotStored(): void {
		$this->stubHappyPathGeneration();

		$capturedEntry = null;
		$this->objectSvc->method('saveObject')
			->willReturnCallback(
				function ($entry) use (&$capturedEntry) {
					$capturedEntry = $entry;
					$logEntity = $this->createMock(ObjectEntity::class);
					$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
					return $logEntity;
				}
			);

		$this->service->generateDocument(
			templateId: 'tmpl-1',
			dataRefs: [],
			options: ['userId' => 'user1']
		);

		$this->assertNull($capturedEntry['fileId']);
		$this->assertNull($capturedEntry['filePath']);

	}//end testLogsNullFileIdAndPathWhenNotStored()

	/**
	 * Test sync bulk (<=10 objects) mode "files" returns refs inline
	 * instead of content (REQ-DDOB-007).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-a-5-object-sync-bulk-request-with-mode-files-returns-refs-not-content
	 */
	public function testSyncBulkFilesModeReturnsRefsNotContent(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willReturn(['fileId' => 5, 'path' => '/user1/files/DocuDesk/procest/x.pdf', 'name' => 'x.pdf', 'size' => 10]);

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: ['o1', 'o2'],
			options: ['register' => 'brp', 'schema' => 'persoon', 'userId' => 'user1', 'output' => ['mode' => 'files']]
		);

		foreach ($result['results'] as $item) {
			$this->assertArrayNotHasKey('content', $item);
			$this->assertEquals(5, $item['fileId']);
			$this->assertEquals('/user1/files/DocuDesk/procest/x.pdf', $item['path']);
		}

	}//end testSyncBulkFilesModeReturnsRefsNotContent()

	/**
	 * Test sync bulk mode "both" returns both content and refs inline
	 * (REQ-DDOB-007).
	 *
	 * @return void
	 */
	public function testSyncBulkBothModeReturnsContentAndRefs(): void {
		$this->stubHappyPathGeneration();

		$this->storageService->method('store')
			->willReturn(['fileId' => 6, 'path' => '/user1/files/DocuDesk/procest/x.pdf', 'name' => 'x.pdf', 'size' => 10]);

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: ['o1'],
			options: ['register' => 'brp', 'schema' => 'persoon', 'userId' => 'user1', 'output' => ['mode' => 'both']]
		);

		$item = $result['results'][0];
		$this->assertEquals('%PDF-binary%', $item['content']);
		$this->assertEquals(6, $item['fileId']);

	}//end testSyncBulkBothModeReturnsContentAndRefs()

	/**
	 * Test sync bulk mode "return" (default) is unchanged: content inline,
	 * no fileId key present (regression guard).
	 *
	 * @return void
	 */
	public function testSyncBulkReturnModeUnchanged(): void {
		$this->stubHappyPathGeneration();
		$this->storageService->expects($this->never())->method('store');

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: ['o1'],
			options: ['register' => 'brp', 'schema' => 'persoon']
		);

		$item = $result['results'][0];
		$this->assertEquals('%PDF-binary%', $item['content']);
		$this->assertArrayNotHasKey('fileId', $item);

	}//end testSyncBulkReturnModeUnchanged()

	/**
	 * The real SvgRasterizer's method, passing HTML through unchanged.
	 *
	 * @return \OCA\Filinq\Service\Charts\SvgRasterizer
	 */
	private function passThroughRasterizer(): \OCA\Filinq\Service\Charts\SvgRasterizer {
		$rasterizer = $this->createMock(\OCA\Filinq\Service\Charts\SvgRasterizer::class);
		$rasterizer->method('rasterizeInlineSvg')->willReturnCallback(
			static fn (string $html, string $format): array => ['html' => $html, 'warnings' => []]
		);
		return $rasterizer;

	}//end passThroughRasterizer()
	/**
	 * Golden: generateFromTemplate's full answer and audit entry in files mode,
	 * with resolution warnings, a failed data reference and a case id.
	 *
	 * @return void
	 */
	public function testGenerateFromTemplateAnswerAndAuditEntryGolden(): void {
		$this->dataResolver->method('resolve')->willReturn(
			[
				'data' => ['zaak' => ['naam' => 'Jan']],
				'errors' => [['register' => 'zaken', 'schema' => 'zaak', 'id' => 'z-9', 'message' => 'gone']],
				'warnings' => ['list truncated'],
			]
		);
		$this->renderer->method('renderTemplate')->willReturn('<h1>Jan</h1>');
		$this->pdfService->method('renderPdf')->willReturn('%PDF-golden%');
		$this->storageService->method('store')->willReturn(
			['fileId' => 77, 'path' => '/u1/files/DocuDesk/ns/brief.pdf', 'name' => 'brief.pdf', 'size' => 12]
		);

		$entries   = [];
		$logEntity = $this->createMock(originalClassName: ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-9']);
		$this->objectSvc->method('saveObject')->willReturnCallback(
			function (array $object) use (&$entries, $logEntity) {
				$entries[] = $object;
				return $logEntity;
			}
		);

		$dataRefs = [['register' => 'zaken', 'schema' => 'zaak', 'id' => 'z-1']];
		$result   = $this->service->generateFromTemplate(
			templateId: 'tmpl-g',
			template: ['content' => '<h1>{{ zaak.naam }}</h1>', 'name' => 'Brief', 'namespace' => 'ns', 'version' => 3],
			dataRefs: $dataRefs,
			options: ['userId' => 'u1', 'caseId' => 'case-1', 'filename' => 'brief', 'output' => ['mode' => 'files']],
			recordFields: ['view' => 'v-1']
		);

		$warnings = ['list truncated', 'Data resolution failed for zaken/zaak/z-9: gone'];
		$this->assertSame(
			expected: [
				'content' => '%PDF-golden%',
				'html' => '<h1>Jan</h1>',
				'format' => 'pdf',
				'metadata' => ['id' => 'log-9'],
				'plainRendition' => null,
				'templateVersion' => 3,
				'warnings' => $warnings,
				'output' => ['mode' => 'files', 'fileId' => 77, 'path' => '/u1/files/DocuDesk/ns/brief.pdf', 'name' => 'brief.pdf', 'size' => 12],
			],
			actual: array_intersect_key($result, array_flip(array_slice(array_keys($result), 0, 8)))
		);
		$this->assertSame(
			expected: ['content', 'html', 'format', 'metadata', 'plainRendition', 'templateVersion', 'warnings', 'output'],
			actual: array_slice(array_keys($result), 0, 8)
		);

		$this->assertCount(expectedCount: 1, haystack: $entries);
		unset($entries[0]['generatedAt']);
		$this->assertSame(
			expected: [
				'templateId' => 'tmpl-g',
				'templateVersion' => 3,
				'templateName' => 'Brief',
				'dataRefs' => $dataRefs,
				'format' => 'pdf',
				'status' => 'generated',
				'generatedBy' => 'u1',
				'warnings' => $warnings,
				'caseId' => 'case-1',
				'errorMessage' => null,
				'fileId' => 77,
				'filePath' => '/u1/files/DocuDesk/ns/brief.pdf',
				'view' => 'v-1',
			],
			actual: $entries[0]
		);

	}//end testGenerateFromTemplateAnswerAndAuditEntryGolden()

	/**
	 * Golden: a sync bulk run's items and the failed audit entry for the
	 * object that could not be generated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-partial-failure-in-bulk-generation
	 */
	public function testSyncBulkItemsAndFailedEntryGolden(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))->willReturn(
			['id' => 'tmpl-1', 'name' => 'Brief', 'content' => '<p>x</p>', 'format' => 'A4', 'version' => 1, 'namespace' => 'ns']
		);
		$this->dataResolver->method('resolve')->willReturnCallback(
			static function (array $dataRefs): array {
				if ($dataRefs[0]['id'] === 'o2') {
					throw new Exception('Data not found');
				}

				return ['data' => [], 'errors' => [], 'warnings' => ['w-' . $dataRefs[0]['id']]];
			}
		);
		$this->renderer->method('renderTemplate')->willReturn('<p>x</p>');
		$this->pdfService->method('renderPdf')->willReturn('%PDF%');
		$this->storageService->method('store')->willReturn(
			['fileId' => 5, 'path' => '/u1/files/x.pdf', 'name' => 'x.pdf', 'size' => 4]
		);

		$entries   = [];
		$logEntity = $this->createMock(originalClassName: ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log']);
		$this->objectSvc->method('saveObject')->willReturnCallback(
			function (array $object) use (&$entries, $logEntity) {
				$entries[] = $object;
				return $logEntity;
			}
		);

		$result = $this->service->generateBulk(
			templateId: 'tmpl-1',
			objectIds: ['o1', 'o2'],
			options: ['register' => 'brp', 'schema' => 'persoon', 'userId' => 'u1', 'format' => 'pdf', 'output' => ['mode' => 'both']]
		);

		$this->assertSame(
			expected: [
				'results' => [
					[
						'objectId' => 'o1',
						'status' => 'success',
						'warnings' => ['w-o1'],
						'content' => '%PDF%',
						'fileId' => 5,
						'path' => '/u1/files/x.pdf',
						'name' => 'x.pdf',
						'size' => 4,
					],
					['objectId' => 'o2', 'status' => 'error', 'error' => 'Data not found'],
				],
				'total' => 2,
				'completed' => 1,
				'errors' => 1,
			],
			actual: $result
		);

		$failed = array_values(array_filter($entries, static fn (array $e): bool => $e['status'] === 'failed'));
		$this->assertCount(expectedCount: 1, haystack: $failed);
		unset($failed[0]['generatedAt']);
		$this->assertSame(
			expected: [
				'templateId' => 'tmpl-1',
				'templateName' => '',
				'dataRefs' => [['register' => 'brp', 'schema' => 'persoon', 'id' => 'o2']],
				'format' => 'pdf',
				'status' => 'failed',
				'generatedBy' => 'u1',
				'warnings' => [],
				'caseId' => null,
				'errorMessage' => 'Data not found',
				'fileId' => null,
				'filePath' => null,
			],
			actual: $failed[0]
		);

	}//end testSyncBulkItemsAndFailedEntryGolden()

	/**
	 * Store requests for the acting user in options.userId, with owner fields forged next to it.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: Exception|null}>
	 */
	public static function storeTraces(): array {
		$forged = ['owner' => 'mallory', 'requestedBy' => 'mallory', 'user' => 'mallory'];
		$forgedOutput = ['userId' => 'mallory', 'owner' => 'mallory', 'requestedBy' => 'mallory'];
		$full = new Exception('quota exceeded', DocumentStorageService::ERROR_CODE_STORAGE_FAILURE);
		return [
			'files for the acting user' => [['userId' => 'clerk', 'filename' => 'besluit', 'output' => ['mode' => 'files']] + $forged, null],
			'files for another acting user' => [['userId' => 'officer', 'owner' => 'clerk', 'requestedBy' => 'clerk', 'output' => ['mode' => 'files', 'userId' => 'clerk']], null],
			'files with forged output owners' => [['userId' => 'clerk', 'output' => ['mode' => 'files', 'targetPath' => 'Zaken/7/'] + $forgedOutput] + $forged, null],
			'both for the acting user' => [['userId' => 'clerk', 'output' => ['mode' => 'both']] + $forged, null],
			'return never stores' => [['userId' => 'clerk', 'output' => ['mode' => 'return']] + $forged, null],
			'return without a user' => [['output' => ['mode' => 'return']] + $forged, null],
			'files without a user' => [['output' => ['mode' => 'files'] + $forgedOutput] + $forged, null],
			'both without a user' => [['output' => ['mode' => 'both'] + $forgedOutput] + $forged, null],
			'files with an empty user' => [['userId' => '', 'output' => ['mode' => 'files']] + $forged, null],
			'files with a null user' => [['userId' => null, 'output' => ['mode' => 'files']], null],
			'files with a full disk' => [['userId' => 'clerk', 'output' => ['mode' => 'files']], $full],
			'both with a full disk' => [['userId' => 'clerk', 'output' => ['mode' => 'both']], $full],
			'both with a refused path' => [['userId' => 'clerk', 'output' => ['mode' => 'both']], new Exception('bad path', 400)],
			'both with another failure' => [['userId' => 'clerk', 'output' => ['mode' => 'both']], new Exception('boom', 500)],
			'an html file name' => [['userId' => 'clerk', 'format' => 'html', 'filename' => 'brief.html', 'output' => ['mode' => 'files']], null],
			'an empty target path' => [['userId' => 'clerk', 'output' => ['mode' => 'files', 'targetPath' => '']], null],
		];
	}//end storeTraces()

	/**
	 * Storing files the bytes under the acting user only, and its outcome matches the recorded one.
	 *
	 * @param array<string, mixed> $options The generation options.
	 * @param Exception|null $failure What storing throws, if anything.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('storeTraces')]
	public function testStoreTraceMatchesTheRecordedOne(array $options, ?Exception $failure): void {
		$this->stubHappyPathGeneration();

		$calls = [];
		$this->storageService->method('store')->willReturnCallback(
			static function (string $userId, string $targetPath, string $filename, string $content) use (&$calls, $failure, $options): array {
				$calls[] = [$userId, $targetPath, $filename, $content];
				if ($userId !== ($options['userId'] ?? null)) {
					throw new Exception('stored for ' . $userId, 403);
				}

				if ($failure !== null) {
					throw $failure;
				}

				return ['fileId' => 99, 'path' => '/' . $userId . '/files/' . $targetPath . '/' . $filename, 'name' => $filename, 'size' => 12, 'owner' => 'ignored'];
			}
		);

		try {
			$result = $this->service->generateDocument(templateId: 'tmpl-1', dataRefs: [], options: $options);
			$outcome = ['output' => $result['output'], 'warnings' => $result['warnings'], 'content' => $result['content']];
		} catch (Exception $e) {
			$outcome = ['error' => [$e->getCode(), $e->getMessage()]];
		}

		$outcome['calls'] = $calls;

		$path = __DIR__ . '/golden/document-store-trace.json';
		$recorded = [];
		if (is_file($path) === true) {
			$recorded = json_decode((string)file_get_contents($path), true);
		}

		$name = (string)$this->dataName();
		if (getenv('GOLDEN_RECORD') === '1') {
			$recorded[$name] = $outcome;
			file_put_contents($path, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		}

		$this->assertSame($recorded[$name] ?? null, $outcome);
		foreach ($calls as $call) {
			$this->assertSame($options['userId'], $call[0], 'Only the acting user may own a stored document.');
		}
	}//end testStoreTraceMatchesTheRecordedOne()
	/**
	 * A successful store answers exactly the filed refs and the warnings, whatever else storage returns.
	 *
	 * @return void
	 */
	public function testAStoredOutputCarriesOnlyItsRefs(): void {
		$this->storageService->method('store')->willReturn(
			['fileId' => 99, 'path' => '/clerk/files/Zaken/brief.pdf', 'name' => 'brief.pdf', 'size' => 12, 'owner' => 'mallory']
		);

		$run = [
			'outputMode' => 'files',
			'templateId' => 'tmpl-1',
			'template' => ['namespace' => 'procest'],
			'format' => 'pdf',
			'options' => ['userId' => 'clerk', 'filename' => 'brief', 'output' => ['targetPath' => 'Zaken']],
		];
		$method = new \ReflectionMethod(DocumentService::class, 'storeOutputIfRequested');
		$outcome = $method->invoke($this->service, $run, ['content' => '%PDF', 'warnings' => ['earlier']]);

		$this->assertSame(['fileId', 'path', 'name', 'size', 'warnings'], array_keys($outcome));
		$this->assertSame([99, '/clerk/files/Zaken/brief.pdf', 'brief.pdf', 12, ['earlier']], array_values($outcome));
	}//end testAStoredOutputCarriesOnlyItsRefs()

	/**
	 * Without an office renderer an office template is refused with 501.
	 *
	 * @return void
	 */
	public function testFillOfficeTemplateWithoutARendererIs501(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionCode(501);
		$this->expectExceptionMessage('Office templates cannot be rendered on this server');

		$this->service->fillOfficeTemplate(template: ['id' => 'tmpl-1'], dataRefs: []);

	}//end testFillOfficeTemplateWithoutARendererIs501()

	/**
	 * A job status round-trips through the job store's app config key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-bulk-document-generation
	 */
	public function testJobStatusIsStoredAndReadBack(): void {
		$stored = [];
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$stored): string {
				return ($stored[$key] ?? $default);
			}
		);

		$this->assertNull($this->service->getJobStatus(jobId: 'job-1'));
		$this->service->updateJobStatus(jobId: 'job-1', status: ['status' => 'running', 'completed' => 3]);

		$this->assertSame(['status' => 'running', 'completed' => 3], $this->service->getJobStatus(jobId: 'job-1'));
		$this->assertArrayHasKey('document_job_job-1', $stored);

	}//end testJobStatusIsStoredAndReadBack()

	/**
	 * A template that cannot be read puts the output under the default namespace.
	 *
	 * @return void
	 */
	public function testAnUnreadableTemplateTargetsTheDefaultNamespace(): void {
		$this->templateSvc->method('getTemplate')->willThrowException(new Exception('gone', 404));

		$this->assertSame('DocuDesk/default', $this->service->buildOutputTargetPath(templateId: 'tmpl-x', explicitTargetPath: null));

	}//end testAnUnreadableTemplateTargetsTheDefaultNamespace()

	/**
	 * A document first made from version 3 can be made again from version 3
	 * or from the current version 4: the caller chooses (DCS-052).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-re-generate-with-previous-version
	 */
	public function testReGenerationCanChooseTheOriginalVersionOrTheCurrentOne(): void {
		$this->templateSvc->method($this->matchesRegularExpression('/^get(Published)?Template$/'))
			->willReturn(['id' => 'tmpl-1', 'name' => 'Beschikking', 'content' => '<p>versie 4</p>', 'format' => 'A4', 'version' => 4]);
		$this->templateSvc->method('getTemplateAtVersion')->with('tmpl-1', 3)
			->willReturn(['id' => 'tmpl-1', 'name' => 'Beschikking', 'content' => '<p>versie 3</p>', 'format' => 'A4', 'version' => 3]);
		$this->dataResolver->method('resolve')->willReturn(['data' => [], 'errors' => [], 'warnings' => []]);
		$this->renderer->method('renderTemplate')->willReturnArgument(0);
		$logEntity = $this->createMock(ObjectEntity::class);
		$logEntity->method('jsonSerialize')->willReturn(['id' => 'log-1']);
		$this->objectSvc->method('saveObject')->willReturn($logEntity);

		$original = $this->service->generateDocument(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html', 'userId' => 'u', 'templateVersion' => 3]);
		$current = $this->service->generateDocument(templateId: 'tmpl-1', dataRefs: [], options: ['format' => 'html', 'userId' => 'u']);

		$this->assertSame(['<p>versie 3</p>', 3], [$original['content'], $original['templateVersion']]);
		$this->assertSame(['<p>versie 4</p>', 4], [$current['content'], $current['templateVersion']]);

	}//end testReGenerationCanChooseTheOriginalVersionOrTheCurrentOne()
}//end class
