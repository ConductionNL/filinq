<?php

/**
 * Unit tests for RecipientRole's split of signers and accepters.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use OCA\Filinq\Service\Signing\RecipientRole;
use OCA\Filinq\Service\Signing\RecipientSplit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Accept-only recipients are found by their role and kept apart from the signers.
 */
#[CoversClass(RecipientRole::class)]
#[CoversClass(RecipientSplit::class)]
class RecipientRoleSplitTest extends TestCase {

	/**
	 * The accepters are the records with role `accept`, in order; a record
	 * without a role signs.
	 *
	 * @return void
	 */
	public function testTheAcceptersAreTheAcceptOnlyRecords(): void {
		$records = [
			'tenant'   => ['role' => 'sign', 'status' => 'SIGNED'],
			'officer'  => ['role' => 'accept', 'status' => 'ACCEPTED'],
			'landlord' => ['status' => 'SIGNED'],
			'clerk'    => ['role' => 'accept', 'status' => 'ACCEPTED'],
		];

		$this->assertSame(['officer', 'clerk'], RecipientRole::accepterIds(signers: $records));
		$this->assertSame([], RecipientRole::accepterIds(signers: ['a' => ['status' => 'SIGNED']]));
	}//end testTheAcceptersAreTheAcceptOnlyRecords()

	/**
	 * Split keeps the signers' order without the accepters, and lists the
	 * accepters apart; without `accepterIds` everybody signs.
	 *
	 * @return void
	 */
	public function testSplitKeepsAcceptersOutOfTheSigners(): void {
		$this->assertSame(
			['signers' => ['tenant', 'landlord'], 'accepted' => ['officer']],
			RecipientRole::split(request: ['signerIds' => ['tenant', 'officer', 'landlord'], 'accepterIds' => ['officer']])
		);
		$this->assertSame(
			['signers' => ['s1', 's2'], 'accepted' => []],
			RecipientRole::split(request: ['signerIds' => ['s1', 's2']])
		);
	}//end testSplitKeepsAcceptersOutOfTheSigners()

	/**
	 * The split object answers the same signers and accepters, ids as strings
	 * for the accepters only.
	 *
	 * @return void
	 */
	public function testTheSplitObjectAnswersSignersAndAccepters(): void {
		$split = new RecipientSplit(request: ['signerIds' => ['tenant', 7, 'officer'], 'accepterIds' => ['officer', 9]]);

		$this->assertSame(['tenant', 7], $split->signers());
		$this->assertSame(['officer', '9'], $split->accepted());

		$empty = new RecipientSplit(request: []);
		$this->assertSame([], $empty->signers());
		$this->assertSame([], $empty->accepted());
	}//end testTheSplitObjectAnswersSignersAndAccepters()

	/**
	 * A request whose recipients are all accept-only is refused with a 400; one signer is enough.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-accept-only/spec.md#scenario-nobody-to-sign
	 */
	public function testARequestOfOnlyAcceptOnlyRecipientsIsRefused(): void {
		RecipientRole::assertSomeoneSigns(entries: [['userId' => 'tenant', 'role' => 'sign'], ['userId' => 'officer', 'role' => 'accept']]);
		RecipientRole::assertSomeoneSigns(entries: [['userId' => 'officer', 'role' => 'accept'], ['userId' => 'landlord']]);

		foreach ([[['userId' => 'officer', 'role' => 'accept']], [['userId' => 'officer', 'role' => ' Accept '], ['email' => 'clerk@example.org', 'role' => 'accept']], []] as $entries) {
			try {
				RecipientRole::assertSomeoneSigns(entries: $entries);
				self::fail('A request without a signer must be refused.');
			} catch (\InvalidArgumentException $e) {
				self::assertSame(400, $e->getCode());
				self::assertStringContainsString('at least one recipient who signs', $e->getMessage());
			}
		}
	}//end testARequestOfOnlyAcceptOnlyRecipientsIsRefused()
}//end class
