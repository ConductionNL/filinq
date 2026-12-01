<?php

/**
 * OpenRegister's review gate surface, as filinq's WorkbenchEngineBridge uses it.
 *
 * Mirrors OpenRegister main (redaction-release-safeguards REQ-RRS-002 and the
 * four-eyes rule of openregister#11505): the review mark entity and mapper, the
 * run fingerprint, the anonymise request object with `fourEyes`, and the
 * refusal the gate throws.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Filinq\Tests
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception {

	if (class_exists(ReviewRequiredException::class) === false) {
		/**
		 * The review gate's refusal (answered 409 by OpenRegister's endpoint).
		 */
		class ReviewRequiredException extends \Exception {
			public const NO_MARK = 'no-mark';
			public const UNDECIDED_ENTITIES = 'undecided-entities';
			public const STALE_MARK = 'stale-mark';
			public const SAME_PERSON = 'four-eyes-same-person';
			public const ANONYMISER_UNKNOWN = 'four-eyes-anonymiser-unknown';

			/**
			 * Constructor.
			 *
			 * @param string $reason    The reason.
			 * @param int    $undecided Undecided detections.
			 * @param string $message   The message.
			 */
			public function __construct(
				public readonly string $reason,
				public readonly int $undecided,
				string $message,
			) {
				parent::__construct(message: $message);
			}
		}
	}
}

namespace OCA\OpenRegister\Db {

	if (class_exists(RedactionReviewMark::class) === false) {
		/**
		 * A review mark: who checked which detection run of a file.
		 */
		class RedactionReviewMark {
			/** @var array<string, mixed> */
			public array $fields = [];

			/**
			 * Setter/getter passthrough, as an OCP Entity.
			 *
			 * @param string            $name The method.
			 * @param array<int, mixed> $args The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $args): mixed {
				$field = lcfirst(substr($name, 3));
				if (str_starts_with($name, 'set') === true) {
					$this->fields[$field] = $args[0];
					return null;
				}

				return ($this->fields[$field] ?? null);
			}
		}
	}

	if (class_exists(RedactionReviewMarkMapper::class) === false) {
		/**
		 * The review mark store.
		 */
		class RedactionReviewMarkMapper {
			/**
			 * Insert a mark.
			 *
			 * @param mixed $entity The mark.
			 *
			 * @return mixed
			 */
			public function insert(mixed $entity): mixed {
				return $entity;
			}

			/**
			 * The latest mark of a file.
			 *
			 * @param int $fileId The file.
			 *
			 * @return mixed
			 */
			public function findLatestForFile(int $fileId): mixed {
				return null;
			}
		}
	}
}

namespace OCA\OpenRegister\Service\Anonymisation {

	if (class_exists(RedactionRunFingerprint::class) === false) {
		/**
		 * The fingerprint of what a detection run found (OpenRegister's algorithm).
		 */
		final class RedactionRunFingerprint {
			/**
			 * The fingerprint of a run's detections.
			 *
			 * @param list<array<string, mixed>> $detections Rows with entity_type, entity_value, position_start.
			 *
			 * @return string
			 */
			public static function of(array $detections): string {
				$lines = [];
				foreach ($detections as $detection) {
					$lines[] = implode(
						'|',
						[
							strtoupper((string)($detection['entity_type'] ?? '')),
							hash('sha256', mb_strtolower(trim((string)($detection['entity_value'] ?? '')))),
							(string)(int)($detection['position_start'] ?? 0),
						]
					);
				}

				$lines = array_values(array_unique($lines));
				sort($lines, SORT_STRING);

				return hash('sha256', implode("\n", $lines));
			}
		}
	}
}

namespace OCA\OpenRegister\Service\File {

	if (class_exists(DocumentAnonymization::class) === false) {
		/**
		 * One anonymise call's request.
		 */
		final class DocumentAnonymization {
			/**
			 * Constructor.
			 *
			 * @param array<int, mixed> $entities          The entities.
			 * @param string            $scope             The scope.
			 * @param string|null       $fileKey           The dossier key.
			 * @param bool|null         $preserveStructure Keep the tag structure.
			 * @param bool|null         $fourEyes          Four eyes on this run.
			 */
			public function __construct(
				public readonly array $entities,
				public readonly string $scope='document',
				public readonly ?string $fileKey=null,
				public readonly ?bool $preserveStructure=null,
				public readonly ?bool $fourEyes=null,
			) {
			}
		}
	}
}
