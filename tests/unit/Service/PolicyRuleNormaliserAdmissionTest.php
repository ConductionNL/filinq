<?php

/**
 * Unit tests for the admission of stored policy rows in PolicyRuleNormaliser.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Filinq\Service\PolicyRuleNormaliser;
use PHPUnit\Framework\TestCase;

/**
 * A stored row reaches the matcher only when it is active, holds usable match
 * rules, falls inside its validity window and names a uuid.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PolicyRuleNormaliserAdmissionTest extends TestCase {

	/**
	 * An admissible row, overridden per test.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'rule-1',
				'active' => true,
				'entityType' => 'PERSON',
				'primaryName' => 'Jan Jansen',
				'matchRules' => [['type' => 'exact', 'value' => 'Jan Jansen']],
			],
			$overrides
		);

	}//end row()

	/**
	 * An admissible row is normalised with its uuid, rules and an open window.
	 *
	 * @return void
	 */
	public function testAnAdmissibleRowIsNormalised(): void {
		$entry = (new PolicyRuleNormaliser())->normaliseRule(kind: 'prohibition', object: $this->row());

		$this->assertSame('rule-1', $entry['uuid']);
		$this->assertSame('prohibition', $entry['kind']);
		$this->assertSame('PERSON', $entry['entityType']);
		$this->assertSame([['type' => 'exact', 'value' => 'Jan Jansen']], $entry['matchRules']);
		$this->assertNull($entry['validFrom']);
		$this->assertNull($entry['validUntil']);

	}//end testAnAdmissibleRowIsNormalised()

	/**
	 * The validity bounds of the row are carried on the entry.
	 *
	 * @return void
	 */
	public function testTheValidityBoundsAreCarriedOnTheEntry(): void {
		$entry = (new PolicyRuleNormaliser())->normaliseRule(
			kind: 'prohibition',
			object: $this->row(['validFrom' => '2020-01-01T00:00:00+00:00', 'validUntil' => '2999-01-01T00:00:00+00:00'])
		);

		$this->assertInstanceOf(DateTimeImmutable::class, $entry['validFrom']);
		$this->assertSame('2020-01-01', $entry['validFrom']->format('Y-m-d'));
		$this->assertSame('2999-01-01', $entry['validUntil']->format('Y-m-d'));

	}//end testTheValidityBoundsAreCarriedOnTheEntry()

	/**
	 * Every inadmissible row yields null.
	 *
	 * @return void
	 */
	public function testAnInadmissibleRowYieldsNull(): void {
		$normaliser = new PolicyRuleNormaliser();
		$inadmissible = [
			'inactive' => $this->row(['active' => false]),
			'no match rules key' => array_diff_key($this->row(), ['matchRules' => 1]),
			'match rules not a list' => $this->row(['matchRules' => 'exact']),
			'empty match rules' => $this->row(['matchRules' => []]),
			'not yet valid' => $this->row(['validFrom' => '2999-01-01T00:00:00+00:00']),
			'no longer valid' => $this->row(['validUntil' => '2000-01-01T00:00:00+00:00']),
			'no uuid' => array_diff_key($this->row(), ['id' => 1]),
		];

		foreach ($inadmissible as $why => $row) {
			$this->assertNull($normaliser->normaliseRule(kind: 'prohibition', object: $row), $why);
		}

	}//end testAnInadmissibleRowYieldsNull()
}//end class
