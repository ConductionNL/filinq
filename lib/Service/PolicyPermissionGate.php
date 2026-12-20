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
		[$label, $group] = $this->surfaceOf(surface: $surface);

		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new PolicyPermissionDeniedException(message: $label . ' ' . $action . ' requires an authenticated user.');
		}

		if ($this->groupManager->isAdmin($user->getUID()) === true || $this->groupManager->isInGroup($user->getUID(), $group) === true) {
			return;
		}

		throw new PolicyPermissionDeniedException(
			message: sprintf('%s %s requires membership in the "%s" group.', $label, $action, $group)
		);

	}//end assertSurface()

	/**
	 * The refusal label and the authorised group of a policy surface.
	 *
	 * @param string $surface One of the PolicyCrudServiceInterface::SURFACE_* values.
	 *
	 * @return array{0: string, 1: string} The label and the group.
	 *
	 * @throws InvalidArgumentException When $surface names no known policy surface.
	 */
	private function surfaceOf(string $surface): array {
		return match ($surface) {
			PolicyCrudServiceInterface::SURFACE_PROHIBITION => ['Prohibition', PolicyCrudServiceInterface::PROHIBITION_GROUP],
			PolicyCrudServiceInterface::SURFACE_STANDING_CONSENT => ['Standing-consent', PolicyCrudServiceInterface::STANDING_CONSENT_GROUP],
			default => throw new InvalidArgumentException(message: 'Unknown policy surface: ' . $surface),
		};
	}//end surfaceOf()
}//end class
