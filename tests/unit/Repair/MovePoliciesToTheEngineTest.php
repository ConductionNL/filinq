<?php

/**
 * filinq's term lists and Woo profile move to OpenRegister once; a rule the engine cannot hold stays and is reported.
 *
 * OpenRegister is played by an in-memory store: its object service holds the
 * redaction-policy objects, and its importer (`FilinqPolicyImporter`) copies
 * filinq's lists into it keyed by the filinq uuid, as the real one does.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Repair;

use OCA\Filinq\Repair\MovePoliciesToTheEngine;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\EngineTermSync;
use OCA\Filinq\Service\Redaction\EnginePolicyMove;
use OCA\Filinq\Service\Redaction\EngineRedactionProfile;
use OCA\Filinq\Service\WooProfileService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for MovePoliciesToTheEngine.
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class MovePoliciesToTheEngineTest extends TestCase {

	/**
	 * filinq's app config, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * OpenRegister's objects, by "schema" then uuid.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $engine = ['termRule' => [], 'redactionProfile' => []];

	/**
	 * filinq's prohibitions and consents, as OpenRegister's importer reads them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $filinq = [];

	/**
	 * The warnings and infos the step wrote.
	 *
	 * @var array<int, string>
	 */
	private array $said = [];

	/**
	 * An organisation prohibition lands in OpenRegister's always list, keyed by its filinq uuid.
	 *
	 * @return void
	 */
	public function testAnOrganisationTermIsMoved(): void {
		$this->filinq[] = [
			'@self' => ['id' => 'p-1'],
			'kind' => 'publicationProhibition',
			'primaryName' => 'Demostad Vastgoed BV',
			'entityType' => 'ORGANIZATION',
			'matchRules' => [['type' => 'exact', 'value' => 'Demostad Vastgoed BV']],
		];

		$this->step()->run(output: $this->repairOutput());

		$rules = array_values($this->engine['termRule']);
		self::assertCount(expectedCount: 1, haystack: $rules);
		self::assertSame(expected: 'always', actual: $rules[0]['list']);
		self::assertSame(expected: 'p-1', actual: $rules[0]['source']);
		self::assertSame(expected: [['type' => 'exact', 'value' => 'Demostad Vastgoed BV']], actual: $rules[0]['matchRules']);
		self::assertContains(needle: "1 rules moved to OpenRegister's always and never lists, 0 updated there.", haystack: $this->said);
	}//end testAnOrganisationTermIsMoved()

	/**
	 * A rule the engine cannot hold is not written there, stays in filinq, and is named in the output.
	 *
	 * @return void
	 */
	public function testAnInexpressibleRuleStays(): void {
		$this->filinq[] = ['@self' => ['id' => 'p-odd'], 'kind' => 'publicationProhibition', 'matchRules' => [['type' => 'regex', 'value' => '^Dem']]];
		$before = $this->filinq;

		$this->step()->run(output: $this->repairOutput());

		self::assertSame(expected: [], actual: $this->engine['termRule']);
		self::assertSame(expected: $before, actual: $this->filinq, message: 'Nothing is deleted from filinq.');
		self::assertContains(
			needle: 'Rule p-odd has no match rule OpenRegister can hold; it stays in filinq and filinq keeps applying it.',
			haystack: $this->said
		);
	}//end testAnInexpressibleRuleStays()

	/**
	 * A second run writes nothing new: no second rule, no second profile.
	 *
	 * @return void
	 */
	public function testTheRepairIsIdempotent(): void {
		$this->filinq[] = [
			'@self' => ['id' => 'c-1'],
			'kind' => 'publicationConsent',
			'scope' => 'entity',
			'entityText' => 'Gemeente Demostad',
			'matchRules' => [['type' => 'exact', 'value' => 'Gemeente Demostad']],
		];
		$step = $this->step();

		$step->run(output: $this->repairOutput());
		$afterFirst = $this->engine;
		$this->said = [];
		$step->run(output: $this->repairOutput());

		self::assertSame(expected: $afterFirst, actual: $this->engine);
		self::assertCount(expectedCount: 1, haystack: $this->engine['termRule']);
		self::assertSame(expected: 'never', actual: array_values($this->engine['termRule'])[0]['list']);
		self::assertCount(expectedCount: 1, haystack: $this->engine['redactionProfile']);
		self::assertSame(expected: [], actual: $this->said, message: 'A second run has nothing to say.');
		self::assertNotSame(expected: '', actual: $step->getName());
	}//end testTheRepairIsIdempotent()

	/**
	 * The stored Woo profile becomes an OpenRegister profile, and WooProfileService reads it from there.
	 *
	 * @return void
	 */
	public function testTheWooProfileBecomesAnEngineProfile(): void {
		$this->config['filinq_woo_entity_profiles'] = '{"anonymize":["PERSON","IBAN"],"keep":["ORGANIZATION"]}';

		$this->step()->run(output: $this->repairOutput());

		$profiles = array_values($this->engine['redactionProfile']);
		self::assertCount(expectedCount: 1, haystack: $profiles);
		self::assertSame(expected: EngineRedactionProfile::NAME, actual: $profiles[0]['name']);
		self::assertSame(expected: ['PERSON', 'IBAN'], actual: $profiles[0]['redact']);
		self::assertSame(expected: ['ORGANIZATION'], actual: $profiles[0]['keep']);
		self::assertSame(expected: array_key_first($this->engine['redactionProfile']), actual: $this->config[EngineRedactionProfile::UUID_KEY]);

		// Changed in OpenRegister: filinq follows the engine, not its own copy.
		$this->engine['redactionProfile'][$this->config[EngineRedactionProfile::UUID_KEY]]['redact'] = ['PERSON', 'IBAN', 'EMAIL'];
		$woo = new WooProfileService(appConfig: $this->appConfig(), engine: $this->engineProfile());
		self::assertTrue(condition: $woo->shouldAnonymize(entityType: 'EMAIL'));
		self::assertFalse(condition: $woo->shouldAnonymize(entityType: 'BSN'));
	}//end testTheWooProfileBecomesAnEngineProfile()

	/**
	 * Without OpenRegister's lists the step says so and leaves everything in filinq.
	 *
	 * @return void
	 */
	public function testWithoutTheEngineEverythingStays(): void {
		$locator = $this->createMock(originalClassName: OpenRegisterServiceLocator::class);
		$locator->method('get')->willThrowException(new RuntimeException('not available'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$step = new MovePoliciesToTheEngine(
			move: new EnginePolicyMove(
				terms: new EngineTermSync(locator: $locator, logger: $logger),
				profile: new EngineRedactionProfile(appConfig: $this->appConfig(), locator: $locator, logger: $logger),
				wooProfiles: new WooProfileService(appConfig: $this->appConfig())
			)
		);

		$step->run(output: $this->repairOutput());

		self::assertCount(expectedCount: 2, haystack: $this->said);
		self::assertArrayNotHasKey(key: EngineRedactionProfile::UUID_KEY, array: $this->config);
	}//end testWithoutTheEngineEverythingStays()

	/**
	 * The step, wired to the in-memory OpenRegister.
	 *
	 * @return MovePoliciesToTheEngine
	 */
	private function step(): MovePoliciesToTheEngine {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new MovePoliciesToTheEngine(
			move: new EnginePolicyMove(
				terms: new EngineTermSync(locator: $this->locator(), logger: $logger),
				profile: $this->engineProfile(),
				wooProfiles: new WooProfileService(appConfig: $this->appConfig())
			)
		);
	}//end step()

	/**
	 * The engine's Woo profile, wired to the in-memory OpenRegister.
	 *
	 * @return EngineRedactionProfile
	 */
	private function engineProfile(): EngineRedactionProfile {
		return new EngineRedactionProfile(
			appConfig: $this->appConfig(),
			locator: $this->locator(),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end engineProfile()

	/**
	 * A locator that hands out the in-memory object service and importer.
	 *
	 * @return OpenRegisterServiceLocator
	 */
	private function locator(): OpenRegisterServiceLocator {
		$test = $this;
		$importer = new class($test) {
			/**
			 * @param MovePoliciesToTheEngineTest $test The test holding both stores.
			 */
			public function __construct(private readonly MovePoliciesToTheEngineTest $test) {
			}

			/**
			 * Copy filinq's lists to term rules, keyed by the filinq uuid, as OpenRegister does.
			 *
			 * @return array<string, mixed> The counts and the skipped uuids.
			 */
			public function import(): array {
				$result = ['filinq' => true, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => []];
				foreach ($this->test->filinq as $row) {
					$list = 'never';
					if ($row['kind'] === 'publicationProhibition') {
						$list = 'always';
					}
					if ($list === 'never' && ($row['scope'] ?? null) !== 'entity') {
						continue;
					}

					$match = array_values(
						array_filter($row['matchRules'], static fn (array $r): bool => in_array($r['type'], ['exact', 'normalized', 'bsn', 'kvk'], true))
					);
					if ($match === []) {
						$result['skipped'][] = $row['@self']['id'];
						continue;
					}

					$rule = ['list' => $list, 'matchRules' => $match, 'layer' => 'local', 'source' => $row['@self']['id']];
					$key = 'tr-' . $row['@self']['id'];
					$outcome = 'created';
					if (isset($this->test->engine['termRule'][$key]) === true) {
						$outcome = 'updated';
					}

					if (($this->test->engine['termRule'][$key] ?? null) === $rule) {
						$outcome = 'unchanged';
					}

					$this->test->engine['termRule'][$key] = $rule;
					$result[$outcome]++;
				}

				return $result;
			}
		};

		$locator = $this->createMock(originalClassName: OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturnCallback(
			fn (string $className): object => match ($className) {
				ObjectServiceInterface::class => $this->objects(),
				EngineTermSync::IMPORTER => $importer,
			}
		);

		return $locator;
	}//end locator()

	/**
	 * OpenRegister's object service over the in-memory store.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(): ObjectServiceInterface {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntityInterface {
				$row = ($this->engine[(string)$options?->schema][(string)$id] ?? null);
				if ($row === null) {
					return null;
				}

				return $this->entity(uuid: (string)$id, row: $row);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				$schema = (string)$options->target->schema;
				$uuid = ($options->uuid ?? ('rp-' . (count($this->engine[$schema]) + 1)));
				$this->engine[$schema][$uuid] = $object;
				return $this->entity(uuid: $uuid, row: $object);
			}
		);

		return $objects;
	}//end objects()

	/**
	 * A stored object as OpenRegister returns it.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $row  The data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(string $uuid, array $row): ObjectEntityInterface {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($row);
		return $entity;
	}//end entity()

	/**
	 * filinq's app config over the in-memory map.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		return $config;
	}//end appConfig()

	/**
	 * A repair output that records what the step says.
	 *
	 * @return IOutput
	 */
	private function repairOutput(): IOutput {
		$output = $this->createMock(originalClassName: IOutput::class);
		$record = function (string $message): void {
			$this->said[] = $message;
		};
		$output->method('info')->willReturnCallback($record);
		$output->method('warning')->willReturnCallback($record);
		return $output;
	}//end output()
}//end class
