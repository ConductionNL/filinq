<?php

/**
 * Unit tests for BatchUploadService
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
 * @spec openspec/changes/archive/2026-06-14-unit-test-coverage-75/tasks.md#task-4.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\BatchStateService;
use OCA\Filinq\Service\BatchUploadService;
use OCA\Filinq\Service\FileUploadService;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for BatchUploadService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class BatchUploadServiceTest extends TestCase {

	/**
	 * @var BatchUploadService
	 */
	private BatchUploadService $service;

	/**
	 * @var FileUploadService|MockObject
	 */
	private FileUploadService|MockObject $mockUploadService;

	/**
	 * @var BatchStateService|MockObject
	 */
	private BatchStateService|MockObject $mockStateService;

	protected function setUp(): void {
		parent::setUp();

		$this->mockUploadService = $this->createMock(FileUploadService::class);
		$this->mockStateService = $this->createMock(BatchStateService::class);

		$this->service = new BatchUploadService(
			uploadService: $this->mockUploadService,
			stateService: $this->mockStateService,
		);

	}//end setUp()

	/**
	 * Test getUserId delegates to FileUploadService.
	 *
	 * @return void
	 */
	public function testGetUserIdDelegatesToUploadService(): void {
		$this->mockUploadService->method('getCurrentUserId')->willReturn('testuser');

		$this->assertSame('testuser', $this->service->getUserId());

	}//end testGetUserIdDelegatesToUploadService()

	/**
	 * Test collectFiles returns empty array when no files uploaded.
	 *
	 * @return void
	 */
	public function testCollectFilesReturnsEmptyArrayForNoUploads(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getUploadedFile')->willReturn(null);

		$files = $this->service->collectFiles($mockRequest);

		$this->assertSame([], $files);

	}//end testCollectFilesReturnsEmptyArrayForNoUploads()

	/**
	 * Test processBatchUpload creates batch from uploaded files.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-upload-multiple-files-as-a-batch
	 */
	public function testProcessBatchUploadCreatesBatch(): void {
		$this->mockUploadService->method('uploadFile')->willReturn(
			['fileId' => 42, 'fileName' => 'test.pdf']
		);

		$this->mockStateService->method('createBatch')->willReturn(
			['batchId' => 'new-batch', 'status' => 'uploading', 'files' => []]
		);

		$files = [
			['name' => 'test.pdf', 'tmp_name' => '/tmp/phpXXXXXX', 'error' => UPLOAD_ERR_OK],
		];

		$tmpFile = tempnam(sys_get_temp_dir(), 'phpunit_batchupload_');
		file_put_contents($tmpFile, 'fake pdf content');
		$files[0]['tmp_name'] = $tmpFile;

		$result = $this->service->processBatchUpload('user1', $files);

		unlink($tmpFile);

		$this->assertArrayHasKey('batchId', $result);

	}//end testProcessBatchUploadCreatesBatch()

	/**
	 * Test processBatchUpload records error for files with upload error.
	 *
	 * @return void
	 */
	public function testProcessBatchUploadRecordsUploadError(): void {
		$this->mockStateService->method('createBatch')->willReturn(
			['batchId' => 'err-batch', 'status' => 'uploading', 'files' => []]
		);

		$files = [
			['name' => 'bad.pdf', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE],
		];

		$result = $this->service->processBatchUpload('user1', $files);

		$this->assertIsArray($result);

	}//end testProcessBatchUploadRecordsUploadError()

	/**
	 * Indexed fields (`files0`, `files1`, ...) are collected in order until the first gap.
	 *
	 * @return void
	 */
	public function testCollectFilesReadsIndexedFields(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getUploadedFile')->willReturnMap([
			['files0', ['name' => 'a.pdf', 'tmp_name' => '/tmp/a', 'error' => 0]],
			['files1', ['tmp_name' => '/tmp/b']],
			['files2', null],
		]);

		$this->assertSame(
			[
				['name' => 'a.pdf', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK],
				['name' => '', 'tmp_name' => '/tmp/b', 'error' => UPLOAD_ERR_NO_FILE],
			],
			$this->service->collectFiles($mockRequest)
		);

	}//end testCollectFilesReadsIndexedFields()

	/**
	 * A single `files` field carrying arrays is unfolded into one entry per upload.
	 *
	 * @return void
	 */
	public function testCollectFilesUnfoldsAnArrayField(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getUploadedFile')->willReturnMap([
			['files0', null],
			['files', ['name' => ['a.pdf', 'b.pdf'], 'tmp_name' => ['/tmp/a', '/tmp/b'], 'error' => [0, '4']]],
		]);

		$this->assertSame(
			[
				['name' => 'a.pdf', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK],
				['name' => 'b.pdf', 'tmp_name' => '/tmp/b', 'error' => UPLOAD_ERR_NO_FILE],
			],
			$this->service->collectFiles($mockRequest)
		);

	}//end testCollectFilesUnfoldsAnArrayField()

	/**
	 * An upload whose temporary file cannot be read is recorded as an error and not uploaded.
	 *
	 * @return void
	 */
	public function testProcessBatchUploadRecordsAnUnreadableFile(): void {
		$this->mockUploadService->expects($this->never())->method('uploadFile');
		$this->mockStateService->expects($this->once())->method('createBatch')
			->with(
				'user1',
				[
					[
						'fileId' => null,
						'fileName' => 'gone.pdf',
						'status' => 'error',
						'entityCount' => 0,
						'replacementCount' => 0,
						'error' => 'Failed to read file',
					],
				]
			)
			->willReturn(['batchId' => 'b-1']);

		$missing = sys_get_temp_dir() . '/filinq-missing-' . bin2hex(random_bytes(4));
		set_error_handler(static fn (): bool => true);
		try {
			$result = $this->service->processBatchUpload('user1', [['name' => 'gone.pdf', 'tmp_name' => $missing, 'error' => UPLOAD_ERR_OK]]);
		} finally {
			restore_error_handler();
		}

		$this->assertSame(['batchId' => 'b-1'], $result);

	}//end testProcessBatchUploadRecordsAnUnreadableFile()

	/**
	 * A readable upload is stored and enters the batch as `uploaded`, under the stored file's id and name.
	 *
	 * @return void
	 */
	public function testProcessBatchUploadEntersAStoredFileAsUploaded(): void {
		$tmpFile = tempnam(sys_get_temp_dir(), 'phpunit_batchupload_');
		file_put_contents($tmpFile, 'fake pdf content');

		$this->mockUploadService->expects($this->once())->method('uploadFile')
			->with('brief.pdf', 'fake pdf content')
			->willReturn(['fileId' => 42, 'fileName' => 'brief (2).pdf']);
		$this->mockStateService->expects($this->once())->method('createBatch')
			->with(
				'user1',
				[
					[
						'fileId' => 42,
						'fileName' => 'brief (2).pdf',
						'status' => 'uploaded',
						'entityCount' => 0,
						'replacementCount' => 0,
						'error' => null,
					],
				]
			)
			->willReturn(['batchId' => 'b-2']);

		try {
			$result = $this->service->processBatchUpload('user1', [['name' => 'brief.pdf', 'tmp_name' => $tmpFile, 'error' => UPLOAD_ERR_OK]]);
		} finally {
			unlink($tmpFile);
		}

		$this->assertSame(['batchId' => 'b-2'], $result);

	}//end testProcessBatchUploadEntersAStoredFileAsUploaded()
}//end class
