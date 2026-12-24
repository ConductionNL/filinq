<?php

/**
 * Scan Batch Repository
 *
 * Reads and writes the `scanBatch` rows in the `filinq` register.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\ScanBatchRepositoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Stores and finds scanned batches.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 */
class ScanBatchRepository implements ScanBatchRepositoryInterface {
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
	 * Write one batch, creating it when its uuid is not known yet.
	 *
	 * @param array<string, mixed> $batch The batch.
	 * @param string $uuid The uuid to write under, or an empty string to create one.
	 *
	 * @return array<string, mixed> The stored batch.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function save(array $batch, string $uuid = ''): array {
		unset($batch['uuid']);

		$target = null;
		if ($uuid !== '') {
			$target = $uuid;
		}

		$stored = $this->store(batch: $batch, target: $target);

		$normalised = $this->storedFieldsKeepingSelf(row: $stored);
		if (($normalised['uuid'] ?? '') === '' && $uuid !== '') {
			$normalised['uuid'] = $uuid;
		}

		return $normalised;

	}//end save()

	/**
	 * Write the batch to OpenRegister, mapping any failure to a RuntimeException.
	 *
	 * @param array<string, mixed> $batch  The batch fields.
	 * @param string|null          $target The uuid to update, or null to create.
	 *
	 * @return mixed The stored object as OpenRegister returns it.
	 *
	 * @throws RuntimeException When the write fails.
	 */
	private function store(array $batch, ?string $target): mixed {
		try {
			return $this->objectResolver->resolve()->saveObject(
				object: $batch,
				options: $this->saveOptions(target: $target)
			);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'Could not store the scan batch: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

	}//end store()

	/**
	 * Build the save options that target the scan batch schema.
	 *
	 * @param string|null $target The uuid to update, or null to create.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(?string $target): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: ScanBatchService::SCHEMA),
			uuid: $target
		);

	}//end saveOptions()

	/**
	 * Find one batch by its uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array<string, mixed>|null The batch, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function find(string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		try {
			$object = $this->objectResolver->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: ScanBatchService::SCHEMA)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ScanBatchRepository] could not read one scan batch',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'error' => $e->getMessage()]
			);

			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->storedFieldsKeepingSelf(row: $object);

	}//end find()

	/**
	 * Find the batch of one file, whatever state it is in.
	 *
	 * @param int $fileId The Nextcloud file id of the delivered PDF.
	 *
	 * @return array<string, mixed>|null The batch, or null when the file is not one.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function findByFile(int $fileId): ?array {
		if ($fileId <= 0) {
			return null;
		}

		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` answers a slug with zero rows and no error, so
			// ScanIntakeController never found the existing batch and
			// re-splitting the same scanned PDF created a second one every
			// time instead of resuming.
			$results = $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: ScanBatchService::SCHEMA,
				filters: ['file' => $fileId]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ScanBatchRepository] could not read the batch of one file',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $e->getMessage()]
			);

			return null;
		}

		if (is_array($results) === false || $results === []) {
			return null;
		}

		return $this->storedFieldsKeepingSelf(row: $results[0]);

	}//end findByFile()
}//end class
