<?php

/**
 * Unit tests for the refusal body of the prohibition gate.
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
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\ProhibitionGateException;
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
 * What the gate puts in its refusal: every missing match, canonical entity names, and no writes.
 */
#[CoversClass(ProhibitionGateService::class)]
#[UsesClass(ProhibitionGateException::class)]
#[UsesClass(OpenRegisterServiceLocator::class)]
#[UsesClass(ProhibitionOverrideCommitter::class)]
class ProhibitionGateRefusalBodyTest extends TestCase {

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
	 * Three high-confidence matches, one sent: the refusal lists the other two, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-multiple-high-confidence-prohibitions-missing
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-422-creates-no-publicationconsent
	 */
	public function testTheRefusalListsEveryMissingMatchAndWritesNothing(): void {
		$relations = [
			['relation_id' => 1, 'entity_id' => 11, 'entity_value' => 'Jansen', 'entity_type' => 'PERSON', 'confidence' => 0.95],
			['relation_id' => 2, 'entity_id' => 12, 'entity_value' => 'Pietersen', 'entity_type' => 'PERSON', 'confidence' => 0.9],
			['relation_id' => 3, 'entity_id' => 13, 'entity_value' => 'Smit', 'entity_type' => 'PERSON', 'confidence' => 0.88],
		];

		try {
			$this->gate($relations, [])->run(fileId: 99, requestEntities: [['value' => 'Jansen']], overrides: [], userId: 'anna');
			$this->fail('Two high-confidence matches are missing.');
		} catch (ProhibitionGateException $e) {
			$this->assertSame([12, 13], array_column($e->getMissingProhibitionMatches(), 'entityId'));
			$this->assertSame([], $e->getRejectedOverrides());
		}

		$this->assertSame(0, $this->saves);
	}//end testTheRefusalListsEveryMissingMatchAndWritesNothing()

	/**
	 * The refusal names the entity by its canonical name, the rule by its primary name, with the confidence and rule id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-422-body-uses-canonical-entity-names
	 */
	public function testTheRefusalUsesTheCanonicalEntityName(): void {
		$relations = [['relation_id' => 1, 'entity_id' => 42, 'entity_value' => 'P. Jansen', 'entity_type' => 'PERSON', 'confidence' => 0.91]];

		try {
			$this->gate($relations, [42 => 'Pieter Jansen'])->run(fileId: 99, requestEntities: [], overrides: [], userId: 'anna');
			$this->fail('The match is missing.');
		} catch (ProhibitionGateException $e) {
			$this->assertSame(
				[['entityId' => 42, 'entityName' => 'Pieter Jansen', 'ruleId' => 'R-PROHIBIT-1', 'ruleName' => 'Politiemedewerker undercover (Jansen)', 'confidence' => 0.91]],
				$e->getMissingProhibitionMatches()
			);
		}
	}//end testTheRefusalUsesTheCanonicalEntityName()

}//end class
