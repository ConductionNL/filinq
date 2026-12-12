<?php

/**
 * A prohibition or consent written in filinq reaches OpenRegister's lists; a deleted one is switched off there.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\EventListener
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

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\PolicyRuleEngineSyncListener;
use OCA\Filinq\Service\Redaction\EnginePolicyMove;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for PolicyRuleEngineSyncListener.
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class PolicyRuleEngineSyncListenerTest extends TestCase {

	/**
	 * A saved prohibition is imported; a deleted consent is switched off; an object of another schema is left alone.
	 *
	 * @return void
	 */
	public function testATermRuleWriteReachesTheEngine(): void {
		$move = $this->createMock(originalClassName: EnginePolicyMove::class);
		$move->expects($this->exactly(count: 2))->method('ruleWritten');
		$move->expects($this->once())->method('ruleDeleted')->with('c-1');
		$listener = new PolicyRuleEngineSyncListener(move: $move, container: $this->schemas());

		$listener->handle(event: new ObjectCreatedEvent(object: self::object(uuid: 'p-1', schema: '7')));
		$listener->handle(event: new ObjectUpdatedEvent(newObject: self::object(uuid: 'p-1', schema: 'publicationProhibition')));
		$listener->handle(event: new ObjectDeletedEvent(object: self::object(uuid: 'c-1', schema: '8')));
		$listener->handle(event: new ObjectCreatedEvent(object: self::object(uuid: 'd-1', schema: '9')));
		$listener->handle(event: new ObjectCreatedEvent(object: self::object(uuid: 'x-1', schema: '')));
		$listener->handle(event: new ObjectCreatedEvent());
		$listener->handle(event: new Event());
	}//end testATermRuleWriteReachesTheEngine()

	/**
	 * An object whose schema cannot be resolved is not a term rule: the engine is not touched.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaIsLeftAlone(): void {
		$move = $this->createMock(originalClassName: EnginePolicyMove::class);
		$move->expects($this->never())->method('ruleWritten');
		$move->expects($this->never())->method('ruleDeleted');
		$listener = new PolicyRuleEngineSyncListener(move: $move, container: $this->schemas());

		$listener->handle(event: new ObjectCreatedEvent(object: self::object(uuid: 'u-1', schema: '42')));
		$listener->handle(event: new ObjectDeletedEvent(object: self::object(uuid: 'u-2', schema: '42')));
	}//end testAnUnresolvableSchemaIsLeftAlone()

	/**
	 * An OpenRegister object of one schema.
	 *
	 * @param string $uuid   The uuid.
	 * @param string $schema The schema id or slug.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $uuid, string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(uuid: $uuid);
		$object->setSchema(schema: $schema);
		return $object;
	}//end object()

	/**
	 * A container whose SchemaMapper knows schemas 7 (prohibition), 8 (consent) and 9 (document).
	 *
	 * @return ContainerInterface
	 */
	private function schemas(): ContainerInterface {
		$mapper = new class() {
			/**
			 * @param string $id The schema id.
			 *
			 * @return object The schema.
			 */
			public function find(string $id): object {
				$slugs = ['7' => 'publicationProhibition', '8' => 'publicationConsent', '9' => 'document'];
				if (isset($slugs[$id]) === false) {
					throw new RuntimeException('no schema');
				}

				return new class($slugs[$id]) {
					/**
					 * @param string $slug The slug.
					 */
					public function __construct(private readonly string $slug) {
					}

					/**
					 * @return string The slug.
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($mapper);
		return $container;
	}//end schemas()
}//end class
