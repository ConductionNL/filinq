<?php

/**
 * Entity Relation Reads
 *
 * Names the OpenRegister reads Filinq uses for redaction, review and the dossier
 * reports, and resolves them through the reads interface when OpenRegister binds
 * one, else through the mapper that still holds them.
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
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Throwable;

/**
 * Where the redaction reads of OpenRegister's entity relations are resolved from.
 *
 * OpenRegister is moving six reads (`findDetectionsForReview`,
 * `findAnonymisedEntitiesWithBasesForFile`, `findEntityIdsByValueForFile(s)`,
 * `findEntitiesForAnonymization`, `findSkippedEntityValuesForFile`) out of
 * `EntityRelationMapper` into `EntityRelationRedactionReadsInterface`. Resolving
 * the interface first and the mapper second keeps Filinq working whichever of the
 * two releases comes first.
 *
 * @spec openspec/specs/anonymization/spec.md
 */
final class EntityRelationReads {

	/**
	 * The interface OpenRegister binds for the redaction reads.
	 *
	 * @var string
	 */
	public const INTERFACE_NAME = 'OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface';

	/**
	 * The mapper that holds the reads in an OpenRegister that binds no interface yet.
	 *
	 * @var string
	 */
	public const MAPPER_NAME = 'OCA\OpenRegister\Db\EntityRelationMapper';

	/**
	 * Resolve the reads through the locator: the interface, else the mapper.
	 *
	 * @param OpenRegisterServiceLocator $locator Resolves OpenRegister's services by class name.
	 *
	 * @return mixed The service holding the reads.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public static function fromLocator(OpenRegisterServiceLocator $locator): mixed {
		try {
			return $locator->get(className: self::INTERFACE_NAME);
		} catch (Throwable) {
			return $locator->get(className: self::MAPPER_NAME);
		}
	}//end fromLocator()

}//end class
