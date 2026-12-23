<?php

/**
 * The record that a person looked at this detection run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\IntakeRepository;
use OCA\Filinq\Service\ReadsStoredObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Reads and writes `redactionReviewMark` rows in the `filinq` register.
 */
class RedactionReviewMarkRepository {
	use ReadsStoredObjectRows;

	/**
	 * The schema these rows live in.
	 *
	 * @var string
	 */
	public const SCHEMA = 'redactionReviewMark';

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface               $logger         Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The mark covering one document, or null when there is none.
	 *
	 * 🔴 A READ THAT FAILS RETURNS NULL, AND NULL REFUSES. The gate treats an
	 * absent mark as "nobody has checked this", so an OpenRegister that is down
	 * stops output rather than waving it through. That is the opposite of the
	 * usual convenience and it is the only safe direction here.
	 *
	 * @param string $document The document the mark is about.
	 *
	 * @return array<string, mixed>|null The mark.
	 *
	 * @spec openspec/changes/redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function findFor(string $document): ?array {
		if (trim($document) === '') {
			return null;
		}

		$results = $this->readMarks(document: $document);
		if (is_array($results) === false || $results === []) {
			return null;
		}

		return $this->latestOf(rows: $results);

	}//end findFor()

	/**
	 * Read the marks stored for one document; null when the read fails, which refuses output.
	 *
	 * @param string $document The document the marks are about.
	 *
	 * @return mixed The rows OpenRegister answered, or null.
	 */
	private function readMarks(string $document): mixed {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// OpenRegister's `searchObjects` has a numeric-ID contract on
			// `@self.register` and `@self.schema` and answers a slug with zero
			// rows and no error. Here that failed in the safe direction and so
			// stayed invisible: every mark read as absent, so every document
			// was refused output forever, including the ones somebody had
			// checked. The sibling `DownloadAgreementRepository` had the same
			// call and failed the other way, which is how it was found.
			$results = $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: self::SCHEMA,
				filters: ['document' => $document]
			);
		} catch (Throwable $e) {
			$this->readFailed(document: $document, error: $e);

			return null;
		}

		return $results;

	}//end readMarks()

	/**
	 * Log a failed read of the review mark; the caller refuses output.
	 *
	 * @param string    $document The document the mark is about.
	 * @param Throwable $error    What went wrong.
	 *
	 * @return void
	 */
	private function readFailed(string $document, Throwable $error): void {
		$this->logger->warning(
			message: '[RedactionReviewMarkRepository] could not read the review mark, so output is refused',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'document' => $document,
				'error' => $error->getMessage(),
			]
		);

	}//end readFailed()

	/**
	 * Write one mark.
	 *
	 * @param array<string, mixed> $mark The mark.
	 *
	 * @return array<string, mixed> The stored mark.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function save(array $mark): array {
		try {
			$stored = $this->objectResolver->resolve()->saveObject(
				object: $mark,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA))
			);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'The check could not be recorded, so the document stays unapproved: '.$e->getMessage(),
				code: 0,
				previous: $e
			);
		}

		return $this->storedFieldsKeepingSelf(row: $stored);

	}//end save()

	/**
	 * The most recently checked row of several.
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return array<string, mixed>|null The latest.
	 *
	 * @spec exclude Selection helper behind findFor().
	 */
	private function latestOf(array $rows): ?array {
		$stored = array_filter(
			array_map(fn (mixed $row): array => $this->storedFieldsKeepingSelf(row: $row), $rows),
			static fn (array $fields): bool => $fields !== []
		);

		return array_reduce(
			$stored,
			function (?array $latest, array $fields): array {
				if ($latest === null || (string)($fields['checkedAt'] ?? '') > (string)($latest['checkedAt'] ?? '')) {
					return $fields;
				}

				return $latest;
			}
		);

	}//end latestOf()
}//end class
