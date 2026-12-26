<?php

/**
 * Unit tests for SigningDeclineRecord.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use DateTimeImmutable;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\SignerAuth\IdentityEvidence;
use OCA\Filinq\Service\SignerAuth\SigningAssuranceGate;
use OCA\Filinq\Service\Signing\GuardianConsentGuard;
use OCA\Filinq\Service\Signing\SigningAct;
use OCA\Filinq\Service\Signing\SigningDeclineRecord;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SigningConclusionEmitter;
use OCA\Filinq\Service\SigningRequestValidator;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use PHPUnit\Framework\TestCase;

/**
 * A signer's decline: the saved record and the DECLINED audit entry.
 *
 * @covers \OCA\Filinq\Service\Signing\SigningDeclineRecord
 * @uses   \OCA\Filinq\Service\Signing\SigningAct
 * @uses   \OCA\Filinq\Service\Support\SigningGuards
 * @uses   \OCA\Filinq\Service\Support\SigningOutputs
 * @uses   \OCA\Filinq\Service\SignerAuth\IdentityEvidence
 * @uses   \OCA\Filinq\Kernel\SigningAuditEvent
 * @uses   \OCA\Filinq\Kernel\SigningAuditActor
 * @uses   \OCA\Filinq\Kernel\SigningAuditSubject
 */
class SigningDeclineRecordTest extends TestCase {

	/**
	 * An act by Mira on request r-1, signer s-1.
	 *
	 * @param array<string, mixed> $request The signing request fields
	 *
	 * @return SigningAct
	 */
	private function act(array $request = []): SigningAct {
		return new SigningAct(
			request: $request,
			target: ['requestId' => 'r-1', 'signerId' => 's-1'],
			actor: ['userId' => 'mira', 'displayName' => 'Mira', 'verified' => ['sub' => 'x']],
			signatureData: null,
		);
	}//end act()

	/**
	 * The signing guards over a gate that returns fixed identity evidence.
	 *
	 * @return SigningGuards
	 */
	private function guards(): SigningGuards {
		$gate = $this->createMock(SigningAssuranceGate::class);
		$gate->method('evidenceForAct')->willReturn(
			new IdentityEvidence('digid', 'redirect', 'substantial', 'pseudo-1', new DateTimeImmutable('2026-12-01T10:00:00+00:00'), 'hash-1')
		);

		return new SigningGuards(
			$this->createMock(SigningRequestValidator::class),
			$this->createMock(GuardianConsentGuard::class),
			$gate,
		);
	}//end guards()

	/**
	 * Declining keeps the signer's fields, adds the evidence, the DECLINED status and the reason.
	 *
	 * @return void
	 */
	public function testDeclineSignerRecordsEvidenceStatusAndReason(): void {
		$outputs = new SigningOutputs(
			$this->createMock(SigningAuditService::class),
			$this->createMock(SignedArtifactProducer::class),
			$this->createMock(SigningConclusionEmitter::class),
		);
		$record = new SigningDeclineRecord($this->createMock(SigningActorResolver::class), $this->guards(), $outputs);

		$saved = $record->declineSigner(act: $this->act(), decline: ['signer' => ['email' => 'm@example.nl', 'status' => 'PENDING'], 'reason' => 'Wrong document']);

		$this->assertSame('DECLINED', $saved['status']);
		$this->assertSame('Wrong document', $saved['declineReason']);
		$this->assertSame('m@example.nl', $saved['email']);
		$this->assertSame('digid', $saved['identityEvidence']['provider']);
		$this->assertSame('substantial', $saved['identityEvidence']['assurance']);
	}//end testDeclineSignerRecordsEvidenceStatusAndReason()

	/**
	 * The audit entry carries action, actor, client address, subject and the reason and evidence.
	 *
	 * @return void
	 */
	public function testLogDeclinedWritesTheDeclinedAuditEvent(): void {
		$audit = $this->createMock(SigningAuditService::class);
		$captured = null;
		$audit->expects($this->once())->method('logEvent')->willReturnCallback(
			function (SigningAuditEvent $event) use (&$captured) {
				$captured = $event;
				return [];
			}
		);
		$resolver = $this->createMock(SigningActorResolver::class);
		$resolver->method('actorAuditMetadata')->willReturn(['via' => 'digid']);
		$resolver->method('getClientIp')->willReturn('203.0.113.9');
		$outputs = new SigningOutputs($audit, $this->createMock(SignedArtifactProducer::class), $this->createMock(SigningConclusionEmitter::class));
		$record = new SigningDeclineRecord($resolver, $this->guards(), $outputs);

		$record->logDeclined(act: $this->act(['signatureLevel' => 'AES', 'provider' => 'libresign']), declined: ['reason' => 'No time', 'identityEvidence' => ['provider' => 'digid']]);

		$this->assertInstanceOf(SigningAuditEvent::class, $captured);
		$this->assertSame('DECLINED', $captured->action);
		$this->assertSame('mira', $captured->actor->userId);
		$this->assertSame('Mira', $captured->actor->displayName);
		$this->assertSame('203.0.113.9', $captured->actor->ipAddress);
		$this->assertSame('r-1', $captured->request->id);
		$this->assertSame('AES', $captured->request->signatureLevel);
		$this->assertSame('libresign', $captured->request->provider);
		$this->assertSame(['via' => 'digid', 'reason' => 'No time', 'identityEvidence' => ['provider' => 'digid']], $captured->metadata);
	}//end testLogDeclinedWritesTheDeclinedAuditEvent()

	/**
	 * A request without a level or provider is audited as SES and native.
	 *
	 * @return void
	 */
	public function testLogDeclinedDefaultsLevelAndProvider(): void {
		$audit = $this->createMock(SigningAuditService::class);
		$captured = null;
		$audit->method('logEvent')->willReturnCallback(
			function (SigningAuditEvent $event) use (&$captured) {
				$captured = $event;
				return [];
			}
		);
		$resolver = $this->createMock(SigningActorResolver::class);
		$resolver->method('actorAuditMetadata')->willReturn([]);
		$resolver->method('getClientIp')->willReturn('127.0.0.1');
		$outputs = new SigningOutputs($audit, $this->createMock(SignedArtifactProducer::class), $this->createMock(SigningConclusionEmitter::class));
		$record = new SigningDeclineRecord($resolver, $this->guards(), $outputs);

		$record->logDeclined(act: $this->act(), declined: ['reason' => 'x', 'identityEvidence' => []]);

		$this->assertSame('SES', $captured->request->signatureLevel);
		$this->assertSame('native', $captured->request->provider);
	}//end testLogDeclinedDefaultsLevelAndProvider()
}//end class
