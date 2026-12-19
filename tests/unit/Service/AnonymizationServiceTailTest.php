<?php

/**
 * AnonymizationService: an agent with no readable session, a source that is no file,
 * and the organisation's detection provider naming itself on the payload.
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
 * @spec openspec/changes/archive/2026-12-06-mcp-generation-tools/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\Detection\DetectionMode;
use OCA\Filinq\Service\Detection\DetectionProviderResolver;
use OCA\Filinq\Service\Detection\DetectionRequest;
use OCA\Filinq\Service\Detection\DetectionResult;
use OCP\App\IAppManager;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * @covers \OCA\Filinq\Service\AnonymizationService
 * @uses \OCA\Filinq\Service\AnonymisationRunRecords
 * @uses \OCA\Filinq\Service\AnonymisedPdfOutputService
 * @uses \OCA\Filinq\Service\AnonymiserBackendStateClient
 * @uses \OCA\Filinq\Service\AnonymizationPersistenceService
 * @uses \OCA\Filinq\Service\Detection\DetectionRequest
 * @uses \OCA\Filinq\Service\Detection\DetectionResult
 * @uses \OCA\Filinq\Service\DocumentAnonymizeRunner
 * @uses \OCA\Filinq\Service\EmlAnonymizationService
 * @uses \OCA\Filinq\Service\EntityDetectionService
 * @uses \OCA\Filinq\Service\GrondslagenSummaryAttacher
 * @uses \OCA\Filinq\Service\OpenRegisterServiceLocator
 * @uses \OCA\Filinq\Service\ProhibitionGateService
 * @uses \OCA\Filinq\Service\ProhibitionOverrideCommitter
 * @uses \OCA\Filinq\Service\ProhibitionPolicyService
 * @uses \OCA\Filinq\Service\Pseudonymisation\PseudonymMapRecorder
 * @uses \OCA\Filinq\Service\Redaction\FourEyesPolicy
 * @uses \OCA\Filinq\Service\RelationSkipDecisionService
 * @uses \OCA\Filinq\Service\ReplacementVerificationService
 * @uses \OCA\Filinq\Service\Support\AnonymisationRecords
 * @uses \OCA\Filinq\Service\Support\AnonymisedOutputs
 */
class AnonymizationServiceTailTest extends TestCase {
	use BuildsAnonymizationService;

	/**
	 * An agent call whose session cannot be read finds nothing and reads no file.
	 *
	 * @return void
	 */
	public function testAnAgentWithoutAReadableSessionFindsNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->willThrowException(new RuntimeException('no session service'));

		$result = $this->makeAnonymizationServiceFrom(['container' => $container])->anonymizeViaAgent(12);

		$this->assertSame(['status' => 'not_found', 'entityCounts' => [], 'reviewRequired' => false], $result);

	}//end testAnAgentWithoutAReadableSessionFindsNothing()

	/**
	 * A source id that resolves to a folder is no source file.
	 *
	 * @return void
	 */
	public function testASourceThatIsAFolderIsNoFile(): void {
		$files = new class ($this->createMock(Folder::class)) {
			/**
			 * Constructor.
			 *
			 * @param Folder $node What every id resolves to.
			 */
			public function __construct(private readonly Folder $node) {
			}

			/**
			 * The node of an id.
			 *
			 * @param int $fileId The id.
			 *
			 * @return Folder The folder.
			 */
			public function getFileById(int $fileId): Folder {
				return $this->node;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($files);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$service = $this->makeAnonymizationServiceFrom(['container' => $container, 'appManager' => $apps]);

		$this->assertNull((new ReflectionMethod($service, 'sourceFile'))->invoke($service, 7));

	}//end testASourceThatIsAFolderIsNoFile()

	/**
	 * With a detection resolver wired, the provider that ran is named on the payload.
	 *
	 * @return void
	 */
	public function testTheDetectionProviderNamesItself(): void {
		$resolver = $this->createMock(DetectionProviderResolver::class);
		$resolver->expects($this->once())->method('runForActiveOrganisation')
			->with($this->callback(static fn (DetectionRequest $request): bool => $request->fileId === 9 && $request->force === true))
			->willReturn(new DetectionResult(entities: [], providerUsed: 'default', warning: 'LLM unreachable'));
		$class = new ReflectionClass(AnonymizationService::class);
		$service = $class->newInstanceWithoutConstructor();
		$class->getProperty('detectionResolver')->setValue($service, $resolver);

		$payload = $class->getMethod('runDetectionProvider')->invoke($service, new DetectionRequest(fileId: 9, mode: DetectionMode::Reanalyse));

		$this->assertSame(['detectionProvider' => 'default', 'detectionFellBack' => true, 'detectionWarning' => 'LLM unreachable'], $payload);

	}//end testTheDetectionProviderNamesItself()
}//end class
