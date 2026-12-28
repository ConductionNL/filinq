<?php

/**
 * Scenario tests for which consent records hold an anonymise call back.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Filinq\Service\SkipConsentBlocks;
use PHPUnit\Framework\TestCase;

/**
 * The blocking table of the anonymization spec, row by row.
 *
 * @covers \OCA\Filinq\Service\SkipConsentBlocks
 */
class SkipConsentBlocksTest extends TestCase {

	private const NOW = '2026-12-28T12:00:00+00:00';

	/**
	 * A consent record.
	 *
	 * @param string      $id       The id.
	 * @param string      $status   The consent status.
	 * @param string|null $deadline The objection deadline.
	 * @param string|null $decision The publication decision.
	 *
	 * @return array<string, string|null> The record.
	 */
	private function consent(string $id, string $status, ?string $deadline = null, ?string $decision = null): array {
		return [
			'id'                  => $id,
			'entityText'          => 'Anneke Jansen',
			'consentStatus'       => $status,
			'objectionDeadline'   => $deadline,
			'publicationDecision' => $decision,
		];
	}//end consent()

	/**
	 * The blocking entries for some records.
	 *
	 * @param array<int, array<string, string|null>|null> $consents The records.
	 *
	 * @return array<int, array<string, string|null>> The blocking entries.
	 */
	private function blocking(array $consents): array {
		return (new SkipConsentBlocks())->blocking(consents: $consents, now: new DateTimeImmutable(self::NOW));
	}//end blocking()

	/**
	 * Scenario "File with no skip-marked relations passes the check".
	 *
	 * @return void
	 */
	public function testNoSkipMarkedRelationsBlockNothing(): void {
		self::assertSame([], $this->blocking([]));
	}//end testNoSkipMarkedRelationsBlockNothing()

	/**
	 * Scenario "Skip-marked relation with an auto-resolved consent passes the check".
	 *
	 * @return void
	 */
	public function testConsentGivenAndAnonymizedDoNotBlock(): void {
		self::assertSame([], $this->blocking([$this->consent('c1', 'consent_given'), $this->consent('c2', 'anonymized')]));
	}//end testConsentGivenAndAnonymizedDoNotBlock()

	/**
	 * Scenario "Skip-marked relation with a pending consent in window blocks the call".
	 *
	 * @return void
	 */
	public function testAPendingConsentInsideItsWindowBlocksWithTheWholeEntry(): void {
		$blocking = $this->blocking([$this->consent('c1', 'pending', '2027-01-07T12:00:00+00:00')]);

		self::assertSame(
			[
				[
					'consentId'         => 'c1',
					'entityText'        => 'Anneke Jansen',
					'consentStatus'     => 'pending',
					'objectionDeadline' => '2027-01-07T12:00:00+00:00',
					'reason'            => 'objection_window_open',
				],
			],
			$blocking
		);
	}//end testAPendingConsentInsideItsWindowBlocksWithTheWholeEntry()

	/**
	 * Scenario "Skip-marked relation with a pending consent past window passes".
	 *
	 * @return void
	 */
	public function testAPendingConsentPastItsWindowDoesNotBlock(): void {
		self::assertSame([], $this->blocking([$this->consent('c1', 'pending', '2026-12-20T12:00:00+00:00')]));
		self::assertSame([], $this->blocking([$this->consent('c2', 'pending', null)]), 'no deadline is no open window');
	}//end testAPendingConsentPastItsWindowDoesNotBlock()

	/**
	 * Scenario "Skip-marked relation with objection received, decision pending, blocks".
	 *
	 * @return void
	 */
	public function testAnObjectionWaitingForADecisionBlocks(): void {
		$blocking = $this->blocking([$this->consent('c1', 'objection_received', null, 'pending')]);

		self::assertCount(1, $blocking);
		self::assertSame('objection_under_review', $blocking[0]['reason']);
		self::assertNull($blocking[0]['objectionDeadline']);
	}//end testAnObjectionWaitingForADecisionBlocks()

	/**
	 * Scenario "Skip-marked relation with objection received and decision = anonymize passes".
	 *
	 * @return void
	 */
	public function testADecidedObjectionDoesNotBlock(): void {
		self::assertSame([], $this->blocking([
			$this->consent('c1', 'objection_received', null, 'anonymize'),
			$this->consent('c2', 'objection_received', null, 'publish_with_consent'),
		]));
	}//end testADecidedObjectionDoesNotBlock()

	/**
	 * Scenario "Skip-marked relation with no consent record proceeds with a warning": a missing record never blocks.
	 *
	 * @return void
	 */
	public function testAMissingConsentRecordDoesNotBlock(): void {
		self::assertSame([], $this->blocking([null]));
	}//end testAMissingConsentRecordDoesNotBlock()

	/**
	 * The no_response row of the table does not block.
	 *
	 * @return void
	 */
	public function testNoResponseDoesNotBlock(): void {
		self::assertSame([], $this->blocking([$this->consent('c1', 'no_response', '2027-01-07T12:00:00+00:00')]));
	}//end testNoResponseDoesNotBlock()

	/**
	 * Scenario "Multiple skip-marked relations, mixed states": only the blocking one is listed.
	 *
	 * @return void
	 */
	public function testMixedStatesListOnlyTheBlockingConsent(): void {
		$blocking = $this->blocking([
			$this->consent('A', 'consent_given'),
			$this->consent('B', 'pending', '2027-01-07T12:00:00+00:00'),
			$this->consent('C', 'pending', '2026-12-20T12:00:00+00:00'),
		]);

		self::assertCount(1, $blocking);
		self::assertSame('B', $blocking[0]['consentId']);
	}//end testMixedStatesListOnlyTheBlockingConsent()

	/**
	 * An unreadable deadline is not an open window, so it never blocks by accident.
	 *
	 * @return void
	 */
	public function testAnUnreadableDeadlineDoesNotBlock(): void {
		self::assertSame([], $this->blocking([$this->consent('c1', 'pending', 'not a date')]));
	}//end testAnUnreadableDeadlineDoesNotBlock()
}//end class
