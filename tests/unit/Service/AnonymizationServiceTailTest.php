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

use OCA\Filinq\Service\AnonymisationRunRecords;
use OCA\Filinq\Service\AnonymisedPdfOutputService;
use OCA\Filinq\Service\AnonymiserBackendStateClient;
use OCA\Filinq\Service\AnonymizationPersistenceService;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\Detection\DetectionMode;
use OCA\Filinq\Service\Detection\DetectionProviderResolver;
use OCA\Filinq\Service\Detection\DetectionRequest;
use OCA\Filinq\Service\Detection\DetectionResult;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\EmlAnonymizationService;
use OCA\Filinq\Service\EntityDetectionService;
use OCA\Filinq\Service\GrondslagenSummaryAttacher;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ProhibitionGateService;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCA\Filinq\Service\ProhibitionPolicyService;
use OCA\Filinq\Service\Pseudonymisation\PseudonymMapRecorder;
use OCA\Filinq\Service\Redaction\FourEyesPolicy;
use OCA\Filinq\Service\RelationSkipDecisionService;
use OCA\Filinq\Service\ReplacementVerificationService;
use OCA\Filinq\Service\Support\AnonymisationRecords;
use OCA\Filinq\Service\Support\AnonymisedOutputs;
use OCP\App\IAppManager;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use OCA\Filinq\Service\AgentUser;

#[CoversClass(AnonymizationService::class)]
#[UsesClass(AnonymisationRunRecords::class)]
#[UsesClass(AnonymisedPdfOutputService::class)]
#[UsesClass(AnonymiserBackendStateClient::class)]
#[UsesClass(AnonymizationPersistenceService::class)]
#[UsesClass(DetectionRequest::class)]
#[UsesClass(DetectionResult::class)]
#[UsesClass(DocumentAnonymizeRunner::class)]
#[UsesClass(EmlAnonymizationService::class)]
#[UsesClass(EntityDetectionService::class)]
#[UsesClass(GrondslagenSummaryAttacher::class)]
#[UsesClass(OpenRegisterServiceLocator::class)]
#[UsesClass(ProhibitionGateService::class)]
#[UsesClass(ProhibitionOverrideCommitter::class)]
#[UsesClass(ProhibitionPolicyService::class)]
#[UsesClass(PseudonymMapRecorder::class)]
#[UsesClass(FourEyesPolicy::class)]
#[UsesClass(RelationSkipDecisionService::class)]
#[UsesClass(ReplacementVerificationService::class)]
#[UsesClass(AnonymisationRecords::class)]
#[UsesClass(AnonymisedOutputs::class)]
#[UsesClass(AgentUser::class)]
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
