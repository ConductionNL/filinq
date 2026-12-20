<?php

/**
 * Keeps OpenRegister's always and never lists in step with filinq's prohibitions and standing consents.
 *
 * The term lists live in the engine (REQ-RWB-10). The repair step moves the
 * rules once; after that, a prohibition or consent saved in filinq (through
 * filinq's screens, its API or OpenRegister's own) is imported into the engine
 * straight away, and one that is deleted is switched off there. A failed sync
 * is logged and never blocks the write: the next write, or the repair step on
 * the next upgrade, catches up.
 *
 * Registered by string and type-checked by name, like filinq's other
 * OpenRegister listeners, so this app boots without OpenRegister.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Kernel\Contracts\EnginePolicyMoveInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Imports a saved filinq term rule into OpenRegister, and switches a deleted one off there.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class PolicyRuleEngineSyncListener implements IEventListener {

	/**
	 * The OpenRegister events this listener is registered for.
	 */
	public const EVENTS = [
		'OCA\OpenRegister\Event\ObjectCreatedEvent',
		'OCA\OpenRegister\Event\ObjectUpdatedEvent',
		'OCA\OpenRegister\Event\ObjectDeletedEvent',
	];

	/**
	 * The getter of the object each event carries, by index in EVENTS.
	 */
	private const GETTERS = ['getObject', 'getNewObject', 'getObject'];

	/**
	 * OpenRegister's schema lookup.
	 */
	private const SCHEMA_MAPPER = 'OCA\OpenRegister\Db\SchemaMapper';

	/**
	 * filinq's schemas whose objects are term rules.
	 */
	private const RULE_SCHEMAS = ['publicationProhibition', 'publicationConsent'];

	/**
	 * Constructor.
	 *
	 * @param EnginePolicyMoveInterface   $move      Imports into, and switches off in, OpenRegister's lists.
	 * @param ContainerInterface $container Resolves OpenRegister's SchemaMapper lazily.
	 */
	public function __construct(
		private readonly EnginePolicyMoveInterface $move,
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Sync the engine after a filinq term rule was written or deleted.
	 *
	 * @param Event $event The OpenRegister object event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function handle(Event $event): void {
		$object = self::objectOf(event: $event);
		if ($object === null || in_array($this->slugOf(schema: trim((string)$object->getSchema())), self::RULE_SCHEMAS, true) === false) {
			return;
		}

		if (is_a($event, self::EVENTS[2]) === true) {
			$this->move->ruleDeleted(uuid: (string)$object->getUuid());
			return;
		}

		$this->move->ruleWritten();

	}//end handle()

	/**
	 * The object an event is about (the new one on an update), or null for another event.
	 *
	 * @param Event $event The event.
	 *
	 * @return object|null The object.
	 */
	private static function objectOf(Event $event): ?object {
		$getter = self::GETTERS[self::eventIndex(event: $event)] ?? '';
		$object = null;
		if ($getter !== '' && is_callable([$event, $getter]) === true) {
			$object = call_user_func([$event, $getter]);
		}

		if (is_object($object) === false || method_exists($object, 'getSchema') === false) {
			return null;
		}

		return $object;

	}//end objectOf()

	/**
	 * Which of the listened-to events this is.
	 *
	 * @param Event $event The event.
	 *
	 * @return int The index in EVENTS, -1 for another event.
	 */
	private static function eventIndex(Event $event): int {
		foreach (self::EVENTS as $index => $class) {
			if (is_a($event, $class) === true) {
				return $index;
			}
		}

		return -1;

	}//end eventIndex()

	/**
	 * The slug of a schema reference (OpenRegister stores the numeric id); '' when it cannot be resolved.
	 *
	 * @param string $schema The object's schema reference.
	 *
	 * @return string The slug.
	 */
	private function slugOf(string $schema): string {
		if ($schema === '' || in_array($schema, self::RULE_SCHEMAS, true) === true) {
			return $schema;
		}

		try {
			return (string)$this->container->get(self::SCHEMA_MAPPER)->find($schema)->getSlug();
		} catch (Throwable) {
			return '';
		}

	}//end slugOf()
}//end class
