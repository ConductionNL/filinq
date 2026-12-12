<?php

/**
 * Stub of OpenRegister's party notification message, for unit tests that run
 * without OpenRegister. Declared only when OpenRegister's own class is not
 * loaded, and mirrors its constructor.
 *
 * Load it only in a test that runs in its own process: SenderReachTest skips
 * itself wherever this class is loadable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Party {

	if (class_exists(PartyMessage::class) === false) {
		final class PartyMessage {
			/**
			 * Constructor.
			 *
			 * @param string $objectUuid The object the parties are linked to.
			 * @param string $subject    The subject.
			 * @param string $body       The body.
			 */
			public function __construct(
				public readonly string $objectUuid,
				public readonly string $subject,
				public readonly string $body,
			) {
			}
		}
	}
}
