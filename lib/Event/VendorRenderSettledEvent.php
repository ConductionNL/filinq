<?php

/**
 * Filinq VendorRenderSettledEvent
 *
 * Emitted once filinq has written the outcome of a vendor render: the
 * document a document vendor (SmartDocuments, Xential) rendered through
 * integriq is filed and its generatedDocument entry is `generated`, or the
 * entry is `failed` with the reason. A vendor render answers its caller
 * `pending` with the vendor job id, so this is how that caller (dossiq's
 * beschikking) learns which file its document became, or why there is none.
 *
 * @category  Event
 * @package   OCA\Filinq\Event
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Event;

use OCP\EventDispatcher\Event;

/**
 * Announces the settled outcome of a vendor render.
 *
 * @category Event
 * @package  OCA\Filinq\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
 */
class VendorRenderSettledEvent extends Event {

	/**
	 * Construct the event.
	 *
	 * @param array<string, mixed> $entry          The settled generatedDocument entry: vendorJobId,
	 *                                             status (`generated` or `failed`), fileId,
	 *                                             filePath, errorMessage, caseId, engine, format.
	 * @param string|null          $checksumSha256 The SHA-256 of the filed document, null when none was filed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function __construct(
		private readonly array $entry,
		private readonly ?string $checksumSha256 = null,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * The vendor job id the render answered `pending` with.
	 *
	 * @return string The job id.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getJobId(): string {
		return (string) ($this->entry['vendorJobId'] ?? '');

	}//end getJobId()

	/**
	 * The outcome: `generated` or `failed`.
	 *
	 * @return string The status.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getStatus(): string {
		return (string) ($this->entry['status'] ?? '');

	}//end getStatus()

	/**
	 * The Nextcloud file id of the filed document.
	 *
	 * @return integer|null Null when nothing was filed.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getFileId(): ?int {
		$fileId = ($this->entry['fileId'] ?? null);
		if ($fileId === null || $fileId === '') {
			return null;
		}

		return (int) $fileId;

	}//end getFileId()

	/**
	 * The path of the filed document.
	 *
	 * @return string|null Null when nothing was filed.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getFilePath(): ?string {
		$path = ($this->entry['filePath'] ?? null);
		if ($path === null || $path === '') {
			return null;
		}

		return (string) $path;

	}//end getFilePath()

	/**
	 * Why the render failed.
	 *
	 * @return string The reason, empty when it did not fail.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getError(): string {
		return (string) ($this->entry['errorMessage'] ?? '');

	}//end getError()

	/**
	 * The case the render was asked for, as the caller passed it.
	 *
	 * @return string The case id, empty when the render named none.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getCaseId(): string {
		return (string) ($this->entry['caseId'] ?? '');

	}//end getCaseId()

	/**
	 * The engine that rendered it, `vendor:<sourceSlug>`.
	 *
	 * @return string The engine.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getEngine(): string {
		return (string) ($this->entry['engine'] ?? '');

	}//end getEngine()

	/**
	 * The SHA-256 of the filed document.
	 *
	 * @return string|null Lowercase hex, null when nothing was filed.
	 *
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2.6
	 */
	public function getChecksumSha256(): ?string {
		return $this->checksumSha256;

	}//end getChecksumSha256()
}//end class
