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
	 * Mark a document reviewed in OpenRegister, for its current detection run.
	 *
	 * @param int $fileId The document.
	 *
	 * @return array{status: int, body: array<string, mixed>} OpenRegister's answer.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function markReviewed(int $fileId): array;

	/**
	 * OpenRegister's latest review mark of each listed document.
	 *
	 * @param array<int, int> $fileIds The documents.
	 *
	 * @return array<int, array{checkedBy: string, checkedAt: string}> Marks keyed by file id; a document nobody checked is absent.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function marksFor(array $fileIds): array;

	/**
	 * Whether OpenRegister holds anonymised output until a person has checked it.
	 *
	 * @return bool True when OpenRegister's `anonymisation.requireReview` is on.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function reviewRequired(): bool;
}//end interface
