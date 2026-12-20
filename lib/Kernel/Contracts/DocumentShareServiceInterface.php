<?php

/**
 * Contract of DocumentShareService
 *
 * The public surface of the DocumentShareService service, so callers in other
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
use RuntimeException;

/**
 * Contract of DocumentShareService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DocumentShareServiceInterface {
	/**
	 * Take a link back: delete the share in Nextcloud and mark the record revoked.
	 *
	 * Only the person who made the link, or an admin, may take it back.
	 *
	 * @param string $recordUuid The share record.
	 *
	 * @return array<string, mixed> The revoked record.
	 *
	 * @throws RuntimeException When there is no user (401), the record is unknown (404), the user may not (403), or
	 *                          the link is no longer active (409).
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	public function revoke(string $recordUuid): array;

	/**
	 * Share one document as itself, or several as one bundle.
	 *
	 * @param array<int, int|string> $fileIds        The chosen documents.
	 * @param string                 $name           The bundle's name; only used for two or more documents.
	 * @param string                 $expiresOn      The last day of the link (YYYY-MM-DD); empty means 14 days ahead.
	 * @param string|null            $password       The link password, or null for none.
	 * @param string                 $note           Who the link is for.
	 * @param bool                   $labelConfirmed Whether the sharer confirmed sharing labelled documents.
	 *
	 * @return array{share: array<string, mixed>, url: string, expiresAt: string, expiryShortened: bool} The record, the link
	 *                                                                                                    and the expiry used.
	 *
	 * @throws InvalidArgumentException When no document is chosen (400), or as shareDocument() and shareBundle().
	 * @throws RuntimeException         As shareDocument() and shareBundle().
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	public function share(array $fileIds, string $name, string $expiresOn, ?string $password, string $note, bool $labelConfirmed): array;

	/**
	 * What the dialog needs to know before anything is shared.
	 *
	 * Nextcloud's link rules, the default expiry, the confidentiality label of
	 * each chosen document, and, for two or more, what the bundle holds and
	 * whether it goes over the ceiling (REQ-SDL-002, REQ-SDL-003, REQ-SDL-006).
	 *
	 * @param array<int, int|string> $fileIds The chosen documents.
	 *
	 * @return array<string, mixed> The preflight: maxDays, passwordRequired, defaultExpiresAt, labels (fileId, label)
	 *                              and bundle (CaseArchiveService::preflightFiles(), or null for one document).
	 *
	 * @throws InvalidArgumentException When no document is chosen (400).
	 * @throws RuntimeException         Without a user (401), or when a label cannot be read (503).
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	public function preflight(array $fileIds): array;

	/**
	 * Close the links that ran out or were removed in Files (D7, REQ-SDL-004).
	 *
	 * A record past its expiry moves to `expired`; a record whose share is
	 * gone from Nextcloud moves to `revoked`, with "removed in Files" as who
	 * took it back. Either way a bundle's archive is deleted. One record that
	 * cannot be closed does not stop the others.
	 *
	 * @return array{expired: int, revoked: int, failed: int} How many records were closed, and how many could not be.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.5
	 */
	public function closeLapsed(): array;
}//end interface
