<?php

/**
 * Who is calling: the session user's id and whether they administer the instance.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec exclude session accessor with no behaviour of its own
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\CurrentCallerInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Answers the two questions a controller asks about its caller.
 *
 * @spec exclude session accessor with no behaviour of its own
 */
class CurrentCaller implements CurrentCallerInterface {
	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The session.
	 * @param IGroupManager $groupManager The admin check.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {

	}//end __construct()

	/**
	 * The caller's user id.
	 *
	 * @return string|null The uid, or null when nobody is signed in.
	 *
	 * @spec exclude session accessor with no behaviour of its own
	 */
	public function uid(): ?string {
		return $this->userSession->getUser()?->getUID();

	}//end uid()

	/**
	 * Whether the caller is an administrator.
	 *
	 * @return bool True for a signed-in administrator, false otherwise.
	 *
	 * @spec exclude session accessor with no behaviour of its own
	 */
	public function isAdmin(): bool {
		$uid = $this->uid();

		return $uid !== null && $this->groupManager->isAdmin($uid) === true;

	}//end isAdmin()
}//end class
