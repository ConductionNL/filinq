<?php

/**
 * Filinq OpenRegister App Import
 *
 * Hands a register definition to OpenRegister's importer through the import
 * value object (importApp(AppImport)) when the installed OpenRegister has it,
 * and through the older importFromApp(..., force) call when it does not.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;

/**
 * Calls OpenRegister's app import with the API the installed version offers.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-auto-initialization-on-boot-req-set-03
 */
final class OpenRegisterAppImport {

	/**
	 * Import one app configuration into OpenRegister.
	 *
	 * @param object                                                               $importer OpenRegister's ConfigurationService.
	 * @param array{appId: string, data: array, version: string, force: bool} $import   The import, named as AppImport names it.
	 *
	 * @return array The importer's result.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-auto-initialization-on-boot-req-set-03
	 */
	public function run(object $importer, array $import): array {
		if (class_exists(AppImport::class) === true && method_exists($importer, 'importApp') === true) {
			return $importer->importApp(import: new AppImport(...$import));
		}

		return $importer->importFromApp(...$import);
	}//end run()
}//end class
