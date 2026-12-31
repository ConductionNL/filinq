<?php

/**
 * TaskEventValues
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads values off OpenRegister's task events and tasks without naming their
 * classes: filinq loads with OpenRegister older, newer or absent.
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

/**
 * Dynamic getter reads and the rejecting-outcome vocabulary of OR's tasks.
 */
final class TaskEventValues {

	/**
	 * FQN of OR's task-state vocabulary class.
	 *
	 * @var string
	 */
	private const TASK_STATE_CLASS = 'OCA\\OpenRegister\\Service\\Task\\TaskState';

	/**
	 * OR's published rejecting-outcome vocabulary, as a fallback when
	 * `TaskState` cannot be resolved. On the live path it always can, because
	 * OR just dispatched the event, so the fallback exists for test
	 * environments and defence in depth, mirroring
	 * `TaskState::REJECTING_OUTCOMES`.
	 *
	 * @var array<int, string>
	 */
	private const REJECTING_OUTCOMES_FALLBACK = ['rejected', 'returned', 'declined', 'denied'];

	/**
	 * A getter's value, or null when the subject has no such getter.
	 *
	 * A dynamic call works for real methods and for the NC `Entity::__call`
	 * magic getters alike; `method_exists()` answers false for the latter,
	 * which is why `is_callable()` is the guard.
	 *
	 * @param object $subject The object to read.
	 * @param string $getter  The getter name.
	 *
	 * @return mixed The value, or null.
	 */
	public function read(object $subject, string $getter): mixed {
		if (is_callable([$subject, $getter]) === false) {
			return null;
		}

		return $subject->{$getter}();
	}//end read()

	/**
	 * A getter's value as a string, keeping null as null.
	 *
	 * @param object $subject The object to read.
	 * @param string $getter  The getter name.
	 *
	 * @return string|null The value.
	 */
	public function nullableString(object $subject, string $getter): ?string {
		$value = $this->read(subject: $subject, getter: $getter);
		if ($value === null) {
			return null;
		}

		return (string) $value;
	}//end nullableString()

	/**
	 * Classify an outcome against OR's rejecting vocabulary.
	 *
	 * Delegates to `TaskState::isRejectingOutcome()` when the class resolves,
	 * and otherwise falls back to the published vocabulary. The `class_exists()`
	 * runs at event time, never at register() time, so the bootstrap-order
	 * invariant holds.
	 *
	 * @param string $outcome The task's outcome.
	 *
	 * @return bool True when the outcome is rejecting.
	 */
	public function isRejectingOutcome(string $outcome): bool {
		$classifier = [self::TASK_STATE_CLASS, 'isRejectingOutcome'];
		if (class_exists('\\' . self::TASK_STATE_CLASS) === true && is_callable($classifier) === true) {
			return (bool) call_user_func($classifier, $outcome);
		}

		return in_array(strtolower(trim($outcome)), self::REJECTING_OUTCOMES_FALLBACK, true);
	}//end isRejectingOutcome()
}//end class
