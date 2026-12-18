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

		$node = $this->nodeOf(folderRef: (string)$folderRef);
		if (($node instanceof Folder) === false) {
			throw new RuntimeException(
				'Grondslagen summary: dossier @self.folder (' . ((string)$folderRef) . ') is not a folder node.'
			);
		}

		return $node;
	}//end resolve()

	/**
	 * The first node with this id in the session user's folder.
	 *
	 * @param string $folderRef The file-node id.
	 *
	 * @return mixed The node.
	 *
	 * @throws RuntimeException When there is no session user or no such node.
	 */
	private function nodeOf(string $folderRef): mixed {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new RuntimeException('Grondslagen summary: no session user to resolve folder.');
		}

		try {
			$node = ($this->rootFolder->getUserFolder($user->getUID())->getById((int)$folderRef)[0] ?? null);
		} catch (NotFoundException $e) {
			throw new RuntimeException('Grondslagen summary: dossier folder not found (' . $folderRef . '): ' . $e->getMessage(), previous: $e);
		}

		if ($node === null) {
			throw new RuntimeException('Grondslagen summary: folder node id ' . $folderRef . ' not found for user ' . $user->getUID());
		}

		return $node;
	}//end nodeOf()
}//end class
