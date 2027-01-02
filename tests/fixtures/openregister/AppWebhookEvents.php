<?php

/**
 * A recording stand-in for OpenRegister's AppWebhookEvents.
 *
 * Loaded only by tests that run in their own process, so the class never
 * exists for the rest of the suite.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * Records every typed declaration it is asked for.
 */
class AppWebhookEvents {

	/**
	 * The declarations received, as [dispatcher, event, name, description, category, payload].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public static array $calls = [];

	/**
	 * Record a declaration.
	 *
	 * @param object                  $dispatcher  The dispatcher.
	 * @param WebhookEventDeclaration $declaration The event, its catalogue entry and payload method.
	 *
	 * @return bool Always true.
	 */
	public static function declareEvent(object $dispatcher, WebhookEventDeclaration $declaration): bool {
		self::$calls[] = [
			$dispatcher,
			$declaration->event,
			$declaration->entry->label->name,
			$declaration->entry->label->description,
			$declaration->entry->category,
			$declaration->payload(),
		];
		return true;
	}//end declareEvent()
}//end class
