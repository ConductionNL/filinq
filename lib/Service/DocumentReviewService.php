<?php

/**
 * Document Review Service
 *
 * A released document comes back. A beleidsregel with a review interval of
 * twelve months is due twelve months after it was released, and it STAYS due
 * until somebody reviews it: an unread notification changes nothing, because
 * the list is the record of what still needs looking at and the notification is
 * only a tap on the shoulder.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use OCA\Filinq\Kernel\Contracts\DocumentReviewServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Computes review dates, lists what is due, and records a review.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */
class DocumentReviewService implements DocumentReviewServiceInterface {
	use ReadsStoredObjectRows;

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The date a document with this interval falls due.
	 *
	 * @param string $interval An ISO 8601 duration, such as P12M.
	 * @param string $from The moment it was released, ISO 8601, or an empty string for now.
	 *
	 * @return string The review date, ISO 8601.
	 *
	 * @throws RuntimeException When the interval is not a duration.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function reviewDate(string $interval, string $from = ''): string {
		$interval = trim($interval);
		if ($interval === '') {
			throw new RuntimeException(message: 'A review interval is a duration such as P12M.');
		}

		try {
			$duration = new DateInterval($interval);
		} catch (Exception $e) {
			throw new RuntimeException(
				message: 'A review interval is a duration such as P12M, not "' . $interval . '".',
				code: 0,
				previous: $e
			);
		}

		try {
			$start = $this->momentOf(day: $from);
		} catch (Exception $e) {
			throw new RuntimeException(
				message: 'The release moment is not a date: "' . $from . '".',
				code: 0,
				previous: $e
			);
		}

		return $start->add($duration)->format(DateTimeInterface::ATOM);

	}//end reviewDate()

	/**
	 * Set the review interval on a document, and the date that follows from it.
	 *
	 * @param array<string, mixed> $document The generated document.
	 * @param string $interval The interval.
	 *
	 * @return array<string, mixed> The document, with its review date.
	 *
	 * @throws RuntimeException When the interval is not a duration.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function schedule(array $document, string $interval): array {
		$document['reviewInterval'] = $interval;
		$document['reviewDate'] = $this->reviewDate(
			interval: $interval,
			from: (string)($document['generatedAt'] ?? '')
		);

		return $document;

	}//end schedule()

	/**
	 * Whether one document is due for review on a given day.
	 *
	 * A document reviewed AFTER its review date is not due; a document reviewed
	 * before it still is. Reading it the other way round would let a review
	 * done last year clear a date that has come round again.
	 *
	 * @param array<string, mixed> $document The document.
	 * @param string $day The day to ask about, ISO 8601, or an empty string for today.
	 *
	 * @return bool True when it is due.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function isDue(array $document, string $day = ''): bool {
		$date = trim((string)($document['reviewDate'] ?? ''));
		if ($date === '') {
			return false;
		}

		try {
			$due = new DateTimeImmutable($date);
			$moment = $this->momentOf(day: $day);
		} catch (Exception $e) {
			return false;
		}

		if ($due > $moment) {
			return false;
		}

		$reviewed = trim((string)($document['reviewedAt'] ?? ''));
		if ($reviewed === '') {
			return true;
		}

		try {
			return (new DateTimeImmutable($reviewed) < $due);
		} catch (Exception $e) {
			return true;
		}

	}//end isDue()

	/**
	 * The given day as a moment, or now when none is given.
	 *
	 * @param string $day An ISO 8601 day, or an empty string for now.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws Exception When the day is not a date.
	 */
	private function momentOf(string $day): DateTimeImmutable {
		if ($day === '') {
			return new DateTimeImmutable();
		}

		return new DateTimeImmutable($day);

	}//end momentOf()

	/**
	 * Every document due for review.
	 *
	 * @param string $day The day to ask about, or an empty string for today.
	 *
	 * @return array<int, array<string, mixed>> The due documents.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function listDue(string $day = ''): array {
		$results = $this->readGenerated();

		$due = [];
		foreach ($results as $result) {
			$document = $this->storedFieldsKeepingSelf(row: $result);
			if ($this->isDue(document: $document, day: $day) === true) {
				$due[] = $document;
			}
		}

		return $due;

	}//end listDue()

	/**
	 * Read every generated document row; an unreadable store reads as no rows.
	 *
	 * @return array<int|string, mixed> The raw rows.
	 */
	private function readGenerated(): array {
		try {
			$results = $this->searchGenerated();
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[DocumentReviewService] could not read the generated documents',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return [];
		}

		if (is_array($results) === false) {
			return [];
		}

		return $results;

	}//end readGenerated()

	/**
	 * Search every generated document row by its slugs.
	 *
	 * @return mixed The raw search result.
	 *
	 * @throws Throwable When the store cannot be read.
	 */
	private function searchGenerated(): mixed {
		// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
		// `searchObjects` answers a slug with zero rows and no error, so
		// the review-due screen reported `total: 0` forever and a
		// document past its review date reached nobody.
		return $this->objectResolver->slugSearch()->search(
			register: IntakeRepository::REGISTER,
			schema: self::SCHEMA,
			filters: []
		);

	}//end searchGenerated()

	/**
	 * Record that somebody reviewed a document, and set the next date.
	 *
	 * @param string $uuid The document.
	 *
	 * @return array<string, mixed> The document, no longer due.
	 *
	 * @throws RuntimeException When there is no such document.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function markReviewed(string $uuid): array {
		$document = $this->storedFieldsKeepingSelf(row: $this->generatedDocument(uuid: $uuid));
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$document['reviewedAt'] = $now;

		$interval = trim((string)($document['reviewInterval'] ?? ''));
		if ($interval !== '') {
			$document['reviewDate'] = $this->reviewDate(interval: $interval, from: $now);
		}

		// The uuid goes out of the payload, not into it: OpenRegister takes it
		// as an argument, and a schema with hardValidation refuses a field it
		// never declared. `reviewedBy` is deliberately NOT written for the same
		// reason; who reviewed is in the audit trail, which is the one place
		// that cannot be edited afterwards.
		unset($document['uuid']);

		$this->storeReviewed(document: $document, uuid: $uuid);

		$document['uuid'] = $uuid;

		return $document;

	}//end markReviewed()

	/**
	 * Write the reviewed document back, mapping any failure to a RuntimeException.
	 *
	 * @param array<string, mixed> $document The document without its uuid.
	 * @param string               $uuid     The document's uuid.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the write fails.
	 */
	private function storeReviewed(array $document, string $uuid): void {
		try {
			$this->objectResolver->resolve()->saveObject(
				object: $document,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
					uuid: $uuid
				)
			);
		} catch (Throwable $e) {
			throw $this->failure(message: 'Could not record the review: ', previous: $e);
		}

	}//end storeReviewed()

	/**
	 * Read one generated document.
	 *
	 * @param string $uuid The document.
	 *
	 * @return mixed The stored row.
	 *
	 * @throws RuntimeException When it cannot be read, or there is no such document.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	private function generatedDocument(string $uuid): mixed {
		try {
			$found = $this->objectResolver->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: self::SCHEMA)
			);
		} catch (Throwable $e) {
			throw $this->failure(message: 'Could not read that document: ', previous: $e);
		}

		if ($found === null) {
			throw new RuntimeException(message: 'There is no generated document with that id.');
		}

		return $found;

	}//end generatedDocument()

	/**
	 * A RuntimeException that says what failed, followed by the cause's message.
	 *
	 * @param string    $message  What failed, ending in ': '.
	 * @param Throwable $previous The cause.
	 *
	 * @return RuntimeException The exception to throw.
	 */
	private function failure(string $message, Throwable $previous): RuntimeException {
		return new RuntimeException(message: $message . $previous->getMessage(), code: 0, previous: $previous);

	}//end failure()

}//end class
