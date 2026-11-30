<?php

/**
 * Contract of DocumentAgentService
 *
 * The part of the DocumentAgentService service that callers in other components use,
 * so they depend on this contract instead of the implementation.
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
 * Contract of DocumentAgentService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DocumentTextReaderInterface {
	/**
	 * The anchored text of a Word or OpenDocument text file, as the signed-in user may read it.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<string, mixed> The document's name, format, version and anchored blocks.
	 *
	 * @throws \RuntimeException When the file cannot be read or is not an editable format.
	 *
	 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function readDocument(int $fileId): array;
}
