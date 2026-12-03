<?php

/**
 * Unit tests for the batch commit path: the review gate is the engine's.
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
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\BatchAnonymizationController;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchAnonymizeServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchExtractionServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchReportServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchStateServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchUploadServiceInterface;
use OCA\Filinq\Kernel\Contracts\EntityConsolidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\FolderBatchServiceInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The batch commit leaves the review gate to OpenRegister: an engine refusal is
 * shown for its document and the batch goes on (REQ-RWB-02).
 *
 * @covers \OCA\Filinq\Controller\BatchAnonymizationController
 * @uses \OCA\Filinq\Controller\Support\OutputFormatChoice
 * @uses \OCA\Filinq\Controller\Support\SanitizeChoice
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class BatchAnonymizationControllerTest extends TestCase {
	/**
	 * Two extracted files.
	 *
	 * @var array<string, mixed>
	 */
	private const BATCH = [
		'files' => [
			['fileId' => 1, 'fileName' => 'a.docx', 'status' => 'extracted'],
			['fileId' => 2, 'fileName' => 'b.pdf', 'status' => 'extracted'],
		],
	];

	/**
	 * The batch controller over doubles that allow everything but the gate.
	 *
	 * @param array<string, mixed> $outcome What the batch service reports.
	 *
	 * @return BatchAnonymizationController The controller.
	 */
	private function controller(array $outcome): BatchAnonymizationController {
		$state = $this->createMock(BatchStateServiceInterface::class);
		$state->method('getBatch')->with('b-1')->willReturn(self::BATCH);
		$anon = $this->createMock(BatchAnonymizeServiceInterface::class);
		$anon->expects($this->once())->method('anonymizeBatch')->willReturn($outcome);
		$requests = $this->createMock(BatchRequestServiceInterface::class);
		$requests->method('engineRefusal')->willReturnArgument(0);
		$requests->method('validateBody')->willReturn(
			['error' => null, 'request' => ['entities' => [], 'unredactedEntities' => [], 'appendBasisSummary' => false, 'hasStrayBases' => false]]
		);
		$requests->method('validateUnredactedEntries')->willReturn(null);
		$requests->method('resolveScope')->willReturn('dossier');
		$requests->method('resolveHttpStatus')->willReturn(200);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['outputFormat' => 'pdf-only']);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new BatchAnonymizationController(
			'filinq',
			$request,
			$this->createMock(LoggerInterface::class),
			$state,
			$this->createMock(BatchUploadServiceInterface::class),
			$this->createMock(BatchExtractionServiceInterface::class),
			$anon,
			$this->createMock(BatchReportServiceInterface::class),
			$this->createMock(EntityConsolidationServiceInterface::class),
			$this->createMock(AnonymizationProfileServiceInterface::class),
			$this->createMock(FolderBatchServiceInterface::class),
			$l10n,
			$this->createMock(IAppConfig::class),
			$session,
			$requests
		);
	}//end controller()

	/**
	 * OpenRegister refuses one document of the batch: filinq shows the engine's
	 * message for that document and continues with the next; no filinq gate
	 * refuses the whole batch first.
	 *
	 * @return void
	 */
	public function testTheEngineRefusalIsShownPerDocument(): void {
		$refused = [
			'fileId' => 1,
			'reason' => 'This document must be checked before it is anonymised: mark it as checked once every detection is decided.',
			'refusal' => 'no-mark',
		];

		$response = $this->controller(
			outcome: ['batchId' => 'b-1', 'processedFiles' => 1, 'skippedFiles' => [$refused]]
		)->batchAnonymize(batchId: 'b-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: 1, actual: $response->getData()['processedFiles']);
		$this->assertSame(expected: [$refused], actual: $response->getData()['skippedFiles']);
		$this->assertArrayNotHasKey(key: 'checkedGate', array: $response->getData());
	}//end testTheEngineRefusalIsShownPerDocument()
}//end class
