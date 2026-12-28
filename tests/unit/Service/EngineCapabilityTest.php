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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Controller\BatchAnonymizationController;
use OCA\Filinq\Controller\Support\BatchRunChoices;
use OCA\Filinq\Controller\Support\OutputFormatChoice;
use OCA\Filinq\Controller\Support\SanitizeChoice;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchAnonymizeServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchExtractionServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchReportServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchStateServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchUploadServiceInterface;
use OCA\Filinq\Kernel\Contracts\EntityConsolidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\FolderBatchServiceInterface;
use OCA\Filinq\Service\AnonymiserBackendStateClient;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeOptions;
use OCA\Filinq\Service\AnonymizeRun;
use OCA\Filinq\Service\BatchRequestService;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\EntityDetectionService;
use OCA\Filinq\Service\OpenRegisterAvailabilityService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ProhibitionGateService;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCA\Filinq\Service\ProhibitionPolicyService;
use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCA\Filinq\Service\Redaction\FourEyesPolicy;
use OCA\Filinq\Service\RelationSkipDecisionService;
use OCA\Filinq\Service\UnredactedEntitiesValidator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * The engine gate on AnonymizationService and the batch commit.
 */
#[CoversClass(OpenRegisterAvailabilityService::class)]
#[CoversClass(AnonymiserBackendStateClient::class)]
#[CoversClass(AnonymizationService::class)]
#[CoversClass(BatchRequestService::class)]
#[CoversClass(BatchAnonymizationController::class)]
#[CoversClass(EngineVerificationMissingException::class)]
#[UsesClass(OutputFormatChoice::class)]
#[UsesClass(SanitizeChoice::class)]
#[UsesClass(AnonymizeOptions::class)]
#[UsesClass(AnonymizeRun::class)]
#[UsesClass(EntityDetectionService::class)]
#[UsesClass(OpenRegisterServiceLocator::class)]
#[UsesClass(ProhibitionGateService::class)]
#[UsesClass(ProhibitionOverrideCommitter::class)]
#[UsesClass(ProhibitionPolicyService::class)]
#[UsesClass(RelationSkipDecisionService::class)]
#[UsesClass(UnredactedEntitiesValidator::class)]
#[UsesClass(FourEyesPolicy::class)]
#[UsesClass(BatchRunChoices::class)]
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
		$installed = [];
		if ($fileService !== null) {
			$installed = ['openregister'];
		}

		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($installed);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($fileService): object {
				if ($id !== OpenRegisterAvailabilityService::FILE_SERVICE || $fileService === null) {
					throw new RuntimeException(message: 'not found: ' . $id);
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
			 * The last verification.
			 *
			 * @return array<string, mixed>|null
			 */
			public function getLastVerification(): ?array {
				return null;
			}
		};
	}//end verifyingFileService()

	/**
	 * A runner double that must or must not run.
	 *
	 * @param bool $runs Whether it must run.
	 *
	 * @return DocumentAnonymizeRunner The runner.
	 */
	private function runner(bool $runs): DocumentAnonymizeRunner {
		$expected = $this->never();
		if ($runs === true) {
			$expected = $this->once();
		}

		$runner = $this->getMockBuilder(className: DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->expects($expected)->method('run')->willReturn(['anonymizedFileId' => 99, 'replacementCount' => 1]);

		return $runner;
	}//end runner()

	/**
	 * The service under test, with a live detector and this engine.
	 *
	 * @param bool                            $runs   Whether the runner must run.
	 * @param OpenRegisterAvailabilityService $engine The engine gate.
	 *
	 * @return \OCA\Filinq\Service\AnonymizationService The service.
	 */
	private function service(bool $runs, OpenRegisterAvailabilityService $engine): \OCA\Filinq\Service\AnonymizationService {
		return $this->makeAnonymizationServiceFrom(
			deps: [
				'anonymizeRunner' => $this->runner(runs: $runs),
				'backendState' => DetectionStates::clientOver(
					state: DetectionStates::orState(enabled: true, active: 'regex', effective: 'regex'),
					engine: $engine
				),
			]
		);
	}//end service()

	/**
	 * GIVEN an OpenRegister without `verification` WHEN a commit runs THEN nothing is written and the message names the release.
	 *
	 * @return void
	 */
	public function testWithoutVerificationNothingIsWritten(): void {
		$service = $this->service(runs: false, engine: $this->engine(fileService: new stdClass()));

		try {
			$service->anonymizeDocument(fileId: 42, entities: self::ENTITIES);
			$this->fail(message: 'A run through an OpenRegister without verification was not refused.');
		} catch (EngineVerificationMissingException $e) {
			$this->assertSame(expected: OpenRegisterAvailabilityService::VERIFICATION_RELEASE, actual: $e->getRelease());
			$this->assertStringContainsString(needle: 'OpenRegister ' . OpenRegisterAvailabilityService::VERIFICATION_RELEASE, haystack: $e->getMessage());
			$this->assertStringContainsString(needle: 'No file was written', haystack: $e->getMessage());
		}
	}//end testWithoutVerificationNothingIsWritten()

	/**
	 * GIVEN an OpenRegister with `verification` WHEN a commit runs THEN it proceeds.
	 *
	 * @return void
	 */
	public function testWithVerificationTheCommitProceeds(): void {
		$service = $this->service(runs: true, engine: $this->engine(fileService: self::verifyingFileService()));

		$result = $service->anonymizeDocumentWithBasisSummary(fileId: 42, entities: self::ENTITIES);

		$this->assertSame(expected: 99, actual: $result['anonymizedFileId']);
	}//end testWithVerificationTheCommitProceeds()

	/**
	 * The capability: absent, unresolvable, without the method, and present.
	 *
	 * @return void
	 */
	public function testTheCapabilityIsTheEngineVerification(): void {
		$this->assertFalse(condition: $this->engine(fileService: null)->supportsVerification());
		$this->assertFalse(condition: $this->engine(fileService: new stdClass())->supportsVerification());
		$this->assertTrue(condition: $this->engine(fileService: self::verifyingFileService())->supportsVerification());

		$this->engine(fileService: self::verifyingFileService())->assertEngineVerifies();
		$this->expectException(exception: EngineVerificationMissingException::class);
		$this->engine(fileService: null)->assertEngineVerifies();
	}//end testTheCapabilityIsTheEngineVerification()

	/**
	 * Without verification the batch commit is refused as a whole, before any document, naming the release.
	 *
	 * @return void
	 */
	public function testTheBatchIsRefusedBeforeItStarts(): void {
		$response = $this->batchController(runs: false, engine: $this->engine(fileService: new stdClass()))->batchAnonymize(batchId: 'b-1');

		$this->assertSame(expected: 503, actual: $response->getStatus());
		$this->assertSame(expected: OpenRegisterAvailabilityService::VERIFICATION_RELEASE, actual: $response->getData()['engineRelease']);
		$this->assertStringContainsString(needle: 'No file was written', haystack: $response->getData()['error']);
	}//end testTheBatchIsRefusedBeforeItStarts()

	/**
	 * With verification the batch commit runs.
	 *
	 * @return void
	 */
	public function testTheBatchRunsWithVerification(): void {
		$response = $this->batchController(runs: true, engine: $this->engine(fileService: self::verifyingFileService()))->batchAnonymize(batchId: 'b-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
	}//end testTheBatchRunsWithVerification()

	/**
	 * The engine refusal comes before the review gate, and the review gate's answer passes through otherwise.
	 *
	 * @return void
	 */
	public function testTheEngineRefusalPrecedesTheReviewGate(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$review = ['refusal' => ['body' => ['error' => 'not checked'], 'status' => 409]];

		$refused = (new BatchRequestService(l10n: $l10n, engine: $this->engine(fileService: null)))->engineRefusal(reviewGate: $review);
		$verifying = $this->engine(fileService: self::verifyingFileService());
		$passed = (new BatchRequestService(l10n: $l10n, engine: $verifying))->engineRefusal(reviewGate: $review);

		$this->assertSame(expected: 503, actual: $refused['refusal']['status']);
		$this->assertSame(expected: $review, actual: $passed);
		$this->assertNull(actual: (new BatchRequestService(l10n: $l10n))->engineRefusal());
	}//end testTheEngineRefusalPrecedesTheReviewGate()

	/**
	 * The batch controller over doubles that allow everything but the engine gate.
	 *
	 * @param bool                            $runs   Whether the batch must run.
	 * @param OpenRegisterAvailabilityService $engine The engine gate.
	 *
	 * @return BatchAnonymizationController The controller.
	 */
	private function batchController(bool $runs, OpenRegisterAvailabilityService $engine): BatchAnonymizationController {
		$expected = $this->never();
		if ($runs === true) {
			$expected = $this->once();
		}

		$anon = $this->createMock(originalClassName: BatchAnonymizeServiceInterface::class);
		$anon->expects($expected)->method('anonymizeBatch')->willReturn(['batchId' => 'b-1', 'processedFiles' => 1]);
		$state = $this->createMock(originalClassName: BatchStateServiceInterface::class);
		$state->method('getBatch')->willReturn(['files' => [['fileId' => 1, 'fileName' => 'a.docx', 'status' => 'extracted']]]);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$real = new BatchRequestService(l10n: $l10n, engine: $engine);
		$requests = $this->createMock(originalClassName: BatchRequestServiceInterface::class);
		$requests->method('validateBody')->willReturn(
			['error' => null, 'request' => ['entities' => [], 'unredactedEntities' => [], 'appendBasisSummary' => false, 'hasStrayBases' => false]]
		);
		$requests->method('validateUnredactedEntries')->willReturn(null);
		$requests->method('resolveScope')->willReturn('dossier');
		$requests->method('resolveHttpStatus')->willReturn(200);
		$requests->method('engineRefusal')->willReturnCallback(
			static fn (?array $reviewGate = null): ?array => $real->engineRefusal(reviewGate: $reviewGate)
		);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(['outputFormat' => 'pdf-only']);

		return new BatchAnonymizationController(
			appName: 'filinq',
			request: $request,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			stateService: $state,
			uploadService: $this->createMock(originalClassName: BatchUploadServiceInterface::class),
			extractService: $this->createMock(originalClassName: BatchExtractionServiceInterface::class),
			anonService: $anon,
			reportService: $this->createMock(originalClassName: BatchReportServiceInterface::class),
			entityService: $this->createMock(originalClassName: EntityConsolidationServiceInterface::class),
			profileService: $this->createMock(originalClassName: AnonymizationProfileServiceInterface::class),
			folderBatchService: $this->createMock(originalClassName: FolderBatchServiceInterface::class),
			l10n: $l10n,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			userSession: $session,
			batchRequest: $requests
		);
	}//end batchController()
}//end class
