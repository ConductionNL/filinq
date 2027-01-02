<?php

/**
 * A stand-in for OpenRegister's WebhookEventLabel.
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
 * The name and description an event has in the catalogue.
 */
final class WebhookEventLabel {

	/**
	 * Constructor.
	 *
	 * @param string $name        The catalogue name.
	 * @param string $description The catalogue description.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $description,
	) {
	}//end __construct()
}//end class
