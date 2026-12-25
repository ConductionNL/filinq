<?php

/**
 * AppImport: the app, its configuration, its version and whether the import is forced.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Mirror of an openregister class (openregister#16550); its requirement is ConductionNL/openregister openspec/specs/data-import-export/spec.md.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The app, its configuration data, the version it ships and whether the import is forced.
 */
final class AppImport {

	/**
	 * Constructor.
	 *
	 * @param string               $appId   The importing app.
	 * @param array<string, mixed> $data    The configuration data.
	 * @param string               $version The configuration version.
	 * @param bool                 $force   Whether to import regardless of version.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $data,
		public readonly string $version,
		public readonly bool $force,
	) {
	}//end __construct()
}//end class
