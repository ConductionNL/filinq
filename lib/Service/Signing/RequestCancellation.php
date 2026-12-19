<?php

/**
 * Concludes a cancelled signing request: the lifecycle move, the event and the audit entry.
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
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\Support\SigningOutputs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Concludes a cancelled signing request: the lifecycle move, the event and the audit entry.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class RequestCancellation {

	/**
	 * Cancel transition name on the signing request lifecycle.
	 *
	 * @var string
	 */
	private const CANCEL_TRANSITION = 'cancel';

	/**
	 * The app id the lifecycle engine is asked on behalf of.
	 *
	 * @var string
	 */
	private const APP_ID = 'filinq';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Owns the transition engine.
	 * @param SigningOutputs       $outputs         The emitter and the audit trail.
	 * @param SigningActorResolver $actorResolver   The client address for the audit entry.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly SigningOutputs $outputs,
		private readonly SigningActorResolver $actorResolver,
	) {

	}//end __construct()


	/**
	 * Move a request to CANCELLED, tell the delegating app, and audit it.
	 *
	 * @param array<string, mixed> $request The request as read.
	 * @param array<string, mixed> $cancel  The request id ('id'), the acting user id and display name ('actor')
	 *                                      and the object service, register and schema of the fallback save ('store').
	 *
	 * @return array<string, mixed> The request with its status CANCELLED.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	public function conclude(array $request, array $cancel): array {
		[$requestId, $actor] = [$cancel['id'], $cancel['actor']];
		$this->moveToCancelled(request: $request, cancel: $cancel);
		$request['status'] = 'CANCELLED';
		$this->cancelPendingSigners(request: $request);

		// Cross-app delegated-signing contract: a cancelled request is terminal
		// — emit SigningConcludedEvent (status=cancelled) for a delegated request.
		$this->outputs->emitter->emitIfDelegated(request: $request, status: 'cancelled');

		$this->outputs->auditService->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: $requestId),
				action: 'CANCELLED',
				actor: new SigningAuditActor(userId: $actor[0], displayName: $actor[1], ipAddress: $this->actorResolver->getClientIp())
			)
		);

		return $request;

	}//end conclude()

	/**
	 * Mark every still-PENDING signer record of a cancelled request CANCELLED.
	 *
	 * Without it the daily signing-deadline rule keeps reminding signers of a
	 * request that no longer exists. A record that cannot be read or saved is
	 * skipped: the request is already cancelled and that is not undone.
	 *
	 * @param array<string, mixed> $request The cancelled request, with its signerIds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-initiator-cancels-a-signing-request
	 */
	private function cancelPendingSigners(array $request): void {
		$reader = new SigningRecordReader(settingsService: $this->settingsService);
		foreach (($request['signerIds'] ?? []) as $signerId) {
			try {
				$this->cancelIfPending(reader: $reader, signerId: (string)$signerId);
			} catch (\Throwable $e) {
				continue;
			}
		}
	}//end cancelPendingSigners()

	/**
	 * Mark one signer record CANCELLED when it is still PENDING.
	 *
	 * @param SigningRecordReader $reader   The reader of signer records and bindings.
	 * @param string              $signerId The signer record id.
	 *
	 * @return void
	 */
	private function cancelIfPending(SigningRecordReader $reader, string $signerId): void {
		$objects = $this->settingsService->getObjectService();
		$binding = $reader->signerBinding();
		$target  = new ObjectFindTarget(register: $binding['register'], schema: $binding['schema']);
		$signer  = $reader->toArray(
			object: $objects->find(
				id: $signerId,
				options: new ObjectFindOptions(register: $binding['register'], schema: $binding['schema']),
				_rbac: false
			)
		);
		if (($signer['status'] ?? '') === 'PENDING') {
			$signer['status'] = 'CANCELLED';
			$objects->saveObject(object: $signer, options: new ObjectSaveOptions(target: $target), _rbac: false);
		}
	}//end cancelIfPending()

	/**
	 * Move a signing request to CANCELLED through its declared lifecycle.
	 *
	 * The `signingRequest` schema declares `x-openregister-lifecycle` with a
	 * `cancel` transition, so the move belongs there (ADR-031): the lifecycle
	 * engine applies the named transition, its declared guards and actions, and
	 * the transitioned event. It runs as the system on filinq's behalf because
	 * the caller was already checked (SigningCancellationService admits only the
	 * creator, the bulk and envelope paths their own owner), as the save it
	 * replaces did with `_rbac: false`. An OpenRegister without the engine gets
	 * that save, so the request is still cancelled.
	 *
	 * @param array<string, mixed> $request The request as read.
	 * @param array<string, mixed> $cancel  The request id ('id') and the object service, register and schema of the fallback save ('store').
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md#requirement-a-cancelled-request-must-be-visibly-cancelled-and-must-not-be-re-signable
	 */
	private function moveToCancelled(array $request, array $cancel): void {
		$engine = $this->settingsService->getTransitionEngine();
		if ($engine !== null) {
			$engine->transitionAsSystem(objectId: $cancel['id'], action: self::CANCEL_TRANSITION, app: self::APP_ID);
			return;
		}

		[$objectService, $register, $schema] = $cancel['store'];
		$request['status'] = 'CANCELLED';
		$objectService->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false
		);
	}//end moveToCancelled()
}//end class
