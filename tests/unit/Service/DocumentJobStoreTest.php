<?php

/**
 * Unit tests for DocumentJobStore.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Kernel\JobQueueInterface;
use OCA\Filinq\Service\DocumentJobStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Status records survive a failing app config; enqueue stores then queues.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(DocumentJobStore::class)]
class DocumentJobStoreTest extends TestCase {

	/**
	 * App config mock.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $config;

	/**
	 * Job queue mock.
	 *
	 * @var JobQueueInterface&MockObject
	 */
	private JobQueueInterface $jobs;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The store under test.
	 *
	 * @var DocumentJobStore
	 */
	private DocumentJobStore $store;

	/**
	 * Build the store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = $this->createMock(IAppConfig::class);
		$this->jobs = $this->createMock(JobQueueInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->store = new DocumentJobStore($this->config, $this->jobs, $this->logger);
	}//end setUp()

	/**
	 * A stored record decodes; a missing one is null.
	 *
	 * @return void
	 */
	public function testGetDecodesStoredRecordAndNullForMissing(): void {
		$this->config->method('getValueString')->willReturnMap(
			[
				['filinq', 'document_job_a', '', '{"status":"done","n":2}'],
				['filinq', 'document_job_b', '', ''],
			]
		);

		$this->assertSame(['status' => 'done', 'n' => 2], $this->store->get('a'));
		$this->assertNull($this->store->get('b'));
	}//end testGetDecodesStoredRecordAndNullForMissing()

	/**
	 * A failing read is logged and answers null.
	 *
	 * @return void
	 */
	public function testGetLogsAndReturnsNullOnFailure(): void {
		$this->config->method('getValueString')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error')
			->with('Failed to load document job status: boom', ['jobId' => 'x']);

		$this->assertNull($this->store->get('x'));
	}//end testGetLogsAndReturnsNullOnFailure()

	/**
	 * A failing write is logged, not thrown.
	 *
	 * @return void
	 */
	public function testPutLogsOnFailure(): void {
		$this->config->method('setValueString')->willThrowException(new RuntimeException('ro'));
		$this->logger->expects($this->once())->method('error')
			->with('Failed to store document job status: ro', ['jobId' => 'y']);

		$this->store->put('y', ['status' => 'queued']);
	}//end testPutLogsOnFailure()

	/**
	 * Enqueue stores the JSON status and queues a batch-document job.
	 *
	 * @return void
	 */
	public function testEnqueueStoresStatusAndQueuesJob(): void {
		$this->config->expects($this->once())->method('setValueString')
			->with('filinq', 'document_job_j1', '{"status":"queued"}');
		$this->jobs->expects($this->once())->method('add')
			->with(JobQueueInterface::BATCH_DOCUMENT, ['jobId' => 'j1']);

		$this->store->enqueue('j1', ['status' => 'queued'], ['jobId' => 'j1']);
	}//end testEnqueueStoresStatusAndQueuesJob()

	/**
	 * New ids are v4 UUIDs and differ.
	 *
	 * @return void
	 */
	public function testNewIdIsUuidV4(): void {
		$id = $this->store->newId();
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
		$this->assertNotSame($id, $this->store->newId());
	}//end testNewIdIsUuidV4()
}//end class
