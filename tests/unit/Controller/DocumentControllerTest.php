<?php

/**
 * Unit tests for DocumentController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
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

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\DocumentController;
use OCA\Filinq\Controller\Support\ControllerFeedback;
use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\GenerationSourceObject;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for DocumentController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class DocumentControllerTest extends TestCase {

	/**
	 * The controller under test.
	 *
	 * @var DocumentController
	 */
	private DocumentController $controller;

	/**
	 * Mock request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Mock document service.
	 *
	 * @var DocumentService&MockObject
	 */
	private DocumentService $documentSvc;

	/**
	 * Mock user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Mock localization.
	 *
	 * @var IL10N&MockObject
	 */
	private IL10N $l10n;

	/**
	 * Mock user.
	 *
	 * @var IUser&MockObject
	 */
	private IUser $user;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->documentSvc = $this->createMock(DocumentService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->user = $this->createMock(IUser::class);

		$this->l10n->method('t')
			->willReturnCallback(static function (string $text): string {
				return $text;
			});

		$this->user->method('getUID')
			->willReturn('test-user');

		$this->userSession->method('getUser')
			->willReturn($this->user);

		$this->controller = new DocumentController(
			'filinq',
			$this->request,
			$this->documentSvc,
			$this->userSession,
			new ControllerFeedback(l10n: $this->l10n, logger: $this->logger)
		);

	}//end setUp()

	/**
	 * Test generate returns JSON file refs (no binary) for output.mode
	 * "files" (REQ-DDOB-001).
	 *
	 * @return void
	 */
	public function testGenerateReturnsFileRefsForFilesMode(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['output' => ['mode' => 'files']]],
				['filename', 'document', 'beschikking'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'content' => '%PDF-binary%',
				'format' => 'pdf',
				'metadata' => ['id' => 'doc-1'],
				'warnings' => [],
				'output' => [
					'mode' => 'files',
					'fileId' => 42,
					'path' => '/admin/files/DocuDesk/procest/beschikking.pdf',
					'name' => 'beschikking.pdf',
					'size' => 512,
				],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(42, $data['fileId']);
		$this->assertEquals('/admin/files/DocuDesk/procest/beschikking.pdf', $data['path']);

	}//end testGenerateReturnsFileRefsForFilesMode()

	/**
	 * A render a vendor engine took answers 202 with the job id and the pending entry, no document.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md
	 */
	public function testAVendorRenderAnswers202Pending(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['engine' => 'vendor:smartdocuments']],
				['filename', 'document', 'besluit'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'status' => 'pending',
				'engine' => 'vendor:smartdocuments',
				'vendorJobId' => 'job-42',
				'content' => '',
				'format' => 'pdf',
				'metadata' => ['id' => 'doc-1', 'status' => 'pending'],
				'warnings' => [],
				'output' => ['mode' => 'files', 'fileId' => null],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $result);
		$this->assertSame(expected: 202, actual: $result->getStatus());
		$this->assertSame(
			expected: [
				'status' => 'pending',
				'engine' => 'vendor:smartdocuments',
				'vendorJobId' => 'job-42',
				'format' => 'pdf',
				'metadata' => ['id' => 'doc-1', 'status' => 'pending'],
				'warnings' => [],
			],
			actual: $result->getData()
		);

	}//end testAVendorRenderAnswers202Pending()

	/**
	 * A multi-format request answers with a manifest: one entry per format,
	 * the WebDAV address to download it, and a failed format's error.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-3.1
	 */
	public function testGenerateAnswersAManifestForSeveralFormats(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['formats' => ['pdf', 'docx']]],
				['filename', 'document', 'besluit'],
			]);
		$this->documentSvc->expects($this->never())->method('generateDocument');
		$producer = $this->createMock(\OCA\Filinq\Service\MultiFormatOutputProducer::class);
		$producer->expects($this->once())->method('generate')
			->with('tmpl-1', [], ['formats' => ['pdf', 'docx'], 'userId' => 'clerk', 'filename' => 'besluit'])
			->willReturn([
				'metadata' => ['id' => 'doc-1'],
				'warnings' => ['w'],
				'outputs' => [
					['format' => 'pdf', 'status' => 'generated', 'fileId' => 7, 'fileName' => 'besluit.pdf', 'downloadUrl' => '/remote.php/dav/files/clerk/DocuDesk/b%20b/besluit.pdf', 'size' => 9],
					['format' => 'docx', 'status' => 'failed', 'fileId' => null, 'fileName' => null, 'downloadUrl' => null, 'size' => null, 'error' => 'LibreOffice is not available on this server'],
				],
			]);

		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('clerk');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$controller = new DocumentController('filinq', $this->request, $this->documentSvc, $session,new ControllerFeedback(l10n: $this->l10n, logger: $this->logger), $producer);

		$result = $controller->generate();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertSame(['w'], $data['warnings']);
		$this->assertSame(
			['format' => 'pdf', 'status' => 'generated', 'fileId' => 7, 'fileName' => 'besluit.pdf', 'downloadUrl' => '/remote.php/dav/files/clerk/DocuDesk/b%20b/besluit.pdf', 'size' => 9],
			$data['outputs'][0]
		);
		$this->assertSame('failed', $data['outputs'][1]['status']);
		$this->assertNull($data['outputs'][1]['downloadUrl']);
		$this->assertSame('LibreOffice is not available on this server', $data['outputs'][1]['error']);

	}//end testGenerateAnswersAManifestForSeveralFormats()

	/**
	 * A single DOCX is a Word download.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.5
	 */
	public function testGenerateDownloadsADocx(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['format' => 'docx']],
				['filename', 'document', 'besluit'],
			]);
		$this->documentSvc->method('generateDocument')
			->willReturn(['content' => 'PK', 'format' => 'docx', 'metadata' => [], 'warnings' => [], 'output' => ['mode' => 'return']]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(DataDownloadResponse::class, $result);
		$this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $result->getHeaders()['Content-Type']);
		$this->assertStringContainsString('besluit.docx', $result->getHeaders()['Content-Disposition']);

	}//end testGenerateDownloadsADocx()

	/**
	 * Test generate returns the binary download PLUS storage headers for
	 * output.mode "both" (REQ-DDOB-001).
	 *
	 * @return void
	 */
	public function testGenerateReturnsBinaryWithHeadersForBothMode(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['output' => ['mode' => 'both']]],
				['filename', 'document', 'beschikking'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'content' => '%PDF-binary%',
				'format' => 'pdf',
				'metadata' => ['id' => 'doc-1'],
				'warnings' => [],
				'output' => [
					'mode' => 'both',
					'fileId' => 43,
					'path' => '/admin/files/DocuDesk/procest/beschikking.pdf',
					'name' => 'beschikking.pdf',
					'size' => 512,
				],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(DataDownloadResponse::class, $result);
		$headers = $result->getHeaders();
		$this->assertEquals('43', $headers['X-Docudesk-File-Id']);
		$this->assertEquals('/admin/files/DocuDesk/procest/beschikking.pdf', $headers['X-Docudesk-File-Path']);

	}//end testGenerateReturnsBinaryWithHeadersForBothMode()

	/**
	 * Test generate does NOT add storage headers when mode "both" failed
	 * open (no fileId in the output sub-array) — regression guard for the
	 * fail-open path (REQ-DDOB-003).
	 *
	 * @return void
	 */
	public function testGenerateOmitsHeadersWhenBothModeFailedOpen(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['output' => ['mode' => 'both']]],
				['filename', 'document', 'beschikking'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'content' => '%PDF-binary%',
				'format' => 'pdf',
				'metadata' => ['id' => 'doc-1'],
				'warnings' => ['Document generated but could not be stored in Files: quota exceeded'],
				'output' => [
					'mode' => 'both',
					'fileId' => null,
					'path' => null,
					'name' => null,
					'size' => null,
				],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(DataDownloadResponse::class, $result);
		$headers = $result->getHeaders();
		$this->assertArrayNotHasKey('X-Docudesk-File-Id', $headers);

	}//end testGenerateOmitsHeadersWhenBothModeFailedOpen()

	/**
	 * Test generate returns 400 when templateId is missing.
	 *
	 * @return void
	 */
	public function testGenerateReturns400WhenTemplateIdMissing(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, ''],
				['dataRefs', [], []],
				['options', [], []],
				['filename', 'document', 'document'],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(400, $result->getStatus());

	}//end testGenerateReturns400WhenTemplateIdMissing()

	/**
	 * Test generate returns PDF download on success.
	 *
	 * @return void
	 */
	public function testGenerateReturnsPdfDownload(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], [['register' => 'zaken', 'schema' => 'zaak', 'id' => 'abc']]],
				['options', [], []],
				['filename', 'document', 'beschikking'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'content' => '%PDF-binary%',
				'format' => 'pdf',
				'metadata' => ['id' => 'doc-1'],
				'warnings' => [],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(DataDownloadResponse::class, $result);

	}//end testGenerateReturnsPdfDownload()

	/**
	 * An accessible request that cannot be met answers with the status and
	 * every backend's attempt, not a bare 500.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-pdfua-accessible-output/tasks.md#task-1.1
	 */
	public function testAnAccessibleRequestThatCannotBeMetNamesTheAttempts(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['pdfOptions' => ['accessible' => true]]],
				['filename', 'document', 'besluit'],
			]);
		$attempts = [['name' => 'libreoffice_headless', 'available' => false, 'supports' => true, 'reason' => 'backend disabled or soffice binary not found']];
		$this->documentSvc->method('generateDocument')
			->willThrowException(new ConversionFailedException(message: 'Accessible PDF output needs LibreOffice.', attempts: $attempts, code: 503));

		$result = $this->controller->generate();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(503, $result->getStatus());
		$this->assertSame($attempts, $result->getData()['attempts']);

	}//end testAnAccessibleRequestThatCannotBeMetNamesTheAttempts()

	/**
	 * Test generate returns ODF download for odf format.
	 *
	 * @return void
	 */
	public function testGenerateReturnsOdfDownload(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['format' => 'odf']],
				['filename', 'document', 'besluit'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'content' => 'ODF-binary-content',
				'format' => 'odf',
				'metadata' => ['id' => 'doc-2'],
				'warnings' => [],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(DataDownloadResponse::class, $result);

	}//end testGenerateReturnsOdfDownload()

	/**
	 * Test generate returns JSON for HTML format.
	 *
	 * @return void
	 */
	public function testGenerateReturnsJsonForHtmlFormat(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['format' => 'html']],
				['filename', 'document', 'document'],
			]);

		$this->documentSvc->method('generateDocument')
			->willReturn([
				'content' => '<html><body>test</body></html>',
				'format' => 'html',
				'metadata' => ['id' => 'doc-3'],
				'warnings' => [],
			]);

		$result = $this->controller->generate();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());

	}//end testGenerateReturnsJsonForHtmlFormat()

	/**
	 * Test preview returns HTML with warnings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-html-preview-document-generation-api
	 */
	public function testPreviewReturnsHtmlAndWarnings(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], []],
			]);

		$this->documentSvc->method('generatePreview')
			->willReturn([
				'html' => '<p>Preview content</p>',
				'warnings' => ['Missing field: naam'],
			]);

		$result = $this->controller->preview();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('html', $data);
		$this->assertArrayHasKey('warnings', $data);

	}//end testPreviewReturnsHtmlAndWarnings()

	/**
	 * The merge preview answers with the preview, its fields and whether all are filled.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 *
	 * @return void
	 */
	public function testMergePreviewReturnsTheFields(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], [['register' => 'pipelinq', 'schema' => 'client', 'id' => 'c1']]],
				['options', [], []],
			]);
		$fields = [['path' => 'aanhef', 'label' => 'Aanhef', 'source' => '', 'value' => 'Geachte heer,', 'filled' => true]];
		$this->documentSvc->expects($this->once())->method('generateMergePreview')
			->with('tmpl-1', [['register' => 'pipelinq', 'schema' => 'client', 'id' => 'c1']], [])
			->willReturn(['html' => '<p>x</p>', 'warnings' => [], 'fields' => $fields, 'complete' => true]);

		$result = $this->controller->mergePreview();

		$this->assertSame(expected: 200, actual: $result->getStatus());
		$this->assertSame(expected: $fields, actual: $result->getData()['fields']);
		$this->assertTrue(condition: $result->getData()['complete']);
	}//end testMergePreviewReturnsTheFields()

	/**
	 * Without a template id the merge preview is refused.
	 *
	 * @return void
	 */
	public function testMergePreviewNeedsATemplate(): void {
		$this->request->method('getParam')->willReturnMap([['templateId', null, null]]);

		$this->assertSame(expected: 400, actual: $this->controller->mergePreview()->getStatus());
	}//end testMergePreviewNeedsATemplate()

	/**
	 * Test that preview() forwards options.listRefs through to
	 * DocumentService::generatePreview() unchanged.
	 *
	 * @return void
	 */
	public function testPreviewForwardsListRefsOption(): void {
		$listRefs = [
			['register' => 'spectr-live', 'schema' => 'v-app-competitors', 'filter' => ['app_id' => 6]],
		];

		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['listRefs' => $listRefs]],
			]);

		$this->documentSvc->expects($this->once())
			->method('generatePreview')
			->with(
				$this->equalTo('tmpl-1'),
				$this->equalTo([]),
				$this->callback(function (array $options) use ($listRefs): bool {
					return ($options['listRefs'] ?? null) === $listRefs;
				})
			)
			->willReturn(['html' => '<p>ok</p>', 'warnings' => []]);

		$result = $this->controller->preview();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());

	}//end testPreviewForwardsListRefsOption()

	/**
	 * Test preview returns 400 when templateId missing.
	 *
	 * @return void
	 */
	public function testPreviewReturns400WhenTemplateIdMissing(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, ''],
				['dataRefs', [], []],
				['options', [], []],
			]);

		$result = $this->controller->preview();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(400, $result->getStatus());

	}//end testPreviewReturns400WhenTemplateIdMissing()

	/**
	 * Test generateBulk returns 202 for large batch (async).
	 *
	 * @return void
	 */
	public function testGenerateBulkReturns202ForLargeBatch(): void {
		$objectIds = array_fill(0, 15, 'obj-id');

		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['objectIds', [], $objectIds],
				['options', [], ['register' => 'brp', 'schema' => 'persoon']],
			]);

		$this->documentSvc->method('generateBulk')
			->willReturn([
				'jobId' => 'job-uuid-123',
				'status' => 'queued',
				'total' => 15,
			]);

		$result = $this->controller->generateBulk();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(202, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('jobId', $data);

	}//end testGenerateBulkReturns202ForLargeBatch()

	/**
	 * Test generateBulk returns 400 when objectIds missing.
	 *
	 * @return void
	 */
	public function testGenerateBulkReturns400WhenObjectIdsMissing(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['objectIds', [], []],
				['options', [], []],
			]);

		$result = $this->controller->generateBulk();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(400, $result->getStatus());

	}//end testGenerateBulkReturns400WhenObjectIdsMissing()

	/**
	 * Test jobStatus returns 404 when job not found.
	 *
	 * @return void
	 */
	public function testJobStatusReturns404WhenNotFound(): void {
		$this->documentSvc->method('getJobStatus')
			->willReturn(null);

		$result = $this->controller->jobStatus(jobId: 'nonexistent-job');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(404, $result->getStatus());

	}//end testJobStatusReturns404WhenNotFound()

	/**
	 * Test jobStatus returns 403 for another user's job.
	 *
	 * @return void
	 */
	public function testJobStatusReturns403ForAnotherUsersJob(): void {
		$this->documentSvc->method('getJobStatus')
			->willReturn([
				'jobId' => 'job-1',
				'status' => 'completed',
				'options' => ['userId' => 'other-user'],
			]);

		$result = $this->controller->jobStatus(jobId: 'job-1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(403, $result->getStatus());

	}//end testJobStatusReturns403ForAnotherUsersJob()

	/**
	 * Test jobStatus returns 200 with status for own job.
	 *
	 * @return void
	 */
	public function testJobStatusReturns200ForOwnJob(): void {
		$this->documentSvc->method('getJobStatus')
			->willReturn([
				'jobId' => 'job-1',
				'status' => 'completed',
				'total' => 5,
				'completed' => 5,
				'errors' => 0,
				'options' => ['userId' => 'test-user'],
			]);

		$result = $this->controller->jobStatus(jobId: 'job-1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('completed', $data['status']);

	}//end testJobStatusReturns200ForOwnJob()

	/**
	 * Test generate returns 401 when not authenticated.
	 *
	 * @return void
	 */
	public function testGenerateReturns401WhenNotAuthenticated(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);

		$controller = new DocumentController(
			'filinq',
			$this->request,
			$this->documentSvc,
			$this->userSession,
			new ControllerFeedback(l10n: $this->l10n, logger: $this->logger)
		);

		$result = $controller->generate();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(401, $result->getStatus());

	}//end testGenerateReturns401WhenNotAuthenticated()
	/**
	 * Characterization: the download name and type for an unknown format, a
	 * path-like filename and an empty one, and the storage headers on an HTML
	 * answer in both mode.
	 *
	 * @return void
	 */
	public function testDocumentResponseNamesTypesAndHeaders(): void {
		$cases = [
			'unknown format downloads as pdf' => ['xyz', 'map/brief.txt', 'application/pdf', 'brief.pdf'],
			'empty filename is document' => ['odf', '', 'application/vnd.oasis.opendocument.text', 'document.odt'],
		];
		foreach ($cases as $label => [$format, $filename, $type, $name]) {
			$controller = $this->controllerAnswering(
				filename: $filename,
				result: ['content' => 'bytes', 'format' => $format, 'metadata' => [], 'warnings' => [], 'output' => ['mode' => 'return']]
			);
			$result     = $controller->generate();
			$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $result, message: $label);
			$this->assertSame(expected: $type, actual: $result->getHeaders()['Content-Type'], message: $label);
			$this->assertStringContainsString(needle: '"' . $name . '"', haystack: $result->getHeaders()['Content-Disposition'], message: $label);
			$this->assertArrayNotHasKey(key: 'X-Docudesk-File-Id', array: $result->getHeaders(), message: $label);
		}

		$controller = $this->controllerAnswering(
			filename: 'brief',
			result: [
				'content' => '<p>x</p>',
				'format' => 'html',
				'metadata' => ['id' => 'm'],
				'warnings' => ['w'],
				'output' => ['mode' => 'both', 'fileId' => 9, 'path' => '/u/files/brief.html'],
			]
		);
		$result     = $controller->generate();
		$this->assertInstanceOf(expected: JSONResponse::class, actual: $result);
		$this->assertSame(
			expected: ['content' => '<p>x</p>', 'format' => 'html', 'metadata' => ['id' => 'm'], 'warnings' => ['w']],
			actual: $result->getData()
		);
		$this->assertSame(expected: '9', actual: $result->getHeaders()['X-Docudesk-File-Id']);
		$this->assertSame(expected: '/u/files/brief.html', actual: $result->getHeaders()['X-Docudesk-File-Path']);

		$controller = $this->controllerAnswering(
			filename: 'brief',
			result: ['content' => 'x', 'format' => 'pdf', 'metadata' => [], 'warnings' => [], 'output' => ['mode' => 'files', 'fileId' => 3]]
		);
		$this->assertSame(
			expected: ['fileId' => 3, 'path' => null, 'name' => null, 'size' => null, 'format' => 'pdf'],
			actual: $controller->generate()->getData()
		);

	}//end testDocumentResponseNamesTypesAndHeaders()

	/**
	 * A controller whose generation answers the given result.
	 *
	 * @param string               $filename The requested filename.
	 * @param array<string, mixed> $result   The generation result.
	 *
	 * @return DocumentController
	 */
	private function controllerAnswering(string $filename, array $result): DocumentController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], []],
				['filename', 'document', $filename],
			]
		);
		$documents = $this->createMock(originalClassName: DocumentService::class);
		$documents->method('generateDocument')->willReturn($result);

		return new DocumentController(
			feedback: new ControllerFeedback(l10n: $this->l10n, logger: $this->createMock(originalClassName: LoggerInterface::class)),
			appName: 'filinq',
			request: $request,
			documentSvc: $documents,
			userSession: $this->userSession
		);

	}//end controllerAnswering()


	/**
	 * Every endpoint refuses a caller without a session.
	 *
	 * @return void
	 */
	public function testEveryEndpointAnswers401WithoutASession(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->documentSvc->expects($this->never())->method($this->anything());

		$controller = new DocumentController(
			feedback: new ControllerFeedback(l10n: $this->l10n, logger: $this->logger),
			appName: 'filinq',
			request: $this->request,
			documentSvc: $this->documentSvc,
			userSession: $session
		);

		$this->assertSame(expected: 401, actual: $controller->preview()->getStatus());
		$this->assertSame(expected: 401, actual: $controller->mergePreview()->getStatus());
		$this->assertSame(expected: 401, actual: $controller->generateBulk()->getStatus());
		$this->assertSame(expected: 401, actual: $controller->jobStatus(jobId: 'job-1')->getStatus());

	}//end testEveryEndpointAnswers401WithoutASession()

	/**
	 * Data references and options that are not arrays are read as empty.
	 *
	 * @return void
	 */
	public function testNonArrayDataRefsAndOptionsAreReadAsEmpty(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], 'not-a-list'],
				['options', [], 'not-a-map'],
				['filename', 'document', 'document'],
			]);
		$this->documentSvc->expects($this->once())->method('generatePreview')
			->with('tmpl-1', [], [])
			->willReturn(['html' => '<p>x</p>', 'warnings' => []]);
		$this->documentSvc->expects($this->once())->method('generateMergePreview')
			->with('tmpl-1', [], [])
			->willReturn(['html' => '<p>x</p>', 'fields' => []]);
		$this->documentSvc->expects($this->once())->method('generateDocument')
			->with('tmpl-1', [], ['userId' => 'test-user', 'filename' => 'document'])
			->willReturn(['content' => '<p>x</p>', 'format' => 'html', 'metadata' => [], 'warnings' => []]);

		$this->assertSame(expected: 200, actual: $this->controller->preview()->getStatus());
		$this->assertSame(expected: 200, actual: $this->controller->mergePreview()->getStatus());
		$this->assertSame(expected: 200, actual: $this->controller->generate()->getStatus());

	}//end testNonArrayDataRefsAndOptionsAreReadAsEmpty()

	/**
	 * A service failure becomes an error response carrying the exception's HTTP code.
	 *
	 * @return void
	 */
	public function testServiceFailuresBecomeErrorResponses(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], []],
			]);
		$this->documentSvc->method('generatePreview')->willThrowException(new \Exception('Template not found', 404));
		$this->documentSvc->method('generateMergePreview')->willThrowException(new \Exception('Template broken'));
		$this->documentSvc->method('getJobStatus')->willThrowException(new \Exception('Job store down', 503));

		$preview = $this->controller->preview();
		$this->assertSame(expected: 404, actual: $preview->getStatus());
		$this->assertSame(expected: ['error' => 'Template not found'], actual: $preview->getData());
		$this->assertSame(expected: 500, actual: $this->controller->mergePreview()->getStatus());
		$this->assertSame(expected: 503, actual: $this->controller->jobStatus(jobId: 'job-1')->getStatus());

	}//end testServiceFailuresBecomeErrorResponses()

	/**
	 * A bulk request without a template is refused; one with non-array options
	 * runs synchronously for the caller and a small batch answers 200.
	 *
	 * @return void
	 */
	public function testGenerateBulkNeedsATemplateAndAnswers200ForASmallBatch(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')
			->willReturnMap([
				['templateId', null, null],
				['objectIds', [], ['obj-1']],
				['options', [], []],
			]);
		$controller = new DocumentController(
			feedback: new ControllerFeedback(l10n: $this->l10n, logger: $this->logger),
			appName: 'filinq',
			request: $request,
			documentSvc: $this->documentSvc,
			userSession: $this->userSession
		);
		$this->assertSame(expected: 400, actual: $controller->generateBulk()->getStatus());

		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['objectIds', [], ['obj-1', 'obj-2']],
				['options', [], 'not-a-map'],
			]);
		$this->documentSvc->expects($this->once())->method('generateBulk')
			->with('tmpl-1', ['obj-1', 'obj-2'], ['userId' => 'test-user'])
			->willReturn(['results' => [], 'total' => 2]);

		$result = $this->controller->generateBulk();
		$this->assertSame(expected: 200, actual: $result->getStatus());
		$this->assertSame(expected: ['results' => [], 'total' => 2], actual: $result->getData());

	}//end testGenerateBulkNeedsATemplateAndAnswers200ForASmallBatch()

	/**
	 * A failing bulk generation is answered through the shared failure handler.
	 *
	 * @return void
	 */
	public function testGenerateBulkFailureKeepsItsHttpCode(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['objectIds', [], ['obj-1']],
				['options', [], []],
			]);
		$this->documentSvc->method('generateBulk')->willThrowException(new \Exception('template gone', 404));

		$result = $this->controller->generateBulk();
		$this->assertSame(expected: 404, actual: $result->getStatus());
		$this->assertSame(expected: ['error' => 'template gone'], actual: $result->getData());

	}//end testGenerateBulkFailureKeepsItsHttpCode()

	/**
	 * A source object is handed to GenerationSourceObject, and generateDocument() gets its options and entry fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-template-library-leaf/tasks.md#task-2.3
	 */
	public function testGenerateFilesTheDocumentOnItsSourceObject(): void {
		$host = ['register' => 'dossiq', 'schema' => 'case', 'id' => 'c-1'];
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], [$host]],
				['options', [], ['output' => ['mode' => 'files'], 'sourceObject' => $host]],
				['filename', 'document', 'brief'],
			]);
		$sourceObject = $this->createMock(GenerationSourceObject::class);
		$sourceObject->expects($this->once())->method('apply')
			->with([$host], ['output' => ['mode' => 'files'], 'sourceObject' => $host], 'test-user')
			->willReturn(['options' => ['output' => ['mode' => 'files', 'targetPath' => 'Zaken/c-1']], 'recordFields' => ['sourceObject' => $host]]);
		$this->documentSvc->expects($this->once())->method('generateDocument')
			->with(
				'tmpl-1',
				[$host],
				['output' => ['mode' => 'files', 'targetPath' => 'Zaken/c-1'], 'userId' => 'test-user', 'filename' => 'brief'],
				['sourceObject' => $host]
			)
			->willReturn(['content' => '', 'format' => 'pdf', 'metadata' => [], 'warnings' => [], 'output' => ['mode' => 'files', 'fileId' => 9, 'path' => '/test-user/files/Zaken/c-1/brief.pdf', 'name' => 'brief.pdf', 'size' => 3]]);
		$controller = new DocumentController(
			'filinq',
			$this->request,
			$this->documentSvc,
			$this->userSession,
			new ControllerFeedback(l10n: $this->l10n, logger: $this->logger),
			null,
			$sourceObject
		);

		$result = $controller->generate();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(9, $result->getData()['fileId']);

	}//end testGenerateFilesTheDocumentOnItsSourceObject()

	/**
	 * A source object outside the data references answers 400 and generates nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-template-library-leaf/tasks.md#task-2.3
	 */
	public function testGenerateRefusesASourceObjectItDoesNotRender(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['templateId', null, 'tmpl-1'],
				['dataRefs', [], []],
				['options', [], ['sourceObject' => ['register' => 'r', 'schema' => 's', 'id' => 'x']]],
				['filename', 'document', 'document'],
			]);
		$sourceObject = $this->createMock(GenerationSourceObject::class);
		$sourceObject->method('apply')->willThrowException(new \Exception('options.sourceObject must be one of the dataRefs', 400));
		$this->documentSvc->expects($this->never())->method('generateDocument');
		$controller = new DocumentController(
			'filinq',
			$this->request,
			$this->documentSvc,
			$this->userSession,
			new ControllerFeedback(l10n: $this->l10n, logger: $this->logger),
			null,
			$sourceObject
		);

		$result = $controller->generate();

		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'options.sourceObject must be one of the dataRefs'], $result->getData());

	}//end testGenerateRefusesASourceObjectItDoesNotRender()

}//end class
