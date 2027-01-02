<?php

/**
 * A stand-in for OpenRegister's WebhookEventDeclaration.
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
 * An event class with its catalogue entry and payload method.
 */
final class WebhookEventDeclaration {

	/**
	 * Constructor.
	 *
	 * @param string                $event The event class.
	 * @param WebhookCatalogueEntry $entry The catalogue entry.
	 */
	public function __construct(
		public readonly string $event,
		public readonly WebhookCatalogueEntry $entry,
	) {
	}//end __construct()

	/**
	 * The payload method.
	 *
	 * @var string
	 */
	private string $payload = 'getPayload';

	/**
	 * A copy with another payload method.
	 *
	 * @param string $payload The payload method.
	 *
	 * @return self The copy.
	 */
	public function withPayload(string $payload): self {
		$copy          = clone $this;
		$copy->payload = $payload;
		return $copy;
	}//end withPayload()

	/**
	 * The payload method.
	 *
	 * @return string The method name.
	 */
	public function payload(): string {
		return $this->payload;
	}//end payload()
}//end class
