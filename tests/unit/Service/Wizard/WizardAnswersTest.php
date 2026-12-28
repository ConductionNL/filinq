<?php

/**
 * WizardAnswers: answers that are not text or not dates, and suggestions with nothing to suggest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Wizard
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-01-guided-document-wizard/tasks.md#2-2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Wizard;

use OCA\Filinq\Service\Wizard\WizardAnswers;
use OCA\Filinq\Service\Wizard\WizardConditions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WizardAnswers::class)]
#[UsesClass(WizardConditions::class)]
class WizardAnswersTest extends TestCase {

	/**
	 * The answers over the real skip logic.
	 *
	 * @return WizardAnswers
	 */
	private function answers(): WizardAnswers {
		return new WizardAnswers(conditions: new WizardConditions());

	}//end answers()

	/**
	 * A list answer is not text; a date without the YYYY-MM-DD shape is not a date.
	 *
	 * @return void
	 */
	public function testNonTextAndMisshapenDateAnswersAreErrors(): void {
		$wizard = ['questions' => [
			['key' => 'name', 'type' => 'text'],
			['key' => 'when', 'type' => 'date'],
			['key' => 'then', 'type' => 'date'],
		]];

		$errors = $this->answers()->errors($wizard, ['name' => ['Jan'], 'when' => '1 maart 2026', 'then' => '2026-03-01'], []);

		$this->assertSame(
			['name' => 'This answer must be text.', 'when' => 'This answer is not a date (YYYY-MM-DD).'],
			$errors
		);

	}//end testNonTextAndMisshapenDateAnswersAreErrors()

	/**
	 * An object question for another schema, or a question that maps nowhere, suggests nothing.
	 *
	 * @return void
	 */
	public function testNothingToSuggest(): void {
		$ref = ['register' => 'zaken', 'schema' => 'zaak', 'id' => 'z-1'];
		$answers = $this->answers();

		$this->assertNull($answers->suggestion(['type' => 'registerObject', 'register' => 'zaken', 'schema' => 'besluit'], $ref, []));
		$this->assertSame('z-1', $answers->suggestion(['type' => 'registerObject', 'register' => 'zaken', 'schema' => 'zaak'], $ref, []));
		$this->assertNull($answers->suggestion(['type' => 'text', 'mapsTo' => '  '], $ref, ['zaak' => ['title' => 'x']]));

	}//end testNothingToSuggest()
}//end class
