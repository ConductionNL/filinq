<?php

/**
 * The signing notifications OpenRegister sends on filinq's behalf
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * filinq sends no signing notification itself: the signerRecord schema declares
 * them in the x-openregister-notifications dialect (ADR-031) and OpenRegister
 * sends them. These tests pin who each rule reaches and when.
 *
 * @spec openspec/specs/document-signing/spec.md#requirement-a-pending-signer-is-reminded-until-they-sign-req-scr-001
 */
class SigningNotificationRulesTest extends TestCase {

	/**
	 * The signerRecord notification rules as shipped.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function rules(): array {
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/filinq_register.json'), true);

		return $register['components']['schemas']['signerRecord']['x-openregister-notifications'];

	}//end rules()

	/**
	 * The daily reminder reaches only signer records that are still PENDING, so a
	 * request that was cancelled (its pending signers moved to CANCELLED by
	 * RequestCancellation, see SigningServiceTest::testCancelRequestMarksPendingSignerRecordsCancelled)
	 * reminds nobody any more, and a signer who signed is never reminded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-a-cancelled-request-stops-reminding
	 */
	public function testTheDailyReminderReachesOnlyPendingSigners(): void {
		$reminder = self::rules()['signingDeadline'];

		$this->assertTrue(condition: $reminder['enabled']);
		$this->assertSame(
			expected: ['type' => 'scheduled', 'intervalSec' => 86400, 'filter' => ['status' => 'PENDING']],
			actual: $reminder['trigger']
		);
		$this->assertSame(expected: [['kind' => 'field', 'field' => 'userId']], actual: $reminder['recipients']);
		$this->assertSame(expected: ['nc-notification'], actual: $reminder['channels']);

	}//end testTheDailyReminderReachesOnlyPendingSigners()

	/**
	 * A signer record created for a standalone request (no envelope) tells its
	 * signer, by Nextcloud notification, that a document waits for them. Every
	 * signer of a parallel request gets a record at creation, so each is told.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-a-signer-hears-a-document-waits
	 */
	public function testANewSignerRecordTellsItsSignerADocumentWaits(): void {
		$waiting = self::rules()['signingRequested'];

		$this->assertTrue(condition: $waiting['enabled']);
		$this->assertSame(expected: 'created', actual: $waiting['trigger']['type']);
		$this->assertSame(
			expected: ['field' => 'envelopeRef', 'operator' => 'equals', 'value' => ''],
			actual: $waiting['trigger']['filter']
		);
		$this->assertSame(expected: [['kind' => 'field', 'field' => 'userId']], actual: $waiting['recipients']);
		$this->assertSame(expected: ['nc-notification'], actual: $waiting['channels']);
		$this->assertSame(expected: 'A document is waiting for you', actual: $waiting['subject']['en']);

	}//end testANewSignerRecordTellsItsSignerADocumentWaits()

	/**
	 * The signer record schema as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private static function signerRecordSchema(): array {
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/filinq_register.json'), true);

		return $register['components']['schemas']['signerRecord'];

	}//end signerRecordSchema()

	/**
	 * The reminder names the document and the deadline, in both languages, and the
	 * signer record carries both fields the reminder renders from.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-a-pending-signer-is-reminded-until-they-sign-req-scr-001
	 */
	public function testTheReminderNamesTheDocumentAndTheDeadline(): void {
		$reminder = self::rules()['signingDeadline'];

		$this->assertStringContainsString('{{documentName}}', $reminder['subject']['en']);
		$this->assertStringContainsString('{{documentName}}', $reminder['subject']['nl']);
		$this->assertStringContainsString('{{deadline}}', $reminder['message']['en']);
		$this->assertStringContainsString('{{deadline}}', $reminder['message']['nl']);

		$properties = self::signerRecordSchema()['properties'];
		$this->assertSame('string', $properties['documentName']['type']);
		$this->assertSame('date-time', $properties['deadline']['format']);

	}//end testTheReminderNamesTheDocumentAndTheDeadline()

	/**
	 * The initiator is told the moment the request becomes COMPLETED, not on a
	 * daily scan, and only on that step: a later save of a completed request
	 * does not tell them again. The notice opens the request, which holds the
	 * signed document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-a-pending-signer-is-reminded-until-they-sign-req-scr-001
	 */
	public function testTheInitiatorHearsAtOnceThatTheRequestIsComplete(): void {
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/filinq_register.json'), true);
		$done     = $register['components']['schemas']['signingRequest']['x-openregister-notifications']['signingCompleted'];

		$this->assertSame('updated', $done['trigger']['type']);
		$this->assertSame(
			expected: ['field' => 'status', 'operator' => 'equals', 'value' => 'COMPLETED', 'from' => 'IN_PROGRESS'],
			actual: $done['trigger']['condition']
		);
		$this->assertSame(expected: [['kind' => 'field', 'field' => 'initiatorUserId']], actual: $done['recipients']);
		$this->assertStringContainsString('{{documentName}}', $done['subject']['en']);
		$this->assertSame(expected: 'object-detail', actual: $done['actions'][0]['target']['kind']);

	}//end testTheInitiatorHearsAtOnceThatTheRequestIsComplete()
}//end class
