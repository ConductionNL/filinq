<?php

/**
 * Skip-marked relation consent classifier
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use Throwable;

/**
 * Which consent records of skip-marked relations still block an anonymise call. Pure: reads nothing.
 *
 * A record blocks while a `pending` request is inside its objection window
 * (`objection_window_open`) and while an objection is received with the
 * publication decision still `pending` (`objection_under_review`). Every other
 * state passes. A skipped value with no record never blocks; it is reported
 * as missing so the caller can log it.
 *
 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
 */
final class SkipRelationConsentClassifier {

	/**
	 * The reason of a pending request whose objection deadline is still ahead.
	 */
	public const WINDOW_OPEN = 'objection_window_open';

	/**
	 * The reason of an objection nobody decided on yet.
	 */
	public const UNDER_REVIEW = 'objection_under_review';

	/**
	 * Sort the skipped values' consent records into blocking ones and values without a record.
	 *
	 * @param list<string>                     $skippedValues The entity text of every skip-marked relation of the file.
	 * @param array<int, array<string, mixed>> $consents      The file's consent records.
	 * @param DateTimeImmutable                $now           The moment deadlines are judged at.
	 *
	 * @return array{blocking: list<array<string, mixed>>, missing: list<string>}
	 *
	 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
	 */
	public function classify(array $skippedValues, array $consents, DateTimeImmutable $now): array {
		$blocking = [];
		$missing = [];
		$keys = [];
		foreach ($skippedValues as $value) {
			$keys[self::key(text: $value)] = true;
		}

		foreach (array_keys($keys) as $key) {
			$records = $this->recordsFor(key: (string) $key, consents: $consents);
			if ($records === []) {
				$missing[] = (string) $key;
				continue;
			}

			foreach ($records as $record) {
				$reason = $this->blockingReason(consent: $record, now: $now);
				if ($reason !== null) {
					$blocking[] = self::entry(consent: $record, reason: $reason);
				}
			}
		}

		return ['blocking' => $blocking, 'missing' => $missing];

	}//end classify()

	/**
	 * The requests (not standing consents) whose entity text is the key.
	 *
	 * @param string                           $key      The comparison key of a skipped value.
	 * @param array<int, array<string, mixed>> $consents The file's consent records.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function recordsFor(string $key, array $consents): array {
		return array_filter(
			$consents,
			static fn (array $consent): bool => ($consent['scope'] ?? 'document') !== 'entity'
				&& self::key(text: (string) ($consent['entityText'] ?? '')) === $key
		);

	}//end recordsFor()

	/**
	 * Why one record blocks, or null when it does not.
	 *
	 * @param array<string, mixed> $consent The record.
	 * @param DateTimeImmutable    $now     The moment.
	 *
	 * @return string|null The reason.
	 */
	private function blockingReason(array $consent, DateTimeImmutable $now): ?string {
		$status = (string) ($consent['consentStatus'] ?? 'pending');
		if ($status === 'pending') {
			$deadline = self::deadline(consent: $consent);
			if ($deadline !== null && $deadline > $now) {
				return self::WINDOW_OPEN;
			}

			return null;
		}

		if ($status === 'objection_received' && (string) ($consent['publicationDecision'] ?? 'pending') === 'pending') {
			return self::UNDER_REVIEW;
		}

		return null;

	}//end blockingReason()

	/**
	 * The 422 body entry of one blocking record.
	 *
	 * @param array<string, mixed> $consent The record.
	 * @param string               $reason  Why it blocks.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(array $consent, string $reason): array {
		$deadline = (string) ($consent['objectionDeadline'] ?? '');
		$deadlineOrNull = null;
		if ($deadline !== '') {
			$deadlineOrNull = $deadline;
		}

		return [
			'consentId' => (string) ($consent['id'] ?? $consent['uuid'] ?? ''),
			'entityText' => (string) ($consent['entityText'] ?? ''),
			'consentStatus' => (string) ($consent['consentStatus'] ?? 'pending'),
			'objectionDeadline' => $deadlineOrNull,
			'reason' => $reason,
		];

	}//end entry()

	/**
	 * The objection deadline of a record, or null when it has none or it cannot be read.
	 *
	 * @param array<string, mixed> $consent The record.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function deadline(array $consent): ?DateTimeImmutable {
		$value = (string) ($consent['objectionDeadline'] ?? '');
		if ($value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}

	}//end deadline()

	/**
	 * The comparison key of an entity text: trimmed and lower-cased.
	 *
	 * @param string $text The entity text.
	 *
	 * @return string
	 */
	private static function key(string $text): string {
		return mb_strtolower(string: trim($text));

	}//end key()
}//end class
