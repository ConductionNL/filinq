<?php

/**
 * Unit tests for EntityConsolidationService prohibition and suggestedBases enrichment
 *
 * Verifies the consolidated-entities endpoint enrichment added by
 * anonymisation-entity-review-prohibition-hints:
 *
 *   - prohibitionMatch: null when no rules exist
 *   - prohibitionMatch: correct object when a rule matches
 *   - highConfidence flag respects the threshold at the boundary (inclusive)
 *   - highestConfidence is used (not file-level confidence)
 *   - suggestedBases is attached to every entity from the resolver
 *   - backward compatibility: pre-change fields unchanged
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
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
 */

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
 * Tests for EntityConsolidationService prohibition-match and suggestedBases enrichment.
 *
 * Exercises consolidateEntities() via a real instance with mocked dependencies.
 * The mock PolicyMatchService stub and mock BasesResolverService are configured
 * per test to simulate different prohibition rule scenarios and dossier states.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 *
 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
 */
class EntityConsolidationProhibitionTest extends TestCase {

	/**
	 * Default high-confidence threshold used in tests (matches app default).
	 */
	private const THRESHOLD = 0.85;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $logger;

	/**
	 * @var WooProfileService|MockObject
	 */
	private WooProfileService|MockObject $wooProfile;

	/**
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $appManager;

	/**
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $container;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $appConfig;

	/**
	 * Set up common mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->wooProfile = $this->createMock(WooProfileService::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);

		$this->wooProfile->method('shouldAnonymize')->willReturn(true);
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->appConfig->method('getValueFloat')->willReturn(self::THRESHOLD);

	}//end setUp()

	/**
	 * Build the service under test with given PolicyMatchService and BasesResolverService stubs.
	 *
	 * @param PolicyMatchService|MockObject $policyMatch Policy matcher stub.
	 * @param BasesResolverService|MockObject $basesResolver Bases resolver stub.
	 *
	 * @return EntityConsolidationService
	 */
	private function buildService(
		PolicyMatchService|MockObject $policyMatch,
		BasesResolverService|MockObject $basesResolver,
	): EntityConsolidationService {
		// Container returns an empty entity mapper (no file entities).
		$mockMapper = $this->getMockBuilder(\stdClass::class)
			->addMethods(['findEntitiesForFile'])
			->getMock();
		$mockMapper->method('findEntitiesForFile')->willReturn([]);

		$this->container->method('get')->willReturn($mockMapper);

		return new EntityConsolidationService(
			openRegister: new OpenRegisterAccess(apps: $this->appManager, container: $this->container),
			logger: $this->logger,
			wooProfile: $this->wooProfile,
			policyMatch: $policyMatch,
			basesResolver: $basesResolver,
			appConfig: $this->appConfig
		);

	}//end buildService()

	/**
	 * Build a batch with pre-populated entity data injected directly via the
	 * consolidated map (by using the file-entities mapper mock that returns
	 * entity objects — simulated by building the result via a real
	 * consolidateEntities call on a batch with an injected container).
	 *
	 * For test simplicity we exercise the enrichment by building a service
	 * that has files in "extracted" status and a mapper returning known entities.
	 *
	 * @param array<int, array<string, mixed>> $entities Entity fixtures to inject.
	 *
	 * @return EntityConsolidationService
	 */
	private function buildServiceWithEntities(
		array $entities,
		PolicyMatchService|MockObject $policyMatch,
		BasesResolverService|MockObject $basesResolver,
	): EntityConsolidationService {
		$mockMapper = $this->getMockBuilder(\stdClass::class)
			->addMethods(['findEntitiesForFile'])
			->getMock();
		$mockMapper->method('findEntitiesForFile')->willReturn($entities);

		$this->container->method('get')->willReturn($mockMapper);

		return new EntityConsolidationService(
			openRegister: new OpenRegisterAccess(apps: $this->appManager, container: $this->container),
			logger: $this->logger,
			wooProfile: $this->wooProfile,
			policyMatch: $policyMatch,
			basesResolver: $basesResolver,
			appConfig: $this->appConfig
		);

	}//end buildServiceWithEntities()

	/**
	 * When PolicyMatchService returns null, prohibitionMatch is null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-entity-with-no-prohibition-match-returns-null
	 */
	public function testProhibitionMatchIsNullWhenNoRules(): void {
		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(null);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		$service = $this->buildServiceWithEntities(
			entities: [['entity_type' => 'PERSON', 'entity_value' => 'Jan', 'confidence' => 0.9]],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertCount(1, $result);
		$this->assertNull($result[0]['prohibitionMatch']);

	}//end testProhibitionMatchIsNullWhenNoRules()

	/**
	 * When a prohibition rule matches, prohibitionMatch has ruleId, ruleName, highConfidence.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-high-confidence-prohibition-match-is-reported
	 */
	public function testProhibitionMatchIsPopulatedWhenRuleMatches(): void {
		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(
			[
				'ruleId' => 'R-X',
				'ruleName' => 'Beschermde Getuige A',
			]
		);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		$service = $this->buildServiceWithEntities(
			entities: [['entity_type' => 'PERSON', 'entity_value' => 'Getuige A', 'confidence' => 0.93]],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertCount(1, $result);
		$match = $result[0]['prohibitionMatch'];
		$this->assertNotNull($match);
		$this->assertSame('R-X', $match['ruleId']);
		$this->assertSame('Beschermde Getuige A', $match['ruleName']);
		$this->assertTrue($match['highConfidence']);

	}//end testProhibitionMatchIsPopulatedWhenRuleMatches()

	/**
	 * highConfidence is true when highestConfidence >= threshold (inclusive at boundary).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
	 */
	public function testHighConfidenceTrueAtThresholdBoundary(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueFloat')->willReturn(0.85);

		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(
			[
				'ruleId' => 'R-boundary',
				'ruleName' => 'Boundary Rule',
			]
		);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		// confidence exactly at threshold → highConfidence = true.
		$service = $this->buildServiceWithEntities(
			entities: [['entity_type' => 'PERSON', 'entity_value' => 'Entity', 'confidence' => 0.85]],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertTrue($result[0]['prohibitionMatch']['highConfidence']);

	}//end testHighConfidenceTrueAtThresholdBoundary()

	/**
	 * The highest reading across the files of a batch decides high-confidence.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-highest-confidence-reading-is-used-across-the-batch
	 */
	public function testTheHighestConfidenceAcrossTheFilesDecidesHighConfidence(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueFloat')->willReturn(0.85);

		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(['ruleId' => 'R-X', 'ruleName' => 'Beschermde Getuige A']);
		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		$mapper = $this->getMockBuilder(\stdClass::class)->addMethods(['findEntitiesForFile'])->getMock();
		$mapper->method('findEntitiesForFile')->willReturnOnConsecutiveCalls(
			[['entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen', 'confidence' => 0.78]],
			[['entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen', 'confidence' => 0.91]],
			[['entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen', 'confidence' => 0.62]]
		);
		$this->container->method('get')->willReturn($mapper);
		$service = new EntityConsolidationService(
			openRegister: new OpenRegisterAccess(apps: $this->appManager, container: $this->container),
			logger: $this->logger,
			wooProfile: $this->wooProfile,
			policyMatch: $policyMatch,
			basesResolver: $basesResolver,
			appConfig: $this->appConfig
		);

		$batch = [
			'status' => 'review',
			'files'  => [
				['fileId' => 1, 'status' => 'extracted'],
				['fileId' => 2, 'status' => 'extracted'],
				['fileId' => 3, 'status' => 'extracted'],
			],
		];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertCount(expectedCount: 1, haystack: $result);
		$this->assertSame(expected: 3, actual: $result[0]['fileCount']);
		$this->assertEqualsWithDelta(expected: 0.91, actual: $result[0]['highestConfidence'], delta: 0.0001);
		$this->assertTrue($result[0]['prohibitionMatch']['highConfidence']);

	}//end testTheHighestConfidenceAcrossTheFilesDecidesHighConfidence()

	/**
	 * The threshold is read under the key the spec and the review screen use:
	 * at 0.95 there, a 0.90 match is no longer high-confidence.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md
	 */
	public function testTheThresholdIsReadUnderTheSpecifiedKey(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueFloat')->willReturnCallback(
			static fn (string $app, string $key, float $default = 0.0): float => ($app === 'filinq' && $key === 'filinq.prohibition.high_confidence_threshold') ? 0.95 : $default
		);

		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(['ruleId' => 'R-key', 'ruleName' => 'Key Rule']);
		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		$service = $this->buildServiceWithEntities(
			entities: [['entity_type' => 'PERSON', 'entity_value' => 'Entity', 'confidence' => 0.90]],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$result = $service->consolidateEntities(batch: ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]]);

		$this->assertFalse($result[0]['prohibitionMatch']['highConfidence']);

	}//end testTheThresholdIsReadUnderTheSpecifiedKey()

	/**
	 * highConfidence is false when highestConfidence < threshold.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
	 */
	public function testHighConfidenceFalseBelowThreshold(): void {
		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(
			[
				'ruleId' => 'R-Y',
				'ruleName' => 'Low Confidence Rule',
			]
		);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		// confidence below threshold → highConfidence = false.
		$service = $this->buildServiceWithEntities(
			entities: [['entity_type' => 'PERSON', 'entity_value' => 'Entity', 'confidence' => 0.7]],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertFalse($result[0]['prohibitionMatch']['highConfidence']);

	}//end testHighConfidenceFalseBelowThreshold()

	/**
	 * suggestedBases from the resolver is attached to every entity.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-dossier-bound-files-inherit-the-dossiers-bases
	 */
	public function testSuggestedBasesAttachedToEachEntity(): void {
		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(null);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn(['uuid-base-a', 'uuid-base-b']);

		$service = $this->buildServiceWithEntities(
			entities: [
				['entity_type' => 'PERSON', 'entity_value' => 'Jan', 'confidence' => 0.9],
				['entity_type' => 'PERSON', 'entity_value' => 'Marie', 'confidence' => 0.8],
			],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertCount(2, $result);
		foreach ($result as $entity) {
			$this->assertSame(['uuid-base-a', 'uuid-base-b'], $entity['suggestedBases']);
		}

	}//end testSuggestedBasesAttachedToEachEntity()

	/**
	 * Files outside any dossier have no bases to suggest: every entity carries an empty list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-files-not-in-a-dossier-yield-empty-suggestedbases
	 */
	public function testFilesOutsideADossierYieldEmptySuggestedBases(): void {
		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(null);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		$service = $this->buildServiceWithEntities(
			entities: [
				['entity_type' => 'PERSON', 'entity_value' => 'Jan', 'confidence' => 0.9],
				['entity_type' => 'EMAIL', 'entity_value' => 'jan@example.org', 'confidence' => 0.8],
			],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$this->assertCount(2, $result);
		foreach ($result as $entity) {
			$this->assertArrayHasKey('suggestedBases', $entity);
			$this->assertSame([], $entity['suggestedBases']);
		}

	}//end testFilesOutsideADossierYieldEmptySuggestedBases()

	/**
	 * Backward-compatibility: pre-change fields (type, value, highestConfidence,
	 * fileCount, included) remain present in the response unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-entity-review-prohibition-hints/tasks.md#task-6
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-pre-change-client-continues-to-work
	 * @spec openspec/specs/anonymization-entity-review/spec.md#scenario-a-pre-change-client-keeps-working
	 */
	public function testPreChangeFieldsRemainIntact(): void {
		$policyMatch = $this->createMock(PolicyMatchService::class);
		$policyMatch->method('matchProhibitionHint')->willReturn(null);

		$basesResolver = $this->createMock(BasesResolverService::class);
		$basesResolver->method('resolveBasesForBatch')->willReturn([]);

		$service = $this->buildServiceWithEntities(
			entities: [['entity_type' => 'PERSON', 'entity_value' => 'Alice', 'confidence' => 0.75]],
			policyMatch: $policyMatch,
			basesResolver: $basesResolver
		);

		$batch = ['status' => 'review', 'files' => [['fileId' => 1, 'status' => 'extracted']]];
		$result = $service->consolidateEntities(batch: $batch);

		$entity = $result[0];
		$this->assertSame('PERSON', $entity['type']);
		$this->assertSame('Alice', $entity['value']);
		$this->assertSame(0.75, $entity['highestConfidence']);
		$this->assertSame(1, $entity['fileCount']);
		$this->assertArrayHasKey('included', $entity);
		// New fields are present too (strict superset).
		$this->assertArrayHasKey('prohibitionMatch', $entity);
		$this->assertArrayHasKey('suggestedBases', $entity);

	}//end testPreChangeFieldsRemainIntact()
}//end class
