<?php

/**
 * Reads of a signing request's signer records.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use RuntimeException;

/**
 * Resolves the signing register bindings and reads signer records, in order or as a projection.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningRecordReader {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Owns the register bindings and the ObjectService.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
	) {

	}//end __construct()

	/**
	 * Resolve the signingRequest binding, failing closed when unconfigured.
	 *
	 * Every call site used to read these two keys inline with an empty-string
	 * default and pass the result straight into saveObject()/find(). On an
	 * instance where an administrator has not bound them, that wrote signing
	 * requests — the audit trail behind an eIDAS-level signature — into
	 * register '' and schema '', silently. the settings service owns the read;
	 * this turns "unset" into the same RegisterNotConfiguredException
	 * SigningController already handles.
	 *
	 * @return array{register: string, schema: string} The resolved binding.
	 *
	 * @throws RegisterNotConfiguredException When either half is unset.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function requestBinding(): array {
		$binding = $this->settingsService->resolveSigningRequestBinding();
		if ($binding === null) {
			throw new RegisterNotConfiguredException(
				message: 'Signing request register/schema not configured'
			);
		}

		return $binding;
	}//end requestBinding()

	/**
	 * Resolve the signerRecord binding, failing closed when unconfigured.
	 *
	 * A signer record carries the identity a signature is attributed to, so an
	 * unconfigured binding loses exactly the evidence a signature exists to
	 * provide.
	 *
	 * @return array{register: string, schema: string} The resolved binding.
	 *
	 * @throws RegisterNotConfiguredException When either half is unset.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function signerBinding(): array {
		$binding = $this->settingsService->resolveSignerRecordBinding();
		if ($binding === null) {
			throw new RegisterNotConfiguredException(
				message: 'Signer record register/schema not configured'
			);
		}

		return $binding;
	}//end signerBinding()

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
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function toArray(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return $object->jsonSerialize();
		}

		return (array)$object;
	}//end toArray()

	/**
	 * The signer records listed before one signer on a request, plus that signer, by id.
	 *
	 * Only the signers listed before this one are read: a signer listed after
	 * it is placed after it unless its own order says otherwise, and reading
	 * every record on every signature would load the whole request each time.
	 * A record that cannot be read is kept as UNREADABLE, so it holds the turn
	 * rather than being skipped.
	 *
	 * @param array<string, mixed>                $request The signing request.
	 * @param array<string, array<string, mixed>> $known   The signing signer's record, by id.
	 *
	 * @return array<string, array<string, mixed>> The records, by id.
	 *
	 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#4-signing
	 */
	public function signerRecords(array $request, array $known): array {
		$earlier = [];
		foreach (($request['signerIds'] ?? []) as $signerId) {
			$signerId = (string)$signerId;
			if (isset($known[$signerId]) === true) {
				break;
			}

			$earlier[] = $signerId;
		}

		if ($earlier === []) {
			return $known;
		}

		$objectService = $this->settingsService->getObjectService();
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->signerBinding();

		$records = [];
		foreach ($earlier as $signerId) {
			try {
				$records[$signerId] = $this->toArray(
					object: $objectService->find(
						id: $signerId,
						options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
						_rbac: false
					)
				);
			} catch (\Throwable $e) {
				$records[$signerId] = ['status' => 'UNREADABLE'];
			}
		}

		return $records + $known;
	}//end signerRecords()

	/**
	 * Read the signer records of a request in order, stopping at the first that has not signed.
	 *
	 * @param array<string, mixed> $request The signing request data.
	 *
	 * @return array{allSigned: bool, signers: array<string, array<string, mixed>>} Whether every
	 *     signer signed, and the records read, keyed by signer ID.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function signerProgress(array $request): array {
		$objectService = $this->settingsService->getObjectService();
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->signerBinding();
		$allSigned = true;
		$signers = [];

		foreach (($request['signerIds'] ?? []) as $signerId) {
			$signerObj = $objectService->find(
				id: $signerId,
				options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
				_rbac: false
			);
			$signer = $this->toArray(object: $signerObj);
			$signers[(string)$signerId] = $signer;

			// A signer is done when SIGNED, an accept-only recipient when ACCEPTED (D3).
			if (RecipientRole::isDone(recipient: $signer) === false) {
				$allSigned = false;
				break;
			}
		}

		return ['allSigned' => $allSigned, 'signers' => $signers];

	}//end signerProgress()

	/**
	 * The recipients of a request, in order, with their role and state.
	 *
	 * The caller has already been allowed to read the request. The projection
	 * is an allow-list: no e-mail address, IP address or signature data of a
	 * co-recipient leaves this method. A record that cannot be read is listed
	 * as UNREADABLE, so the list keeps every place in the order.
	 *
	 * @param array<string, mixed> $request The signing request, as getRequest() returned it.
	 *
	 * @return list<array<string, mixed>> The recipients.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#4-screens
	 */
	public function recipientsOf(array $request): array {
		$signerIds = (array)($request['signerIds'] ?? []);
		if ($signerIds === []) {
			return [];
		}

		$objectService = $this->settingsService->getObjectService();
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->signerBinding();

		$recipients = [];
		foreach (array_values($signerIds) as $index => $signerId) {
			$signerId = (string)$signerId;
			try {
				$record = $this->toArray(
					object: $objectService->find(id: $signerId, options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema), _rbac: false)
				);
			} catch (\Throwable $e) {
				$record = [];
			}

			$accepts = RecipientRole::accepts(recipient: $record);
			$name    = (string)($record['displayName'] ?? '');
			if ($name === '') {
				$name = (string)($record['userId'] ?? '');
			}

			$at = ($record['signedAt'] ?? '');
			if ($accepts === true) {
				$at = ($record['acceptedAt'] ?? '');
			}

			$role = 'sign';
			if ($accepts === true) {
				$role = RecipientRole::ACCEPT;
			}

			$recipients[] = [
				'id' => $signerId,
				'name' => $name,
				'role' => $role,
				'status' => (string)($record['status'] ?? 'UNREADABLE'),
				'order' => (int)($record['order'] ?? $index),
				'at' => (string)$at,
			];
		}//end foreach

		return $recipients;
	}//end recipientsOf()

	/**
	 * In sequential mode, refuse to act before every earlier recipient signed or accepted.
	 *
	 * @param array<string, mixed> $request  The signing request.
	 * @param string               $signerId The acting recipient's record ID.
	 * @param array<string, mixed> $signer   The acting recipient's record.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With code 409 when an earlier recipient has not responded.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	public function assertEarlierRecipientsDone(array $request, string $signerId, array $signer): void {
		if (($request['signingMode'] ?? 'sequential') !== 'sequential') {
			return;
		}

		$objectService = $this->settingsService->getObjectService();
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->signerBinding();
		$order = (int)($signer['order'] ?? 0);
		foreach (($request['signerIds'] ?? []) as $otherId) {
			if ((string)$otherId === $signerId) {
				continue;
			}

			$other = $this->toArray(
				object: $objectService->find(
					id: (string)$otherId,
					options: new ObjectFindOptions(register: $signerRegister, schema: $signerSchema),
					_rbac: false
				)
			);
			if ((int)($other['order'] ?? 0) < $order && RecipientRole::isDone(recipient: $other) === false) {
				throw new RuntimeException('It is not your turn yet: an earlier recipient has not responded', 409);
			}
		}
	}//end assertEarlierRecipientsDone()
}//end class
