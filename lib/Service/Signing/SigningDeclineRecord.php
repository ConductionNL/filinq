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
	 * @param SigningAct           $act    The decline act
	 * @param array<string, mixed> $signer The authorised signer record
	 * @param string               $reason The decline reason
	 *
	 * @return array<string, mixed> The signer record to save
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function declineSigner(SigningAct $act, array $signer, string $reason): array {
		$signer['identityEvidence'] = $this->guards->assuranceGate->evidenceForAct(
			request: $act->request + ['id' => $act->requestId],
			signer: $signer + ['id' => $act->signerId],
			verifiedActor: $act->verifiedActor,
			actorUserId: $act->actor['userId'],
			now: $act->now
		)->toArray();

		$signer['status'] = 'DECLINED';
		$signer['declineReason'] = $reason;
		return $signer;
	}//end declineSigner()

	/**
	 * Write the DECLINED audit entry.
	 *
	 * @param SigningAct           $act              The decline act
	 * @param string               $reason           The decline reason
	 * @param array<string, mixed> $identityEvidence The identity evidence recorded on the signer
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function logDeclined(SigningAct $act, string $reason, array $identityEvidence): void {
		$metadata = $this->actorResolver->actorAuditMetadata(verifiedActor: $act->verifiedActor);
		$metadata['reason'] = $reason;
		$metadata['identityEvidence'] = $identityEvidence;

		$this->outputs->auditService->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(
					id: $act->requestId,
					signatureLevel: $act->request['signatureLevel'] ?? 'SES',
					provider: $act->request['provider'] ?? 'native'
				),
				action: 'DECLINED',
				actor: new SigningAuditActor(
					userId: $act->actor['userId'],
					displayName: $act->actor['displayName'],
					ipAddress: $this->actorResolver->getClientIp()
				),
				metadata: $metadata
			)
		);
	}//end logDeclined()

}//end class
