<?php

/**
 * Signing Actor Resolver
 *
 * Owns the "who is acting, and may they act as this signer" concern of the
 * signing lifecycle: resolving the acting identity (Nextcloud session user or
 * verified external portal actor), loading the signer record that identity is
 * authorised to act on, and the audit context (client IP, portal assertion
 * reference) that every act is stamped with.
 *
 * Extracted verbatim from SigningService, which had grown past the complexity
 * and coupling thresholds. Behaviour is unchanged — every guard, message and
 * comparison is carried over as-is; this is a pure move.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Signing\RecipientRole;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Resolves the acting identity and authorises it against a signer record.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 */
class SigningActorResolver {
	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service (resolves the ObjectService)
	 * @param IAppConfig $config App config (register/schema resolution)
	 * @param IUserSession $userSession User session
	 * @param IRequest $request HTTP request (client IP for the audit trail)
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IAppConfig $config,
		private readonly IUserSession $userSession,
		private readonly IRequest $request,
	) {

	}//end __construct()

	/**
	 * Load the signer record for `sign()`/`decline()` and authorise the actor.
	 *
	 * C4 security fix: the signer record must belong to this signing request —
	 * without that check, an attacker who knows any valid signerId can act
	 * under an arbitrary requestId they do not own. Security finding #282 /
	 * portal-signing-actions REQ-DDPSA-005: the acting identity must be the
	 * signer it claims to be — the Nextcloud session user for an in-app
	 * signer, or the verified assertion's resolved email for an external
	 * portal signer. An actor can never act on behalf of another signer by
	 * supplying their signer ID.
	 *
	 * @param string $requestId The signing request ID.
	 * @param string $signerId The signer record ID.
	 * @param array<string, mixed>|null $verifiedActor The verified external actor, or null.
	 * @param string $actorUserId The resolved acting identity.
	 * @param string $action Verb used in the authorisation failure
	 *                       message (`sign` or `decline`).
	 *
	 * @return array<string, mixed> The loaded, authorised signer record.
	 *
	 * @throws RuntimeException When the record is missing, belongs to another
	 *                          request, or the actor is not that signer.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	public function loadAuthorisedSigner(
		string $requestId,
		string $signerId,
		?array $verifiedActor,
		string $actorUserId,
		string $action,
	): array {
		$signer = $this->loadSigner(signerId: $signerId);

		if (($signer['signingRequestId'] ?? '') !== $requestId) {
			throw new RuntimeException('Signer record does not belong to this signing request');
		}

		if ($this->actorMatchesSigner(signer: $signer, verifiedActor: $verifiedActor, actorUserId: $actorUserId) === false) {
			throw new RuntimeException('Not authorized to ' . $action . ' as this signer');
		}

		return $signer;
	}//end loadAuthorisedSigner()

	/**
	 * Load a signer record as an array.
	 *
	 * @param string $signerId The signer record id.
	 *
	 * @return array<string, mixed> The signer record.
	 *
	 * @throws RuntimeException When there is no such record.
	 */
	private function loadSigner(string $signerId): array {
		$objectService = $this->settingsService->getObjectService();
		$signerRegister = $this->config->getValueString('filinq', 'signerRecord_register', '');
		$signerSchema = $this->config->getValueString('filinq', 'signerRecord_schema', '');
		$signerObject = $objectService->find(
			id: $signerId,
			options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
			_rbac: false
		);

		if ($signerObject === null) {
			throw new RuntimeException('Signer record not found: ' . $signerId);
		}

		$signer = $this->toArray(object: $signerObject);

		return $signer;

	}//end loadSigner()

	/**
	 * Resolve the acting identity for `sign()`/`decline()`.
	 *
	 * Default (no verified actor): the Nextcloud session user — behaviour is
	 * byte-identical to before this seam was added. With a verified actor
	 * (portal-signing-actions REQ-DDPSA-005): the resolved portal signer's
	 * email, never a Nextcloud uid.
	 *
	 * @param array<string, mixed>|null $verifiedActor The verified external actor, or null.
	 *
	 * @return array{0: string, 1: string} [actorUserId, actorDisplayName]
	 *
	 * @throws RuntimeException When no verified actor is supplied and there is
	 *                          no authenticated Nextcloud user.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	public function resolveActingIdentity(?array $verifiedActor = null): array {
		if ($verifiedActor !== null) {
			$email = (string)($verifiedActor['email'] ?? '');

			$displayName = 'External signer';
			if ($email !== '') {
				$displayName = $email;
			}

			// Namespaced so a portal actor identity can never collide with (or
			// be mistaken for) a Nextcloud uid in the audit trail.
			return ['portal:' . $email, $displayName];
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new RuntimeException('No authenticated user');
		}

		return [$user->getUID(), $user->getDisplayName()];
	}//end resolveActingIdentity()

	/**
	 * Get the current Nextcloud session user's UID, or '' when unauthenticated.
	 *
	 * The tolerant counterpart to resolveActingIdentity(): `bulkSign()` needs
	 * the uid to match signer records against but must not throw when there is
	 * no session — it reports a per-request failure instead.
	 *
	 * @return string The session user's UID, or '' when there is no session user.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function currentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * Find the signer record ID for a given user
	 *
	 * @param array<string> $signerIds The signer record IDs
	 * @param string $userId The user ID to find
	 *
	 * @return string|null The signer record ID, or null
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function findSignerForUser(array $signerIds, string $userId): ?string {
		$objectService = $this->settingsService->getObjectService();
		$signerRegister = $this->config->getValueString('filinq', 'signerRecord_register', '');
		$signerSchema = $this->config->getValueString('filinq', 'signerRecord_schema', '');

		foreach ($signerIds as $signerId) {
			$signerObj = $objectService->find(
				id: $signerId,
				options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
				_rbac: false
			);
			$signer = $this->toArray(object: $signerObj);

			if (($signer['userId'] ?? '') === $userId && ($signer['status'] ?? '') === 'PENDING') {
				return $signerId;
			}
		}//end foreach

		return null;
	}//end findSignerForUser()

	/**
	 * What a recipient is asked to do: `accept` for an accept-only recipient, else `sign`.
	 *
	 * A record that cannot be read reads as `sign`, the role every record
	 * without one has (signing-accept-only-recipient D1).
	 *
	 * @param string $signerId The signer record ID.
	 *
	 * @return string `sign` or `accept`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#4-screens
	 */
	public function recipientRole(string $signerId): string {
		$signerRegister = $this->config->getValueString('filinq', 'signerRecord_register', '');
		$signerSchema   = $this->config->getValueString('filinq', 'signerRecord_schema', '');

		try {
			$signer = $this->toArray(
				object: $this->settingsService->getObjectService()->find(
					id: $signerId,
					options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
					_rbac: false
				)
			);
		} catch (\Throwable $e) {
			return 'sign';
		}

		if (RecipientRole::accepts(recipient: $signer) === true) {
			return RecipientRole::ACCEPT;
		}

		return 'sign';
	}//end recipientRole()

	/**
	 * Is the user a signer of this request, by its signer records?
	 *
	 * `signerIds` holds signer record ids, never user ids, so membership is
	 * decided by the `userId` on the records the request names.
	 *
	 * @param string        $requestId The signing request id.
	 * @param array<string> $signerIds The signer record ids the request names.
	 * @param string        $userId    The user to look for.
	 *
	 * @return bool True when one of the request's signer records belongs to the user.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function isSignerOf(string $requestId, array $signerIds, string $userId): bool {
		if ($userId === '') {
			return false;
		}

		$objectService = $this->settingsService->getObjectService();
		$signerRegister = $this->config->getValueString('filinq', 'signerRecord_register', '');
		$signerSchema = $this->config->getValueString('filinq', 'signerRecord_schema', '');

		foreach ($signerIds as $signerId) {
			$signer = $this->toArray(
				object: $objectService->find(
					id: (string)$signerId,
					options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
					_rbac: false
				)
			);

			if (($signer['userId'] ?? '') === $userId && (string)($signer['signingRequestId'] ?? '') === $requestId) {
				return true;
			}
		}

		return false;

	}//end isSignerOf()

	/**
	 * May the user read this request: are they its initiator or one of its signers?
	 *
	 * @param array<string, mixed> $request   The signing request.
	 * @param string               $requestId Its id.
	 * @param string               $userId    The user asking; '' reads unscoped.
	 *
	 * @return bool True for an unscoped read, the initiator or a signer.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function mayRead(array $request, string $requestId, string $userId): bool {
		if ($userId === '' || ($request['initiatorUserId'] ?? '') === $userId) {
			return true;
		}

		return $this->isSignerOf(requestId: $requestId, signerIds: (array)($request['signerIds'] ?? []), userId: $userId);

	}//end mayRead()

	/**
	 * Does a listed request belong in the user's list?
	 *
	 * @param array<string, mixed> $request          The signing request.
	 * @param string               $userId           The user asking; '' lists unscoped.
	 * @param list<string>         $signedRequestIds The requests the user signs, from requestIdsForSigner().
	 *
	 * @return bool True for an unscoped list, the initiator or a signer.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function isListedFor(array $request, string $userId, array $signedRequestIds): bool {
		if ($userId === '' || ($request['initiatorUserId'] ?? '') === $userId) {
			return true;
		}

		return in_array((string)($request['id'] ?? ($request['uuid'] ?? '')), $signedRequestIds, true);

	}//end isListedFor()

	/**
	 * The ids of every signing request the user is a signer on, in one search.
	 *
	 * @param string $userId The signer.
	 *
	 * @return list<string> The signing request ids named by the user's signer records.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function requestIdsForSigner(string $userId): array {
		if ($userId === '') {
			return [];
		}

		$objectService = $this->settingsService->getObjectService();
		$query = $objectService->buildSearchQuery(
			requestParams: ['userId' => $userId, '_limit' => 1000],
			register: $this->config->getValueString('filinq', 'signerRecord_register', ''),
			schema: $this->config->getValueString('filinq', 'signerRecord_schema', '')
		);

		$ids = [];
		foreach (($objectService->searchObjectsPaginated(query: $query, _rbac: false)['results'] ?? []) as $result) {
			$signer = $this->toArray(object: $result);
			if (($signer['userId'] ?? '') === $userId && (string)($signer['signingRequestId'] ?? '') !== '') {
				$ids[] = (string)$signer['signingRequestId'];
			}
		}

		return array_values(array_unique($ids));

	}//end requestIdsForSigner()

	/**
	 * Build the audit `metadata` for a portal-originated act.
	 *
	 * Records the assertion `jti` so the portal act is traceable to its
	 * originating portaliq session (portal-signing-actions REQ-DDPSA-005).
	 * Returns an empty array for an in-app (Nextcloud session) actor.
	 *
	 * @param array<string, mixed>|null $verifiedActor The verified external actor, or null.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	public function actorAuditMetadata(?array $verifiedActor): array {
		if ($verifiedActor === null) {
			return [];
		}

		return ['portalJti' => (string)($verifiedActor['jti'] ?? '')];
	}//end actorAuditMetadata()

	/**
	 * Get the client IP address
	 *
	 * @return string The client IP address
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function getClientIp(): string {
		return $this->request->getRemoteAddress();
	}//end getClientIp()

	/**
	 * Check whether the acting identity matches the target signer record.
	 *
	 * @param array<string, mixed> $signer The loaded signer record.
	 * @param array<string, mixed>|null $verifiedActor The verified external actor, or null.
	 * @param string $actorUserId The resolved acting identity (unused for
	 *                            the verified-actor branch; kept for the
	 *                            in-app branch's exact pre-existing check).
	 *
	 * @return bool True when the actor is authorised to act as this signer.
	 */
	private function actorMatchesSigner(array $signer, ?array $verifiedActor, string $actorUserId): bool {
		if ($verifiedActor !== null) {
			$signerEmail = (string)($signer['email'] ?? '');
			$actorEmail = (string)($verifiedActor['email'] ?? '');

			return $signerEmail !== '' && $actorEmail !== '' && strcasecmp($signerEmail, $actorEmail) === 0;
		}

		return ($signer['userId'] ?? '') === $actorUserId;
	}//end actorMatchesSigner()

	/**
	 * Normalise an ObjectService result to an array
	 *
	 * OpenRegister's ObjectService::saveObject()/find() return an ObjectEntity
	 * instance, not a plain array. Callers that need array access must serialize
	 * it first. This helper mirrors the pattern TemplateService already uses.
	 *
	 * @param mixed $object The ObjectEntity (or array) to normalise
	 *
	 * @return array<string, mixed> The serialized object
	 */
	private function toArray(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return $object->jsonSerialize();
		}

		return (array)$object;
	}//end toArray()
}//end class
