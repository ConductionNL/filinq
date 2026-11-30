<?php

/**
 * Engine Decision
 *
 * An include or a skip in the review workbench, as the fields OpenRegister's
 * decision write takes (PATCH /api/entity-relations/{id}).
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

/**
 * One include or skip, as OpenRegister's decision.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
final class EngineDecision {

	/**
	 * OpenRegister's decision for a detection that is blacked out.
	 */
	public const REDACT = 'redact';

	/**
	 * OpenRegister's decision for a detection that is left in.
	 */
	public const RELEASE = 'release';

	/**
	 * Constructor.
	 *
	 * @param bool                    $skip  True for a skip (`release`), false for an include (`redact`).
	 * @param array<int, string>|null $bases The grounds to store with it, null to leave them.
	 */
	public function __construct(
		private readonly bool $skip,
		private readonly ?array $bases=null,
	) {

	}//end __construct()

	/**
	 * The fields for OpenRegister's decision write.
	 *
	 * The decision is written explicitly, so an include on a detection that was
	 * never skipped no longer reads `undecided`: OpenRegister's review gate counts
	 * it decided.
	 *
	 * @return array<string, mixed> `skipAnonymization`, `decision` and, when given, `bases`.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function fields(): array {
		$decision = self::REDACT;
		if ($this->skip === true) {
			$decision = self::RELEASE;
		}

		$fields = ['skipAnonymization' => $this->skip, 'decision' => $decision];
		if ($this->bases !== null) {
			$fields['bases'] = $this->bases;
		}

		return $fields;

	}//end fields()
}//end class
