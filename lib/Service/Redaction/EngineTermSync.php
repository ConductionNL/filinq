<?php

/**
 * filinq's prohibitions and standing consents, kept in OpenRegister's always and never lists.
 *
 * The term lists live in the engine (REQ-RWB-10), so opencatalogi and every
 * other app redacts what filinq's officers put on them. OpenRegister ships the
 * import itself (`FilinqPolicyImporter`, REQ-RPD-007): every prohibition
 * becomes an `always` rule and every entity-scoped consent a `never` rule,
 * keyed by the filinq uuid, so a second run writes nothing new. A filinq
 * object without a usable match rule is not imported; OpenRegister reports
 * its uuid, and the rule stays in filinq where `PolicyMatchService` still
 * applies it.
 *
 * A rule an officer deletes in filinq is switched off in the engine (not
 * deleted: the engine's copy keeps the record of what was redacted under it).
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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Moves filinq's term rules into OpenRegister's lists, and keeps them there.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Redaction
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class EngineTermSync {

	/**
	 * OpenRegister's import of filinq's lists (REQ-RPD-007).
	 */
	public const IMPORTER = 'OCA\OpenRegister\Service\RedactionPolicy\FilinqPolicyImporter';

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterServiceLocator $locator Resolves OpenRegister's services when it is installed.
	 * @param LoggerInterface            $logger  Logs a failed sync.
	 */
	public function __construct(
		private readonly OpenRegisterServiceLocator $locator,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Import filinq's lists into OpenRegister's.
	 *
	 * @return array{created: int, updated: int, unchanged: int, skipped: array<int, string>}|null
	 *     The counts and the uuids of the rules that stay in filinq; null when OpenRegister has no import.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function import(): ?array {
		$importer = $this->importer();
		if ($importer === null) {
			return null;
		}

		return self::countsOf(result: $importer->import());

	}//end import()

	/**
	 * OpenRegister's importer, or null when this OpenRegister has none.
	 *
	 * @return object|null The importer.
	 */
	private function importer(): ?object {
		try {
			$importer = $this->locator->get(className: self::IMPORTER);
		} catch (Throwable $e) {
			$this->logger->info('EngineTermSync: OpenRegister has no term list import', ['error' => $e->getMessage()]);
			return null;
		}

		if (is_object($importer) === false || method_exists($importer, 'import') === false) {
			return null;
		}

		return $importer;

	}//end importer()

	/**
	 * The import's counts and the uuids it skipped, or null for an answer that is not one.
	 *
	 * @param mixed $result What OpenRegister's import returned.
	 *
	 * @return array{created: int, updated: int, unchanged: int, skipped: array<int, string>}|null The result.
	 */
	private static function countsOf(mixed $result): ?array {
		if (is_array($result) === false) {
			return null;
		}

		return [
			'created' => (int)($result['created'] ?? 0),
			'updated' => (int)($result['updated'] ?? 0),
			'unchanged' => (int)($result['unchanged'] ?? 0),
			'skipped' => array_values(array_filter((array)($result['skipped'] ?? []), 'is_string')),
		];

	}//end countsOf()

	/**
	 * Bring a rule an officer just saved in filinq into the engine; a failure is logged, never thrown.
	 *
	 * The save in filinq stands either way: the next save, or the repair step on
	 * the next upgrade, imports it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function afterSave(): void {
		try {
			$this->import();
		} catch (Throwable $e) {
			$this->logger->warning('EngineTermSync: a saved rule did not reach OpenRegister', ['error' => $e->getMessage()]);
		}

	}//end afterSave()

	/**
	 * Switch off the engine's copy of a rule an officer deleted in filinq.
	 *
	 * @param string $uuid The filinq rule's uuid.
	 *
	 * @return bool True when the engine held a copy that is now off.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function retire(string $uuid): bool {
		if ($uuid === '') {
			return false;
		}

		try {
			return $this->retireAsSystem(uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->warning(
				'EngineTermSync: a deleted rule is still on in OpenRegister',
				['uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end retire()

	/**
	 * Switch the engine's copy of a rule off, as the system user.
	 *
	 * @param string $uuid The filinq rule's uuid.
	 *
	 * @return bool True when the engine held a copy that is now off.
	 */
	private function retireAsSystem(string $uuid): bool {
		$objects = $this->locator->get(className: ObjectServiceInterface::class);
		if (($objects instanceof ObjectServiceInterface) === false) {
			return false;
		}

		return (bool)(new SystemContextSeam(logger: $this->logger))->run(
			objectService: $objects,
			reason: 'a term rule deleted in filinq is switched off in the redaction policy',
			operation: fn (): bool => $this->switchOff(objects: $objects, uuid: $uuid)
		);
	}//end retireAsSystem()

	/**
	 * Save every engine copy of one filinq rule with `active: false`.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param string                 $uuid    The filinq rule's uuid.
	 *
	 * @return bool True when a copy was switched off.
	 */
	private function switchOff(ObjectServiceInterface $objects, string $uuid): bool {
		$result = (new SlugSearch(objects: $objects))->search(
			register: EngineTermRules::REGISTER,
			schema: EngineTermRules::SCHEMA,
			filters: ['source' => $uuid]
		);

		$copies = self::liveCopies(result: $result, uuid: $uuid);
		$target = new ObjectFindTarget(register: EngineTermRules::REGISTER, schema: EngineTermRules::SCHEMA);
		foreach ($copies as $copyUuid => $copy) {
			$copy['active'] = false;
			$objects->saveObject(object: $copy, options: new ObjectSaveOptions(target: $target, uuid: $copyUuid));
		}

		return $copies !== [];

	}//end switchOff()

	/**
	 * The engine copies of one filinq rule that are still on, by their own uuid, without `@self`.
	 *
	 * @param mixed  $result What the search returned.
	 * @param string $uuid   The filinq rule's uuid.
	 *
	 * @return array<string, array<string, mixed>> The copies.
	 */
	private static function liveCopies(mixed $result, string $uuid): array {
		$copies = [];
		foreach ((array)$result as $copy) {
			$copy = self::rowOf(object: $copy);
			if (($copy['source'] ?? null) === $uuid && ($copy['active'] ?? true) !== false) {
				$copyUuid = (string)($copy['@self']['id'] ?? $copy['id'] ?? '');
				unset($copy['@self'], $copy['id']);
				$copies[$copyUuid] = $copy;
			}
		}

		return $copies;

	}//end liveCopies()

	/**
	 * An OpenRegister object as an array with its `@self`.
	 *
	 * @param mixed $object What OpenRegister returned.
	 *
	 * @return array<string, mixed> The row; [] for nothing.
	 */
	private static function rowOf(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$object = $object->jsonSerialize();
		}

		if (is_array($object) === false) {
			return [];
		}

		return $object;

	}//end rowOf()
}//end class
