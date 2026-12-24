<?php

/**
 * Office block items
 *
 * The pure helpers OfficeTemplateFiller uses for repeated blocks and table
 * rows: which tags a block item fills, the paths a tag is read at inside an
 * item, escaping the values of a cloned block, and whether a value is a list
 * of records.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\OfficeTemplate
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\OfficeTemplate;

/**
 * Block and row helpers of an office template fill.
 *
 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
 */
final class OfficeBlockItems {

	/**
	 * The tags a block item can fill: no block markers, no fragments.
	 *
	 * @param array<int, string> $tags The document's tags.
	 * @param string             $name The block's name.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
	 */
	public function tags(array $tags, string $name): array {
		return array_values(
			array_filter(
				$tags,
				static fn (string $tag): bool => $tag !== $name
					&& str_starts_with($tag, '/') === false
					&& str_starts_with($tag, OfficeTemplateFiller::FRAGMENT_PREFIX) === false
			)
		);
	}//end tags()

	/**
	 * The values of one block item, escaped, without the tags that have none.
	 *
	 * Cloned blocks are written without PhpWord's own escaping.
	 *
	 * @param array<string, string|null> $values Tag => value.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
	 */
	public function escapedValues(array $values): array {
		return array_map(
			static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8'),
			array_filter($values, static fn (?string $value): bool => $value !== null)
		);
	}//end escapedValues()

	/**
	 * The paths a tag is tried at inside a block item: as is, without the
	 * block's name, and without its own first segment.
	 *
	 * @param string $tag  The tag.
	 * @param string $name The block's name.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
	 */
	public function pathsOf(string $tag, string $name): array {
		$paths = [$tag];
		if (str_starts_with($tag, $name.'.') === true) {
			$paths[] = substr($tag, strlen($name) + 1);
		}

		if (str_contains($tag, '.') === true) {
			$paths[] = substr($tag, (int) strpos($tag, '.') + 1);
		}

		return $paths;
	}//end pathsOf()

	/**
	 * Whether a value is a list that holds records (associative arrays).
	 *
	 * @param mixed $list The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
	 */
	public function isListOfRecords(mixed $list): bool {
		return is_array($list) === true && array_is_list($list) === true && $this->allRecords(list: $list) === true;
	}//end isListOfRecords()

	/**
	 * Whether every item of a list is a record (an associative array).
	 *
	 * @param array<int, mixed> $list The list.
	 *
	 * @return bool
	 */
	private function allRecords(array $list): bool {
		foreach ($list as $item) {
			if (is_array($item) === false || ($item !== [] && array_is_list($item) === true)) {
				return false;
			}
		}

		return true;
	}//end allRecords()
}//end class
