<?php

/**
 * Unit tests for the consolidated-entities poll of a batch: when it answers,
 * what it reports as complete and how the minimum confidence reaches the service.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/batch-anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\BatchAnonymizationController;
use OCA\Filinq\Controller\Support\OutputFormatChoice;
use OCA\Filinq\Controller\Support\SanitizeChoice;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchAnonymizeServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchExtractionServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchReportServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchStateServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchUploadServiceInterface;
use OCA\Filinq\Kernel\Contracts\EntityConsolidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\FolderBatchServiceInterface;
use OCA\Filinq\Service\BatchRequestService;
use OCA\Filinq\Service\UnredactedEntitiesValidator;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * GET /api/anonymization/batch/{batchId}/entities, over the real request service.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(BatchAnonymizationController::class)]
#[UsesClass(BatchRequestService::class)]
#[UsesClass(OutputFormatChoice::class)]
#[UsesClass(SanitizeChoice::class)]
#[UsesClass(UnredactedEntitiesValidator::class)]
class BatchEntitiesPollTest extends TestCase {

	/**
	 * The batch state the controller reads.
	 *
	 * @var BatchStateServiceInterface&MockObject
	 */
	private BatchStateServiceInterface $state;

	/**
	 * The consolidation service the controller asks for the entity list.
	 *
	 * @var EntityConsolidationServiceInterface&MockObject
	 */
	private EntityConsolidationServiceInterface $entities;

	/**
	 * The request the controller reads `minConfidence` from.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Build the doubles shared by every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->state = $this->createMock(BatchStateServiceInterface::class);
		$this->entities = $this->createMock(EntityConsolidationServiceInterface::class);
		$this->request = $this->createMock(IRequest::class);

	}//end setUp()

	/**
	 * The controller over the doubles, signed in.
	 *
	 * @return BatchAnonymizationController The controller.
	 */
	private function controller(): BatchAnonymizationController {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		return new BatchAnonymizationController(
			'filinq',
			$this->request,
			$this->createMock(LoggerInterface::class),
			$this->state,
			$this->createMock(BatchUploadServiceInterface::class),
			$this->createMock(BatchExtractionServiceInterface::class),
			$this->createMock(BatchAnonymizeServiceInterface::class),
			$this->createMock(BatchReportServiceInterface::class),
			$this->entities,
			$this->createMock(AnonymizationProfileServiceInterface::class),
			$this->createMock(FolderBatchServiceInterface::class),
			$l10n,
			$this->createMock(IAppConfig::class),
			$session,
			new BatchRequestService(l10n: $l10n)
		);

	}//end controller()

	/**
	 * A batch of three files: two extracted, one failed, one still waiting.
	 *
	 * @param string $status The batch status.
	 *
	 * @return array<string, mixed> The batch.
	 */
	private function batch(string $status): array {
		return [
			'status' => $status,
			'files' => [
				['fileId' => 1, 'status' => 'extracted'],
				['fileId' => 2, 'status' => 'error'],
				['fileId' => 3, 'status' => 'extracted'],
				['fileId' => 4, 'status' => 'queued'],
			],
		];

	}//end batch()

	/**
	 * A batch that has not started extracting answers 409 and consolidates nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#poll-entities-before-extraction-starts
	 */
	public function testPollingBeforeExtractionStartsIsAConflict(): void {
		$this->entities->expects($this->never())->method('consolidateEntities');

		foreach (['uploading', 'queued'] as $status) {
			$this->state = $this->createMock(BatchStateServiceInterface::class);
			$this->state->method('getBatch')->willReturn($this->batch(status: $status));

			$response = $this->controller()->batchEntities(batchId: 'b-1');

			$this->assertSame(expected: 409, actual: $response->getStatus(), message: $status);
			$this->assertSame(expected: ['error' => 'Extraction has not started'], actual: $response->getData(), message: $status);
		}

	}//end testPollingBeforeExtractionStartsIsAConflict()

	/**
	 * While extracting, the list is partial: complete false and the number of files read so far.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#poll-entities-during-extraction-partial-results
	 *
	 * @spec openspec/specs/folder-batch-analysis/spec.md#scenario-poll-entities-after-2-of-5-files-extracted
	 */
	public function testPollingDuringExtractionIsPartial(): void {
		$this->state->method('getBatch')->willReturn($this->batch(status: 'extracting'));
		$this->entities->method('consolidateEntities')->willReturn([['type' => 'PERSON', 'value' => 'Jan Jansen']]);

		$response = $this->controller()->batchEntities(batchId: 'b-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertFalse($response->getData()['complete']);
		$this->assertSame(expected: 3, actual: $response->getData()['filesProcessed']);
		$this->assertSame(expected: 1, actual: $response->getData()['entityCount']);

	}//end testPollingDuringExtractionIsPartial()

	/**
	 * In review the list is the full one and complete is true.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#poll-entities-after-extraction-complete
	 *
	 * @spec openspec/specs/folder-batch-analysis/spec.md#scenario-poll-entities-after-all-files-extracted
	 */
	public function testPollingInReviewIsComplete(): void {
		$this->state->method('getBatch')->willReturn($this->batch(status: 'review'));
		$this->entities->method('consolidateEntities')->willReturn([['type' => 'PERSON', 'value' => 'Jan Jansen'], ['type' => 'EMAIL', 'value' => 'a@b.nl']]);

		$response = $this->controller()->batchEntities(batchId: 'b-1');

		$this->assertTrue($response->getData()['complete']);
		$this->assertSame(expected: 3, actual: $response->getData()['filesProcessed']);
		$this->assertSame(expected: 2, actual: $response->getData()['entityCount']);

	}//end testPollingInReviewIsComplete()

	/**
	 * The minimum confidence reaches the consolidation, and the progress fields stay in the answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#apply-minimum-confidence-filter-on-partial-results
	 */
	public function testTheMinimumConfidenceIsAppliedAndProgressStaysPresent(): void {
		$this->state->method('getBatch')->willReturn($this->batch(status: 'extracting'));
		$this->request->method('getParam')->with('minConfidence', '0.0')->willReturn('0.7');
		$this->entities->expects($this->once())->method('consolidateEntities')
			->with($this->anything(), 0.7)
			->willReturn([]);

		$data = $this->controller()->batchEntities(batchId: 'b-1')->getData();

		$this->assertArrayHasKey('complete', $data);
		$this->assertArrayHasKey('filesProcessed', $data);

	}//end testTheMinimumConfidenceIsAppliedAndProgressStaysPresent()
}//end class
