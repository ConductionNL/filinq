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
		$requestId = $act->requestId;
		$objectService = $this->settingsService->getObjectService();
		['register' => $register, 'schema' => $schema] = $this->records->requestBinding();
		['allSigned' => $allSigned, 'signers' => $signers] = $this->records->signerProgress(request: $act->request);

		$freshObj = $objectService->find(id: $requestId, options: new ObjectFindOptions(register: $register, schema: $schema), _rbac: false);
		$freshRequest = $this->records->toArray(object: $freshObj);

		if ($allSigned === false) {
			$freshRequest['status'] = 'IN_PROGRESS';
			$objectService->saveObject(
				object: $freshRequest,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
				_rbac: false
			);
			$this->mailTurn(request: $freshRequest + ['id' => $requestId], after: $act->signerId);
			return;
		}

		// All signers have signed — the request completes only if the active
		// provider can produce a verifiable signed artifact. This is the
		// honest-completion gate (issue #304): the request is NEVER marked
		// COMPLETED with the unsigned original as its signed reference. If the
		// artifact cannot be produced, the request stays IN_PROGRESS and the
		// failure surfaces loudly to the completing signer.
		// Step through IN_PROGRESS when the request is still PENDING. A
		// single-signer request reaches here PENDING, and PENDING may only move
		// to IN_PROGRESS, CANCELLED or EXPIRED (`self::STATUS_TRANSITIONS` and
		// the schema's `x-openregister-lifecycle`, enforced on save), so the
		// declared `start` edge is taken rather than widening the state machine.
		if (($freshRequest['status'] ?? '') === 'PENDING') {
			$freshRequest['status'] = 'IN_PROGRESS';
			$freshRequest = $this->records->toArray(
				object: $objectService->saveObject(
					object: $freshRequest,
					options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
					_rbac: false
				)
			);
		}

		// Guardian consent (signer-identity-rails REQ-DDSIR-008/010): no
		// artifact while a signer who signed under the age of consent has no
		// guardian who acted; the request then stays IN_PROGRESS, as it does
		// when the artifact cannot be produced. The basis travels onto the
		// request and, through the producer, into the MAC-covered assertion.
		$freshRequest = $this->guards->consentGuard->withConsentBasis(request: $freshRequest, signers: $signers);

		// Identity rails (REQ-DDSIR-004/007): each signer's recorded evidence and
		// the weakest assurance among them travel onto the request, into the
		// MAC-covered assertion and into the completion payload.
		$freshRequest = $this->guards->assuranceGate->withResolvedAssurance(request: $freshRequest, signers: $signers);

		// Accept-only recipients are listed as accepted, never as signers, in
		// the artifact's evidence and the concluded event (D3). Carried on a
		// copy, so the stored request does not gain the key.
		$accepterIds = RecipientRole::accepterIds(signers: $signers);

		// The verification token comes first, so the QR code linking to its
		// public record is part of the bytes that get signed (REQ-DDSVP-005).
		$verificationToken = $this->outputs->artifactProducer->newVerificationToken();
		$signedDocumentRef = $this->outputs->artifactProducer->produce(
			request: ($freshRequest + ['accepterIds' => $accepterIds]),
			verifiedActor: $act->verifiedActor,
			signers: $signers,
			verificationToken: $verificationToken
		);

		$freshRequest['status'] = 'COMPLETED';
		$freshRequest['signedDocumentRef'] = $signedDocumentRef;
		$verificationToken = $this->outputs->artifactProducer->recordVerification(
			request: $freshRequest,
			signedDocumentRef: $signedDocumentRef,
			token: $verificationToken
		);
		if ($verificationToken !== null) {
			$freshRequest['verificationToken'] = $verificationToken;
		}

		$objectService->saveObject(
			object: $freshRequest,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false
		);

		// Cross-app delegated-signing contract: emit the terminal
		// SigningConcludedEvent (status=signed) for a delegated request. The
		// signed reference is the stored artifact (file id + version), never
		// the unsigned original documentFileId.
		$this->outputs->emitter->emitIfDelegated(
			request: ($freshRequest + ['accepterIds' => $accepterIds]),
			status: 'signed',
			signedDocumentRef: $signedDocumentRef
		);

	}//end updateRequestStatus()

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
			$objectService = $this->settingsService->getObjectService();
			['register' => $signerRegister, 'schema' => $signerSchema] = $this->records->signerBinding();
			['register' => $register, 'schema' => $schema] = $this->records->requestBinding();
			$signers = [];
			foreach (($request['signerIds'] ?? []) as $signerId) {
				$signers[(string)$signerId] = $this->records->toArray(
					object: $objectService->find(
						id: (string)$signerId,
						options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
						_rbac: false
					)
				);
			}

			$this->outputs->mail->turnStarted(
				request: $request,
				signers: $signers,
				target: new ObjectBoundMailTarget(uuid: (string)($request['id'] ?? ($request['uuid'] ?? '')), register: $register, schema: $schema),
				after: $after
			);
		} catch (\Throwable $e) {
			return;
		}
	}//end mailTurn()

	/**
	 * Mail the initiator that a signer declined, bound to the request.
	 *
	 * @param array<string, mixed> $request   The signing request, with its id.
	 * @param array<string, mixed> $signer    The signer record that declined.
	 * @param string               $actorName The acting user's name, when the record names nobody.
	 * @param string               $reason    The reason given.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SigningTurn is the stateless rule for a signer's name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public function mailDeclined(array $request, array $signer, string $actorName, string $reason): void {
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
