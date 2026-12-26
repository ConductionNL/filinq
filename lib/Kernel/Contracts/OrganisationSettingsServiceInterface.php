<?php

/**
 * Contract of OrganisationSettingsService
 *
 * The public surface of the OrganisationSettingsService service, so callers in other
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
use OCA\Filinq\Exception\OrganisationSettingsDeniedException;
use RuntimeException;

/**
 * Contract of OrganisationSettingsService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface OrganisationSettingsServiceInterface {
	/**
	 * The active organisation, whether the caller may edit its settings, and the stored overrides.
	 *
	 * An organisation that cannot be resolved yields no organisation, no
	 * settings and no edit right: an empty state, never another
	 * organisation's object.
	 *
	 * @return array<string, mixed> `organisation`, `canEdit`, `settings`, `instanceDefaults`.
	 *
	 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/specs/admin-settings/spec.md#requirement-per-organisation-settings-are-stored-as-organisationsettings-objects-req-ddmth-007
	 */
	public function view(): array;

	/**
	 * Save the active organisation's overrides.
	 *
	 * Only an admin of the active organisation or an instance admin may
	 * write; anybody else is refused before anything is read or stored.
	 * The object is saved without an organisation value: OpenRegister
	 * stamps the active organisation on a new object, and an existing one
	 * is updated only when its stamp is the active organisation.
	 *
	 * @param array<string, mixed> $input The submitted fields; unknown fields are ignored.
	 *
	 * @return array<string, mixed> The view after the save.
	 *
	 * @throws OrganisationSettingsDeniedException When the caller may not write, or no organisation is active.
	 * @throws InvalidArgumentException          When a value is out of range.
	 * @throws RuntimeException                  When the stored state is ambiguous.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OrganisationSettingsInput checks the posted settings as a
	 * stateless helper; an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/specs/admin-settings/spec.md#requirement-per-organisation-settings-are-stored-as-organisationsettings-objects-req-ddmth-007
	 */
	public function save(array $input): array;
}//end interface
