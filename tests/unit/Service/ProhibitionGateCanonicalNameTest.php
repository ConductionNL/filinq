<?php

/**
 * ProhibitionGateService: the best-effort canonical name of a catalogue entity.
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
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ProhibitionGateService;
use OCA\Filinq\Service\ProhibitionOverrideAuthority;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(ProhibitionGateService::class)]
#[UsesClass(OpenRegisterServiceLocator::class)]
#[UsesClass(ProhibitionOverrideCommitter::class)]
class ProhibitionGateCanonicalNameTest extends TestCase {

	/**
	 * The canonical name the gate reads for an entity id, over an ObjectService double.
	 *
	 * @param int    $entityId The entity id.
	 * @param object $objects  The ObjectService double.
	 *
	 * @return string The name.
	 */
	private function nameOf(int $entityId, object $objects): string {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$gate = new ProhibitionGateService(
			logger: new NullLogger(),
			appConfig: $this->createMock(IAppConfig::class),
			container: $container,
			locator: new OpenRegisterServiceLocator(appManager: $apps, container: $container),
			authority: $this->createMock(ProhibitionOverrideAuthority::class)
		);

		return (new ReflectionMethod($gate, 'tryGetEntityCanonicalName'))->invoke($gate, $entityId);

	}//end nameOf()

	/**
	 * An ObjectService double answering $answer, or throwing it.
	 *
	 * @param mixed $answer The answer.
	 *
	 * @return object The double.
	 */
	private function objects(mixed $answer): object {
		return new class ($answer) {
			/**
			 * Constructor.
			 *
			 * @param mixed $answer The answer.
			 */
			public function __construct(private readonly mixed $answer) {
			}

			/**
			 * Find one object.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return mixed The answer.
			 */
			public function find(mixed ...$args): mixed {
				if ($this->answer instanceof RuntimeException) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};

	}//end objects()

	/**
	 * The first name field present wins, in the documented order; no entity id reads nothing.
	 *
	 * @return void
	 */
	public function testTheFirstNameFieldWins(): void {
		$this->assertSame('', $this->nameOf(0, $this->objects(['name' => 'never read'])));
		$this->assertSame('Jan Jansen', $this->nameOf(42, $this->objects(['canonicalName' => 'Jan Jansen', 'name' => 'J.'])));
		$this->assertSame('J. Jansen', $this->nameOf(42, $this->objects(['displayName' => 'J. Jansen', 'primaryName' => 'X'])));
		$this->assertSame('', $this->nameOf(42, $this->objects(['other' => 'field'])));

	}//end testTheFirstNameFieldWins()

	/**
	 * A failing lookup, or one that answers no array, reads as no name.
	 *
	 * @return void
	 */
	public function testAFailingOrNonArrayLookupReadsAsNoName(): void {
		$this->assertSame('', $this->nameOf(42, $this->objects(new RuntimeException('register down'))));
		$this->assertSame('', $this->nameOf(42, $this->objects(null)));

	}//end testAFailingOrNonArrayLookupReadsAsNoName()

	/**
	 * ObjectService::find() answers an entity object: its serialised fields carry the name.
	 *
	 * @return void
	 */
	public function testAnEntityObjectAnswerIsReadThroughItsSerialisedFields(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * The serialised fields.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['canonicalName' => 'Jan Jansen'];
			}
		};

		$this->assertSame(expected: 'Jan Jansen', actual: $this->nameOf(entityId: 42, objects: $this->objects(answer: $entity)));

	}//end testAnEntityObjectAnswerIsReadThroughItsSerialisedFields()
}//end class
