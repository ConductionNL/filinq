<?php

/**
 * Unit tests for the notification rules in the Filinq register
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-operations/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every notification rule names a trigger type OpenRegister knows, and its text under `message`.
 *
 * OpenRegister ignores a rule with an unknown trigger type at import, and
 * renders a rule's `message`, not `body`, so either mistake leaves people
 * uninformed without any error.
 */
class NotificationTriggerTypeTest extends TestCase {

	/**
	 * The trigger types OpenRegister's NotificationTriggerValidator accepts.
	 *
	 * @var list<string>
	 */
	private const KNOWN_TRIGGERS = ['created', 'updated', 'transition', 'scheduled', 'threshold', 'calculatedChange', 'noteAdded'];

	/**
	 * Every declared trigger type is known, and no rule carries its text under `body`.
	 *
	 * @return void
	 */
	public function testEveryRuleIsOneOpenRegisterRuns(): void {
		$register = json_decode(json: (string) file_get_contents(filename: __DIR__ . '/../../../lib/Settings/filinq_register.json'), associative: true);
		$checked = 0;
		foreach ($register['components']['schemas'] as $slug => $schema) {
			foreach (($schema['x-openregister-notifications'] ?? []) as $name => $rule) {
				$this->assertArrayNotHasKey(key: 'body', array: $rule, message: "$slug.$name carries its text under body");
				if (isset($rule['trigger']) === false) {
					continue;
				}

				$this->assertContains(
					needle: $rule['trigger']['type'] ?? null,
					haystack: self::KNOWN_TRIGGERS,
					message: "$slug.$name declares a trigger type OpenRegister does not know"
				);
				$checked++;
			}
		}

		$this->assertGreaterThan(expected: 0, actual: $checked);
	}//end testEveryRuleIsOneOpenRegisterRuns()
}//end class
