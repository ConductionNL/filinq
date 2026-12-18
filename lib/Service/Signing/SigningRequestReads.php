<?php

/**
 * Reads one signing request, or the list of them, scoped to the caller.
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

use OCA\Filinq\Exception\RegisterNotConfiguredException;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Reads one signing request, or the list of them, scoped to the caller.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningRequestReads {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Owns the register bindings and the ObjectService.
	 * @param SigningActorResolver  $actorResolver   Decides who may read a request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly SigningActorResolver $actorResolver,
	) {

	}//end __construct()

	/**
	 * The reader of signer records and register bindings, built per call.
	 *
	 * @return SigningRecordReader The reader.
	 */
	private function records(): SigningRecordReader {
		return new SigningRecordReader(settingsService: $this->settingsService);

	}//end records()


	/**
	 * Get a signing request by ID, scoped to the caller.
	 *
	 * A SCOPED caller (non-empty $callerUserId) must be the initiator or a
	 * listed signer; '' reads UNSCOPED, the single explicit bypass. Not found
	 * and not allowed both collapse to null, so no answer tells them apart.
	 *
	 * @param string $requestId    The signing request ID
	 * @param string $callerUserId UID to scope the read to ('' = unscoped)
	 *
	 * @return array<string, mixed>|null The signing request, or null.
	 *
	 * @throws RegisterNotConfiguredException When the signing register is not configured.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-1
	 */
	public function getRequest(string $requestId, string $callerUserId = ''): ?array {
		$objectService = $this->settingsService->getObjectService();
		// Gate-50 did not flag this pair (the null-check below sits inside its
		// window), but it carries the same defect: a find() against register ''
		// returns null, and this method reports null as "not found". An
		// unconfigured instance therefore answered 404 for every signing
		// request that does exist.
		['register' => $register, 'schema' => $schema] = $this->records()->requestBinding();

		$object = $objectService->find(id: $requestId, options: new ObjectFindOptions(register: $register, schema: $schema), _rbac: false);
		if ($object === null) {
			// The same null as for a request that is not the caller's, so no
			// answer tells "does not exist" from "not yours".
			return null;
		}

		$request = $this->records()->toArray(object: $object);

		// WF2 + Wilco #6 fix: scope single-record access to initiator or
		// signer. Access denied collapses to null (same shape as not-found),
		// so the controller can emit one 404 regardless.
		if ($this->actorResolver->mayRead(request: $request, requestId: $requestId, userId: $callerUserId) === false) {
			return null;
		}

		return $request;
	}//end getRequest()

	/**
	 * List signing requests scoped to the calling user.
	 *
	 * A SCOPED caller sees only requests they initiated or are listed on;
	 * '' lists UNSCOPED, the single explicit bypass.
	 *
	 * @param string $callerUserId UID to scope the listing to ('' = unscoped)
	 *
	 * @return array<int, array<string, mixed>> List of signing requests
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-1
	 */
	public function listRequests(string $callerUserId = ''): array {
		$objectService = $this->settingsService->getObjectService();
		['register' => $register, 'schema' => $schema] = $this->records()->requestBinding();

		// OpenRegister's findAll() resolves the register/schema from its own
		// context, not from a filters array — passing them as filters yields an
		// empty result ("called without register/schema context"). Use the
		// canonical buildSearchQuery()+searchObjectsPaginated() surface, which
		// takes register/schema explicitly, exactly as TemplateService does.
		$query = $objectService->buildSearchQuery(
			requestParams: ['_limit' => 1000],
			register: $register,
			schema: $schema
		);

		$paginated = $objectService->searchObjectsPaginated(query: $query, _rbac: false);
		$results = ($paginated['results'] ?? []);

		$signedRequestIds = $this->actorResolver->requestIdsForSigner(userId: $callerUserId);

		$requests = [];
		foreach ($results as $result) {
			$item = $this->records()->toArray(object: $result);

			// WF2 security fix: a scoped caller sees only requests they
			// initiated or are listed as a signer on. Unscoped sees all.
			if ($this->actorResolver->isListedFor(request: $item, userId: $callerUserId, signedRequestIds: $signedRequestIds) === false) {
				continue;
			}

			$requests[] = $item;
		}

		return $requests;
	}//end listRequests()
}//end class
