<?php

/**
 * Contract repository
 *
 * Reads and writes contract objects through OpenRegister as the caller, so
 * OpenRegister's authorization decides who reaches a contract: a contract the
 * caller cannot read is not found.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Contract
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-30-contract-lifecycle-management/tasks.md#2-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Contract;

use OCA\Filinq\Kernel\Contracts\ContractRepositoryInterface;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\IntakeRepository;
use OCA\Filinq\Service\ReadsStoredObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Throwable;

/**
 * Contract storage in the filinq register.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Contract
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-30-contract-lifecycle-management/specs/contract-lifecycle-management/spec.md#requirement-contract-is-a-first-class-openregister-object-req-ddclm-001
 */
class ContractRepository implements ContractRepositoryInterface {
	use ReadsStoredObjectRows;

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolves OpenRegister's ObjectService.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
	) {

	}//end __construct()

	/**
	 * A contract the caller can read, or null.
	 *
	 * @param string $uuid The contract uuid.
	 *
	 * @return array<string, mixed>|null The contract fields with `uuid`.
	 *
	 * @spec openspec/changes/archive/2026-09-30-contract-lifecycle-management/tasks.md#2-3
	 */
	public function find(string $uuid): ?array {
		if (trim($uuid) === '') {
			return null;
		}

		try {
			$object = $this->objectResolver->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: IntakeRepository::REGISTER, schema: self::SCHEMA)
			);
		} catch (Throwable) {
			// Not found and not allowed read the same, so nobody learns a contract exists.
			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->storedFields(row: $object);

	}//end find()

	/**
	 * Save a whole contract (every field carried, never a partial object).
	 *
	 * @param array<string, mixed> $contract The contract fields.
	 * @param string|null          $uuid     The uuid to update, or null to create.
	 *
	 * @return array<string, mixed> The stored contract with `uuid`.
	 *
	 * @throws RuntimeException When OpenRegister refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-09-30-contract-lifecycle-management/tasks.md#2-1
	 */
	public function save(array $contract, ?string $uuid=null): array {
		unset($contract['uuid'], $contract['@self'], $contract['id']);
		$target = $uuid;
		if ($uuid === '') {
			$target = null;
		}

		$stored = $this->write(contract: $contract, target: $target);

		$normalised = $this->storedFields(row: $stored);
		if (($normalised['uuid'] ?? '') === '' && $uuid !== null) {
			$normalised['uuid'] = $uuid;
		}

		return $normalised;

	}//end save()

	/**
	 * Write the contract to OpenRegister.
	 *
	 * @param array<string, mixed> $contract The contract fields.
	 * @param string|null          $target   The uuid to update, or null to create.
	 *
	 * @return mixed The stored row.
	 *
	 * @throws RuntimeException When OpenRegister refuses the write.
	 */
	private function write(array $contract, ?string $target): mixed {
		try {
			return $this->objectResolver->resolve()->saveObject(object: $contract, options: self::saveOptions(target: $target));
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'The contract could not be saved: ' . $e->getMessage(),
				code: 422,
				previous: $e
			);
		}

	}//end write()

	/**
	 * The save options for a contract in the intake register.
	 *
	 * @param string|null $target The uuid to update, or null to create.
	 *
	 * @return ObjectSaveOptions
	 */
	private static function saveOptions(?string $target): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
			uuid: $target
		);

	}//end saveOptions()
}//end class
