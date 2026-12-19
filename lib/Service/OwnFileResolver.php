<?php

/**
 * Finds a file in the calling user's own folder.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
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

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\OwnFileResolverInterface;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Throwable;

/**
 * Looks a file up in the caller's own folder only, so one they cannot open
 * answers the same as one that does not exist.
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
 */
class OwnFileResolver implements OwnFileResolverInterface {
	/**
	 * Constructor.
	 *
	 * @param IRootFolder  $rootFolder  The file tree.
	 * @param IUserSession $userSession The session.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IUserSession $userSession,
	) {

	}//end __construct()

	/**
	 * The uid of the caller, or an empty string when there is none.
	 *
	 * @return string The uid.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
	 */
	public function userId(): string {
		return (string) $this->userSession->getUser()?->getUID();

	}//end userId()

	/**
	 * The file with this id in the caller's own folder.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return File|null The file, or null when there is no caller or no such file for them.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
	 */
	public function fileOf(int $fileId): ?File {
		$node = ($this->ownNodes(fileId: $fileId)[0] ?? null);
		if ($node instanceof File) {
			return $node;
		}

		return null;

	}//end fileOf()

	/**
	 * The nodes with this id in the caller's own folder; none without a caller or a valid id.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array<int, mixed> The nodes.
	 */
	private function ownNodes(int $fileId): array {
		$uid = $this->userId();
		if ($uid === '' || $fileId <= 0) {
			return [];
		}

		try {
			return $this->rootFolder->getUserFolder($uid)->getById($fileId);
		} catch (Throwable) {
			return [];
		}

	}//end ownNodes()
}//end class
