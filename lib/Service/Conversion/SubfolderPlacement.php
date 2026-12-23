<?php

/**
 * Filinq SubfolderPlacement
 *
 * Moves a folder-flow anonymise result into the output subfolder.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Conversion
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-anonymisation-batch-output-folder-layout/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Conversion;

use OCA\Filinq\Kernel\Contracts\OutputLayoutMoverInterface;

/**
 * Puts the copies of a folder-flow anonymise call where a batch run puts them.
 *
 * The folder flow anonymises file by file through the single-file endpoint and
 * asks for `outputLayout: 'subfolder'`; a single-file call keeps its copy beside
 * the source.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Conversion
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-anonymisation-batch-output-folder-layout/tasks.md#task-3
 */
class SubfolderPlacement {

	/**
	 * Constructor for SubfolderPlacement.
	 *
	 * @param OutputLayoutMoverInterface|null $layoutMover Moves one output into the subfolder.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?OutputLayoutMoverInterface $layoutMover,
	) {
	}//end __construct()

	/**
	 * Move the copy and its sanitized derivative when the call asked for the subfolder.
	 *
	 * A failed move keeps the legacy path and adds the mover's warning.
	 *
	 * @param array<string, mixed> $result The anonymise result payload.
	 * @param array<string, mixed> $params The request params.
	 * @param string               $userId UID of the acting user.
	 *
	 * @return array<string, mixed> The payload with the final paths.
	 *
	 * @spec openspec/changes/archive/2026-11-25-anonymisation-batch-output-folder-layout/tasks.md#task-3
	 */
	public function apply(array $result, array $params, string $userId): array {
		$fileId = ($result['anonymizedFileId'] ?? null);
		if (($params['outputLayout'] ?? null) !== 'subfolder'
			|| $this->layoutMover === null
			|| $fileId === null
			|| $userId === ''
		) {
			return $result;
		}

		$moved = $this->layoutMover->relocate(
			userId: $userId,
			anonymizedFileId: (int)$fileId,
			legacyPath: (string)($result['anonymizedFilePath'] ?? '')
		);
		$result['anonymizedFilePath'] = $moved['path'];
		if ($moved['warning'] !== null) {
			$result['warning'] = $moved['warning'];
		}

		return $this->placeSanitized(result: $result, userId: $userId);
	}//end apply()

	/**
	 * Relocate the sanitized derivative, when the result carries one.
	 *
	 * @param array<string, mixed> $result The payload.
	 * @param string               $userId The user whose folder holds the output.
	 *
	 * @return array<string, mixed> The payload with the derivative's final path.
	 */
	private function placeSanitized(array $result, string $userId): array {
		$sanitizedId = ($result['sanitization']['sanitizedFileId'] ?? null);
		if ($sanitizedId !== null) {
			$result['sanitization']['sanitizedFilePath'] = $this->layoutMover->relocate(
				userId: $userId,
				anonymizedFileId: (int)$sanitizedId,
				legacyPath: ''
			)['path'];
		}

		return $result;
	}//end placeSanitized()
}//end class
