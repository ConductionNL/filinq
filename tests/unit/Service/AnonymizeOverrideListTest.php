<?php

/**
 * The acknowledgedOverrides list of an anonymise request: optional, and checked on the first request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/software/page/eupl
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymizeRequestValidator;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The acknowledgedOverrides list of an anonymise request: optional, and checked on the first request.
 *
 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-override-array-is-optional
 */
class AnonymizeOverrideListTest extends TestCase {

	/**
	 * Validate a body with the entities of a small run.
	 *
	 * @param array<string, mixed> $extra Fields to add to the body.
	 *
	 * @return array<string, mixed> The validator's answer.
	 */
	private function validate(array $extra): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return (new AnonymizeRequestValidator(l10n: $l10n))->validateBody(params: ['entities' => [['text' => 'Jan']]] + $extra);
	}//end validate()

	/**
	 * A body without acknowledgedOverrides is treated as having an empty list and is accepted.
	 *
	 * @return void
	 */
	public function testAMissingOverrideListIsEmptyAndProcessingContinues(): void {
		$result = $this->validate([]);

		$this->assertNull($result['error']);
		$this->assertSame([], $result['request']['overrides']);
	}//end testAMissingOverrideListIsEmptyAndProcessingContinues()

	/**
	 * Overrides on the very first request are evaluated against the validation rules, not ignored.
	 *
	 * @return void
	 */
	public function testOverridesOnTheFirstRequestAreEvaluated(): void {
		$override = ['ruleId' => 'R-X', 'entityId' => 7, 'reason' => 'low confidence false positive'];

		$accepted = $this->validate(['acknowledgedOverrides' => [$override]]);
		$this->assertNull($accepted['error']);
		$this->assertSame([$override], $accepted['request']['overrides']);

		$refused = $this->validate(['acknowledgedOverrides' => [['entityId' => 7]]]);
		$this->assertNotNull($refused['error']);
		$this->assertSame(400, $refused['error']['status']);
	}//end testOverridesOnTheFirstRequestAreEvaluated()
}//end class
