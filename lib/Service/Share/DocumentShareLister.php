<?php

/**
 * Document share lister
 *
 * The rows of the Shared links page: the links the session user made, or
 * every link for an admin, newest first, each with what left and whether the
 * user may take it back.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Share
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Share;

use OCP\IGroupManager;
use OCP\IUserSession;
use RuntimeException;

/**
 * Lists the share records as rows for the Shared links page.
 *
 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
 */
class DocumentShareLister {

	/**
	 * Constructor.
	 *
	 * @param DocumentShareStore $store   Reads the share records.
	 * @param IUserSession       $session The user who lists.
	 * @param IGroupManager      $groups  Whether the user is an admin.
	 */
	public function __construct(
		private readonly DocumentShareStore $store,
		private readonly IUserSession $session,
		private readonly IGroupManager $groups,
	) {

	}//end __construct()

	/**
	 * The links the user made, or every link for an admin, newest first.
	 *
	 * Each row carries its `id`, what left (`what`) and whether this user may take it back (`mayTakeBack`).
	 *
	 * @return array{results: array<int, array<string, mixed>>} The rows.
	 *
	 * @throws RuntimeException Without a user (401), or when the records cannot be read (500).
	 *
	 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
	 */
	public function listShares(): array {
		$user = $this->session->getUser();
		if ($user === null) {
			throw new RuntimeException('Listing links needs a signed-in user', 401);
		}

		$uid     = $user->getUID();
		$isAdmin = $this->groups->isAdmin($uid);
		$sharedBy = $uid;
		if ($isAdmin === true) {
			$sharedBy = null;
		}

		$rows = [];
		foreach ($this->store->listAll(sharedBy: $sharedBy) as $record) {
			$isOwn = (string) ($record['sharedBy'] ?? '') === $uid;
			$rows[] = $record + [
				'id'          => (string) ($record['uuid'] ?? ''),
				'what'        => $this->what(record: $record),
				'mayTakeBack' => ($record['status'] ?? '') === 'active' && ($isAdmin === true || $isOwn === true),
			];
		}

		return ['results' => $rows];

	}//end listShares()

	/**
	 * What left: the file names of a record, each with its version when it has one.
	 *
	 * @param array<string, mixed> $record The share record.
	 *
	 * @return string The names, joined by a comma.
	 *
	 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
	 */
	private function what(array $record): string {
		$names = [];
		$files = $record['files'] ?? [];
		if (is_array($files) === false) {
			$files = [];
		}

		foreach ($files as $file) {
			if (is_array($file) === false) {
				continue;
			}

			$name = (string) ($file['name'] ?? '');
			if (($file['version'] ?? '') !== '') {
				$name .= ' (' . (string) $file['version'] . ')';
			}

			$names[] = $name;
		}

		return implode(separator: ', ', array: $names);

	}//end what()
}//end class
