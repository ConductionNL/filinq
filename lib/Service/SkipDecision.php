<?php
/**
 * One skip decision that could not stand: the relation, who made it and the entity it names.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\IUser;

/**
 * The relation, the acting user and the entity text of a skip decision.
 *
 * @spec openspec/specs/consent-management/spec.md
 */
final class SkipDecision {

	/**
	 * Constructor.
	 *
	 * @param mixed      $relation   The relation in its post-update state, or null when unknown.
	 * @param IUser|null $actingUser The user who set the skip, or null when the event names nobody.
	 * @param string     $entityText The entity's text, or empty when it is not known.
	 */
	public function __construct(
		public readonly mixed $relation,
		public readonly ?IUser $actingUser,
		public readonly string $entityText = '',
	) {
	}//end __construct()

	/**
	 * The relation's id, or "unknown".
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function relationId(): string {
		if (is_object($this->relation) === false || method_exists($this->relation, 'getId') === false) {
			return 'unknown';
		}

		return (string)($this->relation->getId() ?? 'unknown');
	}//end relationId()
}//end class
