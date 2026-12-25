<?php

/**
 * Publication Record Rules
 *
 * The rules of a publication record: which fields it may set, that no value
 * is blank, which records it skips, and that the category is a known one, which records a withdrawal covers and when a record moves on.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Publication
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Publication;

use InvalidArgumentException;

/**
 * Pure rules for setting one value on many publication records.
 *
 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
 */
final class PublicationRecordRules {

	/**
	 * The fields one bulk action may set on a selection.
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = ['wooCategory', 'documentsoort', 'publisher'];

	/**
	 * Statuses past handoff: a bulk change skips them.
	 *
	 * @var array<int, string>
	 */
	public const PAST_HANDOFF = ['handed_off', 'published', 'depublication_requested', 'depublished'];

	/**
	 * The values a bulk action may set, checked before any record is touched.
	 *
	 * @param array<string, mixed> $values The requested values.
	 *
	 * @return array<string, string> The values to write.
	 *
	 * @throws InvalidArgumentException When a field is not bulk-settable or a value is blank.
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
	 */
	public function values(array $values): array {
		if ($values === []) {
			throw new InvalidArgumentException('Name at least one field to set', 400);
		}

		$metadata = [];
		foreach ($values as $field => $value) {
			$metadata[$field] = $this->checkedValue(field: (string) $field, value: $value);
		}

		return $metadata;

	}//end values()

	/**
	 * One bulk value, trimmed, for a field that may be set on a selection.
	 *
	 * @param string $field The field name.
	 * @param mixed  $value The value as sent.
	 *
	 * @return string The trimmed value.
	 *
	 * @throws InvalidArgumentException When the field is not bulk-settable or the value is blank.
	 */
	private function checkedValue(string $field, mixed $value): string {
		if (in_array($field, self::FIELDS, true) === false) {
			throw new InvalidArgumentException('This field cannot be set on a selection: ' . $field, 400);
		}

		if (is_scalar($value) === false || trim((string) $value) === '') {
			throw new InvalidArgumentException('A value for ' . $field . ' is required', 400);
		}

		return trim((string) $value);
	}//end checkedValue()

	/**
	 * Split a selection into the records to change and those already handed off.
	 *
	 * @param array<int, array<string, mixed>> $records The selected records.
	 *
	 * @return array{targets: array<int, array<string, mixed>>, skipped: array<int, array{uuid: string, reason: string}>} The two groups.
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
	 */
	public function partition(array $records): array {
		$outcome = ['targets' => [], 'skipped' => []];
		foreach ($records as $record) {
			if (in_array((string) ($record['status'] ?? ''), self::PAST_HANDOFF, true) === true) {
				$outcome['skipped'][] = ['uuid' => (string) ($record['uuid'] ?? ''), 'reason' => 'already handed off'];
				continue;
			}

			$outcome['targets'][] = $record;
		}

		return $outcome;

	}//end partition()

	/**
	 * Refuse a Woo category that is not in the platform's list of codes.
	 *
	 * @param string             $category The category code; '' when none is set.
	 * @param array<int, string> $codes    The platform's category codes; [] when it lists none.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the category is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
	 */
	public function assertKnownCategory(string $category, array $codes): void {
		if ($category !== '' && $codes !== [] && in_array($category, $codes, true) === false) {
			throw new InvalidArgumentException('Unknown Woo information category: ' . $category, 400);
		}

	}//end assertKnownCategory()

	/**
	 * The records on the platform whose document or dossier is one of the given refs.
	 *
	 * @param array<int, array<string, mixed>> $records All records.
	 * @param list<string>                     $refs    The destroyed object's uuid and file ids.
	 *
	 * @return list<array<string, mixed>> The handed-off or published records that match.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/woo-publicatie-pipeline/spec.md#requirement-a-publication-goes-offline-when-its-source-document-is-destroyed-req-scr-009
	 */
	public function referencing(array $records, array $refs): array {
		$matched = [];
		foreach ($records as $record) {
			$document = (string) ($record['documentFileRef'] ?? '');
			$dossier  = (string) ($record['dossierRef'] ?? '');
			$listed   = in_array($document, $refs, true) === true || in_array($dossier, $refs, true) === true;
			if ($listed === true && in_array($record['status'] ?? '', ['handed_off', 'published'], true) === true) {
				$matched[] = $record;
			}
		}

		return $matched;

	}//end referencing()

	/**
	 * The status a record moves to once the platform side has moved, or null.
	 *
	 * Published once the publication date has come, depublished once the
	 * depublication date has.
	 *
	 * @param array<string, mixed>  $record The record.
	 * @param array<string, string> $clock  Today as Y-m-d under 'today', now as an ATOM timestamp under 'now'.
	 *
	 * @return string|null The next status; null when it stays.
	 *
	 * @spec openspec/changes/archive/2026-09-29-woo-publicatie-pipeline/tasks.md#task-2.4
	 */
	public function nextStatus(array $record, array $clock): string|null {
		$moves = [
			'handed_off'              => ['publicatiedatum', $clock['today'], 'published'],
			'depublication_requested' => ['depublicationRequestedAt', $clock['now'], 'depublished'],
		];
		$move  = ($moves[(string) ($record['status'] ?? '')] ?? null);
		if ($move === null || (string) ($record[$move[0]] ?? '9999') > $move[1]) {
			return null;
		}

		return $move[2];

	}//end nextStatus()
}//end class
