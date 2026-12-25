<?php

/**
 * Print Job Repository
 *
 * Reads and writes the `printJob` rows in the `filinq` register. The service,
 * the background job, the endpoint and the repair step all see one job through
 * this class.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/print-preview/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\AppFramework\Db\DoesNotExistException;
use OCA\Filinq\Kernel\Contracts\PrintJobRepositoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use RuntimeException;
use Throwable;

/**
 * Stores and finds print jobs.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/print-preview/spec.md
 */
class PrintJobRepository implements PrintJobRepositoryInterface {
	use ReadsStoredObjectRows;

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
	) {

	}//end __construct()

	/**
	 * Write one job, creating it when it has no uuid yet.
	 *
	 * @param array<string, mixed> $job  The job
	 * @param string|null          $uuid The uuid to write under, or null to let OpenRegister pick one
	 *
	 * @return array<string, mixed> The stored job, with its uuid.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-09-29-print-jobs-in-the-app/tasks.md#task-1.2
	 */
	public function save(array $job, ?string $uuid = null): array {
		unset($job['uuid']);

		if ($uuid === '') {
			$uuid = null;
		}

		$stored = $this->write(job: $job, uuid: $uuid);

		return $this->keepAskedUuid(job: $this->storedFields(row: $stored), uuid: $uuid);

	}//end save()

	/**
	 * How a print job is written: into its schema, under the uuid asked for, without an owner of its own.
	 *
	 * @param string|null $uuid The uuid to write under, or null for a new job.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(?string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
			uuid: $uuid,
			actor: new SaveActor(unowned: true)
		);

	}//end saveOptions()

	/**
	 * The stored job, carrying the uuid asked for when the store answered without one.
	 *
	 * @param array<string, mixed> $job  The stored job.
	 * @param string|null          $uuid The uuid asked for.
	 *
	 * @return array<string, mixed> The job.
	 */
	private function keepAskedUuid(array $job, ?string $uuid): array {
		if (($job['uuid'] ?? '') === '' && $uuid !== null) {
			$job['uuid'] = $uuid;
		}

		return $job;

	}//end keepAskedUuid()

	/**
	 * Writes the job through OpenRegister, turning any failure into a RuntimeException.
	 *
	 * @param array<string, mixed> $job  The job fields, without uuid.
	 * @param string|null          $uuid The uuid to write under, or null for a new job.
	 *
	 * @return mixed What OpenRegister stored.
	 *
	 * @throws RuntimeException When the write fails.
	 */
	private function write(array $job, ?string $uuid): mixed {
		try {
			return $this->objectResolver->resolve()->saveObject(
				object: $job,
				options: $this->saveOptions(uuid: $uuid),
				_rbac: false
			);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'Could not store the print job: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

	}//end write()

	/**
	 * Find one job by its uuid.
	 *
	 * @param string $uuid The uuid
	 *
	 * @return array<string, mixed>|null The job, or null when there is none.
	 *
	 * @throws RuntimeException When the read failed, as opposed to finding nothing.
	 *
	 * @spec openspec/changes/archive/2026-09-29-print-jobs-in-the-app/tasks.md#task-1.2
	 */
	public function find(string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		try {
			$object = $this->objectResolver->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
				_rbac: false
			);
		} catch (DoesNotExistException) {
			// No record with this id: the contract says null, not a read failure.
			return null;
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'The print job could not be read: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

		if ($object === null) {
			return null;
		}

		return $this->storedFields(row: $object);

	}//end find()

	/**
	 * Every job one user sent, newest first.
	 *
	 * @param string $userId The user
	 *
	 * @return array<int, array<string, mixed>> The user's jobs.
	 *
	 * @throws RuntimeException When the read failed, as opposed to finding nothing.
	 *
	 * @spec openspec/changes/archive/2026-09-29-print-jobs-in-the-app/tasks.md#task-1.3
	 */
	public function findForUser(string $userId): array {
		if ($userId === '') {
			return [];
		}

		try {
			// Slugs go through searchObjectsBySlug: searchObjects answers a
			// slug with zero rows and no error.
			$results = $this->objectResolver->slugSearch(_rbac: false)->search(
				register: IntakeRepository::REGISTER,
				schema: self::SCHEMA,
				filters: ['requestedBy' => $userId]
			);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'The print jobs could not be read: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

		return $this->ownJobsNewestFirst(rows: (array) $results, userId: $userId);

	}//end findForUser()

	/**
	 * The jobs among the rows that the user requested, newest first.
	 *
	 * @param array<int|string, mixed> $rows   The rows the search returned.
	 * @param string                   $userId The requester, not empty.
	 *
	 * @return array<int, array<string, mixed>> The user's own jobs, newest first.
	 *
	 * @spec openspec/changes/archive/2026-09-29-print-jobs-in-the-app/tasks.md#task-1.3
	 */
	private function ownJobsNewestFirst(array $rows, string $userId): array {
		$jobs = [];
		foreach ($rows as $result) {
			$job = $this->storedFields(row: $result);
			// The filter is the search's; the owner check is ours, so a search
			// that ignored the filter still lists nobody else's job.
			if (($job['requestedBy'] ?? '') === $userId) {
				$jobs[] = $job;
			}
		}

		usort(
			$jobs,
			static fn (array $a, array $b): int => strcmp((string) ($b['requestedAt'] ?? ''), (string) ($a['requestedAt'] ?? ''))
		);

		return $jobs;

	}//end ownJobsNewestFirst()
}//end class
