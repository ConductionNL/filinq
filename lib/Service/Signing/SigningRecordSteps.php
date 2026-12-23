<?php

/**
 * The record steps of a signer's act: authorise, take evidence, stamp and save.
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

use DateTimeInterface;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\SigningService;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * The record steps of a signer's act, shared by sign, accept and decline.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningRecordSteps {

	/**
	 * @param SettingsService      $settingsService The settings and object service.
	 * @param SigningActorResolver $actorResolver   Resolves the acting identity and loads the signer.
	 * @param SigningGuards        $guards          The assurance, consent, mandate and delegation guards.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly SigningActorResolver $actorResolver,
		private readonly SigningGuards $guards,
	) {
	}//end __construct()

	/**
	 * Authorise the signer first, so someone who is not the signer learns neither whether the request
	 * exists nor what its status is, and refuse an accept-only recipient (accepting is not signing, D2).
	 *
	 * @param array<string, mixed> $act    The sign act: requestId, signerId and verifiedActor
	 * @param string               $userId The signer's Nextcloud user (the delegator when delegated)
	 *
	 * @return array<string, mixed> The authorised signer
	 *
	 * @throws RuntimeException With code 422 for a recipient who accepts.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function loadSigningSigner(array $act, string $userId): array {
		// Fails closed before anything is read when the signer register is not configured.
		(new SigningRecordReader(settingsService: $this->settingsService))->signerBinding();
		$signer = $this->actorResolver->loadAuthorisedSigner(
			requestId: $act['requestId'],
			signerId: $act['signerId'],
			verifiedActor: $act['verifiedActor'],
			actorUserId: $userId,
			action: 'sign'
		);
		if (RecipientRole::accepts(recipient: $signer) === true) {
			throw new RuntimeException(SigningService::ACCEPT_NOT_SIGN, 422);
		}

		return $signer;
	}//end loadSigningSigner()

	/**
	 * Authorise the accepting recipient and refuse a recipient who signs.
	 *
	 * @param array<int, string>        $target        The request id and signer id
	 * @param array<string, mixed>|null $verifiedActor The portal assertion, if any
	 * @param string                    $actorUserId   The acting Nextcloud user
	 *
	 * @return array<string, mixed> The authorised recipient
	 *
	 * @throws RuntimeException With code 422 for a recipient who signs.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function loadAcceptingSigner(array $target, ?array $verifiedActor, string $actorUserId): array {
		// Fails closed before anything is read when the signer register is not configured.
		(new SigningRecordReader(settingsService: $this->settingsService))->signerBinding();
		$signer = $this->actorResolver->loadAuthorisedSigner(
			requestId: $target[0],
			signerId: $target[1],
			verifiedActor: $verifiedActor,
			actorUserId: $actorUserId,
			action: 'accept'
		);
		if (RecipientRole::accepts(recipient: $signer) === false) {
			throw new RuntimeException(SigningService::SIGN_NOT_ACCEPT, 422);
		}

		return $signer;
	}//end loadAcceptingSigner()

	/**
	 * Stamp a recipient as accepted and save it.
	 *
	 * @param SigningAct           $act    The accept act
	 * @param array<string, mixed> $signer The recipient record
	 *
	 * @return array<string, mixed> The saved recipient
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole holds the ACCEPTED status constant.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function markAccepted(SigningAct $act, array $signer): array {
		$signer['status'] = RecipientRole::ACCEPTED;
		$signer['acceptedAt'] = $act->now->format(DateTimeInterface::ATOM);
		$signer['ipAddress'] = $this->actorResolver->getClientIp();
		$this->persistSigner(signer: $signer);

		return $signer;
	}//end markAccepted()

	/**
	 * Save a signer record into the signer register.
	 *
	 * @param array<string, mixed> $signer The signer record
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function persistSigner(array $signer): void {
		['register' => $register, 'schema' => $schema] = (new SigningRecordReader(settingsService: $this->settingsService))->signerBinding();
		$this->settingsService->getObjectService()->saveObject(
			object: $signer,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			_rbac: false
		);
	}//end persistSigner()

	/**
	 * Mark a signing request DECLINED and save it.
	 *
	 * @param array<string, mixed> $request The request
	 *
	 * @return array<string, mixed> The saved request
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function persistDeclined(array $request): array {
		$binding = (new SigningRecordReader(settingsService: $this->settingsService))->requestBinding();
		$request['status'] = 'DECLINED';
		$this->settingsService->getObjectService()->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $binding['register'], schema: $binding['schema'])),
			_rbac: false
		);

		return $request;
	}//end persistDeclined()

	/**
	 * Take the identity evidence for a signature, then the guardian consent it needs.
	 *
	 * @param SigningAct           $act    The act being signed
	 * @param array<string, mixed> $signer The pending signer
	 *
	 * @return array<string, mixed> The signer with its identityEvidence (`signer`) and the consent record and audit (`consent`)
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function takeEvidence(SigningAct $act, array $signer): array {
		$signer['identityEvidence'] = $this->guards->assuranceGate->evidenceForAct(
			request: $act->request + ['id' => $act->requestId],
			signer: $signer + ['id' => $act->signerId],
			verifiedActor: $act->verifiedActor,
			actorUserId: $act->actor['userId'],
			now: $act->now
		)->toArray();
		$consent = $this->guards->consentGuard->guardSigningAct(
			requestId: $act->requestId,
			request: $act->request,
			signer: $signer + ['id' => $act->signerId],
			verifiedActor: $act->verifiedActor,
			now: $act->now
		);

		return ['signer' => $signer, 'consent' => $consent];
	}//end takeEvidence()

	/**
	 * The mandate is declared in Nextcloud groups, which an invited portal signer is not in; the portal
	 * path has its own verified-assertion gate. A delegate exercises the signer's own authority, so the
	 * signer's mandate applies.
	 *
	 * @param array<string, mixed> $request The request
	 * @param array<string, mixed> $act     The sign act: verifiedActor and onBehalfOf
	 * @param array<int, string>   $users   The acting user, then the signer's user (the delegator when delegated)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function assertMayAct(array $request, array $act, array $users): void {
		$acting = ['onBehalfOf' => $act['onBehalfOf'], 'actorUserId' => $users[0]];
		(new SigningDelegation(guards: $this->guards))->assertCoversType(acting: $acting, request: $request);
		if ($this->guards->mandateService !== null && $act['verifiedActor'] === null) {
			$this->guards->mandateService->assertMaySign(request: $request, userId: $users[1]);
		}
	}//end assertMayAct()

}//end class
