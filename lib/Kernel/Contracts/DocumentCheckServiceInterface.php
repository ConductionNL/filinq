<?php

/**
 * Contract of DocumentReviewService
 *
 * The public surface of the DocumentReviewService service, so callers in other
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

use OCA\Filinq\Exception\DocumentReviewRefusedException;

/**
 * Contract of DocumentReviewService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DocumentCheckServiceInterface {
	/**
	 * The gate mode, as OpenRegister's review gate has it.
	 *
	 * The gate is the engine's (REQ-RWB-02): `advisory` only while OpenRegister's
	 * `anonymisation.requireReview` is off; on, or when OpenRegister cannot say,
	 * it reads as `enforced`, which is the safe side.
	 *
	 * @return string `enforced` or `advisory`.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.4
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function gateMode(): string;

	/**
	 * Where one file's review stands.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array{fileId: int, checked: bool, stale: bool, extracted: bool, entityCount: int,
	 *               manualEntityCount: int, review: array<string, mixed>|null,
	 *               rendition: array<string, mixed>|null, thresholds: array<string, mixed>,
	 *               uncertainCount: int, undecidedUncertain: list<array<string, mixed>>}
	 *         `checked` is true only while a mark exists, its fingerprint still matches and it
	 *         was made on the current rendition; `stale` is true when a mark exists but no longer holds.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.3
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
	 */
	public function status(int $fileId): array;

	/**
	 * Mark one file checked by a user, replacing any earlier mark.
	 *
	 * The mark is saved with OpenRegister RBAC on, so only the roles the
	 * `documentReview` schema lets create one can check a document.
	 *
	 * @param int    $fileId The Nextcloud file id.
	 * @param string $userId The reviewer.
	 * @param string $note   The reviewer's note, may be empty.
	 * @param bool   $byEye  The reviewer confirms every page was read by eye; required when the
	 *                       rendition has no text layer.
	 * @param array<int|string> $decided The relation ids of the uncertain findings the reviewer decided
	 *                                 (included or skipped) in the workbench.
	 *
	 * @return array<string, mixed> The status after the check, as {@see status}.
	 *
	 * @throws DocumentReviewRefusedException When extraction has not completed for the file, the
	 *                                        rendition has no text layer and the by-eye confirmation
	 *                                        is missing, or an uncertain finding is undecided.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.3
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The confirmation is the reviewer's own yes or no.
	 */
	public function check(int $fileId, string $userId, string $note = '', bool $byEye = false, array $decided = []): array;

	/**
	 * Remove a file's mark as the calling user; a file without one is left as it is.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return bool True when a mark was removed.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.3
	 */
	public function uncheck(int $fileId): bool;
}//end interface
