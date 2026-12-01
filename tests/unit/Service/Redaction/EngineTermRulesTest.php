<?php

/**
 * OpenRegister's always and never lists fold into the rules filinq matches with.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\PolicyRuleNormaliser;
use OCA\Filinq\Service\Redaction\EngineTermRules;
use PHPUnit\Framework\TestCase;

/**
 * Tests for EngineTermRules.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class EngineTermRulesTest extends TestCase {

	/**
	 * A filinq prohibition, normalised.
	 *
	 * @param string $uuid  The uuid.
	 * @param string $value The exact match value.
	 *
	 * @return array<string, mixed> The rule.
	 */
	private static function filinqRule(string $uuid, string $value): array {
		return (new PolicyRuleNormaliser())->normaliseRule(
			kind: PolicyMatchService::KIND_PROHIBITION,
			object: [
				'@self' => ['id' => $uuid],
				'primaryName' => $value,
				'entityType' => 'ORGANIZATION',
				'matchRules' => [['type' => 'exact', 'value' => $value]],
				'bases' => ['5.1.2e'],
			]
		);
	}//end filinqRule()

	/**
	 * A filinq rule the engine holds is matched as the engine holds it, under the filinq uuid and name.
	 *
	 * @return void
	 */
	public function testACopyInTheEngineIsMatchedAsTheEngineHoldsIt(): void {
		$rules = (new EngineTermRules())->fold(
			filinqRules: [self::filinqRule(uuid: 'p-1', value: 'Demostad Vastgoed BV')],
			engineRows: [
				[
					'@self' => ['id' => 'tr-1'],
					'list' => 'always',
					'source' => 'p-1',
					'entityType' => 'ORGANIZATION',
					'matchRules' => [['type' => 'normalized', 'value' => 'demostad vastgoed']],
					'active' => true,
				],
			],
			withConsents: true
		);

		self::assertCount(1, $rules);
		self::assertSame('p-1', $rules[0]['uuid']);
		self::assertSame('Demostad Vastgoed BV', $rules[0]['primaryName']);
		self::assertSame(PolicyMatchService::KIND_PROHIBITION, $rules[0]['kind']);
		self::assertSame([['type' => 'normalized', 'value' => 'demostad vastgoed']], $rules[0]['matchRules']);
		self::assertSame(['5.1.2e'], $rules[0]['bases'], 'The filinq grounds stay when the engine copy carries none.');
	}//end testACopyInTheEngineIsMatchedAsTheEngineHoldsIt()

	/**
	 * A copy switched off in the engine switches the filinq rule off too.
	 *
	 * @return void
	 */
	public function testACopySwitchedOffInTheEngineDoesNotApply(): void {
		$rules = (new EngineTermRules())->fold(
			filinqRules: [self::filinqRule(uuid: 'p-1', value: 'Demostad Vastgoed BV')],
			engineRows: [
				['list' => 'always', 'source' => 'p-1', 'matchRules' => [['type' => 'exact', 'value' => 'Demostad Vastgoed BV']], 'active' => false],
			],
			withConsents: true
		);

		self::assertSame([], $rules);
	}//end testACopySwitchedOffInTheEngineDoesNotApply()

	/**
	 * A filinq rule without an engine copy stays and stays enforced.
	 *
	 * @return void
	 */
	public function testARuleWithoutACopyStays(): void {
		$rule = self::filinqRule(uuid: 'p-2', value: 'Jan Jansen');

		$rules = (new EngineTermRules())->fold(filinqRules: [$rule], engineRows: [], withConsents: true);

		self::assertSame([$rule], $rules);
	}//end testARuleWithoutACopyStays()

	/**
	 * The engine's own always rule applies; its own never rule only where standing consents apply.
	 *
	 * @return void
	 */
	public function testTheEnginesOwnRulesApply(): void {
		$own = [
			['@self' => ['id' => 'tr-a'], 'list' => 'always', 'matchRules' => [['type' => 'bsn', 'value' => '*']], 'entityType' => 'BSN'],
			['@self' => ['id' => 'tr-n'], 'list' => 'never', 'matchRules' => [['type' => 'exact', 'value' => 'Gemeente Demostad']]],
			['@self' => ['id' => 'tr-x'], 'list' => 'sometimes', 'matchRules' => [['type' => 'exact', 'value' => 'x']]],
		];

		$withConsents = (new EngineTermRules())->fold(filinqRules: [], engineRows: $own, withConsents: true);
		$withoutConsents = (new EngineTermRules())->fold(filinqRules: [], engineRows: $own, withConsents: false);

		self::assertSame(['tr-a', 'tr-n'], array_column($withConsents, 'uuid'));
		self::assertSame([PolicyMatchService::KIND_PROHIBITION, PolicyMatchService::KIND_STANDING_CONSENT], array_column($withConsents, 'kind'));
		self::assertSame('Gemeente Demostad', $withConsents[1]['primaryName']);
		self::assertSame(['tr-a'], array_column($withoutConsents, 'uuid'));
	}//end testTheEnginesOwnRulesApply()
}//end class
