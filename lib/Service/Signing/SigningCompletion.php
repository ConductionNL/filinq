<?php

/**
 * Moves a signing request on after a signature, and mails the signers whose turn it is.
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

use OCA\Filinq\Service\ObjectBoundMailTarget;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * After each act: the request stays in progress, or completes with its signed artifact.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningCompletion {

	/**
	 * The reader of signer records and register bindings.
	 *
	 * @var SigningRecordReader
	 */
	private readonly SigningRecordReader $records;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Owns the register bindings and the ObjectService.
	 * @param SigningGuards   $guards          The consent rule and the assurance gate.
	 * @param SigningOutputs  $outputs         The artifact producer, the emitter and the mail.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly SigningGuards $guards,
		private readonly SigningOutputs $outputs,
	) {
		$this->records = new SigningRecordReader(settingsService: $this->settingsService);

	}//end __construct()

	/**
	 * Update the signing request status based on signer progress
	 *
	 * The act's verified external actor, when portal-originated (see `sign()`),
	 * is threaded through to the produced artifact's evidence binding
	 * (portal-signing-surface REQ-DDPSS-004).
	 *
	 * @param SigningAct $act The signing act: request ID, request data and verified actor.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function updateRequestStatus(SigningAct $act): void {
		$objectService = $this->settingsService->getObjectService();
		$store         = ['objects' => $objectService] + $this->records->requestBinding();
		['allSigned' => $allSigned, 'signers' => $signers] = $this->records->signerProgress(request: $act->request);

		$findOptions  = new ObjectFindOptions(register: $store['register'], schema: $store['schema']);
		$freshRequest = $this->records->toArray(object: $objectService->find(id: $act->requestId, options: $findOptions, _rbac: false));

		if ($allSigned === false) {
			$freshRequest['status'] = 'IN_PROGRESS';
			$this->saveRequest(request: $freshRequest, store: $store);
			$this->mailTurn(request: $freshRequest + ['id' => $act->requestId], after: $act->signerId);
			return;
		}

		$this->complete(act: $act, state: ['request' => $freshRequest, 'signers' => $signers, 'store' => $store]);
	}//end updateRequestStatus()

	/**
	 * Complete a request whose signers have all signed, with its signed artifact.
	 *
	 * The request completes only if the active provider can produce a
	 * verifiable signed artifact. This is the honest-completion gate (issue
	 * #304): the request is NEVER marked COMPLETED with the unsigned original
	 * as its signed reference. If the artifact cannot be produced, the request
	 * stays IN_PROGRESS and the failure surfaces loudly to the completing signer.
	 *
	 * @param SigningAct           $act   The signing act: request ID, request data and verified actor.
	 * @param array<string, mixed> $state The fresh request, the signer records and the request store.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function complete(SigningAct $act, array $state): void {
		$freshRequest = $this->withEvidence(request: $this->startIfPending(state: $state), signers: $state['signers']);

		// Accept-only recipients are listed as accepted, never as signers, in
		// the artifact's evidence and the concluded event (D3). Carried on a
		// copy, so the stored request does not gain the key.
		$accepterIds = RecipientRole::accepterIds(signers: $state['signers']);

		$freshRequest = $this->withArtifact(
			act: $act,
			draft: ['request' => $freshRequest, 'accepterIds' => $accepterIds, 'signers' => $state['signers']]
		);
		$this->saveRequest(request: $freshRequest, store: $state['store']);

		// Cross-app delegated-signing contract: emit the terminal
		// SigningConcludedEvent (status=signed) for a delegated request. The
		// signed reference is the stored artifact (file id + version), never
		// the unsigned original documentFileId.
		$this->outputs->emitter->emitIfDelegated(
			request: ($freshRequest + ['accepterIds' => $accepterIds]),
			status: 'signed',
			signedDocumentRef: $freshRequest['signedDocumentRef']
		);
	}//end complete()

	/**
	 * Step a PENDING request through IN_PROGRESS before it completes.
	 *
	 * A single-signer request reaches completion PENDING, and PENDING may only
	 * move to IN_PROGRESS, CANCELLED or EXPIRED (`self::STATUS_TRANSITIONS` and
	 * the schema's `x-openregister-lifecycle`, enforced on save), so the
	 * declared `start` edge is taken rather than widening the state machine.
	 *
	 * @param array<string, mixed> $state The fresh request and the request store.
	 *
	 * @return array<string, mixed> The request, saved as IN_PROGRESS when it was PENDING.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function startIfPending(array $state): array {
		$request = $state['request'];
		if (($request['status'] ?? '') !== 'PENDING') {
			return $request;
		}

		$request['status'] = 'IN_PROGRESS';
		return $this->records->toArray(object: $this->saveRequest(request: $request, store: $state['store']));
	}//end startIfPending()

	/**
	 * Carry the guardian-consent basis and the resolved assurance onto the request.
	 *
	 * Guardian consent (signer-identity-rails REQ-DDSIR-008/010): no artifact
	 * while a signer who signed under the age of consent has no guardian who
	 * acted. Identity rails (REQ-DDSIR-004/007): each signer's recorded
	 * evidence and the weakest assurance among them travel onto the request,
	 * into the MAC-covered assertion and into the completion payload.
	 *
	 * @param array<string, mixed>                $request The request about to complete.
	 * @param array<string, array<string, mixed>> $signers The signer records, by id.
	 *
	 * @return array<string, mixed> The request with its consent basis and assurance.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function withEvidence(array $request, array $signers): array {
		$request = $this->guards->consentGuard->withConsentBasis(request: $request, signers: $signers);
		return $this->guards->assuranceGate->withResolvedAssurance(request: $request, signers: $signers);
	}//end withEvidence()

	/**
	 * Produce the signed artifact with the signing lock released, and take the lock again when that fails.
	 *
	 * @param object               $producer The signed artifact producer.
	 * @param SigningAct           $act      The signing act, for its verified actor.
	 * @param array<string, mixed> $produce  The request, the evidence, the signers and the verification token.
	 *
	 * @return mixed The reference of the signed artifact.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function produceUnlocked(object $producer, SigningAct $act, array $produce): mixed {
		// The signed file is written over the document, so the signing lock goes first and comes back if that fails.
		$this->outputs->documentLock?->release(request: $produce['request']);
		$produced = false;
		try {
			$ref = $producer->produce(
				request: $produce['evidence'],
				verifiedActor: $act->verifiedActor,
				signers: $produce['signers'],
				verificationToken: $produce['token']
			);
			$produced = true;
			return $ref;
		} finally {
			if ($produced === false) {
				$this->outputs->documentLock?->lock(request: $produce['request']);
			}
		}
	}//end produceUnlocked()

	/**
	 * Produce the signed artifact and mark the request COMPLETED with its reference.
	 *
	 * The verification token comes first, so the QR code linking to its public
	 * record is part of the bytes that get signed (REQ-DDSVP-005).
	 *
	 * @param SigningAct           $act   The signing act, for its verified actor.
	 * @param array<string, mixed> $draft The request, its accepter ids and the signer records.
	 *
	 * @return array<string, mixed> The completed request, not yet saved.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function withArtifact(SigningAct $act, array $draft): array {
		$producer = $this->outputs->artifactProducer;
		$token    = $producer->newVerificationToken();
		$evidence = ($draft['request'] + ['accepterIds' => $draft['accepterIds']]);
		$parts    = ['request' => $draft['request'], 'evidence' => $evidence, 'signers' => $draft['signers'], 'token' => $token];
		$ref      = $this->produceUnlocked(producer: $producer, act: $act, produce: $parts);

		$request = array_merge($draft['request'], ['status' => 'COMPLETED', 'signedDocumentRef' => $ref]);
		$token   = $producer->recordVerification(request: $request, signedDocumentRef: $ref, token: $token);
		if ($token !== null) {
			$request['verificationToken'] = $token;
		}

		return $request;
	}//end withArtifact()

	/**
	 * Save a signing request in its register and schema.
	 *
	 * @param array<string, mixed> $request The request to save.
	 * @param array<string, mixed> $store   The ObjectService and the request register and schema.
	 *
	 * @return mixed The saved object.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function saveRequest(array $request, array $store): mixed {
		return $store['objects']->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $store['register'], schema: $store['schema'])),
			_rbac: false
		);
	}//end saveRequest()

	/**
	 * Mail the signers whose turn it now is, bound to the request.
	 *
	 * Every signer record is read, because who is next depends on all of them.
	 * Reading or mailing never stops the act it follows.
	 *
	 * @param array<string, mixed> $request The signing request, with its id and signerIds.
	 * @param string|null          $after   The signer who just acted, or null at creation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public function mailTurn(array $request, ?string $after): void {
		if ($this->outputs->mail === null) {
			return;
		}

		try {
			$signerStore = ['objects' => $this->settingsService->getObjectService()] + $this->records->signerBinding();
			['register' => $register, 'schema' => $schema] = $this->records->requestBinding();
			$signers = $this->signersOf(request: $request, store: $signerStore);
			$target  = new ObjectBoundMailTarget(uuid: (string)($request['id'] ?? ($request['uuid'] ?? '')), register: $register, schema: $schema);
			$this->outputs->mail->turnStarted(request: $request, signers: $signers, target: $target, after: $after);
		} catch (\Throwable $e) {
			return;
		}
	}//end mailTurn()

	/**
	 * Every signer record listed on a request, by id.
	 *
	 * @param array<string, mixed> $request The signing request, with its signerIds.
	 * @param array<string, mixed> $store   The ObjectService and the signer register and schema.
	 *
	 * @return array<string, array<string, mixed>> The signer records, by id.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	private function signersOf(array $request, array $store): array {
		$signers = [];
		foreach (($request['signerIds'] ?? []) as $signerId) {
			$signers[(string)$signerId] = $this->records->toArray(
				object: $store['objects']->find(
					id: (string)$signerId,
					options: new ObjectFindOptions(register: $store['register'], schema: $store['schema']),
					_rbac: false
				)
			);
		}

		return $signers;
	}//end signersOf()

	/**
	 * Mail the initiator that a signer declined, bound to the request.
	 *
	 * @param array<string, mixed> $request The signing request, with its id.
	 * @param array{0: array<string, mixed>, 1: string, 2: string} $decline The signer record that declined, the acting
	 *                                                              user's name when the record names nobody, and the reason given.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SigningTurn is the stateless rule for a signer's name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public function mailDeclined(array $request, array $decline): void {
		[$signer, $actorName, $reason] = $decline;
		if ($this->outputs->mail === null) {
			return;
		}

		['register' => $register, 'schema' => $schema] = $this->records->requestBinding();
		$this->outputs->mail->declined(
			request: $request,
			declinedBy: SigningTurn::nameOf(signerId: $actorName, signer: $signer),
			reason: $reason,
			target: new ObjectBoundMailTarget(uuid: (string)$request['id'], register: $register, schema: $schema)
		);
	}//end mailDeclined()
}//end class
