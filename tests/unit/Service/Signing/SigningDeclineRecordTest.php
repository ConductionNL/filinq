<?php

/**
 * Recording a signer decline and its audit event
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * Decline records the evidence and reason on the signer, and logs a DECLINED audit event.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(SigningDeclineRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(IdentityEvidence::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Kernel\SigningAuditActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(SigningAuditEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Kernel\SigningAuditSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(SigningAct::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(SigningGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(SigningOutputs::class)]
class SigningDeclineRecordTest extends TestCase {

	private function evidence(): IdentityEvidence {
		return new IdentityEvidence(
			provider: 'nextcloud',
			means: 'session',
			assurance: 'low',
			subjectPseudonym: 'pseudo-1',
			authenticatedAt: new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
			evidenceHash: 'hash-1'
		);
	}//end evidence()

	private function act(array $request = []): SigningAct {
		return new SigningAct(
			request: $request,
			target: ['requestId' => 'req-1', 'signerId' => 'sig-1'],
			actor: ['userId' => 'alice', 'displayName' => 'Alice', 'verified' => null],
			signatureData: null
		);
	}//end act()

	public function testDeclineMarksSignerDeclinedWithReasonAndEvidence(): void {
		$gate = $this->createMock(SigningAssuranceGate::class);
		$gate->expects($this->once())->method('evidenceForAct')->willReturn($this->evidence());
		$guards = new SigningGuards(
			$this->createMock(SigningRequestValidator::class),
			$this->createMock(GuardianConsentGuard::class),
			$gate
		);
		$record = new SigningDeclineRecord(
			$this->createMock(SigningActorResolver::class),
			$guards,
			new SigningOutputs(
				$this->createMock(SigningAuditService::class),
				$this->createMock(SignedArtifactProducer::class),
				$this->createMock(SigningConclusionEmitter::class)
			)
		);

		$declined = $record->declineSigner(
			act: $this->act(),
			decline: ['signer' => ['id' => 'sig-1', 'status' => 'PENDING'], 'reason' => 'Wrong document']
		);

		$this->assertSame('DECLINED', $declined['status']);
		$this->assertSame('Wrong document', $declined['declineReason']);
		$this->assertSame('sig-1', $declined['id']);
		$this->assertSame('pseudo-1', $declined['identityEvidence']['subjectPseudonym']);
	}//end testDeclineMarksSignerDeclinedWithReasonAndEvidence()

	public function testLogDeclinedWritesDeclinedAuditEventWithReasonAndDefaults(): void {
		$resolver = $this->createMock(SigningActorResolver::class);
		$resolver->method('actorAuditMetadata')->willReturn(['portalJti' => 'jti-9']);
		$resolver->method('getClientIp')->willReturn('203.0.113.7');
		$audit = $this->createMock(SigningAuditService::class);
		$captured = null;
		$audit->expects($this->once())->method('logEvent')->willReturnCallback(
			function (SigningAuditEvent $event) use (&$captured): array {
				$captured = $event;
				return [];
			}
		);
		$record = new SigningDeclineRecord(
			$resolver,
			new SigningGuards(
				$this->createMock(SigningRequestValidator::class),
				$this->createMock(GuardianConsentGuard::class),
				$this->createMock(SigningAssuranceGate::class)
			),
			new SigningOutputs(
				$audit,
				$this->createMock(SignedArtifactProducer::class),
				$this->createMock(SigningConclusionEmitter::class)
			)
		);

		$record->logDeclined(act: $this->act(), declined: ['reason' => 'No time', 'identityEvidence' => ['assurance' => 'low']]);

		$this->assertInstanceOf(SigningAuditEvent::class, $captured);
		$this->assertSame('DECLINED', $captured->action);
		$this->assertSame('req-1', $captured->request->id);
		$this->assertSame('SES', $captured->request->signatureLevel);
		$this->assertSame('native', $captured->request->provider);
		$this->assertSame('alice', $captured->actor->userId);
		$this->assertSame('203.0.113.7', $captured->actor->ipAddress);
		$this->assertSame('No time', $captured->metadata['reason']);
		$this->assertSame('jti-9', $captured->metadata['portalJti']);
		$this->assertSame(['assurance' => 'low'], $captured->metadata['identityEvidence']);
	}//end testLogDeclinedWritesDeclinedAuditEventWithReasonAndDefaults()

}//end class
