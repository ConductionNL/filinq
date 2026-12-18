<?php

/**
 * Resolves a dossier's folder reference to a Nextcloud folder in the caller's own tree.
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

use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUserSession;
use RuntimeException;

/**
 * Turns the `@self.folder` reference of a dossier into the folder node the session user can open.
 *
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#requirement-a-per-dossier-summary-endpoint-must-exist
 */
class DossierFolderResolver {
	/**
	 * Constructor.
	 *
	 * @param IRootFolder  $rootFolder  Nextcloud file API entry point.
	 * @param IUserSession $userSession Session-user lookup.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#requirement-a-per-dossier-summary-endpoint-must-exist
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IUserSession $userSession,
	) {

	}//end __construct()

	/**
	 * Resolve the dossier's `@self.folder` reference to a Nextcloud Folder node.
	 *
	 * @param mixed $folderRef The raw reference value, typically a file-node id (int/string).
	 *
	 * @return Folder The dossier's folder.
	 *
	 * @throws RuntimeException When the reference cannot be resolved.
	 *
	 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#requirement-a-per-dossier-summary-endpoint-must-exist
	 */
	public function resolve(mixed $folderRef): Folder {
		if ($folderRef === null || $folderRef === '') {
			throw new RuntimeException('Grondslagen summary: dossier has no @self.folder reference.');
		}

		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				throw new RuntimeException('Grondslagen summary: no session user to resolve folder.');
			}

			$userFolder = $this->rootFolder->getUserFolder($user->getUID());
			$nodes = $userFolder->getById((int)$folderRef);
			$node = ($nodes[0] ?? null);
			if ($node === null) {
				throw new RuntimeException(
					'Grondslagen summary: folder node id ' . ((string)$folderRef) . ' not found for user ' . $user->getUID()
				);
			}
		} catch (NotFoundException $e) {
			throw new RuntimeException(
				'Grondslagen summary: dossier folder not found (' . ((string)$folderRef) . '): ' . $e->getMessage(),
				previous: $e
			);
		}

		if (($node instanceof Folder) === false) {
			throw new RuntimeException(
				'Grondslagen summary: dossier @self.folder (' . ((string)$folderRef) . ') is not a folder node.'
			);
		}

		return $node;
	}//end resolve()
}//end class
