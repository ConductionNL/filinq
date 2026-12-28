<?php

/**
 * Tests for CandidateIdentifiers
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Support
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\CandidateIdentifiers;
use PHPUnit\Framework\TestCase;

/**
 * Which identifiers of a consent record a policy rule can match on.
 *
 * @covers \OCA\Filinq\Service\Support\CandidateIdentifiers
 */
class CandidateIdentifiersTest extends TestCase {

	/**
	 * A record's own bsn and kvk strings are returned, anything else is left out.
	 *
	 * @return void
	 */
	public function testTheRecordsOwnStringIdentifiersAreRead(): void {
		$read = (new CandidateIdentifiers())->read(object: ['bsn' => '123456782', 'kvk' => '87654321', 'name' => 'Jan']);

		$this->assertSame(['bsn' => '123456782', 'kvk' => '87654321'], $read);

	}//end testTheRecordsOwnStringIdentifiersAreRead()

	/**
	 * A value that is not a string is not an identifier.
	 *
	 * @return void
	 */
	public function testANonStringIdentifierIsIgnored(): void {
		$read = (new CandidateIdentifiers())->read(object: ['bsn' => 123456782, 'kvk' => null, 'resolvedIdentifiers' => ['bsn' => 99]]);

		$this->assertSame([], $read);

	}//end testANonStringIdentifierIsIgnored()

	/**
	 * A resolved identifier replaces the record's own, and one the record lacks is added.
	 *
	 * @return void
	 */
	public function testAResolvedIdentifierWinsOverTheRecordsOwn(): void {
		$read = (new CandidateIdentifiers())->read(
			object: ['bsn' => '111111110', 'resolvedIdentifiers' => ['bsn' => '123456782', 'kvk' => '87654321']]
		);

		$this->assertSame(['bsn' => '123456782', 'kvk' => '87654321'], $read);

	}//end testAResolvedIdentifierWinsOverTheRecordsOwn()

	/**
	 * Resolved identifiers that are not an array are ignored.
	 *
	 * @return void
	 */
	public function testResolvedIdentifiersThatAreNoArrayAreIgnored(): void {
		$read = (new CandidateIdentifiers())->read(object: ['kvk' => '87654321', 'resolvedIdentifiers' => 'bsn']);

		$this->assertSame(['kvk' => '87654321'], $read);

	}//end testResolvedIdentifiersThatAreNoArrayAreIgnored()
}//end class
