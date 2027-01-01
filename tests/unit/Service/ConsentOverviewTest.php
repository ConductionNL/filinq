<?php

/**
 * Tests for the consent overview.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 * @copyright 2026 Conduction B.V.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ConsentOverview;
use PHPUnit\Framework\TestCase;

/**
 * The rows and key figures of the Consent page.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 */
class ConsentOverviewTest extends TestCase {
	/**
	 * Records of scope entity are left out of the rows and the figures.
	 *
	 * @return void
	 */
	public function testKeepsOnlyDocumentRecords(): void {
		$overview = (new ConsentOverview())->build(
			[
				['id' => 'a', 'scope' => 'document', 'consentStatus' => 'pending'],
				['id' => 'b', 'consentStatus' => 'consent_given'],
				['id' => 'c', 'scope' => 'entity', 'consentStatus' => 'pending'],
			]
		);

		$this->assertSame(['a', 'b'], array_column($overview['results'], 'id'));
		$this->assertSame(2, $overview['stats']['total']);
		$this->assertSame(1, $overview['stats']['pending']);

	}//end testKeepsOnlyDocumentRecords()

	/**
	 * A record the entity policy pre-empted is marked, the others are not.
	 *
	 * @return void
	 */
	public function testMarksPolicyPreEmptedRecords(): void {
		$overview = (new ConsentOverview())->build(
			[
				['id' => 'a', 'policyMatch' => ['ruleUuid' => 'r1']],
				['id' => 'b', 'policyMatch' => null],
				['id' => 'c'],
			]
		);

		$this->assertSame(['policy', '', ''], array_column($overview['results'], 'policyFlag'));

	}//end testMarksPolicyPreEmptedRecords()

	/**
	 * Each figure counts its own status; other statuses only add to the total.
	 *
	 * @return void
	 */
	public function testCountsEachStatusOnItsOwn(): void {
		$overview = (new ConsentOverview())->build(
			[
				['consentStatus' => 'pending'],
				['consentStatus' => 'pending'],
				['consentStatus' => 'consent_given'],
				['consentStatus' => 'objection_received'],
				['consentStatus' => 'no_response'],
				['consentStatus' => 'anonymized'],
				[],
			]
		);

		$this->assertSame(['total' => 7, 'pending' => 2, 'approved' => 1, 'objected' => 1], $overview['stats']);

	}//end testCountsEachStatusOnItsOwn()

	/**
	 * No records answers empty rows and zero figures.
	 *
	 * @return void
	 */
	public function testAnEmptyListAnswersZeros(): void {
		$this->assertSame(
			['results' => [], 'stats' => ['total' => 0, 'pending' => 0, 'approved' => 0, 'objected' => 0]],
			(new ConsentOverview())->build([])
		);

	}//end testAnEmptyListAnswersZeros()
}//end class
