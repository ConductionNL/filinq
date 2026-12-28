<?php

/**
 * Unit tests for an entity named by its id in the prohibition gate.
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
 * @spec openspec/changes/anonymisation-prohibition-gate/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\ProhibitionGateException;
use OCA\Filinq\Service\EntityIdExpander;
use OCA\Filinq\Service\AnonymizeRun;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\ProhibitionGateService;
use OCA\Filinq\Service\ProhibitionOverrideAuthority;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * An entity named by its id covers its prohibition match, and is redacted through its recorded occurrences.
 */
#[CoversClass(ProhibitionGateService::class)]
#[CoversClass(EntityIdExpander::class)]
#[UsesClass(ProhibitionGateException::class)]
#[UsesClass(OpenRegisterServiceLocator::class)]
#[UsesClass(ProhibitionOverrideCommitter::class)]
#[UsesClass(AnonymizeRun::class)]
class ProhibitionGateEntityIdTest extends TestCase {

	/**
	 * Calls to saveObject.
	 *
	 * @var int
	 */
	private int $saves = 0;

	/**
	 * The gate over three detected entities, all matching a prohibition.
	 *
	 * @param array<int, array<string, mixed>> $relations The detected entities.
	 * @param array<string, mixed>             $names     Canonical name per entity id.
	 *
	 * @return ProhibitionGateService
	 */
	private function gate(array $relations, array $names): ProhibitionGateService {
		$matcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$matcher->method('matchProhibitionHint')->willReturn(['ruleId' => 'R-PROHIBIT-1', 'ruleName' => 'Politiemedewerker undercover (Jansen)']);
		$mapper = $this->createMock(originalClassName: EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willReturn($relations);
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturnCallback(static fn (mixed ...$args): array => ['canonicalName' => $names[(int)($args[0] ?? $args['id'] ?? 0)] ?? '']);
		$objects->method('saveObject')->willReturnCallback(function (): array {
			$this->saves++;
			return [];
		});
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): mixed => match ($id) {
				'OCA\Filinq\Service\PolicyMatchService' => $matcher,
				'OCA\OpenRegister\Db\EntityRelationMapper' => $mapper,
				'OCA\OpenRegister\Service\ObjectService' => $objects,
				default => null,
			}
		);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueFloat')->willReturnArgument(2);
		$config->method('getValueBool')->willReturnArgument(2);
		$config->method('getValueString')->willReturnArgument(2);

		return new ProhibitionGateService(
			logger: new NullLogger(),
			appConfig: $config,
			container: $container,
			locator: new OpenRegisterServiceLocator(appManager: $apps, container: $container),
			authority: $this->createMock(originalClassName: ProhibitionOverrideAuthority::class)
		);
	}//end gate()


	/**
	 * The relation rows of the file under test.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function relations(): array {
		return [
			['relation_id' => 1, 'entity_id' => 42, 'entity_value' => 'J. de Vries', 'entity_type' => 'PERSON', 'confidence' => 0.95],
			['relation_id' => 2, 'entity_id' => 42, 'entity_value' => 'Jan de Vries', 'entity_type' => 'PERSON', 'confidence' => 0.95],
		];
	}//end relations()

	/**
	 * An entity named by id, without its text, lets the request through.
	 *
	 * @return void
	 */
	public function testAnIdCoversItsMatch(): void {
		$this->gate($this->relations(), [])->run(fileId: 99, requestEntities: [['entityId' => 42]], overrides: [], userId: 'anna');
		$this->addToAssertionCount(1);
		$this->assertSame(0, $this->saves);
	}//end testAnIdCoversItsMatch()

	/**
	 * An id the file holds no relation for covers nothing: the gate names entity 42 as missing.
	 *
	 * @return void
	 */
	public function testAnIdTheFileDoesNotHoldCoversNothing(): void {
		try {
			$this->gate($this->relations(), [])->run(fileId: 99, requestEntities: [['entityId' => 77]], overrides: [], userId: 'anna');
			$this->fail('Entity 77 has no relation to the file.');
		} catch (ProhibitionGateException $e) {
			$this->assertSame([42], array_values(array_unique(array_column($e->getMissingProhibitionMatches(), 'entityId'))));
		}
	}//end testAnIdTheFileDoesNotHoldCoversNothing()

	/**
	 * Text matching keeps working: the text of each occurrence covers the match.
	 *
	 * @return void
	 */
	public function testTextMatchingIsUnchanged(): void {
		$this->gate($this->relations(), [])->run(
			fileId: 99,
			requestEntities: [['value' => 'J. de Vries'], ['value' => 'Jan de Vries']],
			overrides: [],
			userId: 'anna'
		);
		$this->addToAssertionCount(1);
		$this->assertSame(0, $this->saves);
	}//end testTextMatchingIsUnchanged()

	/**
	 * An id becomes one entry per recorded occurrence, so the redaction covers every spelling.
	 *
	 * @return void
	 */
	public function testAnIdExpandsToEveryRecordedOccurrence(): void {
		$expander = new EntityIdExpander(logger: new NullLogger(), locator: $this->locator());
		$expanded = $expander->expand(
			entities: [['entityId' => 42], ['value' => 'Smit'], ['entityId' => 77]],
			relations: $this->relations()
		);

		$this->assertSame(['J. de Vries', 'Jan de Vries', 'Smit'], array_column($expanded, 'value'));
		$this->assertSame([42, 42], array_column(array_slice($expanded, 0, 2), 'entityId'));
	}//end testAnIdExpandsToEveryRecordedOccurrence()

	/**
	 * A run with an id-only entity is expanded from the file's relations; a run without one is returned as it is.
	 *
	 * @return void
	 */
	public function testExpandRunReadsTheFilesRelations(): void {
		$expander = new EntityIdExpander(logger: new NullLogger(), locator: $this->locator());
		$plain = new AnonymizeRun(fileId: 99, entities: [['value' => 'Smit']], overrides: [], options: []);
		$this->assertSame($plain, $expander->expandRun(run: $plain));

		$run = $expander->expandRun(run: new AnonymizeRun(fileId: 99, entities: [['entityId' => 42]], overrides: [['ruleId' => 'r']], options: ['userId' => 'anna']));
		$this->assertSame(['J. de Vries', 'Jan de Vries'], array_column($run->entities, 'value'));
		$this->assertSame([['ruleId' => 'r']], $run->overrides);
		$this->assertSame('anna', $run->userId());
	}//end testExpandRunReadsTheFilesRelations()

	/**
	 * A relation lookup that fails expands the id to nothing, so the gate refuses rather than lets it pass.
	 *
	 * @return void
	 */
	public function testAFailedLookupExpandsToNothing(): void {
		$mapper = $this->createMock(originalClassName: EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willThrowException(new \RuntimeException('down'));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($mapper);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$expander = new EntityIdExpander(
			logger: new NullLogger(),
			locator: new OpenRegisterServiceLocator(appManager: $apps, container: $container)
		);

		$run = $expander->expandRun(run: new AnonymizeRun(fileId: 99, entities: [['entityId' => 42]], overrides: [], options: []));
		$this->assertSame([], $run->entities);
	}//end testAFailedLookupExpandsToNothing()

	/**
	 * A locator over a mapper that answers the file's relations.
	 *
	 * @return OpenRegisterServiceLocator
	 */
	private function locator(): OpenRegisterServiceLocator {
		$mapper = $this->createMock(originalClassName: EntityRelationMapper::class);
		$mapper->method('findEntitiesForFile')->willReturn($this->relations());
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($mapper);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		return new OpenRegisterServiceLocator(appManager: $apps, container: $container);
	}//end locator()

}//end class
