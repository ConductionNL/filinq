<?php

/**
 * Template merge fields
 *
 * Names the fields a template fills: the variables its print tags read, and
 * the value each one has in a data context. A template may label its fields
 * for people with `mergeFields`; without them the printed paths are listed.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Template\TwigPrintedPaths;

/**
 * Extracts and resolves a template's merge fields.
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */
class TemplateMergeFieldService {

	/**
	 * The variable paths a template prints, in order of first use.
	 *
	 * A path is a name followed by `.attribute` parts, read from `{{ … }}`
	 * tags. Filters, functions, and names a `{% for %}` or `{% set %}` binds
	 * are not fields. A template that does not lex lists no fields.
	 *
	 * @param string $content The Twig template content.
	 *
	 * @return array<int, string> The paths.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function paths(string $content): array {
		return (new TwigPrintedPaths())->paths(content: $content);
	}//end paths()

	/**
	 * The merge fields of a template in a data context.
	 *
	 * Fields the template declares in `mergeFields` come first, in their
	 * order and with their labels; printed paths it does not declare follow,
	 * labelled by their path.
	 *
	 * @param array<string, mixed> $template The template (content, mergeFields).
	 * @param array<string, mixed> $data     The data context the template renders with.
	 *
	 * @return array{fields: array<int, array{path: string, label: string, source: string, value: string, filled: bool}>, complete: bool}
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function resolve(array $template, array $data): array {
		$declared = $this->declaredFields(mergeFields: (array)($template['mergeFields'] ?? []));
		$paths = array_merge(array_keys($declared), array_diff($this->paths(content: (string)($template['content'] ?? '')), array_keys($declared)));

		$fields = [];
		foreach ($paths as $path) {
			$fields[] = $this->fieldOf(path: (string) $path, declared: ($declared[$path] ?? []), value: $this->valueAt(data: $data, path: (string) $path));
		}

		return ['fields' => $fields, 'complete' => (in_array(false, array_column($fields, 'filled'), true) === false)];
	}//end resolve()

	/**
	 * One resolved merge field.
	 *
	 * @param string               $path     The variable path.
	 * @param array<string, mixed> $declared What the template declares for it, [] when nothing.
	 * @param string               $value    What the data holds at the path.
	 *
	 * @return array{path: string, label: string, source: string, value: string, filled: bool} The field.
	 */
	private function fieldOf(string $path, array $declared, string $value): array {
		return [
			'path'   => $path,
			'label'  => ($declared['label'] ?? $path),
			'source' => ($declared['source'] ?? ''),
			'value'  => $value,
			'filled' => ($value !== ''),
		];

	}//end fieldOf()

	/**
	 * The declared merge fields by path, the first declaration of each path, trimmed;
	 * a field without a label is labelled by its path.
	 *
	 * @param array<int|string, mixed> $mergeFields The template's mergeFields.
	 *
	 * @return array<string, array{label: string, source: string}> The fields.
	 */
	private function declaredFields(array $mergeFields): array {
		$declared = [];
		foreach ($mergeFields as $field) {
			$path = trim((string)(((array)$field)['path'] ?? ''));
			if ($path !== '' && isset($declared[$path]) === false) {
				$declared[$path] = $this->declaredEntry(field: (array) $field, path: $path);
			}
		}

		return $declared;
	}//end declaredFields()

	/**
	 * The label and source a template declares for one path.
	 *
	 * @param array<string, mixed> $field The declared merge field.
	 * @param string               $path  Its variable path.
	 *
	 * @return array{label: string, source: string} The entry; the label falls back to the path.
	 */
	private function declaredEntry(array $field, string $path): array {
		$label = trim((string)($field['label'] ?? ''));
		if ($label === '') {
			$label = $path;
		}

		return ['label' => $label, 'source' => trim((string)($field['source'] ?? ''))];

	}//end declaredEntry()

	/**
	 * The value at a dotted path, as text; '' when absent or empty.
	 *
	 * @param array<string, mixed> $data The data context.
	 * @param string               $path The dotted path.
	 *
	 * @return string The value.
	 */
	private function valueAt(array $data, string $path): string {
		$value = $data;
		foreach (explode('.', $path) as $part) {
			if (is_array($value) === false || array_key_exists($part, $value) === false) {
				return '';
			}

			$value = $value[$part];
		}

		if (is_scalar($value) === true) {
			return trim((string)$value);
		}

		return $this->listed(value: $value);
	}//end valueAt()

	/**
	 * The filled scalar entries of a list, joined; nothing for a non-list.
	 *
	 * @param mixed $value The value at a path.
	 *
	 * @return string The entries joined by commas, '' when the value is not an array.
	 */
	private function listed(mixed $value): string {
		if (is_array($value) === false) {
			return '';
		}

		$items = array_filter($value, static fn ($item): bool => is_scalar($item) === true && trim((string)$item) !== '');

		return implode(', ', array_map('strval', $items));

	}//end listed()
}//end class
