<?php

/**
 * Registry enrichment: unreadable entities, odd provider answers and odd container entries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTime;
use OCA\Filinq\Service\DetectedEntityRow;
use OCA\Filinq\Service\FileEntityStatsService;
use OCA\Filinq\Service\Intake\RegistryAnswer;
use OCA\Filinq\Service\IntakeDefaultRuleService;
use OCA\Filinq\Service\RegistryEnrichmentService;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(RegistryEnrichmentService::class)]
#[UsesClass(RegistryAnswer::class)]
#[UsesClass(DetectedEntityRow::class)]
class RegistryEnrichmentServiceEdgeTest extends TestCase {

	/**
	 * A BSN that passes the elfproef.
	 *
	 * @var string
	 */
	private const BSN = '111222333';

	/**
	 * The service over a stats double, container entries and a logger.
	 *
	 * @param FileEntityStatsService $stats   Where the detected entities come from.
	 * @param array<string, mixed>   $classes What the container answers per class; a Throwable is thrown.
	 * @param LoggerInterface|null   $logger  The logger.
	 *
	 * @return RegistryEnrichmentService The service under test.
	 */
	private function service(FileEntityStatsService $stats, array $classes = [], ?LoggerInterface $logger = null): RegistryEnrichmentService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($classes): mixed {
				if (array_key_exists($id, $classes) === false) {
					throw new RuntimeException('no ' . $id);
				}

				return $classes[$id];
			}
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$rules = $this->createMock(IntakeDefaultRuleService::class);
		$rules->method('findRule')->willReturn(['brpPurpose' => ' Bezwaar ']);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('1');
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-09-19T10:06:00+00:00'));

		return new RegistryEnrichmentService(
			$container,
			$apps,
			$stats,
			$rules,
			$config,
			$clock,
			($logger ?? $this->createMock(LoggerInterface::class))
		);

	}//end service()

	/**
	 * A stats double whose mapper finds these rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The detected entity rows.
	 *
	 * @return FileEntityStatsService The double.
	 */
	private function statsFinding(array $rows): FileEntityStatsService {
		$mapper = $this->createMock(EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willReturn($rows);
		$stats = $this->createMock(FileEntityStatsService::class);
		$stats->method('tryGetEntityRelationMapper')->willReturn($mapper);

		return $stats;

	}//end statsFinding()

	/**
	 * A provider double whose lookup answers the given value.
	 *
	 * @param mixed $answer The answer.
	 *
	 * @return object The double, answering both lookups.
	 */
	private function provider(mixed $answer): object {
		return new class ($answer) {
			/**
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * @param string $number The number.
			 *
			 * @return mixed
			 */
			public function lookupByKvkNumber(string $number): mixed {
				return $this->answer;
			}

			/**
			 * @param string $bsn The BSN.
			 *
			 * @return mixed
			 */
			public function lookupByBsn(string $bsn): mixed {
				return $this->answer;
			}
		};

	}//end provider()

	/**
	 * A format double that accepts every BSN.
	 *
	 * @return object The double.
	 */
	private function anyBsn(): object {
		return new class () {
			/**
			 * @param mixed $data The value.
			 *
			 * @return bool
			 */
			public function validate(mixed $data): bool {
				return true;
			}
		};

	}//end anyBsn()

	/**
	 * No entity mapper (OpenRegister without entity detection) means no identifiers.
	 *
	 * @return void
	 */
	public function testNoMapperNoIdentifiers(): void {
		$stats = $this->createMock(FileEntityStatsService::class);
		$stats->expects($this->once())->method('tryGetEntityRelationMapper')->willReturn(null);

		$this->assertSame(['kvk' => [], 'bsn' => []], $this->service(stats: $stats)->identifiersOf(fileId: 7));

	}//end testNoMapperNoIdentifiers()

	/**
	 * A failing entity read is logged and answers no identifiers.
	 *
	 * @return void
	 */
	public function testAFailingEntityReadIsLogged(): void {
		$mapper = $this->createMock(EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willThrowException(new RuntimeException('table missing'));
		$stats = $this->createMock(FileEntityStatsService::class);
		$stats->method('tryGetEntityRelationMapper')->willReturn($mapper);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not read the entities'),
			$this->callback(static fn (array $context): bool => $context['fileId'] === 7 && $context['error'] === 'table missing')
		);

		$this->assertSame(['kvk' => [], 'bsn' => []], $this->service(stats: $stats, logger: $logger)->identifiersOf(fileId: 7));

	}//end testAFailingEntityReadIsLogged()

	/**
	 * A KvK answer that is no array, or whose first row is no array, reads as unavailable or unknown.
	 *
	 * @return void
	 */
	public function testOddKvkAnswers(): void {
		$stats = $this->statsFinding(rows: [['entity_type' => 'KVK', 'entity_value' => '12345678']]);

		$notArray = $this->service(stats: $stats, classes: [RegistryEnrichmentService::KVK_PROVIDER => $this->provider(answer: 'oops')]);
		$rowNotArray = $this->service(stats: $stats, classes: [RegistryEnrichmentService::KVK_PROVIDER => $this->provider(answer: ['results' => ['x']])]);
		$notObject = $this->service(stats: $stats, classes: [RegistryEnrichmentService::KVK_PROVIDER => 'not an object']);

		$this->assertSame(['registrySuggestion' => [], 'registryLookupNote' => RegistryEnrichmentService::NOTE_KVK_UNAVAILABLE], $notArray->enrich(document: ['file' => 7]));
		$this->assertSame(['registrySuggestion' => [], 'registryLookupNote' => RegistryEnrichmentService::NOTE_KVK_UNKNOWN], $rowNotArray->enrich(document: ['file' => 7]));
		$this->assertSame(['registrySuggestion' => [], 'registryLookupNote' => RegistryEnrichmentService::NOTE_KVK_NOT_CONFIGURED], $notObject->enrich(document: ['file' => 7]));

	}//end testOddKvkAnswers()

	/**
	 * A BRP answer that is no array, degraded, or empty leaves no suggestion and the fitting note.
	 *
	 * @return void
	 */
	public function testOddBrpAnswers(): void {
		$stats = $this->statsFinding(rows: [['entity_type' => 'BSN', 'entity_value' => self::BSN]]);
		$cases = [
			['answer' => 'oops', 'note' => RegistryEnrichmentService::NOTE_BRP_UNAVAILABLE],
			['answer' => ['unavailable' => true, 'cause' => 'openconnector-source-missing'], 'note' => RegistryEnrichmentService::NOTE_BRP_NOT_CONFIGURED],
			['answer' => ['unavailable' => true, 'cause' => 'timeout'], 'note' => RegistryEnrichmentService::NOTE_BRP_UNAVAILABLE],
			['answer' => ['results' => []], 'note' => ''],
		];
		foreach ($cases as $case) {
			$service = $this->service(
				stats: $stats,
				classes: [
					RegistryEnrichmentService::BRP_PROVIDER => $this->provider(answer: $case['answer']),
					RegistryEnrichmentService::BSN_FORMAT => $this->anyBsn(),
				]
			);

			$this->assertSame(
				['registrySuggestion' => [], 'registryLookupNote' => $case['note']],
				$service->enrich(document: ['file' => 7, 'defaultRule' => 'rule-1'])
			);
		}

	}//end testOddBrpAnswers()

	/**
	 * A found person carries the trimmed purpose and only a masked BSN.
	 *
	 * @return void
	 */
	public function testAFoundPersonCarriesThePurpose(): void {
		$stats   = $this->statsFinding(rows: [['entity_type' => 'BSN', 'entity_value' => self::BSN]]);
		$service = $this->service(
			stats: $stats,
			classes: [
				RegistryEnrichmentService::BRP_PROVIDER => $this->provider(answer: ['results' => [['naam' => ['volledigeNaam' => 'Jan']]]]),
				RegistryEnrichmentService::BSN_FORMAT => $this->anyBsn(),
			]
		);

		$suggestion = $service->enrich(document: ['file' => 7, 'defaultRule' => 'rule-1'])['registrySuggestion'][0];

		$this->assertSame('brp', $suggestion['source']);
		$this->assertSame('******333', $suggestion['identifier']);
		$this->assertSame('Bezwaar', $suggestion['purpose']);

	}//end testAFoundPersonCarriesThePurpose()
}//end class
