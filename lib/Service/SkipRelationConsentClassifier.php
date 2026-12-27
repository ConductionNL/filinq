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
	 * Constructor.
	 *
	 * @param DateTimeImmutable $now The moment deadlines are judged at.
	 */
	public function __construct(
		private readonly DateTimeImmutable $now,
	) {
	}//end __construct()

	/**
	 * Sort the skipped values' consent records into blocking ones and values without a record.
	 *
	 * @param list<string>                     $skippedValues The entity text of every skip-marked relation of the file.
	 * @param array<int, array<string, mixed>> $consents      The file's consent records.
	 *
	 * @return array{blocking: list<array<string, mixed>>, missing: list<string>}
	 *
	 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
	 */
	public function classify(array $skippedValues, array $consents): array {
		$blocking = [];
		$missing = [];
		foreach (array_keys(array_flip(array_map(static fn (string $text): string => self::key(text: $text), $skippedValues))) as $key) {
			$records = $this->recordsFor(key: (string) $key, consents: $consents);
			$missing = array_merge($missing, $this->missingOf(key: (string) $key, records: $records));
			$blocking = array_merge($blocking, $this->blockingOf(records: $records));
		}

		return ['blocking' => $blocking, 'missing' => $missing];

	}//end classify()

	/**
	 * The key itself when no record names it, else nothing.
	 *
	 * @param string                           $key     The comparison key of a skipped value.
	 * @param array<int, array<string, mixed>> $records The records of that value.
	 *
	 * @return list<string>
	 */
	private function missingOf(string $key, array $records): array {
		if ($records === []) {
			return [$key];
		}

		return [];

	}//end missingOf()

	/**
	 * The 422 entries of the records that block.
	 *
	 * @param array<int, array<string, mixed>> $records The records of one skipped value.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function blockingOf(array $records): array {
		$entries = [];
		foreach ($records as $record) {
			$reason = $this->blockingReason(consent: $record);
			if ($reason !== null) {
				$entries[] = self::entry(consent: $record, reason: $reason);
			}
		}

		return $entries;

	}//end blockingOf()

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
	 *
	 * @return string|null The reason.
	 */
	private function blockingReason(array $consent): ?string {
		$status = (string) ($consent['consentStatus'] ?? 'pending');

		return match ($status) {
			'pending' => $this->windowReason(consent: $consent),
			'objection_received' => $this->objectionReason(consent: $consent),
			default => null,
		};

	}//end blockingReason()

	/**
	 * The reason of a pending request whose objection deadline is still ahead, else null.
	 *
	 * @param array<string, mixed> $consent The record.
	 *
	 * @return string|null
	 */
	private function windowReason(array $consent): ?string {
		$deadline = self::deadline(consent: $consent);
		if ($deadline !== null && $deadline > $this->now) {
			return self::WINDOW_OPEN;
		}

		return null;

	}//end windowReason()

	/**
	 * The reason of an objection whose publication decision is still pending, else null.
	 *
	 * @param array<string, mixed> $consent The record.
	 *
	 * @return string|null
	 */
	private function objectionReason(array $consent): ?string {
		if ((string) ($consent['publicationDecision'] ?? 'pending') === 'pending') {
			return self::UNDER_REVIEW;
		}

		return null;

	}//end objectionReason()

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
		$parsed = date_create_immutable($value);
		if ($value === '' || $parsed === false) {
			return null;
		}

		return $parsed;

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
