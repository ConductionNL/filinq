<?php

/**
 * Every refusal reason of the detector gate has a message.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Exception;

use OCA\Filinq\Exception\DetectionUnavailableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DetectionUnavailableException::class)]
class DetectionUnavailableExceptionTest extends TestCase {

	/**
	 * Each reason has a message, so the gate never looks one up in vain.
	 *
	 * @return void
	 */
	public function testEveryReasonHasAMessage(): void {
		$reasons = [
			DetectionUnavailableException::REASON_UNKNOWN,
			DetectionUnavailableException::REASON_DISABLED,
			DetectionUnavailableException::REASON_UNAVAILABLE,
		];

		$this->assertEqualsCanonicalizing(expected: $reasons, actual: array_keys(array: DetectionUnavailableException::MESSAGES));
	}//end testEveryReasonHasAMessage()

	/**
	 * The unavailable message names the backend the state reported.
	 *
	 * @return void
	 */
	public function testTheUnavailableMessageNamesTheBackend(): void {
		$message = sprintf(DetectionUnavailableException::MESSAGES[DetectionUnavailableException::REASON_UNAVAILABLE], 'presidio');

		$this->assertSame(expected: 'Anonymisation refused: the entity detector "presidio" is unavailable.', actual: $message);
	}//end testTheUnavailableMessageNamesTheBackend()
}//end class
