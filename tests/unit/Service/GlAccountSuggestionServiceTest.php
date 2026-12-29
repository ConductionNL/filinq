<?php

/**
 * Unit tests for GlAccountSuggestionService
 *
 * Covers the history path (REQ-GLS-02), the cold-start keyword path
 * (REQ-GLS-03), the honest-empty path, the correction-feedback booking
 * recorder (REQ-GLS-05), and the AI re-rank graceful-degradation +
 * candidate-set-only guarantee (REQ-GLS-04).
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-13-ai-gl-account-suggestion/specs/ai-gl-account-suggestion/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Event\GlAccountSuggestedEvent;
use OCA\Filinq\Service\GlAccountSuggestionService;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\Suggestion\CategoryKeywordMapper;
use OCA\Filinq\Service\Suggestion\HistoryRanker;
use OCA\Filinq\Service\Suggestion\SupplierIdentityResolver;
use OCA\Filinq\Service\Support\SuggestionSignals;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager as TaskProcessingIManager;
use OCP\TaskProcessing\Task as TaskProcessingTask;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Tests for GlAccountSuggestionService.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class GlAccountSuggestionServiceTest extends TestCase {

	private GlAccountSuggestionService $service;

	private ObjectService|MockObject $objectService;

	private IAppConfig|MockObject $config;

	private IEventDispatcher|MockObject $eventDispatcher;

	private ContainerInterface|MockObject $container;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectService = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->disableOriginalClone()
			->disableArgumentCloning()
			->disallowMockingUnknownTypes()
			->onlyMethods(['saveObject', 'find', 'searchObjects'])
			->getMock();

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getObjectService')->willReturn($this->objectService);
		// Bindings resolve through SettingsService and FAIL CLOSED when unset,
		// instead of silently querying register ''. An unstubbed mock returns
		// null — which is exactly what the guard exists to catch — so the
		// configured path has to be stated for these tests to exercise it.
		$settingsService->method('resolveFinancialExtractionBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'financialExtraction']);
		$settingsService->method('resolveGlAccountBookingBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountBooking']);
		$settingsService->method('resolveGlAccountMappingRuleBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountMappingRule']);

		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				$map = [
					'financialExtraction_register' => 'document',
					'financialExtraction_schema' => 'financialExtraction',
					'glAccountBooking_register' => 'document',
					'glAccountBooking_schema' => 'glAccountBooking',
					'glAccountMappingRule_register' => 'document',
					'glAccountMappingRule_schema' => 'glAccountMappingRule',
				];
				return $map[$key] ?? $default;
			}
		);

		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willThrowException(new Exception('service not found'));
		$logger = $this->createMock(LoggerInterface::class);

		$this->service = new GlAccountSuggestionService(
			// A REAL resolver over the stubbed SettingsService, not a mock: it
			// is the piece that turns an unset binding into
			// RegisterNotConfiguredException, so mocking it away would remove
			// the behaviour these tests are meant to run through.
			registerResolver: new OpenRegisterResolver(settingsService: $settingsService),
			signals: new SuggestionSignals(identity: new SupplierIdentityResolver(), history: new HistoryRanker(), keywords: new CategoryKeywordMapper()),
			settingsService: $settingsService,
			eventDispatcher: $this->eventDispatcher,
			container: $this->container,
			logger: $logger,
		);

	}//end setUp()

	/**
	 * A resolvable supplier identity with matching booking history yields a
	 * history-ranked suggestion, and dispatches the sibling event.
	 *
	 * @return void
	 */
	public function testSuggestReturnsHistoryRankedResult(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierKvk' => '12345678', 'supplierName' => 'Hostbaar B.V.'],
		]);

		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => 'Kantoorkosten', 'bookedAt' => '2024-01-01T00:00:00+00:00'],
			['accountCode' => '4300', 'accountLabel' => 'Kantoorkosten', 'bookedAt' => '2024-02-01T00:00:00+00:00'],
		]);

		$dispatched = [];
		$this->eventDispatcher->expects($this->once())->method('dispatchTyped')
			->willReturnCallback(static function (object $event) use (&$dispatched): void {
				$dispatched[] = $event;
			});

		$result = $this->service->suggest(
			extractionId: 'extraction-1',
			candidateAccounts: [],
			sourceApp: 'shillinq',
			requestedBy: 'annemarie'
		);

		$this->assertSame('12345678', $result['supplierIdentity']);
		$this->assertSame('kvk', $result['identityType']);
		$this->assertSame('history', $result['source']);
		$this->assertSame('4300', $result['suggestedAccounts'][0]['code']);
		$this->assertSame('shillinq', $dispatched[0]->getSourceApp());
		$this->assertSame('annemarie', $dispatched[0]->getRequestedBy());

	}//end testSuggestReturnsHistoryRankedResult()

	/**
	 * No booking history but a matching keyword rule yields a cold-start
	 * suggestion.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-keyword-rule-matches-on-cold-start
	 */
	public function testSuggestFallsBackToKeywordRuleOnColdStart(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierName' => 'Lunchroom De Hoek'],
		]);

		$this->objectService->method('searchObjects')->willReturnCallback(
			function (array $query) {
				if (($query['@self']['schema'] ?? '') === 'glAccountMappingRule') {
					return [
						['keywords' => ['lunch'], 'accountCode' => '4400', 'accountLabel' => 'Representatiekosten', 'priority' => 0, 'enabled' => true],
					];
				}

				return [];
			}
		);

		$result = $this->service->suggest(
			extractionId: 'extraction-2',
			candidateAccounts: [],
			sourceApp: 'shillinq',
			requestedBy: 'annemarie'
		);

		$this->assertSame('keyword-rule', $result['source']);
		$this->assertSame('4400', $result['suggestedAccounts'][0]['code']);

	}//end testSuggestFallsBackToKeywordRuleOnColdStart()

	/**
	 * No history and no rule match returns an honest empty result, never a
	 * guess.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-no-history-and-no-rule-match-returns-an-honest-empty-result
	 */
	public function testSuggestReturnsHonestEmptyResultWhenNothingMatches(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierName' => 'Onbekende Leverancier'],
		]);
		$this->objectService->method('searchObjects')->willReturn([]);

		$result = $this->service->suggest(
			extractionId: 'extraction-3',
			candidateAccounts: [],
			sourceApp: 'shillinq',
			requestedBy: 'annemarie'
		);

		$this->assertSame('none', $result['source']);
		$this->assertSame([], $result['suggestedAccounts']);

	}//end testSuggestReturnsHonestEmptyResultWhenNothingMatches()

	/**
	 * An unresolvable supplier identity (no KvK/IBAN/name) yields a `none`
	 * result without querying booking history.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-no-resolvable-identity
	 */
	public function testSuggestWithUnresolvableIdentityReturnsNone(): void {
		$this->objectService->method('find')->willReturn(['fields' => []]);
		$this->objectService->expects($this->never())->method('searchObjects');

		$result = $this->service->suggest(
			extractionId: 'extraction-4',
			candidateAccounts: [],
			sourceApp: 'shillinq',
			requestedBy: 'annemarie'
		);

		$this->assertNull($result['supplierIdentity']);
		$this->assertSame('none', $result['source']);

	}//end testSuggestWithUnresolvableIdentityReturnsNone()

	/**
	 * An unknown extraction id raises a 404-coded exception.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-suggestion-for-an-unknown-extraction-id
	 */
	public function testSuggestThrows404ForUnknownExtraction(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(404);

		$this->service->suggest(extractionId: 'missing', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

	}//end testSuggestThrows404ForUnknownExtraction()

	/**
	 * A consumer-supplied candidateAccounts allow-list constrains the ranked
	 * result even when other codes have history.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-consumer-supplied-candidate-set-constrains-ranking
	 */
	public function testSuggestHonoursCandidateAccountsConstraint(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierKvk' => '12345678'],
		]);
		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => null, 'bookedAt' => '2024-01-01T00:00:00+00:00'],
			['accountCode' => '9999', 'accountLabel' => null, 'bookedAt' => '2024-02-01T00:00:00+00:00'],
		]);

		$result = $this->service->suggest(
			extractionId: 'extraction-5',
			candidateAccounts: [['code' => '4300']],
			sourceApp: 'shillinq',
			requestedBy: 'annemarie'
		);

		$this->assertCount(1, $result['suggestedAccounts']);
		$this->assertSame('4300', $result['suggestedAccounts'][0]['code']);

	}//end testSuggestHonoursCandidateAccountsConstraint()

	/**
	 * recordBooking() persists a `glAccountBooking` row when the extraction
	 * has a resolvable supplier identity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-correction-with-a-gl-account-feeds-history
	 */
	public function testRecordBookingPersistsHistoryRow(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierKvk' => '12345678'],
			'sourceApp' => 'shillinq',
		]);

		$this->objectService->expects($this->once())
			->method('saveObject')
			->with(...LegacyObjectArgs::with(method: 'saveObject', expected: [
					'object' => $this->callback(function (array $object): bool {
					return $object['supplierIdentity'] === '12345678'
						&& $object['identityType'] === 'kvk'
						&& $object['accountCode'] === '4300'
						&& $object['source'] === 'correction';
				}),
					'register' => 'filinq',
					'schema' => 'glAccountBooking',
				]));

		$this->service->recordBooking(
			extractionId: 'extraction-1',
			accountCode: '4300',
			accountLabel: 'Kantoorkosten',
			correctedBy: 'annemarie'
		);

	}//end testRecordBookingPersistsHistoryRow()

	/**
	 * recordBooking() is a no-op (no exception, no save) when the extraction
	 * has no resolvable supplier identity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-correction-with-an-unresolvable-supplier-identity-does-not-crash
	 */
	public function testRecordBookingNoOpWithoutResolvableIdentity(): void {
		$this->objectService->method('find')->willReturn(['fields' => []]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->service->recordBooking(
			extractionId: 'extraction-1',
			accountCode: '4300',
			accountLabel: null,
			correctedBy: 'annemarie'
		);

	}//end testRecordBookingNoOpWithoutResolvableIdentity()

	/**
	 * recordBooking() is a no-op when the extraction id does not resolve to
	 * an object at all.
	 *
	 * @return void
	 */
	public function testRecordBookingNoOpForUnknownExtraction(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->service->recordBooking(
			extractionId: 'missing',
			accountCode: '4300',
			accountLabel: null,
			correctedBy: 'annemarie'
		);

	}//end testRecordBookingNoOpForUnknownExtraction()

	/**
	 * No AI provider available: the deterministic (history) ranking is
	 * returned unchanged, no error (REQ-GLS-04 graceful degradation).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-no-ai-provider
	 */
	public function testSuggestWithNoAiProviderReturnsDeterministicResultUnchanged(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierKvk' => '12345678'],
		]);
		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => null, 'bookedAt' => '2024-01-01T00:00:00+00:00'],
		]);

		$result = $this->service->suggest(
			extractionId: 'extraction-1',
			candidateAccounts: [],
			sourceApp: 'shillinq',
			requestedBy: 'annemarie'
		);

		$this->assertSame('4300', $result['suggestedAccounts'][0]['code']);
		$this->assertSame(1.0, $result['suggestedAccounts'][0]['confidence']);

	}//end testSuggestWithNoAiProviderReturnsDeterministicResultUnchanged()

	/**
	 * An available AI provider may reorder the deterministic candidates but
	 * cannot introduce a code outside the candidate set (REQ-GLS-04).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-ai-re-ranks-within-the-existing-candidate-set
	 */
	public function testAiReRankNeverIntroducesCodeOutsideCandidateSet(): void {
		$manager = $this->createMock(TaskProcessingIManager::class);
		$manager->method('runTask')->willReturnCallback(function (TaskProcessingTask $task) {
			$task->setStatus(TaskProcessingTask::STATUS_SUCCESSFUL);
			// The AI hallucinates a code ("9999") absent from the candidate set.
			$task->setOutput(['output' => json_encode(['order' => ['4200', '9999', '4300']])]);
			return $task;
		});

		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $class) use ($manager) {
				if ($class === 'OCP\\TaskProcessing\\IManager') {
					return $manager;
				}

				throw new Exception('unexpected service: ' . $class);
			}
		);

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getObjectService')->willReturn($this->objectService);
		// Bindings resolve through SettingsService and FAIL CLOSED when unset,
		// instead of silently querying register ''. An unstubbed mock returns
		// null — which is exactly what the guard exists to catch — so the
		// configured path has to be stated for these tests to exercise it.
		$settingsService->method('resolveFinancialExtractionBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'financialExtraction']);
		$settingsService->method('resolveGlAccountBookingBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountBooking']);
		$settingsService->method('resolveGlAccountMappingRuleBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountMappingRule']);

		$service = new GlAccountSuggestionService(
			// A REAL resolver over the stubbed SettingsService, not a mock: it
			// is the piece that turns an unset binding into
			// RegisterNotConfiguredException, so mocking it away would remove
			// the behaviour these tests are meant to run through.
			registerResolver: new OpenRegisterResolver(settingsService: $settingsService),
			signals: new SuggestionSignals(identity: new SupplierIdentityResolver(), history: new HistoryRanker(), keywords: new CategoryKeywordMapper()),
			settingsService: $settingsService,
			eventDispatcher: $this->eventDispatcher,
			container: $this->container,
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierKvk' => '12345678'],
		]);
		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => null, 'bookedAt' => '2024-01-01T00:00:00+00:00'],
			['accountCode' => '4300', 'accountLabel' => null, 'bookedAt' => '2024-02-01T00:00:00+00:00'],
			['accountCode' => '4200', 'accountLabel' => null, 'bookedAt' => '2024-03-01T00:00:00+00:00'],
		]);

		$result = $service->suggest(extractionId: 'extraction-1', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$codes = array_column($result['suggestedAccounts'], 'code');
		$this->assertNotContains('9999', $codes);
		// AI reordered 4200 ahead of 4300 (both were valid candidates).
		$this->assertSame('4200', $codes[0]);
		$this->assertSame('4300', $codes[1]);
		$this->assertCount(2, $codes);

	}//end testAiReRankNeverIntroducesCodeOutsideCandidateSet()

	/**
	 * The AI re-rank step is never invoked when the deterministic candidate
	 * set is empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-ai-step-never-runs-on-an-empty-candidate-set
	 */
	public function testAiReRankNeverRunsOnEmptyCandidateSet(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->expects($this->never())->method('get');

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getObjectService')->willReturn($this->objectService);
		// Bindings resolve through SettingsService and FAIL CLOSED when unset,
		// instead of silently querying register ''. An unstubbed mock returns
		// null — which is exactly what the guard exists to catch — so the
		// configured path has to be stated for these tests to exercise it.
		$settingsService->method('resolveFinancialExtractionBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'financialExtraction']);
		$settingsService->method('resolveGlAccountBookingBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountBooking']);
		$settingsService->method('resolveGlAccountMappingRuleBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountMappingRule']);

		$service = new GlAccountSuggestionService(
			// A REAL resolver over the stubbed SettingsService, not a mock: it
			// is the piece that turns an unset binding into
			// RegisterNotConfiguredException, so mocking it away would remove
			// the behaviour these tests are meant to run through.
			registerResolver: new OpenRegisterResolver(settingsService: $settingsService),
			signals: new SuggestionSignals(identity: new SupplierIdentityResolver(), history: new HistoryRanker(), keywords: new CategoryKeywordMapper()),
			settingsService: $settingsService,
			eventDispatcher: $this->eventDispatcher,
			container: $this->container,
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierName' => 'Onbekende Leverancier'],
		]);
		$this->objectService->method('searchObjects')->willReturn([]);

		$result = $service->suggest(extractionId: 'extraction-1', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertSame([], $result['suggestedAccounts']);

	}//end testAiReRankNeverRunsOnEmptyCandidateSet()

	/**
	 * The service over a container that answers `$services` by interface name.
	 *
	 * @param array<string, object> $services The services the container holds.
	 * @param LoggerInterface|null  $logger   The logger, or a silent double.
	 *
	 * @return GlAccountSuggestionService
	 */
	private function serviceWith(array $services, ?LoggerInterface $logger = null): GlAccountSuggestionService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === true) {
					return $services[$id];
				}

				throw new Exception('unexpected service: ' . $id);
			}
		);
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getObjectService')->willReturn($this->objectService);
		$settingsService->method('resolveFinancialExtractionBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'financialExtraction']);
		$settingsService->method('resolveGlAccountBookingBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountBooking']);
		$settingsService->method('resolveGlAccountMappingRuleBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'glAccountMappingRule']);

		return new GlAccountSuggestionService(
			registerResolver: new OpenRegisterResolver(settingsService: $settingsService),
			signals: new SuggestionSignals(identity: new SupplierIdentityResolver(), history: new HistoryRanker(), keywords: new CategoryKeywordMapper()),
			settingsService: $settingsService,
			eventDispatcher: $this->eventDispatcher,
			container: $container,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);

	}//end serviceWith()

	/**
	 * Booking history with three codes, the first two labelled.
	 *
	 * @return void
	 */
	private function historyOfThreeCodes(): void {
		$this->objectService->method('find')->willReturn(['fields' => ['supplierKvk' => '12345678', 'supplierName' => 'Hostbaar']]);
		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => 'Kantoor', 'bookedAt' => '2024-01-01T00:00:00+00:00'],
			['accountCode' => '4300', 'accountLabel' => 'Kantoor', 'bookedAt' => '2024-02-01T00:00:00+00:00'],
			['accountCode' => '4300', 'accountLabel' => 'Kantoor', 'bookedAt' => '2024-02-02T00:00:00+00:00'],
			['accountCode' => '4200', 'accountLabel' => 'Reis', 'bookedAt' => '2024-03-01T00:00:00+00:00'],
			['accountCode' => '4200', 'accountLabel' => 'Reis', 'bookedAt' => '2024-03-02T00:00:00+00:00'],
			['accountCode' => '4100', 'accountLabel' => null, 'bookedAt' => '2024-04-01T00:00:00+00:00'],
		]);

	}//end historyOfThreeCodes()

	/**
	 * The older TextProcessing manager re-ranks too; codes the model omits are
	 * appended in their deterministic order, and the prompt names the labels.
	 *
	 * @return void
	 */
	public function testTextProcessingReRankKeepsOmittedCodes(): void {
		$prompts = [];
		$manager = $this->createMock(\OCP\TextProcessing\IManager::class);
		$manager->expects($this->once())->method('runTask')->willReturnCallback(
			static function (\OCP\TextProcessing\Task $task) use (&$prompts): string {
				$prompts[] = $task->jsonSerialize()['input'];
				return "```json\n{\"order\": [\"4100\"]}\n```";
			}
		);
		$this->historyOfThreeCodes();

		$result = $this->serviceWith(services: ['OCP\\TextProcessing\\IManager' => $manager])
			->suggest(extractionId: 'e-1', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertSame(['4100', '4300', '4200'], array_column($result['suggestedAccounts'], 'code'));
		$this->assertStringContainsString('4300 (Kantoor), 4200 (Reis), 4100', $prompts[0]);
		$this->assertStringContainsString('supplier "Hostbaar"', $prompts[0]);

	}//end testTextProcessingReRankKeepsOmittedCodes()

	/**
	 * An answer without an order list leaves the deterministic ranking.
	 *
	 * @return void
	 */
	public function testAnUnusableAiAnswerKeepsTheDeterministicOrder(): void {
		$manager = $this->createMock(\OCP\TextProcessing\IManager::class);
		$manager->method('runTask')->willReturn('{"best": "4100"}');
		$this->historyOfThreeCodes();

		$result = $this->serviceWith(services: ['OCP\\TextProcessing\\IManager' => $manager])
			->suggest(extractionId: 'e-1', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertSame(['4300', '4200', '4100'], array_column($result['suggestedAccounts'], 'code'));

	}//end testAnUnusableAiAnswerKeepsTheDeterministicOrder()

	/**
	 * A failing AI call is logged and leaves the deterministic ranking.
	 *
	 * @return void
	 */
	public function testAFailingAiCallKeepsTheDeterministicOrder(): void {
		$manager = $this->createMock(\OCP\TextProcessing\IManager::class);
		$manager->method('runTask')->willThrowException(new RuntimeException('model offline'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Filinq: GL-account AI re-rank failed, returning deterministic result: model offline');
		$this->historyOfThreeCodes();

		$result = $this->serviceWith(services: ['OCP\\TextProcessing\\IManager' => $manager], logger: $logger)
			->suggest(extractionId: 'e-1', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertSame(['4300', '4200', '4100'], array_column($result['suggestedAccounts'], 'code'));

	}//end testAFailingAiCallKeepsTheDeterministicOrder()

	/**
	 * A failing event dispatch is logged and the result is still returned; an
	 * entity extraction is read through jsonSerialize().
	 *
	 * @return void
	 */
	public function testAFailingDispatchStillReturnsTheResult(): void {
		$this->objectService->method('find')->willReturn(
			new class implements \JsonSerializable {
				/**
				 * The serialised extraction.
				 *
				 * @return array<string, mixed>
				 */
				public function jsonSerialize(): array {
					return ['fields' => ['supplierKvk' => '12345678']];
				}
			}
		);
		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => null, 'bookedAt' => '2024-01-01T00:00:00+00:00'],
		]);
		$this->eventDispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('bus down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Filinq: GL-account suggestion computed but event dispatch failed: bus down');

		$result = $this->serviceWith(services: [], logger: $logger)
			->suggest(extractionId: 'e-1', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertSame('12345678', $result['supplierIdentity']);
		$this->assertSame('4300', $result['suggestedAccounts'][0]['code']);

	}//end testAFailingDispatchStillReturnsTheResult()
	/**
	 * The sibling gl-account.suggested event carries every response field plus
	 * sourceApp and requestedBy, and is a GlAccountSuggestedEvent, never the
	 * extraction.completed event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-sibling-event-carries-the-suggestion-payload
	 */
	public function testTheSuggestedEventCarriesTheWholeResponse(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierKvk' => '12345678'],
		]);
		$this->objectService->method('searchObjects')->willReturn([
			['accountCode' => '4300', 'accountLabel' => 'Kantoorkosten', 'bookedAt' => '2024-01-01T00:00:00+00:00'],
			['accountCode' => '4300', 'accountLabel' => 'Kantoorkosten', 'bookedAt' => '2024-02-01T00:00:00+00:00'],
			['accountCode' => '4200', 'accountLabel' => null, 'bookedAt' => '2024-03-01T00:00:00+00:00'],
		]);

		$dispatched = [];
		$this->eventDispatcher->expects($this->once())->method('dispatchTyped')
			->willReturnCallback(static function (object $event) use (&$dispatched): void {
				$dispatched[] = $event;
			});

		$result = $this->service->suggest(extractionId: 'extraction-9', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertInstanceOf(GlAccountSuggestedEvent::class, $dispatched[0]);
		$this->assertSame(
			expected: $result + ['sourceApp' => 'shillinq', 'requestedBy' => 'annemarie'],
			actual: $dispatched[0]->toPayload()
		);
		$this->assertSame(expected: 'extraction-9', actual: $result['extractionId']);
		$this->assertSame(expected: ['4300', '4200'], actual: array_column($result['suggestedAccounts'], 'code'));

	}//end testTheSuggestedEventCarriesTheWholeResponse()

	/**
	 * An account code that matches no chart-of-accounts format is recorded
	 * exactly as given: filinq does not validate codes against a built-in chart.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-unrecognised-looking-account-code-is-still-counted
	 */
	public function testAnOpaqueAccountCodeIsRecordedExactlyAsGiven(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierIban' => 'NL91ABNA0417164300'],
		]);

		$saved = [];
		$this->objectService->expects($this->once())->method('saveObject')
			->willReturnCallback(static function (...$args) use (&$saved): array {
				$saved = $args;
				return [];
			});

		$this->service->recordBooking(extractionId: 'extraction-1', accountCode: 'CUSTOM-XYZ-001', accountLabel: 'Eigen code', correctedBy: 'annemarie');

		$object = ($saved['object'] ?? $saved[0]);
		$this->assertSame(expected: 'CUSTOM-XYZ-001', actual: $object['accountCode']);
		$this->assertSame(expected: 'Eigen code', actual: $object['accountLabel']);
		$this->assertSame(expected: 'NL91ABNA0417164300', actual: $object['supplierIdentity']);
		$this->assertSame(expected: 'iban', actual: $object['identityType']);

	}//end testAnOpaqueAccountCodeIsRecordedExactlyAsGiven()

	/**
	 * With zero mapping rules and no history the cold-start step has nothing to
	 * match and the answer is an honest empty list, without asking an AI.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-no-built-in-mapping-rules-ship-with-the-app
	 */
	public function testZeroMappingRulesFallThroughToAnEmptyResult(): void {
		$this->objectService->method('find')->willReturn([
			'fields' => ['supplierName' => 'Lunchroom De Hoek'],
		]);
		$queried = [];
		$this->objectService->method('searchObjects')->willReturnCallback(
			static function (array $query) use (&$queried): array {
				$queried[] = ($query['@self']['schema'] ?? '');
				return [];
			}
		);

		$result = $this->service->suggest(extractionId: 'extraction-10', candidateAccounts: [], sourceApp: 'shillinq', requestedBy: 'annemarie');

		$this->assertContains(needle: 'glAccountMappingRule', haystack: $queried);
		$this->assertSame(expected: [], actual: $result['suggestedAccounts']);
		$this->assertSame(expected: 'none', actual: $result['source']);

	}//end testZeroMappingRulesFallThroughToAnEmptyResult()
}//end class
