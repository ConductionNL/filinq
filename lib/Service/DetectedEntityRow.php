<?php

/**
 * Detected Entity Row
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the type and the text of one entity OpenRegister detected on a file.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

/**
 * The type and text of a detected entity, whichever shape OpenRegister answered it in.
 *
 * `EntityRelationMapper::findEntitiesForFile()` answers joined database rows
 * (`entity_type`, `entity_value`), not entities. Reading those rows with
 * `method_exists($row, 'getType')` throws a TypeError on the first array, so
 * every caller failed on any file that had a detected entity. An entity
 * object (a GdprEntity, whose getters are served by Entity::__call) is still
 * read, through is_callable(), never method_exists().
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 */
final class DetectedEntityRow {

	/**
	 * The entity type, upper-cased; empty when the row carries none.
	 *
	 * @param mixed $row A findEntitiesForFile() row, or an entity.
	 *
	 * @return string The type, e.g. KVK, BSN, PERSON.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function type(mixed $row): string {
		return strtoupper($this->read(row: $row, key: 'entity_type', getter: 'getType'));
	}//end type()

	/**
	 * The detected text; empty when the row carries none.
	 *
	 * @param mixed $row A findEntitiesForFile() row, or an entity.
	 *
	 * @return string The text as detected.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function value(mixed $row): string {
		return $this->read(row: $row, key: 'entity_value', getter: 'getValue');
	}//end value()

	/**
	 * One field of a row or an entity, as a string.
	 *
	 * @param mixed  $row    The row or entity.
	 * @param string $key    The row's column.
	 * @param string $getter The entity's getter.
	 *
	 * @return string The value, empty when absent.
	 */
	private function read(mixed $row, string $key, string $getter): string {
		if (is_array($row) === true) {
			$value = ($row[$key] ?? '');
			if (is_scalar($value) === true) {
				return (string)$value;
			}

			return '';
		}

		if (is_object($row) === true && is_callable([$row, $getter]) === true) {
			try {
				return (string)$row->$getter();
			} catch (\Throwable $e) {
				return '';
			}
		}

		return '';
	}//end read()
}//end class
