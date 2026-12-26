<?php

/**
 * Merge Job Repository
 *
 * Reads and writes the `mergeJob` rows in the `filinq` register. The merge
 * itself, the background job and the endpoint all see one job through this
 * class rather than three readings of the same row.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-merge/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\MergeJobStoreUnreadableException;
use OCA\Filinq\Kernel\Contracts\MergeJobRepositoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Stores and finds merge jobs.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-merge/spec.md
 */
class MergeJobRepository implements MergeJobRepositoryInterface {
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
	 * Create one job.
	 *
	 * @param array<string, mixed> $job The job to store.
	 *
	 * @return array<string, mixed> The stored job, with its uuid.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function create(array $job): array {
		return $this->write(job: $job, uuid: null);

	}//end create()

	/**
	 * Update one job.
	 *
	 * @param array<string, mixed> $job The job as it stands.
	 * @param string $uuid The job's uuid.
	 *
	 * @return array<string, mixed> The stored job.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function save(array $job, string $uuid): array {
		if ($uuid === '') {
			return $this->create(job: $job);
		}

		return $this->write(job: $job, uuid: $uuid);

	}//end save()

	/**
	 * Find one job by its uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array<string, mixed>|null The job, or null when there is none.
	 *
	 * @throws MergeJobStoreUnreadableException When the read failed, as opposed to finding nothing.
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function find(string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		$object = $this->readStored(uuid: $uuid);
		if ($object === null) {
			return null;
		}

		return $this->storedFieldsKeepingSelf(row: $object);

	}//end find()

	/**
	 * Read one stored merge job object, or null when OpenRegister has none.
	 *
	 * @param string $uuid The uuid, not empty.
	 *
	 * @return mixed The stored object, or null when there is none.
	 *
	 * @throws MergeJobStoreUnreadableException When the read failed, as opposed to finding nothing.
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	private function readStored(string $uuid): mixed {
		try {
			return $this->findStored(uuid: $uuid);
		} catch (DoesNotExistException $e) {
			// OpenRegister answers an id it has no object for by throwing,
			// not with null: that IS "no such merge".
			return null;
		} catch (Throwable $e) {
			// 🔴 A FAILED READ IS NOT "NO SUCH MERGE". Returning null here is
			// what told a polling caller their queued merge did not exist:
			// `show()` cannot tell it apart from an id nobody queued, so it
			// answered 404 and the client stopped polling a job that was
			// still in the queue. Raising keeps the two apart.
			throw $this->unreadable(
				failure: ['log' => 'could not read one merge job', 'message' => 'The merge job', 'context' => ['uuid' => $uuid]],
				error: $e
			);
		}//end try

	}//end readStored()

	/**
	 * Every job still queued, oldest first.
	 *
	 * @return array<int, array<string, mixed>> The queued jobs.
	 *
	 * @throws MergeJobStoreUnreadableException When the read failed, as opposed to finding nothing.
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	public function findQueued(): array {
		$results = $this->readQueue();

		if (is_array($results) === false) {
			return [];
		}

		$jobs = [];
		foreach ($results as $result) {
			$jobs[] = $this->storedFieldsKeepingSelf(row: $result);
		}

		return $jobs;

	}//end findQueued()

	/**
	 * Read the queued merge rows.
	 *
	 * @return mixed The raw search result.
	 *
	 * @throws MergeJobStoreUnreadableException When the read failed, as opposed to finding nothing.
	 */
	private function readQueue(): mixed {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` answers a slug with zero rows and no error, so
			// MergeDocumentsJob iterated nothing, logged nothing and reported
			// a clean run every interval while every queued merge sat there.
			return $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: DocumentMergeService::SCHEMA,
				filters: ['status' => DocumentMergeService::STATUS_QUEUED]
			);
		} catch (Throwable $e) {
			// 🔴 AN UNREADABLE QUEUE IS NOT AN EMPTY QUEUE. Returning an empty
			// list here let MergeDocumentsJob finish, log nothing and report a
			// clean run over a queue it never read. Raising makes the run fail
			// where the scheduler can see it.
			throw $this->unreadable(
				failure: ['log' => 'could not read the merge queue', 'message' => 'The merge queue', 'context' => []],
				error: $e
			);
		}//end try

	}//end readQueue()

	/**
	 * Find one stored merge job object in OpenRegister.
	 *
	 * @param string $uuid The uuid, not empty.
	 *
	 * @return mixed The stored object.
	 *
	 * @throws DoesNotExistException When OpenRegister has no object for the id.
	 */
	private function findStored(string $uuid): mixed {
		return $this->objectResolver->resolve()->find(
			id: $uuid,
			options: new ObjectFindOptions(
				register: IntakeRepository::REGISTER,
				schema: DocumentMergeService::SCHEMA
			)
		);

	}//end findStored()

	/**
	 * Log a failed read and build the exception that reports it.
	 *
	 * @param array{log: string, message: string, context: array<string, mixed>} $failure What could not be read.
	 * @param Throwable                                                            $error   The failure of the read.
	 *
	 * @return MergeJobStoreUnreadableException The exception to throw.
	 */
	private function unreadable(array $failure, Throwable $error): MergeJobStoreUnreadableException {
		$this->logger->warning(
			message: '[MergeJobRepository] '.$failure['log'],
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $failure['context'], ['error' => $error->getMessage()])
		);

		return new MergeJobStoreUnreadableException(
			message: $failure['message'].' could not be read: '.$error->getMessage(),
			code: 0,
			previous: $error
		);

	}//end unreadable()

	/**
	 * Write one job.
	 *
	 * @param array<string, mixed> $job The job.
	 * @param string|null $uuid The uuid to write under, or null to create one.
	 *
	 * @return array<string, mixed> The stored job.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/specs/document-merge/spec.md
	 */
	private function write(array $job, ?string $uuid): array {
		unset($job['uuid']);

		try {
			$stored = $this->objectResolver->resolve()->saveObject(
				object: $job,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: DocumentMergeService::SCHEMA),
					uuid: $uuid
				)
			);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'Could not store the merge job: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

		$normalised = $this->storedFieldsKeepingSelf(row: $stored);
		if (($normalised['uuid'] ?? '') === '' && $uuid !== null) {
			$normalised['uuid'] = $uuid;
		}

		return $normalised;

	}//end write()
}//end class
