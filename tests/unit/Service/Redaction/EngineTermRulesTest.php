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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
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

		self::assertCount(expectedCount: 1, haystack: $rules);
		self::assertSame(expected: 'p-1', actual: $rules[0]['uuid']);
		self::assertSame(expected: 'Demostad Vastgoed BV', actual: $rules[0]['primaryName']);
		self::assertSame(expected: PolicyMatchService::KIND_PROHIBITION, actual: $rules[0]['kind']);
		self::assertSame(expected: [['type' => 'normalized', 'value' => 'demostad vastgoed']], actual: $rules[0]['matchRules']);
		self::assertSame(expected: ['5.1.2e'], actual: $rules[0]['bases'], message: 'The filinq grounds stay when the engine copy carries none.');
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

		self::assertSame(expected: [], actual: $rules);
	}//end testACopySwitchedOffInTheEngineDoesNotApply()

	/**
	 * A filinq rule without an engine copy stays and stays enforced.
	 *
	 * @return void
	 */
	public function testARuleWithoutACopyStays(): void {
		$rule = self::filinqRule(uuid: 'p-2', value: 'Jan Jansen');

		$rules = (new EngineTermRules())->fold(filinqRules: [$rule], engineRows: [], withConsents: true);

		self::assertSame(expected: [$rule], actual: $rules);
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

		self::assertSame(expected: ['tr-a', 'tr-n'], actual: array_column($withConsents, 'uuid'));
		self::assertSame(
			expected: [PolicyMatchService::KIND_PROHIBITION, PolicyMatchService::KIND_STANDING_CONSENT],
			actual: array_column($withConsents, 'kind')
		);
		self::assertSame(expected: 'Gemeente Demostad', actual: $withConsents[1]['primaryName']);
		self::assertSame(expected: ['tr-a'], actual: array_column($withoutConsents, 'uuid'));
	}//end testTheEnginesOwnRulesApply()

	/**
	 * A failing search, or a count instead of rows, loads nothing; rows are extracted.
	 *
	 * @return void
	 */
	public function testLoadReadsRowsAndFailsToNothing(): void {
		$objects = new class() {
			/**
			 * The answers, in order.
			 *
			 * @var array<int, mixed>
			 */
			public array $answers = [];

			/**
			 * OpenRegister's slug search.
			 *
			 * @param string                    $registerSlug The register.
			 * @param string                    $schemaSlug   The schema.
			 * @param array<string, mixed>|null $filters      The filters.
			 *
			 * @return mixed The next answer.
			 */
			public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, ?array $filters = null): mixed {
				$answer = array_shift($this->answers);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		};
		$objects->answers = [new \RuntimeException('no such register'), 3, [['source' => 'p-1']]];
		$rules = new EngineTermRules();
		$extractor = new \OCA\Filinq\Service\ObjectResultExtractor();

		$this->assertSame([], $rules->load($objects, $extractor));
		$this->assertSame([], $rules->load($objects, $extractor));
		$this->assertSame([['source' => 'p-1']], $rules->load($objects, $extractor));
	}//end testLoadReadsRowsAndFailsToNothing()
}//end class
