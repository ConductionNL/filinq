<?php

/**
 * Editor Delivery Registry
 *
 * Which office editors can take an agent edit while they hold a document. The
 * list is declarative (lib/Settings/editor-delivery.json), so adding an editor
 * is configuration rather than a branch, and this class names none of them.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Editing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use JsonException;

/**
 * Reads the declared editors and their delivery adapters.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/specs/edit-through-the-open-editor/spec.md#requirement-suite-specific-code-must-be-confined-to-delivery
 */
class EditorDeliveryRegistry {

	/**
	 * The shipped registry file.
	 *
	 * @var string
	 */
	public const DEFAULT_PATH = __DIR__ . '/../../Settings/editor-delivery.json';

	/**
	 * The editors by lock owner, read once.
	 *
	 * @var array<string, array{suite: string, adapter: string|null}>|null
	 */
	private ?array $editors = null;

	/**
	 * Constructor.
	 *
	 * @param string $path The registry file; the shipped one unless a test names another.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly string $path=self::DEFAULT_PATH,
	) {
	}//end __construct()

	/**
	 * The lock owners of every editor with a delivery: the app ids whose pages host an editor that can take one.
	 *
	 * The editor page's relay script is loaded on exactly these apps' pages
	 * (and the Files app, whose viewer opens them), so the list stays the
	 * registry's and no app id is named in code.
	 *
	 * @return list<string> The lock owners, lowercase.
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function owners(): array {
		return array_keys(array_filter($this->editors(), static fn (array $editor): bool => $editor['adapter'] !== null));

	}//end owners()

	/**
	 * The declared editor holding a lock under this owner, or null when none is declared.
	 *
	 * @param string $owner The lock owner.
	 *
	 * @return array{suite: string, adapter: string|null}|null The suite name and its delivery adapter (null: named, no delivery).
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function forLockOwner(string $owner): ?array {
		$key = strtolower(trim($owner));
		if ($key === '') {
			return null;
		}

		return ($this->editors()[$key] ?? null);
	}//end forLockOwner()

	/**
	 * The declared editors, keyed by lowercased lock owner.
	 *
	 * An unreadable or malformed registry declares nothing: every open editor is
	 * then refused by name, which is the safe direction.
	 *
	 * @return array<string, array{suite: string, adapter: string|null}> The editors.
	 */
	private function editors(): array {
		if ($this->editors === null) {
			$this->editors = $this->declaredEditors();
		}

		return $this->editors;
	}//end editors()

	/**
	 * Read and decode the registry file into its declared editors.
	 *
	 * @return array<string, array{suite: string, adapter: string|null}> The editors.
	 */
	private function declaredEditors(): array {
		$editors = [];
		foreach ($this->decodedEntries() as $owner => $entry) {
			$editor = $this->entryOf(entry: $entry);
			if ($editor !== null) {
				$editors[strtolower((string)$owner)] = $editor;
			}
		}

		return $editors;
	}//end declaredEditors()

	/**
	 * The registry file's `editors` entries as decoded; empty when the file is absent or invalid.
	 *
	 * @return array<mixed> The entries, keyed by owner.
	 */
	private function decodedEntries(): array {
		if (is_file($this->path) === false || is_readable($this->path) === false) {
			return [];
		}

		try {
			$decoded = json_decode((string)file_get_contents($this->path), true, 8, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return [];
		}

		return (array)($decoded['editors'] ?? []);
	}//end decodedEntries()

	/**
	 * One declared editor, or null when the entry is incomplete.
	 *
	 * An explicit `"adapter": null` names the suite without a delivery, so an edit to
	 * a document open there is refused under that name; a missing or blank adapter
	 * declares nothing.
	 *
	 * @param mixed $entry The entry as decoded.
	 *
	 * @return array{suite: string, adapter: string|null}|null The editor.
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	private function entryOf(mixed $entry): ?array {
		if (is_array($entry) === false || array_key_exists('adapter', $entry) === false) {
			return null;
		}

		$suite = trim((string)($entry['suite'] ?? ''));
		if ($suite === '') {
			return null;
		}

		return $this->withAdapter(suite: $suite, adapter: $entry['adapter']);
	}//end entryOf()

	/**
	 * A suite paired with its adapter; null when the adapter is blank.
	 *
	 * @param string $suite   The suite name.
	 * @param mixed  $adapter The declared adapter: null for none, otherwise a name.
	 *
	 * @return array{suite: string, adapter: string|null}|null The editor.
	 */
	private function withAdapter(string $suite, mixed $adapter): ?array {
		if ($adapter === null) {
			return ['suite' => $suite, 'adapter' => null];
		}

		$name = trim((string)$adapter);
		if ($name === '') {
			return null;
		}

		return ['suite' => $suite, 'adapter' => $name];
	}//end withAdapter()
}//end class
