<?php

/**
 * Reads an OpenRegister object, merges enriched metadata into it and saves it back.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The read-merge-save step of metadata enrichment, minus the fields OpenRegister computes.
 *
 * @spec openspec/specs/metadata-enrichment/spec.md
 */
class EnrichedMetadataStore {
	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objects Resolves the OpenRegister schema mapper
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objects,
	) {

	}//end __construct()

	/**
	 * Read the object, merge the metadata into it and save it back.
	 *
	 * Security (C2): `_rbac:false` / `_multitenancy:false` are deliberately not
	 * passed, and system-context callers elevate via `runAsSystem()` instead of
	 * disabling the guards wholesale. That much is real and worth keeping.
	 *
	 * What each half buys:
	 *
	 *  - MULTITENANCY: organisation scoping applies.
	 *  - RBAC: every schema in `lib/Settings/filinq_register.json` declares an
	 *    `authorization` block, so OpenRegister checks the caller's read right
	 *    on find() and update right on saveObject() against that schema.
	 *
	 * That boundary is per schema, not per object. Do not treat it as an
	 * ownership check, and do not delete a caller-side ownership guard on the
	 * strength of it.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService The resolved OpenRegister object service
	 * @param array<string, mixed> $target The object UUID in OpenRegister ('objectId'), the register ID ('register'),
	 *                                     the schema ID ('schema') and the metadata to merge into the object ('metadata')
	 *
	 * @return mixed The saved ObjectEntity
	 *
	 * @throws DoesNotExistException If the object cannot be found.
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 */
	public function persist(\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService, array $target): mixed {
		['objectId' => $objectId, 'register' => $register, 'schema' => $schema, 'metadata' => $metadata] = $target;
		$object = $objectService->find(id: $objectId, options: new ObjectFindOptions(register: $register, schema: $schema));
		if ($object === null) {
			throw new DoesNotExistException('Object not found: ' . $objectId);
		}

		$stored = array_diff_key($object->getObject(), array_flip($this->readOnlyFields(schema: $schema)));
		$saveTarget = new ObjectFindTarget(register: $register, schema: $schema);

		return $objectService->saveObject(object: array_merge($stored, $metadata), options: new ObjectSaveOptions(target: $saveTarget));

	}//end persist()

	/**
	 * The schema's read-only fields: those marked `readOnly` or `computed`.
	 *
	 * A read returns computed values (an intake document's `daysLeft`), and
	 * OpenRegister refuses a save that carries a read-only field, so they are
	 * left out of the stored data that is written back. When the schema cannot
	 * be read, nothing is left out and the save behaves as before.
	 *
	 * @param string $schema The schema id or slug.
	 *
	 * @return array<int, string> The field names.
	 *
	 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#2-4
	 */
	private function readOnlyFields(string $schema): array {
		$readOnly = array_filter(
			$this->schemaProperties(schema: $schema),
			static fn (mixed $property): bool => is_array($property) === true
				&& (($property['readOnly'] ?? false) === true || isset($property['computed']) === true)
		);

		return array_map('strval', array_keys($readOnly));

	}//end readOnlyFields()

	/**
	 * The schema's properties, or none when the schema cannot be read.
	 *
	 * @param string $schema The schema id or slug.
	 *
	 * @return array<array-key, mixed> The properties, by name.
	 */
	private function schemaProperties(string $schema): array {
		try {
			$properties = $this->objects->schemaMapper()->find($schema)->getProperties();
		} catch (\Throwable) {
			return [];
		}

		if (is_array($properties) === false) {
			return [];
		}

		return $properties;

	}//end schemaProperties()
}//end class
