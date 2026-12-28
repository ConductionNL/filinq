<?php

/**
 * Entity Id Expander
 *
 * Turns a request entity named by its id into the occurrences the file records for it.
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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * An `entities[]` entry may name an entity by `entityId` instead of by its text.
 *
 * The anonymiser redacts by text, so an id is replaced by one entry per occurrence the
 * entity relations record for that id in the file. An id the file does not hold expands
 * to nothing, which covers nothing in the prohibition gate.
 *
 * @spec openspec/changes/prohibition-gate-entity-id-match/specs/anonymization/spec.md
 */
class EntityIdExpander {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface          $logger  Logger for a failed relation lookup.
	 * @param OpenRegisterServiceLocator $locator Resolver for the entity relation mapper.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterServiceLocator $locator,
	) {
	}//end __construct()

	/**
	 * Replace every id-only entry of a run's entities by the occurrences the file records for it.
	 *
	 * @param AnonymizeRun $run The run.
	 *
	 * @return AnonymizeRun The same run, or a copy with the expanded entities.
	 *
	 * @spec openspec/changes/prohibition-gate-entity-id-match/specs/anonymization/spec.md
	 */
	public function expandRun(AnonymizeRun $run): AnonymizeRun {
		if ($this->hasIdOnlyEntry(entities: $run->entities) === false) {
			return $run;
		}

		return new AnonymizeRun(
			fileId: $run->fileId,
			entities: $this->expand(entities: $run->entities, relations: $this->relationsOf(fileId: $run->fileId)),
			overrides: $run->overrides,
			options: $run->options
		);
	}//end expandRun()

	/**
	 * Expand id-only entries against the file's relation rows.
	 *
	 * @param array<int, array<string, mixed>> $entities  The request's entities[].
	 * @param array<int, mixed>                $relations The file's entity relation rows.
	 *
	 * @return array<int, array<string, mixed>> Entries with text stay as they are; an id-only entry
	 *                                          becomes one entry per recorded occurrence.
	 *
	 * @spec openspec/changes/prohibition-gate-entity-id-match/specs/anonymization/spec.md
	 */
	public function expand(array $entities, array $relations): array {
		$expanded = [];
		foreach ($entities as $entity) {
			if ($this->isIdOnly(entity: $entity) === false) {
				$expanded[] = $entity;
				continue;
			}

			foreach ($this->occurrencesOf(entityId: (int)$entity['entityId'], relations: $relations) as $occurrence) {
				$expanded[] = array_merge($entity, $occurrence);
			}
		}

		return $expanded;
	}//end expand()

	/**
	 * Whether any entry names an entity by id only.
	 *
	 * @param array<int, array<string, mixed>> $entities The request's entities[].
	 *
	 * @return bool True when one does.
	 */
	private function hasIdOnlyEntry(array $entities): bool {
		foreach ($entities as $entity) {
			if (is_array($entity) === true && $this->isIdOnly(entity: $entity) === true) {
				return true;
			}
		}

		return false;
	}//end hasIdOnlyEntry()

	/**
	 * Whether an entry carries an entity id and no text.
	 *
	 * @param array<string, mixed> $entity One entities[] entry.
	 *
	 * @return bool True for an id without a value or text.
	 */
	private function isIdOnly(array $entity): bool {
		$text = (string)($entity['value'] ?? $entity['text'] ?? '');
		return $text === '' && (int)($entity['entityId'] ?? 0) > 0;
	}//end isIdOnly()

	/**
	 * The text and type of every occurrence recorded for an entity id.
	 *
	 * @param int               $entityId  The entity id.
	 * @param array<int, mixed> $relations The file's relation rows.
	 *
	 * @return array<int, array<string, string>> One {value, type} per occurrence.
	 */
	private function occurrencesOf(int $entityId, array $relations): array {
		$occurrences = [];
		foreach ($relations as $raw) {
			$row = $this->rowOf(raw: $raw);
			if ((int)($row['entity_id'] ?? $row['entityId'] ?? 0) !== $entityId) {
				continue;
			}

			$value = (string)($row['entity_value'] ?? $row['entityValue'] ?? '');
			if ($value === '') {
				continue;
			}

			$occurrences[] = [
				'value' => $value,
				'type' => (string)($row['entity_type'] ?? $row['entityType'] ?? ''),
			];
		}

		return $occurrences;
	}//end occurrencesOf()

	/**
	 * A relation row as an array.
	 *
	 * @param mixed $raw An array, or an object that serialises to one.
	 *
	 * @return array<string, mixed> The row's fields.
	 */
	private function rowOf(mixed $raw): array {
		if (is_object($raw) === true && method_exists($raw, 'jsonSerialize') === true) {
			return $raw->jsonSerialize();
		}

		return (array)$raw;
	}//end rowOf()

	/**
	 * The file's entity relation rows; none when OpenRegister cannot answer.
	 *
	 * A failed lookup expands every id to nothing, so the gate refuses the run rather than let an
	 * id pass without its text being redacted.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function relationsOf(int $fileId): array {
		try {
			$mapper = $this->locator->get(className: 'OCA\OpenRegister\Db\EntityRelationMapper');
			return (array)$mapper->findEntitiesForFile($fileId);
		} catch (Throwable $e) {
			$this->logger->warning('EntityIdExpander: relation lookup failed', ['fileId' => $fileId, 'error' => $e->getMessage()]);
			return [];
		}
	}//end relationsOf()
}//end class
