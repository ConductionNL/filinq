<?php

/**
 * Share terms
 *
 * The pure checks of a link share request: which file ids were asked for,
 * whether a labelled document was confirmed, and the asked and latest
 * expiry dates. DocumentShareService applies them.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Share
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Share;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Reads the terms of a link share request.
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 */
final class ShareTerms {

	/**
	 * The chosen file ids: positive, each once, in the order given.
	 *
	 * @param array<int, mixed> $fileIds The ids as sent.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
	 */
	public function fileIds(array $fileIds): array {
		$ids = [];
		foreach ($fileIds as $raw) {
			$id = $this->idOf(raw: $raw);
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}

		return array_values($ids);

	}//end fileIds()

	/**
	 * One sent file id as a number: an int, or a string of digits; 0 for anything else.
	 *
	 * @param mixed $raw The id as sent.
	 *
	 * @return int The id, or 0.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.4
	 */
	private function idOf(mixed $raw): int {
		if (is_int($raw) === true || (is_string($raw) === true && ctype_digit($raw) === true)) {
			return (int) $raw;
		}

		return 0;

	}//end idOf()

	/**
	 * Refuse until the sharer confirmed, when any of the files carries a label.
	 *
	 * @param array<int, string> $labels    The files' labels, empty when none.
	 * @param bool               $confirmed Whether the sharer confirmed.
	 * @param string             $what      How the refusal starts: what holds the labels.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a label needs a confirmation (409).
	 *
	 * @spec openspec/specs/document-share-links/spec.md#requirement-a-labelled-document-is-shared-only-after-a-confirmation-req-sdl-006
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
	 */
	public function requireConfirmation(array $labels, bool $confirmed, string $what): void {
		$labelled = $this->labelled(labels: $labels);
		if ($labelled !== [] && $confirmed === false) {
			throw new InvalidArgumentException($what . ' labelled "' . implode('", "', $labelled) . '". Confirm before sharing it by link.', 409);
		}

	}//end requireConfirmation()

	/**
	 * The distinct labels the files carry.
	 *
	 * @param array<int, string> $labels The files' labels, empty when none.
	 *
	 * @return array<int, string> The distinct non-empty labels.
	 *
	 * @spec openspec/specs/document-share-links/spec.md#requirement-a-labelled-document-is-shared-only-after-a-confirmation-req-sdl-006
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
	 */
	public function labelled(array $labels): array {
		return array_values(array_unique(array_filter($labels, static fn (string $label): bool => $label !== '')));

	}//end labelled()

	/**
	 * The expiry asked for, or 14 days ahead when none was asked.
	 *
	 * @param string            $expiresOn The last day asked for (YYYY-MM-DD), or empty.
	 * @param DateTimeImmutable $today     Today, at midnight.
	 *
	 * @return DateTimeImmutable The day the link stops working.
	 *
	 * @throws InvalidArgumentException When the date is not a YYYY-MM-DD date (400).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) createFromFormat()/createFromImmutable() are PHP's named
	 * constructors for a date; there is no instance form.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.2
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
	 */
	public function askedExpiry(string $expiresOn, DateTimeImmutable $today): DateTimeImmutable {
		if ($expiresOn === '') {
			return $today->modify('+' . DocumentShareService::DEFAULT_DAYS . ' days');
		}

		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn, $today->getTimezone());
		if ($parsed === false || $parsed->format('Y-m-d') !== $expiresOn) {
			throw new InvalidArgumentException('A link needs an expiry date (YYYY-MM-DD)', 400);
		}

		return $parsed;

	}//end askedExpiry()

	/**
	 * The latest expiry Nextcloud allows, or null when it enforces no maximum.
	 *
	 * @param DateTimeImmutable $today   Today, at midnight.
	 * @param int|null          $maxDays Nextcloud's enforced maximum in days.
	 *
	 * @return DateTimeImmutable|null The latest day, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.2
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
	 */
	public function latestExpiry(DateTimeImmutable $today, ?int $maxDays): ?DateTimeImmutable {
		if ($maxDays === null || $maxDays <= 0) {
			return null;
		}

		return $today->modify('+' . $maxDays . ' days');

	}//end latestExpiry()
}//end class
