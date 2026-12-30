<?php

/**
 * Contract of BatchLifecycleService
 *
 * The public surface of the BatchLifecycleService service, so callers in other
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
 * Contract of BatchLifecycleService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface BatchLifecycleServiceInterface {
	/**
	 * Ask a batch to stop.
	 *
	 * A batch a worker is busy in becomes `cancelling`; the worker finishes its
	 * current file and then sets `cancelled`. Any other open batch has no
	 * worker to wait for and becomes `cancelled` at once. Outputs already
	 * produced are kept.
	 *
	 * @param string $batchId The batch id.
	 *
	 * @return array{status: int, batchId?: string, batchStatus?: string, reason?: string}
	 *         404 for an unknown or foreign batch, 409 for a finished one, else 202.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-cooperative-cancellation-req-ddras-004
	 */
	public function cancel(string $batchId): array;

	/**
	 * Re-queue the files of an errored or cancelled batch that did not succeed,
	 * or the failed files of a completed batch ({@see BatchResumeSelection}).
	 *
	 * A failed file goes back to `uploaded` (extracted again) with its retry
	 * count raised; an extracted file waits for anonymization again; a file
	 * that already produced its output is left alone, so a resumed run never
	 * produces it twice. A completed batch without failed files answers 409.
	 *
	 * @param string $batchId The batch id.
	 *
	 * @return array{status: int, batchId?: string, batchStatus?: string, requeued?: int, reason?: string}
	 *         404 for an unknown or foreign batch, 409 for one that cannot be resumed, else 202.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/tasks.md#5.6
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/redaction-at-scale/spec.md#requirement-idempotent-resume-req-ddras-005
	 */
	public function resume(string $batchId): array;
}//end interface
