<?php

/**
 * Consent Access
 *
 * Who may read and change which publication consent record.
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
 *
 * @spec openspec/specs/consent-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Consent officers (admins and the officer groups) may read and change every
 * consent record; anyone else reads only the records they own.
 *
 * @spec openspec/specs/consent-management/spec.md
 */
final class ConsentAccess {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The signed-in user.
	 * @param IGroupManager $groupManager Admin and group membership checks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Check whether the current user may access a consent record
	 *
	 * Enforces per-object ownership for non-admin users (security finding
	 * #283). OpenRegister reads are default-open, so a controller-level
	 * ownership guard is required to keep consent records isolated between
	 * users. Administrators retain full access.
	 *
	 * @param array<string, mixed> $consent The consent record to check
	 *
	 * @return bool True if the current user may access the record
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function canAccess(array $consent): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		if ($this->isOfficer(uid: $user->getUID()) === true) {
			return true;
		}

		$owner = $consent['@self']['owner'] ?? ($consent['owner'] ?? null);
		if (is_array($owner) === true) {
			$owner = $owner['id'] ?? ($owner['uid'] ?? null);
		}

		return $owner !== null && (string)$owner === $user->getUID();
	}//end canAccess()

	/**
	 * Whether the user handles consent: an admin, a consent officer or a policy admin.
	 *
	 * Only they may change a consent record; the person who opened a request
	 * may read it but not record its outcome.
	 *
	 * @param string $uid The user.
	 *
	 * @return bool True when the user may change any consent record.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function isOfficer(string $uid): bool {
		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		foreach (ConsentOfficers::GROUPS as $group) {
			if ($this->groupManager->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;

	}//end isOfficer()

	/**
	 * The owner a consent list is scoped to: the caller, or nobody (every
	 * record) for a consent officer.
	 *
	 * @param string $uid The signed-in caller.
	 *
	 * @return string|null The owner uid, or null for an officer.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function ownerFilter(string $uid): ?string {
		if ($this->isOfficer(uid: $uid) === true) {
			return null;
		}

		return $uid;

	}//end ownerFilter()
}//end class
