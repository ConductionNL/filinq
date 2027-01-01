<?php

/**
 * The documentShare records in Filinq's register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Share
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Share;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use RuntimeException;
use Throwable;

/**
 * Saves and reads documentShare objects through OpenRegister.
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.2
 */
class DocumentShareStore {

	/**
	 * Filinq's register.
	 *
	 * @var string
	 */
	public const REGISTER = 'filinq';

	/**
	 * The share record schema.
	 *
	 * @var string
	 */
	public const SCHEMA = 'documentShare';

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objects OpenRegister's object service.
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objects,
	) {

	}//end __construct()

	/**
	 * Save a share record.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string|null          $uuid   The record's uuid, or null for a new one.
	 *
	 * @return array<string, mixed> The saved record, with its uuid.
	 *
	 * @throws RuntimeException When OpenRegister refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.2
	 */
	public function save(array $record, ?string $uuid = null): array {
		unset($record['uuid'], $record['@self']);
		if ($uuid === '') {
			$uuid = null;
		}

		$stored = $this->write(record: $record, uuid: $uuid);

		if (($stored['uuid'] ?? '') === '' && $uuid !== null) {
			$stored['uuid'] = $uuid;
		}

		return $stored;

	}//end save()

	/**
	 * Write a share record to OpenRegister.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string|null          $uuid   The record's uuid, or null for a new one.
	 *
	 * @return array<string, mixed> The stored record.
	 *
	 * @throws RuntimeException When OpenRegister refuses the write.
	 */
	private function write(array $record, ?string $uuid): array {
		try {
			return $this->normalise(
				row: $this->objects->resolve()->saveObject(object: $record, options: $this->saveOptions(uuid: $uuid), _rbac: false)
			);
		} catch (Throwable $e) {
			throw new RuntimeException('OpenRegister refused the share record: ' . $e->getMessage(), 500, $e);
		}

	}//end write()

	/**
	 * The options of a share record write.
	 *
	 * @param string|null $uuid The record's uuid, or null for a new one.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(?string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
			uuid: $uuid,
			actor: new SaveActor(unowned: true)
		);

	}//end saveOptions()

	/**
	 * One share record.
	 *
	 * @param string $uuid The record's uuid.
	 *
	 * @return array<string, mixed>|null The record, or null when it does not exist.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	public function find(string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		$row = $this->fetchRow(uuid: $uuid);
		if ($row === null) {
			return null;
		}

		$record = $this->normalise(row: $row);
		if ($record === []) {
			return null;
		}

		return $record;

	}//end find()

	/**
	 * The row OpenRegister holds for a uuid, or null when it cannot be read.
	 *
	 * @param string $uuid The record's uuid.
	 *
	 * @return mixed The row, or null.
	 */
	private function fetchRow(string $uuid): mixed {
		try {
			return $this->objects->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA)
			);
		} catch (Throwable) {
			return null;
		}
	}//end fetchRow()

	/**
	 * Every share record that is still active, for the job that closes them.
	 *
	 * Read without the caller's rights: the job runs without a session.
	 *
	 * @return array<int, array<string, mixed>> The active records, each with its uuid.
	 *
	 * @throws RuntimeException When OpenRegister cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.5
	 */
	public function active(): array {
		$records = [];
		foreach ($this->rows(filters: ['status' => 'active']) as $row) {
			$record = $this->normalise(row: $row);
			if (($record['uuid'] ?? '') !== '' && ($record['status'] ?? '') === 'active') {
				$records[] = $record;
			}
		}

		return $records;

	}//end active()

	/**
	 * Every share record, newest first, or only those one person made.
	 *
	 * Read without the caller's rights: the caller decides whose records it may list.
	 *
	 * @param string|null $sharedBy Only the records this user made, or null for all of them.
	 *
	 * @return array<int, array<string, mixed>> The records, each with its uuid.
	 *
	 * @throws RuntimeException When OpenRegister cannot be read.
	 *
	 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
	 */
	public function listAll(?string $sharedBy = null): array {
		$filters = [];
		if ($sharedBy !== null) {
			$filters['sharedBy'] = $sharedBy;
		}

		$records = array_map(fn (mixed $row): array => $this->normalise(row: $row), $this->rows(filters: $filters));
		$records = array_values(array_filter($records, static fn (array $record): bool => ($record['uuid'] ?? '') !== ''));
		usort($records, static fn (array $first, array $second): int => strcmp((string) ($second['sharedAt'] ?? ''), (string) ($first['sharedAt'] ?? '')));

		return $records;

	}//end listAll()

	/**
	 * The rows of share records that match the filters; empty when the answer is not a list.
	 *
	 * @param array<string, string> $filters The field values to match.
	 *
	 * @return array<int, mixed> The raw rows.
	 *
	 * @throws RuntimeException When the records cannot be read (500).
	 */
	private function rows(array $filters): array {
		try {
			// Slugs go through searchObjectsBySlug: searchObjects reads them as ids.
			$rows = $this->objects->slugSearch(_rbac: false, _multitenancy: false)->search(
				register: self::REGISTER,
				schema: self::SCHEMA,
				filters: $filters
			);
		} catch (Throwable $e) {
			throw new RuntimeException('The share records could not be read: ' . $e->getMessage(), 500, $e);
		}

		if (is_array($rows) === false) {
			return [];
		}

		return $rows;
	}//end rows()

	/**
	 * A stored row as a plain array with its uuid on top.
	 *
	 * @param mixed $row The row OpenRegister answered.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.2
	 */
	private function normalise(mixed $row): array {
		$data = $row;
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$data = $row->jsonSerialize();
		}

		if (is_array($data) === false) {
			return [];
		}

		$uuid = (string) ($data['uuid'] ?? ($data['@self']['id'] ?? ($data['id'] ?? '')));
		if ($uuid !== '') {
			$data['uuid'] = $uuid;
		}

		return $data;

	}//end normalise()
}//end class
