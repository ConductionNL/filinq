<?php

/**
 * Policy Permission Gate
 *
 * Who may write a policy rule: an administrator, or a member of the surface's group.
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
 * @spec openspec/changes/archive/2026-06-14-publication-prohibition-schema/tasks.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use InvalidArgumentException;
use OCA\Filinq\Exception\PolicyPermissionDeniedException;
use OCA\Filinq\Kernel\Contracts\PolicyCrudServiceInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Prohibitions and standing consents are tenant-wide rules. Writing one needs
 * the admin role (Nextcloud convention: admins belong to every privileged
 * group) or membership in that surface's group.
 *
 * @spec openspec/changes/archive/2026-06-14-publication-prohibition-schema/tasks.md
 * @spec openspec/changes/archive/2026-06-14-publication-consent-policy-fields/tasks.md
 */
final class PolicyPermissionGate {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The signed-in user.
	 * @param IGroupManager $groupManager Admin and group membership checks.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Refuse the current user unless they may write the named policy surface.
	 *
	 * @param string $surface The policy surface: PolicyCrudServiceInterface::SURFACE_PROHIBITION or ::SURFACE_STANDING_CONSENT.
	 * @param string $action  The operation being authorised (used in the refusal only).
	 *
	 * @return void
	 *
	 * @throws PolicyPermissionDeniedException When the current user is not authorised.
	 * @throws InvalidArgumentException When $surface names no known policy surface.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-prohibition-schema/tasks.md
	 * @spec openspec/changes/archive/2026-06-14-publication-consent-policy-fields/tasks.md
	 */
	public function assertSurface(string $surface, string $action): void {
		if ($surface === PolicyCrudServiceInterface::SURFACE_PROHIBITION) {
			$this->assertMember(label: 'Prohibition', group: PolicyCrudServiceInterface::PROHIBITION_GROUP, action: $action);
			return;
		}

		if ($surface === PolicyCrudServiceInterface::SURFACE_STANDING_CONSENT) {
			$this->assertMember(
				label: 'Standing-consent',
				group: PolicyCrudServiceInterface::STANDING_CONSENT_GROUP,
				action: $action
			);
			return;
		}

		throw new InvalidArgumentException(
			message: 'Unknown policy surface: ' . $surface
		);

	}//end assertSurface()

	/**
	 * Refuse the current user unless they are an admin or in the group.
	 *
	 * @param string $label  The surface as the refusal names it ('Prohibition', 'Standing-consent').
	 * @param string $group  The group whose members may write it.
	 * @param string $action The operation being authorised (used in the refusal only).
	 *
	 * @return void
	 *
	 * @throws PolicyPermissionDeniedException When the current user is not authorised. Mapped to 403 by the controller.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-prohibition-schema/tasks.md
	 */
	public function assertMember(string $label, string $group, string $action): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new PolicyPermissionDeniedException(
				message: $label . ' ' . $action . ' requires an authenticated user.'
			);
		}

		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			return;
		}

		if ($this->groupManager->isInGroup($user->getUID(), $group) === true) {
			return;
		}

		throw new PolicyPermissionDeniedException(
			message: sprintf('%s %s requires membership in the "%s" group.', $label, $action, $group)
		);

	}//end assertMember()
}//end class
