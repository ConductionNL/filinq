<?php

/**
 * Skip consent blocks
 *
 * Decides which skip-marked relations hold an anonymise call back because their
 * consent record is still open.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use Throwable;

/**
 * Classifies the consent record of each skip-marked relation as blocking or not.
 *
 * A record blocks while its objection window is open (pending, deadline in the
 * future) or while an objection waits for a decision (objection_received,
 * decision pending). Every other state, and a missing record, lets the call go on.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 */
final class SkipConsentBlocks {

	public const REASON_WINDOW_OPEN = 'objection_window_open';

	public const REASON_UNDER_REVIEW = 'objection_under_review';

	/**
	 * The blocking consents among the consent records of skip-marked relations.
	 *
	 * @param array<int, array<string, mixed>|null> $consents The consent record of each skip-marked relation, null where it has none
	 * @param DateTimeImmutable                     $now      The moment the objection deadline is compared with
	 *
	 * @return array<int, array<string, string|null>> The blocking entries (consentId, entityText,
	 *                                                  consentStatus, objectionDeadline, reason), in input order
	 *
	 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
	 */
	public function blocking(array $consents, DateTimeImmutable $now): array {
		$blocking = [];
		foreach ($consents as $consent) {
			if ($consent === null) {
				continue;
			}

			$reason = $this->reasonOf(consent: $consent, now: $now);
			if ($reason === null) {
				continue;
			}

			$deadline = (string)($consent['objectionDeadline'] ?? '');

			$blocking[] = [
				'consentId'         => (string)($consent['id'] ?? ''),
				'entityText'        => (string)($consent['entityText'] ?? ''),
				'consentStatus'     => (string)($consent['consentStatus'] ?? ''),
				'objectionDeadline' => $this->nullWhenEmpty(value: $deadline),
				'reason'            => $reason,
			];
		}

		return $blocking;
	}//end blocking()

	/**
	 * A string, or null when it is empty.
	 *
	 * @param string $value The string.
	 *
	 * @return string|null The string, or null.
	 */
	private function nullWhenEmpty(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullWhenEmpty()

	/**
	 * The refusal reason of one consent record, or null when it does not block.
	 *
	 * @param array<string, mixed> $consent The consent record
	 * @param DateTimeImmutable    $now     The moment to compare with
	 *
	 * @return string|null The reason, or null
	 */
	private function reasonOf(array $consent, DateTimeImmutable $now): ?string {
		$status = (string)($consent['consentStatus'] ?? '');
		if ($status === 'objection_received' && (string)($consent['publicationDecision'] ?? '') === 'pending') {
			return self::REASON_UNDER_REVIEW;
		}

		if ($status === 'pending' && $this->deadlineIsAhead(deadline: ($consent['objectionDeadline'] ?? null), now: $now) === true) {
			return self::REASON_WINDOW_OPEN;
		}

		return null;
	}//end reasonOf()

	/**
	 * Whether a deadline lies after the given moment. A missing or unreadable deadline is not ahead.
	 *
	 * @param mixed             $deadline The ISO-8601 deadline
	 * @param DateTimeImmutable $now      The moment to compare with
	 *
	 * @return bool True when the objection window is still open
	 */
	private function deadlineIsAhead(mixed $deadline, DateTimeImmutable $now): bool {
		if (is_string($deadline) === false || $deadline === '') {
			return false;
		}

		try {
			return (new DateTimeImmutable($deadline)) > $now;
		} catch (Throwable) {
			return false;
		}
	}//end deadlineIsAhead()
}//end class
