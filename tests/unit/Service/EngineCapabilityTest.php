<?php

/**
 * A redacted copy is written only through an OpenRegister that verifies it (REQ-RWB-01).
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
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Controller\BatchAnonymizationController;
use OCA\Filinq\Exception\EngineVerificationMissingException;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchAnonymizeServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchExtractionServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchReportServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchStateServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchUploadServiceInterface;
use OCA\Filinq\Kernel\Contracts\EntityConsolidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\FolderBatchServiceInterface;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\OpenRegisterAvailabilityService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The engine gate on AnonymizationService and the batch commit.
 *
 * @covers \OCA\Filinq\Service\OpenRegisterAvailabilityService
 * @covers \OCA\Filinq\Service\AnonymizationService
 * @covers \OCA\Filinq\Controller\BatchAnonymizationController
 * @covers \OCA\Filinq\Exception\EngineVerificationMissingException
 */
class EngineCapabilityTest extends TestCase {

	use BuildsAnonymizationService;

	private const ENTITIES = [
		['entityType' => 'PERSON', 'text' => 'Fatima El-Amrani', 'start' => 120, 'end' => 136],
	];

	/**
	 * The availability service over an OpenRegister whose file service is this object.
	 *
	 * @param object|null $fileService The file service, null when OpenRegister is not installed.
	 *
	 * @return OpenRegisterAvailabilityService The service.
	 */
	private function engine(?object $fileService): OpenRegisterAvailabilityService {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($fileService === null ? [] : ['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($fileService): object {
				if ($id !== OpenRegisterAvailabilityService::FILE_SERVICE || $fileService === null) {
					throw new \RuntimeException('not found: ' . $id);
				}

				return $fileService;
			}
		);

		return new OpenRegisterAvailabilityService(appManager: $apps, container: $container);
	}//end engine()

	/**
	 * An OpenRegister file service that verifies.
	 *
	 * @return object The double.
	 */
	private static function verifyingFileService(): object {
		return new class {
			/**
			 * @return array<string, mixed>|null
			 */
			public function getLastVerification(): ?array {
				return null;
			}
		};
	}//end verifyingFileService()

	/**
	 * A runner double.
	 *
	 * @param bool $runs Whether it must run.
	 *
	 * @return DocumentAnonymizeRunner The runner.
	 */
	private function runner(bool $runs): DocumentAnonymizeRunner {
		$runner = $this->getMockBuilder(DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->expects($runs === true ? $this->once() : $this->never())->method('run')
			->willReturn(['anonymizedFileId' => 99, 'replacementCount' => 1]);

		return $runner;
	}//end runner()

	/**
	 * GIVEN an OpenRegister without `verification` WHEN a commit runs THEN nothing is written and the message names the release.
	 *
	 * @return void
	 */
	public function testWithoutVerificationNothingIsWritten(): void {
		$service = $this->makeAnonymizationServiceFrom(
			deps: ['anonymizeRunner' => $this->runner(runs: false), 'engine' => $this->engine(fileService: new \stdClass())]
		);

		try {
			$service->anonymizeDocument(fileId: 42, entities: self::ENTITIES);
			$this->fail('A run through an OpenRegister without verification was not refused.');
		} catch (EngineVerificationMissingException $e) {
			$this->assertSame(OpenRegisterAvailabilityService::VERIFICATION_RELEASE, $e->getRelease());
			$this->assertStringContainsString('OpenRegister ' . OpenRegisterAvailabilityService::VERIFICATION_RELEASE, $e->getMessage());
			$this->assertStringContainsString('No file was written', $e->getMessage());
		}
	}//end testWithoutVerificationNothingIsWritten()

	/**
	 * GIVEN an OpenRegister with `verification` WHEN a commit runs THEN it proceeds.
	 *
	 * @return void
	 */
	public function testWithVerificationTheCommitProceeds(): void {
		$service = $this->makeAnonymizationServiceFrom(
			deps: ['anonymizeRunner' => $this->runner(runs: true), 'engine' => $this->engine(fileService: self::verifyingFileService())]
		);

		$result = $service->anonymizeDocumentWithBasisSummary(fileId: 42, entities: self::ENTITIES);

		$this->assertSame(99, $result['anonymizedFileId']);
	}//end testWithVerificationTheCommitProceeds()

	/**
	 * The capability: absent, unresolvable, without the method, and present.
	 *
	 * @return void
	 */
	public function testTheCapabilityIsTheEngineVerification(): void {
		$this->assertFalse($this->engine(fileService: null)->supportsVerification());
		$this->assertFalse($this->engine(fileService: new \stdClass())->supportsVerification());
		$this->assertTrue($this->engine(fileService: self::verifyingFileService())->supportsVerification());

		$this->engine(fileService: self::verifyingFileService())->assertEngineVerifies();
		$this->expectException(EngineVerificationMissingException::class);
		$this->engine(fileService: null)->assertEngineVerifies();
	}//end testTheCapabilityIsTheEngineVerification()

	/**
	 * The batch commit is refused as a whole, before any document, and names the release.
	 *
	 * @return void
	 */
	public function testTheBatchIsRefusedBeforeItStarts(): void {
		foreach ([false, true] as $verifies) {
			$anon = $this->createMock(BatchAnonymizeServiceInterface::class);
			$anon->expects($verifies === true ? $this->once() : $this->never())->method('anonymizeBatch')
				->willReturn(['batchId' => 'b-1', 'processedFiles' => 1]);
			$fileService = new \stdClass();
			if ($verifies === true) {
				$fileService = self::verifyingFileService();
			}

			$response = $this->batchController(anon: $anon, engine: $this->engine(fileService: $fileService))->batchAnonymize(batchId: 'b-1');

			if ($verifies === false) {
				$this->assertSame(503, $response->getStatus());
				$this->assertSame(OpenRegisterAvailabilityService::VERIFICATION_RELEASE, $response->getData()['engineRelease']);
				continue;
			}

			$this->assertSame(200, $response->getStatus());
		}
	}//end testTheBatchIsRefusedBeforeItStarts()

	/**
	 * The batch controller over doubles that allow everything but the engine gate.
	 *
	 * @param BatchAnonymizeServiceInterface  $anon   The batch service.
	 * @param OpenRegisterAvailabilityService $engine The engine gate.
	 *
	 * @return BatchAnonymizationController The controller.
	 */
	private function batchController(BatchAnonymizeServiceInterface $anon, OpenRegisterAvailabilityService $engine): BatchAnonymizationController {
		$state = $this->createMock(BatchStateServiceInterface::class);
		$state->method('getBatch')->willReturn(['files' => [['fileId' => 1, 'fileName' => 'a.docx', 'status' => 'extracted']]]);
		$requests = $this->createMock(BatchRequestServiceInterface::class);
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
			appName: 'filinq',
			request: $request,
			logger: $this->createMock(LoggerInterface::class),
			stateService: $state,
			uploadService: $this->createMock(BatchUploadServiceInterface::class),
			extractService: $this->createMock(BatchExtractionServiceInterface::class),
			anonService: $anon,
			reportService: $this->createMock(BatchReportServiceInterface::class),
			entityService: $this->createMock(EntityConsolidationServiceInterface::class),
			profileService: $this->createMock(AnonymizationProfileServiceInterface::class),
			folderBatchService: $this->createMock(FolderBatchServiceInterface::class),
			l10n: $l10n,
			appConfig: $this->createMock(IAppConfig::class),
			userSession: $session,
			batchRequest: $requests,
			reviews: null,
			engine: $engine
		);
	}//end batchController()
}//end class
