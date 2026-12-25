<?php

/**
 * Contract of DocumentActionAudit
 *
 * The public surface of the DocumentActionAudit service, so callers in other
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
 * Contract of DocumentActionAudit.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DocumentActionAuditInterface {
	/**
	 * Write one action on a file into its document record's trail.
	 *
	 * Never throws for a failed write: the action itself already happened, so
	 * the failure is logged and the answer is false.
	 *
	 * @param int                  $fileId  The Nextcloud file id.
	 * @param string               $action  One of {@see self::ACTIONS}.
	 * @param array<string, mixed> $context What else the entry records; never document content.
	 *
	 * @return bool True when an entry was written, false when the file has no record or the write failed.
	 *
	 * @throws InvalidArgumentException For an action not in {@see self::ACTIONS}.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	public function record(int $fileId, string $action, array $context = []): bool;

	/**
	 * The trail of a file's document record, oldest first: the record's own
	 * entries (registered, changed) and the document actions written here.
	 *
	 * The caller checks first that the reader may read the file.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return list<array{id: string, action: string, user: string, userName: string, created: string}> The entries; empty without a record.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	public function trail(int $fileId): array;
}//end interface
