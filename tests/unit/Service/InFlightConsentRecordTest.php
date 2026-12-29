<?php

/**
 * Unit tests for InFlightConsentRecord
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

use OCA\Filinq\Service\InFlightConsentRecord;
use PHPUnit\Framework\TestCase;

/**
 * Cover the record reads the retroactive prohibition sweep decides on.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class InFlightConsentRecordTest extends TestCase {

	/**
	 * A pending document record with no policy is unclaimed and in flight.
	 *
	 * @return void
	 */
	public function testPendingDocumentRecordIsUnclaimedInFlight(): void {
		$record = new InFlightConsentRecord();

		$this->assertTrue(condition: $record->isUnclaimedInFlight(record: ['consentStatus' => 'pending']));
		$this->assertTrue(condition: $record->isUnclaimedInFlight(record: ['scope' => 'document', 'consentStatus' => 'no_response', 'policyMatch' => '']));
	}//end testPendingDocumentRecordIsUnclaimedInFlight()

	/**
	 * Entity-scoped, terminal and already-claimed records are not swept.
	 *
	 * @return void
	 */
	public function testEntityTerminalAndClaimedRecordsAreNotInFlight(): void {
		$record = new InFlightConsentRecord();

		$this->assertFalse(condition: $record->isUnclaimedInFlight(record: ['scope' => 'entity', 'consentStatus' => 'pending']));
		$this->assertFalse(condition: $record->isUnclaimedInFlight(record: ['consentStatus' => 'anonymized']));
		$this->assertFalse(condition: $record->isUnclaimedInFlight(record: ['consentStatus' => 'pending', 'policyMatch' => 'rule-1']));
	}//end testEntityTerminalAndClaimedRecordsAreNotInFlight()

	/**
	 * Resolved identifiers override top-level ones; non-string values are ignored.
	 *
	 * @return void
	 */
	public function testIdentifiersPreferResolvedStringValues(): void {
		$record = new InFlightConsentRecord();

		$this->assertSame(
			expected: ['bsn' => '999', 'kvk' => '123'],
			actual: $record->identifiers(object: ['bsn' => '111', 'kvk' => 42, 'resolvedIdentifiers' => ['bsn' => '999', 'kvk' => '123']])
		);
		$this->assertSame(expected: [], actual: $record->identifiers(object: ['resolvedIdentifiers' => 'none']));
	}//end testIdentifiersPreferResolvedStringValues()
}//end class
