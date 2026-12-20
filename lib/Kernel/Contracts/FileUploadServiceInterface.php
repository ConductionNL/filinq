<?php

/**
 * Contract of FileUploadService
 *
 * The public surface of the FileUploadService service, so callers in other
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

/**
 * Contract of FileUploadService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface FileUploadServiceInterface {
	/**
	 * Resolve a unique file name within a folder by appending a counter
	 *
	 * @param \OCP\Files\Folder $folder The folder to check for duplicates
	 * @param string $fileName The desired file name
	 *
	 * @return string A unique file name
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function resolveUniqueFileName(\OCP\Files\Folder $folder, string $fileName): string;
}//end interface
