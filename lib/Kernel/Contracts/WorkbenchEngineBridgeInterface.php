<?php

/**
 * Contract of WorkbenchEngineBridge
 *
 * The public surface of the WorkbenchEngineBridge service, so callers in other
 * components depend on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Filinq\Kernel\Contracts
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

namespace OCA\Filinq\Kernel\Contracts;

/**
 * Contract of WorkbenchEngineBridge.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WorkbenchEngineBridgeInterface {
	/**
	 * Mark a document as reviewed in OpenRegister, confirming every detection.
	 *
	 * @param int    $fileId The document.
	 * @param string $userId The reviewer, from the session.
	 * @param string $note   What the reviewer wanted recorded.
	 *
	 * @return array{checkedBy: string, checkedAt: string, entityCount: int} The mark.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function markReviewed(int $fileId, string $userId, string $note = ''): array;

	/**
	 * Whether OpenRegister's review gate is on, or null when it cannot say.
	 *
	 * @return bool|null True while `anonymisation.requireReview` is on.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function requiresReview(): ?bool;

	/**
	 * The latest record of each document, keyed by file id, for a status column.
	 *
	 * @param array<int, int> $fileIds The documents.
	 *
	 * @return array<int, array{checkedBy: string, checkedAt: string, entityCount: int}> The records found.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function marksFor(array $fileIds): array;
}//end interface
