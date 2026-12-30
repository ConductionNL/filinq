<?php

/**
 * Chosen File Order
 *
 * The order rules for a set of files someone picked for an archive: each
 * positive id once, in the order first chosen, and readable files sorted by
 * name (natural, case-insensitive), then by id.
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

/**
 * Orders the files chosen for an archive.
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */
final class ChosenFileOrder {

	/**
	 * The positive file ids, each once, in the order first chosen.
	 *
	 * @param array<int, int|string> $fileIds The chosen files.
	 *
	 * @return array<int, int> The distinct ids.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function distinctIds(array $fileIds): array {
		$ids = [];
		foreach ($fileIds as $raw) {
			$fileId = (int) $raw;
			if ($fileId > 0) {
				$ids[$fileId] = $fileId;
			}
		}

		return array_values($ids);

	}//end distinctIds()

	/**
	 * Order readable files by name (natural, case-insensitive), then by id.
	 *
	 * @param array{fileId: int, name: string} $a One file.
	 * @param array{fileId: int, name: string} $b The other.
	 *
	 * @return int The comparison.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function byNameThenId(array $a, array $b): int {
		$byName = strnatcasecmp($a['name'], $b['name']);
		if ($byName !== 0) {
			return $byName;
		}

		return ($a['fileId'] <=> $b['fileId']);

	}//end byNameThenId()
}//end class
