<?php

/**
 * Unit tests for BatchExtractionService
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
 * @spec openspec/changes/archive/2026-06-14-unit-test-coverage-75/tasks.md#task-4.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\BatchExtractionService;
use OCA\Filinq\Service\BatchStateService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for BatchExtractionService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class BatchExtractionServiceTest extends TestCase {

	/**
	 * @var BatchExtractionService
	 */
	private BatchExtractionService $service;

	/**
	 * @var AnonymizationService|MockObject
	 */
	private AnonymizationService|MockObject $mockAnonService;

	/**
	 * @var BatchStateService|MockObject
	 */
	private BatchStateService|MockObject $mockStateService;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(LoggerInterface::class);
		$this->mockAnonService = $this->createMock(AnonymizationService::class);
		$this->mockStateService = $this->createMock(BatchStateService::class);

		$this->service = new BatchExtractionService(
			logger: $this->mockLogger,
			anonService: $this->mockAnonService,
			stateService: $this->mockStateService,
		);

	}//end setUp()

	/**
	 * Test extractNext throws when batch not found.
	 *
	 * @return void
	 */
	public function testExtractNextThrowsWhenBatchNotFound(): void {
		$this->mockStateService->method('getBatch')->willReturn(null);

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$this->service->extractNext('non-existent');

	}//end testExtractNextThrowsWhenBatchNotFound()

	/**
	 * Test extractNext transitions batch to review when all files done.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-all-files-already-extracted
	 */
	public function testExtractNextReturnsReviewWhenAllExtracted(): void {
		$batch = [
			'batchId' => 'abc',
			'status' => 'extracting',
			'files' => [
				['fileId' => 1, 'fileName' => 'a.pdf', 'status' => 'extracted', 'entityCount' => 2],
			],
		];

		$this->mockStateService->method('getBatch')->willReturn($batch);
		$this->mockStateService->expects($this->once())
			->method('updateBatch')
			->with('abc', $this->callback(static fn (array $stored): bool => $stored['status'] === 'review'));

		$result = $this->service->extractNext('abc');

		$this->assertSame('review', $result['batchStatus']);
		$this->assertSame('All files extracted', $result['message']);
		$this->assertSame(1, $result['filesExtracted']);
		$this->assertSame(1, $result['totalFiles']);

	}//end testExtractNextReturnsReviewWhenAllExtracted()

	/**
	 * Test extractNext processes pending file and returns progress.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-extract-next-file-in-batch
	 */
	public function testExtractNextProcessesPendingFile(): void {
		$batch = [
			'batchId' => 'abc',
			'status' => 'uploading',
			'files' => [
				['fileId' => 1, 'fileName' => 'a.pdf', 'status' => 'uploaded'],
			],
		];

		$this->mockStateService->method('getBatch')->willReturn($batch);
		$saved = [];
		$this->mockStateService->method('updateBatch')->willReturnCallback(
			static function (string $id, array $state) use (&$saved): void {
				$saved = $state;
			}
		);
		$this->mockAnonService->method('extractAndDetectEntities')
			->willReturn(['entityCount' => 3]);

		$result = $this->service->extractNext('abc');

		$this->assertSame('extracted', $saved['files'][0]['status']);
		$this->assertSame(3, $saved['files'][0]['entityCount']);
		$this->assertSame(
			['batchStatus' => 'review', 'fileId' => 1, 'fileName' => 'a.pdf', 'entityCount' => 3, 'error' => null, 'filesExtracted' => 1, 'totalFiles' => 1],
			$result
		);

	}//end testExtractNextProcessesPendingFile()

	/**
	 * Test extractNext records error when extraction fails.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-extraction-error-on-single-file
	 */
	public function testExtractNextRecordsErrorOnExtractionFailure(): void {
		$batch = [
			'batchId' => 'abc',
			'status' => 'uploading',
			'files' => [
				['fileId' => 2, 'fileName' => 'b.pdf', 'status' => 'uploaded'],
				['fileId' => 3, 'fileName' => 'c.pdf', 'status' => 'uploaded'],
			],
		];

		$this->mockStateService->method('getBatch')->willReturn($batch);
		$saved = [];
		$this->mockStateService->method('updateBatch')->willReturnCallback(
			static function (string $id, array $state) use (&$saved): void {
				$saved = $state;
			}
		);
		$this->mockAnonService->method('extractAndDetectEntities')
			->willThrowException(new Exception('Extraction failed'));

		$result = $this->service->extractNext('abc');

		$this->assertSame('Extraction failed', $result['error']);
		$this->assertSame(2, $result['fileId']);
		$this->assertSame('error', $saved['files'][0]['status']);
		$this->assertSame('Extraction failed', $saved['files'][0]['error']);
		$this->assertSame('uploaded', $saved['files'][1]['status'], 'The next file can still be extracted.');

	}//end testExtractNextRecordsErrorOnExtractionFailure()
	/**
	 * Test extractNext keeps the batch extracting while another file still waits.
	 *
	 * @return void
	 */
	public function testExtractNextStaysExtractingWhileFilesRemain(): void {
		$batch = [
			'batchId' => 'abc',
			'status' => 'uploading',
			'files' => [
				['fileId' => 1, 'fileName' => 'a.pdf', 'status' => 'uploaded'],
				['fileId' => 2, 'fileName' => 'b.pdf', 'status' => 'uploaded'],
			],
		];

		$this->mockStateService->method('getBatch')->willReturn($batch);
		$this->mockStateService->expects($this->once())->method('updateBatch')
			->with('abc', $this->callback(static fn (array $saved): bool => $saved['status'] === 'extracting'));
		$this->mockAnonService->method('extractAndDetectEntities')
			->willReturn(['entityCount' => 3]);

		$result = $this->service->extractNext('abc');

		$this->assertSame('extracting', $result['batchStatus']);
		$this->assertSame(1, $result['filesExtracted']);
		$this->assertSame(2, $result['totalFiles']);

	}//end testExtractNextStaysExtractingWhileFilesRemain()
}//end class
