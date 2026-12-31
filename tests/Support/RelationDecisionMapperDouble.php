<?php

/**
 * The methods of OpenRegister's entity relation mapper that the policy tests double.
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


interface RelationDecisionMapperDouble {
	/**
	 * One relation by id.
	 *
	 * @param int $id The relation id.
	 *
	 * @return mixed
	 */
	public function find(int $id): mixed;

	/**
	 * Store a decision on a relation.
	 *
	 * @param mixed                $relation The relation.
	 * @param array<string, mixed> $metadata The decision metadata.
	 *
	 * @return mixed
	 */
	public function updateDecisionMetadata(mixed $relation, array $metadata): mixed;

}//end interface
