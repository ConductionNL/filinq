<?php

/**
 * Which redacted copy belongs to which original.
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
 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\IntakeRepository;
use OCA\Filinq\Service\ReadsStoredObjectRows;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads `anonymizationLink` rows, which pair a source file with its copy.
 */
class AnonymizationLinkReader {
	use ReadsStoredObjectRows;

	/**
	 * The schema these rows live in.
	 *
	 * @var string
	 */
	public const SCHEMA = 'anonymizationLink';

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
	 * The link for one source file, or null when it has no redacted copy.
	 *
	 * 🔴 A READ THAT FAILS RETURNS NULL, WHICH READS AS "NOT REDACTED YET" AND
	 * STOPS THE LIST. The other direction would compose a list over records
	 * whose redaction state nobody could confirm.
	 *
	 * @param int $sourceFileId The original's file id.
	 *
	 * @return array<string, mixed>|null The link.
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function forSource(int $sourceFileId): ?array {
		if ($sourceFileId <= 0) {
			return null;
		}

		$results = $this->linkRows(
			filters: ['sourceFileId' => $sourceFileId],
			failure: '[AnonymizationLinkReader] could not read the link, so the record counts as not ready'
		);
		if ($results === null || $results === []) {
			return null;
		}

		return $this->storedPayload(row: $results[0]);

	}//end forSource()

	/**
	 * The link whose redacted copy is this file, or null.
	 *
	 * @param int $anonymizedFileId The redacted copy's file id.
	 *
	 * @return array<string, mixed>|null The link, with its `uuid`.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-4.2
	 */
	public function forAnonymized(int $anonymizedFileId): ?array {
		if ($anonymizedFileId <= 0) {
			return null;
		}

		$results = $this->linkRows(
			filters: ['anonymizedFileId' => $anonymizedFileId],
			failure: '[AnonymizationLinkReader] could not read the link of a redacted copy'
		);

		return $this->linkOf(rows: $results, anonymizedFileId: $anonymizedFileId);

	}//end forAnonymized()

	/**
	 * The link in a row set whose redacted copy is this file, or null.
	 *
	 * @param array<int, mixed>|null $rows The candidate rows.
	 * @param int $anonymizedFileId The redacted copy's file id.
	 *
	 * @return array<string, mixed>|null The link, with its `uuid`.
	 *
	 * @spec exclude Shape adapter over an OpenRegister response.
	 */
	private function linkOf(?array $rows, int $anonymizedFileId): ?array {
		foreach ((array) $rows as $row) {
			$link = $this->withUuid(row: $row);
			if ((int) ($link['anonymizedFileId'] ?? 0) === $anonymizedFileId) {
				return $link;
			}
		}

		return null;
	}//end linkOf()

	/**
	 * The stored link object, for its OpenRegister ids only, or null.
	 *
	 * Read past RBAC on purpose: the answer never reaches a caller, it only
	 * tells the audit trail which register and schema the link lives in, and a
	 * denied caller's attempt must land on the same object as a granted one.
	 *
	 * @param string $linkId The link uuid.
	 *
	 * @return ObjectEntity|null The stored object, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-3.2
	 */
	public function storedObject(string $linkId): ?ObjectEntity {
		if ($linkId === '') {
			return null;
		}

		$entity = $this->findStored(linkId: $linkId);
		if ($entity instanceof ObjectEntity === false) {
			return null;
		}

		return $entity;

	}//end storedObject()

	/**
	 * Look one link up past RBAC, answering null when the read throws.
	 *
	 * @param string $linkId The link uuid.
	 *
	 * @return mixed The found entity, or null when the read failed.
	 *
	 * @spec exclude Read helper behind storedObject.
	 */
	private function findStored(string $linkId): mixed {
		try {
			return $this->objectResolver->resolve()->find(
				id: $linkId,
				options: new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->info(
				message: '[AnonymizationLinkReader] no stored link under this id',
				context: ['linkId' => $linkId, 'error' => $e->getMessage()]
			);

			return null;
		}

	}//end findStored()

	/**
	 * One link by its uuid, read as the caller, or null.
	 *
	 * @param string $linkId The link uuid.
	 *
	 * @return array<string, mixed>|null The link, with its `uuid`.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-3.1
	 */
	public function byId(string $linkId): ?array {
		if ($linkId === '') {
			return null;
		}

		$entity = $this->readable(linkId: $linkId);
		if ($entity === null) {
			return null;
		}

		$link = $this->withUuid(row: $entity);
		if (($link['uuid'] ?? '') === '') {
			$link['uuid'] = $linkId;
		}

		return $link;

	}//end byId()

	/**
	 * Read one link as the caller; null when it is missing or unreadable (logged).
	 *
	 * @param string $linkId The link uuid.
	 *
	 * @return mixed The stored row, or null.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-3.1
	 */
	private function readable(string $linkId): mixed {
		try {
			$options = new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: self::SCHEMA);
			return $this->objectResolver->resolve()->find(id: $linkId, options: $options);
		} catch (Throwable $e) {
			$this->logger->info(
				message: '[AnonymizationLinkReader] no readable link under this id',
				context: ['linkId' => $linkId, 'error' => $e->getMessage()]
			);

			return null;
		}

	}//end readable()

	/**
	 * The link rows matching a filter; null when the read fails (logged).
	 *
	 * 🔴 A READ THAT FAILS RETURNS NULL, WHICH READS AS "NOT REDACTED YET".
	 * 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
	 * `searchObjects` answers a slug with zero rows and no error, so every
	 * source file read as having no redacted copy and PublicationListComposer
	 * refused the whole list with "N of N records have no redacted copy yet"
	 * even when every one had been redacted.
	 *
	 * @param array<string, mixed> $filters The property filters.
	 * @param string $failure The log line when the read fails.
	 *
	 * @return array<int, mixed>|null The rows, or null when the read failed.
	 *
	 * @spec exclude Shape adapter over an OpenRegister response.
	 */
	private function linkRows(array $filters, string $failure): ?array {
		try {
			$results = $this->objectResolver->slugSearch()->search(register: IntakeRepository::REGISTER, schema: self::SCHEMA, filters: $filters);
		} catch (Throwable $e) {
			$this->logger->warning(message: $failure, context: $filters + ['error' => $e->getMessage()]);

			return null;
		}

		if (is_array($results) === false) {
			return [];
		}

		return $results;
	}//end linkRows()

	/**
	 * A normalised link that also carries its uuid.
	 *
	 * @param mixed $row The OpenRegister row.
	 *
	 * @return array<string, mixed> The link.
	 *
	 * @spec exclude Shape adapter over an OpenRegister response.
	 */
	private function withUuid(mixed $row): array {
		$link = $this->storedPayload(row: $row);
		$uuid = $this->rowUuid(row: $row);

		$link['uuid'] = (string) ($link['uuid'] ?? $uuid);
		if ($link['uuid'] === '') {
			$link['uuid'] = (string) ($link['@self']['id'] ?? $uuid);
		}

		return $link;

	}//end withUuid()

	/**
	 * The uuid a stored row carries: the entity's, otherwise the array row's ids.
	 *
	 * @param mixed $row The stored row.
	 *
	 * @return string The uuid, or an empty string.
	 */
	private function rowUuid(mixed $row): string {
		$uuid = $this->entityUuid(row: $row);
		if ($uuid === '' && is_array($row) === true) {
			return (string) ($row['@self']['id'] ?? ($row['uuid'] ?? ($row['id'] ?? '')));
		}

		return $uuid;

	}//end rowUuid()

	/**
	 * The uuid of an entity row.
	 *
	 * @param mixed $row The stored row.
	 *
	 * @return string The uuid, or an empty string when the row is no entity.
	 */
	private function entityUuid(mixed $row): string {
		if (is_object($row) === true && method_exists($row, 'getUuid') === true) {
			return (string) $row->getUuid();
		}

		return '';

	}//end entityUuid()
}//end class
