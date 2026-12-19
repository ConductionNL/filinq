<?php

/**
 * Contract of MailArchiveImportService
 *
 * The public surface of the MailArchiveImportService service, so callers in other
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

use InvalidArgumentException;

/**
 * Contract of MailArchiveImportService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MailArchiveImportServiceInterface {
	/**
	 * Start an import of a file the user can read, and list its folders.
	 *
	 * @param string $userId The session user.
	 * @param int    $fileId The archive's file id.
	 *
	 * @return array<string, mixed> The import, in `mapping`, or `failed` with the reason.
	 *
	 * @throws InvalidArgumentException 404 when the user cannot read the file.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-4
	 */
	public function start(string $userId, int $fileId): array;

	/**
	 * Map the archive's folders to dossiers and start importing.
	 *
	 * @param string            $userId    The session user.
	 * @param string            $uuid      The import.
	 * @param array<int, mixed> $folderMap Rows of `{archiveFolder, dossier}`; a folder left out or without a dossier goes to the inbox.
	 *
	 * @return array<string, mixed> The import, in `importing`.
	 *
	 * @throws InvalidArgumentException 404, 409 when not in `mapping`, 400 for an unknown folder, 403 for a dossier the user may not write.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-4
	 */
	public function map(string $userId, string $uuid, array $folderMap): array;

	/**
	 * One import of the user.
	 *
	 * @param string $userId The session user.
	 * @param string $uuid   The import.
	 *
	 * @return array<string, mixed> The import.
	 *
	 * @throws InvalidArgumentException 404 when it is not theirs.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-4
	 */
	public function get(string $userId, string $uuid): array;

	/**
	 * The user's imports, newest first.
	 *
	 * @param string $userId The session user.
	 *
	 * @return list<array<string, mixed>> The imports.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-4
	 */
	public function mine(string $userId): array;

	/**
	 * Cancel an import that has not ended; what was filed stays filed.
	 *
	 * @param string $userId The session user.
	 * @param string $uuid   The import.
	 *
	 * @return array<string, mixed> The import, in `cancelled`.
	 *
	 * @throws InvalidArgumentException 404, or 409 when it has ended.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-4
	 */
	public function cancel(string $userId, string $uuid): array;

	/**
	 * Who started the import the next unit belongs to, so the unit runs with their rights.
	 *
	 * @return string The user id; '' when nothing is importing or nobody is named.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/specs/mailbox-archive-import/spec.md#requirement-a-large-archive-drains-in-resumable-units-req-mai-004
	 */
	public function nextRequester(): string;

	/**
	 * One work unit: the oldest importing import takes at most the per-run limit from its cursor.
	 *
	 * @return array<string, mixed>|null The import after the unit, or null when none is importing.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
	 */
	public function runUnit(): ?array;
}//end interface
