<?php

/**
 * Reading values off OpenRegister task objects, and the rejecting outcomes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\TaskEventValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskEventValues::class)]
class TaskEventValuesTest extends TestCase {

	/**
	 * A subject with a getter, a null getter and a magic getter.
	 *
	 * @return object
	 */
	private function subject(): object {
		return new class {

			/**
			 * A plain getter.
			 *
			 * @return string
			 */
			public function getName(): string {
				return 'task-1';
			}

			/**
			 * A getter that holds nothing.
			 *
			 * @return string|null
			 */
			public function getComment(): ?string {
				return null;
			}

			/**
			 * A getter that is not a string.
			 *
			 * @return int
			 */
			public function getCount(): int {
				return 3;
			}

			/**
			 * A magic getter, as NC entities have.
			 *
			 * @param string            $name      The called method.
			 * @param array<int, mixed> $arguments Its arguments.
			 *
			 * @return string|null
			 */
			public function __call(string $name, array $arguments): ?string {
				if ($name === 'getMagic') {
					return 'from __call';
				}

				return null;
			}
		};
	}//end subject()

	/**
	 * A getter that exists is called; one that does not gives null.
	 *
	 * @return void
	 */
	public function testReadCallsAnExistingGetterAndSkipsAMissingOne(): void {
		$values = new TaskEventValues();

		$this->assertSame(expected: 'task-1', actual: $values->read(subject: $this->subject(), getter: 'getName'));
		$this->assertSame(expected: 'from __call', actual: $values->read(subject: $this->subject(), getter: 'getMagic'));
		$this->assertNull(actual: $values->read(subject: new \stdClass(), getter: 'getName'));
	}//end testReadCallsAnExistingGetterAndSkipsAMissingOne()

	/**
	 * A value comes back as a string and null stays null.
	 *
	 * @return void
	 */
	public function testNullableStringKeepsNullAndCastsTheRest(): void {
		$values = new TaskEventValues();

		$this->assertSame(expected: '3', actual: $values->nullableString(subject: $this->subject(), getter: 'getCount'));
		$this->assertNull(actual: $values->nullableString(subject: $this->subject(), getter: 'getComment'));
	}//end testNullableStringKeepsNullAndCastsTheRest()

	/**
	 * The rejecting outcomes are told apart from the approving ones, ignoring case and spaces.
	 *
	 * @return void
	 */
	public function testRejectingOutcomesAreRecognised(): void {
		$values = new TaskEventValues();

		$this->assertTrue(condition: $values->isRejectingOutcome(outcome: ' Rejected '));
		$this->assertTrue(condition: $values->isRejectingOutcome(outcome: 'denied'));
		$this->assertFalse(condition: $values->isRejectingOutcome(outcome: 'approved'));
	}//end testRejectingOutcomesAreRecognised()
}//end class
