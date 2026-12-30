<?php

/**
 * Unit tests for EntityConsolidationService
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
 * @spec openspec/changes/enhanced-anonymization/specs/anonymization-entity-review/spec.md
 * @spec openspec/changes/archive/2026-06-14-unit-test-coverage-75/tasks.md#task-4.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\BasesResolverService;
use OCA\Filinq\Service\EntityConsolidationService;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\WooProfileService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for EntityConsolidationService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class EntityConsolidationServiceTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var EntityConsolidationService
	 */
	private EntityConsolidationService $service;

	/**
	 * Mock WooProfile service.
	 *
	 * @var WooProfileService|MockObject
	 */
	private WooProfileService|MockObject $mockWooProfile;

	/**
	 * Mock app manager.
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * Mock DI container.
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $mockContainer;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Mock policy match service.
	 *
	 * @var PolicyMatchService|MockObject
	 */
	private PolicyMatchService|MockObject $mockPolicyMatch;

	/**
	 * Mock bases resolver service.
	 *
	 * @var BasesResolverService|MockObject
	 */
	private BasesResolverService|MockObject $mockBasesResolver;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $mockAppConfig;

	/**
	 * Set up test environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->mockWooProfile = $this->createMock(originalClassName: WooProfileService::class);
		$this->mockAppManager = $this->createMock(originalClassName: IAppManager::class);
		$this->mockContainer = $this->createMock(originalClassName: ContainerInterface::class);
		$this->mockPolicyMatch = $this->createMock(originalClassName: PolicyMatchService::class);
		$this->mockBasesResolver = $this->createMock(originalClassName: BasesResolverService::class);
		$this->mockAppConfig = $this->createMock(originalClassName: IAppConfig::class);

		$this->service = new EntityConsolidationService(
			openRegister: new OpenRegisterAccess(apps: $this->mockAppManager, container: $this->mockContainer),
			logger: $this->mockLogger,
			wooProfile: $this->mockWooProfile,
			policyMatch: $this->mockPolicyMatch,
			basesResolver: $this->mockBasesResolver,
			appConfig: $this->mockAppConfig,
		);

	}//end setUp()

	/**
	 * Test consolidateEntities returns empty array for batch with no extracted files.
	 *
	 * @return void
	 */
	public function testConsolidateEntitiesReturnsEmptyForNonExtractedFiles(): void {
		$batch = [
			'batchId' => 'abc',
			'files' => [
				['fileId' => 1, 'status' => 'uploaded'],
			],
		];

		$result = $this->service->consolidateEntities($batch);

		$this->assertSame(expected: [], actual: $result);

	}//end testConsolidateEntitiesReturnsEmptyForNonExtractedFiles()

	/**
	 * Test consolidateEntities returns empty when OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testConsolidateEntitiesReturnsEmptyWhenORUnavailable(): void {
		$this->mockAppManager->method('getInstalledApps')->willReturn([]);

		$batch = [
			'batchId' => 'abc',
			'files' => [
				['fileId' => 1, 'status' => 'extracted'],
			],
		];

		$result = $this->service->consolidateEntities($batch);

		$this->assertSame(expected: [], actual: $result);

	}//end testConsolidateEntitiesReturnsEmptyWhenORUnavailable()

	/**
	 * Test consolidateEntities constructor stores dependencies correctly.
	 *
	 * @return void
	 */
	public function testConstructorStoresDependencies(): void {
		$this->assertInstanceOf(
			expected: EntityConsolidationService::class,
			actual: $this->service
		);

	}//end testConstructorStoresDependencies()

	/**
	 * Test consolidateEntities with empty batch files array.
	 *
	 * @return void
	 */
	public function testConsolidateEntitiesWithEmptyFilesArray(): void {
		$batch = ['batchId' => 'abc', 'files' => []];

		$result = $this->service->consolidateEntities($batch);

		$this->assertIsArray(actual: $result);
		$this->assertCount(expectedCount: 0, haystack: $result);

	}//end testConsolidateEntitiesWithEmptyFilesArray()
	/**
	 * Entities from OpenRegister, as arrays and as serialisable objects, merge
	 * by lower-cased value: the file count adds up, the highest confidence wins,
	 * low-confidence entries are excluded, and failing hint lookups read as no hint.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-apply-confidence-threshold
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-apply-minimum-confidence-filter-on-partial-results
	 */
	public function testConsolidateEntitiesMergesAndSurvivesFailingHints(): void {
		$serialisable = new class implements \JsonSerializable {
			/**
			 * The detection as OpenRegister serialises it.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['entityType' => 'PERSON', 'entityValue' => 'JAN JANSEN', 'confidence' => 0.95];
			}
		};
		$mapper = $this->createMock(originalClassName: \OCA\OpenRegister\Db\EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willReturnMap(
			[
				[1, [['entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen', 'confidence' => 0.6], ['entity_value' => '']]],
				[2, [$serialisable, ['entity_type' => 'EMAIL', 'entity_value' => 'a@b.nl', 'confidence' => 0.3], ['entity_type' => 'PERSON', 'entity_value' => 'jan jansen', 'confidence' => 0.1]]],
			]
		);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->willReturn($mapper);
		$this->mockWooProfile->method('shouldAnonymize')->willReturn(true);
		$this->mockAppConfig->method('getValueFloat')->willReturn(0.85);
		$this->mockBasesResolver->method('resolveBasesForBatch')->willReturn(['art-5.1']);
		$this->mockPolicyMatch->method('matchProhibitionHint')->willThrowException(new \RuntimeException('policy store down'));
		$this->mockPolicyMatch->method('matchStandingConsentHint')->willThrowException(new \RuntimeException('consent store down'));
		$this->mockLogger->expects($this->exactly(4))->method('debug');

		$result = $this->service->consolidateEntities(
			[
				'files' => [
					['fileId' => 1, 'status' => 'extracted'],
					['fileId' => 2, 'status' => 'extracted'],
				],
			],
			0.5
		);

		$this->assertCount(2, $result);
		$this->assertSame('Jan Jansen', $result[0]['value']);
		$this->assertSame(3, $result[0]['fileCount']);
		$this->assertSame(0.95, $result[0]['highestConfidence']);
		$this->assertTrue($result[0]['included']);
		$this->assertNull($result[0]['prohibitionMatch']);
		$this->assertNull($result[0]['standingConsentMatch']);
		$this->assertSame(['art-5.1'], $result[0]['suggestedBases']);
		$this->assertSame('a@b.nl', $result[1]['value']);
		$this->assertFalse($result[1]['included']);

	}//end testConsolidateEntitiesMergesAndSurvivesFailingHints()

	/**
	 * A detection without a type is consolidated under the type UNKNOWN.
	 *
	 * @return void
	 */
	public function testDetectionWithoutTypeIsUnknown(): void {
		$mapper = $this->createMock(originalClassName: \OCA\OpenRegister\Db\EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willReturn([['entity_value' => 'Zeppelin', 'confidence' => 0.9]]);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->willReturn($mapper);
		$this->mockWooProfile->method('shouldAnonymize')->willReturn(true);
		$this->mockAppConfig->method('getValueFloat')->willReturn(0.85);
		$this->mockBasesResolver->method('resolveBasesForBatch')->willReturn([]);

		$result = $this->service->consolidateEntities(['files' => [['fileId' => 1, 'status' => 'extracted']]]);

		$this->assertCount(1, $result);
		$this->assertSame('UNKNOWN', $result[0]['type']);

	}//end testDetectionWithoutTypeIsUnknown()
}//end class
