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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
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
		return $this->configured(binding: $this->settingsService->resolveSigningRequestBinding(), what: 'Signing request');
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
		return $this->configured(binding: $this->settingsService->resolveSignerRecordBinding(), what: 'Signer record');
	}//end signerBinding()

	/**
	 * A resolved binding, or the refusal that names what is not configured.
	 *
	 * @param array{register: string, schema: string}|null $binding The binding the settings service resolved.
	 * @param string                                       $what    What the binding is for, starting the message.
	 *
	 * @return array{register: string, schema: string} The binding.
	 *
	 * @throws RegisterNotConfiguredException When the binding is not configured.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function configured(array|null $binding, string $what): array {
		if ($binding === null) {
			throw new RegisterNotConfiguredException(message: $what.' register/schema not configured');
		}

		return $binding;
	}//end configured()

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
		$earlier = $this->signersBefore(request: $request, known: $known);
		if ($earlier !== []) {
			// An unconfigured binding is refused, not read as unreadable records.
			$this->signerBinding();
		}

		$records = [];
		foreach ($earlier as $signerId) {
			$records[$signerId] = $this->readSigner(signerId: $signerId, fallback: ['status' => 'UNREADABLE']);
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
		$signers = [];
		foreach (($request['signerIds'] ?? []) as $signerId) {
			$signer = $this->findSigner(signerId: (string)$signerId);
			$signers[(string)$signerId] = $signer;

			// A signer is done when SIGNED, an accept-only recipient when ACCEPTED (D3).
			if (RecipientRole::isDone(recipient: $signer) === false) {
				return ['allSigned' => false, 'signers' => $signers];
			}
		}

		return ['allSigned' => true, 'signers' => $signers];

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
		$signerIds = array_values((array)($request['signerIds'] ?? []));
		if ($signerIds !== []) {
			// An unconfigured binding is refused, not listed as unreadable recipients.
			$this->signerBinding();
		}

		$recipients = [];
		foreach ($signerIds as $index => $signerId) {
			$record          = $this->readSigner(signerId: (string)$signerId, fallback: []);
			$record['order'] = ($record['order'] ?? $index);
			$recipients[]    = $this->project(signerId: (string)$signerId, record: $record);
		}

		return $recipients;
	}//end recipientsOf()

	/**
	 * In sequential mode, refuse to act before every earlier recipient signed or accepted.
	 *
	 * @param array<string, mixed> $request The signing request.
	 * @param array<string, mixed> $signer  The acting recipient's record, with its record ID under 'id'.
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
	public function assertEarlierRecipientsDone(array $request, array $signer): void {
		if (($request['signingMode'] ?? 'sequential') !== 'sequential') {
			return;
		}

		$order = (int)($signer['order'] ?? 0);
		$others = array_diff(array_map('strval', (array)($request['signerIds'] ?? [])), [(string)$signer['id']]);
		foreach ($others as $otherId) {
			$other = $this->findSigner(signerId: $otherId);
			if ((int)($other['order'] ?? 0) < $order && RecipientRole::isDone(recipient: $other) === false) {
				throw new RuntimeException('It is not your turn yet: an earlier recipient has not responded', 409);
			}
		}
	}//end assertEarlierRecipientsDone()
	/**
	 * The ids of the signers listed before the first known one, in order.
	 *
	 * @param array<string, mixed>                $request The signing request.
	 * @param array<string, array<string, mixed>> $known   The records already read, by id.
	 *
	 * @return list<string> The earlier signer ids.
	 */
	private function signersBefore(array $request, array $known): array {
		$earlier = [];
		foreach (($request['signerIds'] ?? []) as $signerId) {
			if (isset($known[(string)$signerId]) === true) {
				break;
			}

			$earlier[] = (string)$signerId;
		}

		return $earlier;
	}//end signersBefore()

	/**
	 * Read one signer record, without RBAC, from the configured signer binding.
	 *
	 * @param string $signerId The signer record ID.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @throws RegisterNotConfiguredException When the signer binding is unset.
	 */
	private function findSigner(string $signerId): array {
		$objectService = $this->settingsService->getObjectService();
		['register' => $register, 'schema' => $schema] = $this->signerBinding();

		return $this->toArray(
			object: $objectService->find(
				id: $signerId,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: false
			)
		);
	}//end findSigner()

	/**
	 * Read one signer record, or answer the fallback when it cannot be read.
	 *
	 * @param string               $signerId The signer record ID.
	 * @param array<string, mixed> $fallback What an unreadable record reads as.
	 *
	 * @return array<string, mixed> The record or the fallback.
	 */
	private function readSigner(string $signerId, array $fallback): array {
		try {
			return $this->findSigner(signerId: $signerId);
		} catch (\Throwable $e) {
			return $fallback;
		}
	}//end readSigner()
	/**
	 * The allow-listed view of one recipient record: no e-mail, IP or signature data.
	 *
	 * @param string               $signerId The signer record ID.
	 * @param array<string, mixed> $record   The record, with its order filled in.
	 *
	 * @return array<string, mixed> The recipient row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role.
	 */
	private function project(string $signerId, array $record): array {
		[$role, $atKey] = ['sign', 'signedAt'];
		if (RecipientRole::accepts(recipient: $record) === true) {
			[$role, $atKey] = [RecipientRole::ACCEPT, 'acceptedAt'];
		}

		return [
			'id' => $signerId,
			'name' => $this->nameOf(record: $record),
			'role' => $role,
			'status' => (string)($record['status'] ?? 'UNREADABLE'),
			'order' => (int)$record['order'],
			'at' => (string)($record[$atKey] ?? ''),
		];
	}//end project()

	/**
	 * A recipient's display name, falling back to its user ID.
	 *
	 * @param array<string, mixed> $record The recipient record.
	 *
	 * @return string The name.
	 */
	private function nameOf(array $record): string {
		$name = (string)($record['displayName'] ?? '');
		if ($name === '') {
			return (string)($record['userId'] ?? '');
		}

		return $name;
	}//end nameOf()
	/**
	 * Move one signer record to a final status when it is still PENDING.
	 *
	 * Used when a request ends without the signer acting (cancelled or
	 * expired): the signerRecord schema's daily reminder reaches every PENDING
	 * record, so one left PENDING would be reminded of a request that ended.
	 *
	 * @param string $signerId The signer record id.
	 * @param string $status   The status to move a PENDING record to (CANCELLED, EXPIRED).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-signing-request-expires
	 */
	public function settleIfPending(string $signerId, string $status): void {
		$objects = $this->settingsService->getObjectService();
		$binding = $this->signerBinding();
		$signer  = $this->toArray(
			object: $objects->find(
				id: $signerId,
				options: new ObjectFindOptions(register: $binding['register'], schema: $binding['schema']),
				_rbac: false
			)
		);
		if (($signer['status'] ?? '') === 'PENDING') {
			$target = new ObjectFindTarget(register: $binding['register'], schema: $binding['schema']);
			$objects->saveObject(object: ['status' => $status] + $signer, options: new ObjectSaveOptions(target: $target), _rbac: false);
		}

	}//end settleIfPending()
}//end class
