<?php

/**
 * A stand-in for OpenRegister's WebhookCatalogueEntry.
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
 * An event's catalogue category and label.
 */
final class WebhookCatalogueEntry {

	/**
	 * Constructor.
	 *
	 * @param string            $category The catalogue category.
	 * @param WebhookEventLabel $label    The catalogue label.
	 */
	public function __construct(
		public readonly string $category,
		public readonly WebhookEventLabel $label,
	) {
	}//end __construct()
}//end class
