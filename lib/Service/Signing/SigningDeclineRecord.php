<?php

/**
 * The signer record and the DECLINED audit entry of a signer's decline.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Kernel\SigningAuditActor;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Kernel\SigningAuditSubject;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;

/**
 * Writes what SigningService::decline() records once the request may be declined.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningDeclineRecord {

	/**
	 * Constructor
	 *
	 * @param SigningActorResolver $actorResolver The client IP and the actor's audit metadata
	 * @param SigningGuards        $guards        The identity gate
	 * @param SigningOutputs       $outputs       The audit trail
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SigningActorResolver $actorResolver,
		private readonly SigningGuards $guards,
		private readonly SigningOutputs $outputs,
	) {
	}//end __construct()

	/**
	 * The signer's decline as it is to be saved: the identity gate's evidence, then the DECLINED status.
	 *
	 * The same identity gate as sign() (REQ-DDSIR-003) runs before any write.
	 *
	 * @param SigningAct                                       $act     The decline act
	 * @param array{signer: array<string, mixed>, reason: string} $decline The authorised signer record and the decline reason
	 *
	 * @return array<string, mixed> The signer record to save
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function declineSigner(SigningAct $act, array $decline): array {
		$signer = $decline['signer'];
		$signer['identityEvidence'] = $this->guards->identityEvidenceFor(act: $act, signer: $signer);
		$signer['status'] = 'DECLINED';
		$signer['declineReason'] = $decline['reason'];
		return $signer;
	}//end declineSigner()

	/**
	 * Write the DECLINED audit entry.
	 *
	 * @param SigningAct                                                       $act      The decline act
	 * @param array{reason: string, identityEvidence: array<string, mixed>} $declined The decline reason and the identity evidence recorded on the signer
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function logDeclined(SigningAct $act, array $declined): void {
		$metadata = $this->actorResolver->actorAuditMetadata(verifiedActor: $act->verifiedActor);
		$metadata['reason'] = $declined['reason'];
		$metadata['identityEvidence'] = $declined['identityEvidence'];

		$this->outputs->auditService->logEvent(event: $this->declinedEvent(act: $act, metadata: $metadata));
	}//end logDeclined()

	/**
	 * The DECLINED audit event of a decline act.
	 *
	 * @param SigningAct           $act      The decline act
	 * @param array<string, mixed> $metadata The audit metadata
	 *
	 * @return SigningAuditEvent The event
	 */
	private function declinedEvent(SigningAct $act, array $metadata): SigningAuditEvent {
		return new SigningAuditEvent(
			request: self::auditSubject(act: $act),
			action: 'DECLINED',
			actor: new SigningAuditActor(
				userId: $act->actor['userId'],
				displayName: $act->actor['displayName'],
				ipAddress: $this->actorResolver->getClientIp()
			),
			metadata: $metadata
		);

	}//end declinedEvent()

	/**
	 * The audit subject of a decline act: the request, its signature level and its provider.
	 *
	 * @param SigningAct $act The decline act
	 *
	 * @return SigningAuditSubject The subject
	 */
	private static function auditSubject(SigningAct $act): SigningAuditSubject {
		return new SigningAuditSubject(
			id: $act->requestId,
			signatureLevel: $act->request['signatureLevel'] ?? 'SES',
			provider: $act->request['provider'] ?? 'native'
		);

	}//end auditSubject()

}//end class
