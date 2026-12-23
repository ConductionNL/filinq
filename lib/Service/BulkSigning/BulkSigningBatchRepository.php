<?php

/**
 * Bulk Signing Batch Repository
 *
 * Reads and writes `bulkSigningBatch` rows in the `filinq` register.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\BulkSigning
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-envelope-and-placement-data-live-in-the-signing-register-req-ddbsf-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\BulkSigning;

use OCP\AppFramework\Db\DoesNotExistException;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\IntakeRepository;
use OCA\Filinq\Service\ReadsStoredObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Throwable;

/**
 * Stores and finds bulk-send batches.
 *
 * Reads go through OpenRegister's RBAC: the schema grants read to nobody, so
 * only the batch's owner (the initiator who created it) and admins see one.
 *
 * @category Service
 * @package  OCA\Filinq\Service\BulkSigning
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-envelope-and-placement-data-live-in-the-signing-register-req-ddbsf-001
 */
class BulkSigningBatchRepository {
	use ReadsStoredObjectRows;

	/**
	 * Schema slug.
	 */
	public const SCHEMA = 'bulkSigningBatch';

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolves OpenRegister's ObjectService
	 *
	 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-envelope-and-placement-data-live-in-the-signing-register-req-ddbsf-001
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
	) {

	}//end __construct()

	/**
	 * Save a batch.
	 *
	 * @param array       $batch The batch fields
	 * @param string|null $uuid  The batch to overwrite, or null for a new one
	 *
	 * @return array The stored batch, with `uuid`
	 *
	 * @throws RuntimeException When OpenRegister refuses the write
	 *
	 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-envelope-and-placement-data-live-in-the-signing-register-req-ddbsf-001
	 */
	public function save(array $batch, ?string $uuid = null): array {
		unset($batch['uuid']);
		$target = null;
		if ($uuid !== null && $uuid !== '') {
			$target = $uuid;
		}

		try {
			$stored = $this->objectResolver->resolve()->saveObject(
				object: $batch,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
					uuid: $target
				)
			);
		} catch (Throwable $e) {
			throw new RuntimeException(message: 'Could not store the bulk send: ' . $e->getMessage(), code: 0, previous: $e);
		}

		$normalised = $this->storedFields(row: $stored);
		if (($normalised['uuid'] ?? '') === '' && $uuid !== null) {
			$normalised['uuid'] = $uuid;
		}

		return $normalised;

	}//end save()

	/**
	 * Find one batch.
	 *
	 * @param string $uuid The batch uuid
	 *
	 * @return array|null The batch, or null when absent
	 *
	 * @throws RuntimeException When the read fails
	 *
	 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-envelope-and-placement-data-live-in-the-signing-register-req-ddbsf-001
	 */
	public function find(string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		try {
			$object = $this->objectResolver->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: self::SCHEMA)
			);
		} catch (DoesNotExistException) {
			// No record with this id: the contract says null, not a read failure.
			return null;
		} catch (Throwable $e) {
			throw new RuntimeException(message: 'The bulk send could not be read: ' . $e->getMessage(), code: 0, previous: $e);
		}

		if ($object === null) {
			return null;
		}

		return $this->storedFields(row: $object);

	}//end find()

	/**
	 * List batches, newest first.
	 *
	 * @param string|null $createdBy Only this initiator's batches, or null for all
	 *
	 * @return list<array>
	 *
	 * @throws RuntimeException When the read fails
	 *
	 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-envelope-and-placement-data-live-in-the-signing-register-req-ddbsf-001
	 */
	public function list(?string $createdBy): array {
		$filters = [];
		if ($createdBy !== null) {
			$filters['createdBy'] = $createdBy;
		}

		try {
			// Slugs go through searchObjectsBySlug: searchObjects answers a slug with zero rows and no error.
			$results = $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: self::SCHEMA,
				filters: $filters
			);
		} catch (Throwable $e) {
			throw new RuntimeException(message: 'The bulk sends could not be read: ' . $e->getMessage(), code: 0, previous: $e);
		}

		$batches = $this->ownedBatches(results: (array) $results, createdBy: $createdBy);

		usort(
			$batches,
			static fn (array $a, array $b): int => strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? ''))
		);

		return $batches;

	}//end list()

	/**
	 * Map search rows to batches, keeping only the initiator's own.
	 *
	 * @param array<int|string, mixed> $results   The search rows
	 * @param string|null              $createdBy The initiator, or null for all
	 *
	 * @return list<array>
	 */
	private function ownedBatches(array $results, ?string $createdBy): array {
		$batches = [];
		foreach ($results as $result) {
			$batch = $this->storedFields(row: $result);
			// The filter is the search's; the owner check is ours.
			if ($createdBy === null || ($batch['createdBy'] ?? '') === $createdBy) {
				$batches[] = $batch;
			}
		}

		return $batches;

	}//end ownedBatches()
}//end class
