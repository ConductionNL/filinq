<?php

/**
 * The one method of OpenRegister's entity relation mapper that a test double answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Support;


interface EntityRelationMapperDouble {
	/**
	 * The entity relations recorded for a file.
	 *
	 * @param int $fileId The file.
	 *
	 * @return array<int, mixed>
	 */
	public function findEntitiesForFile(int $fileId): array;

}//end interface
