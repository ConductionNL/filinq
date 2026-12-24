<?php

/**
 * Consent Update Handler
 *
 * Service for updating consent records in OpenRegister.
 * Extracted from ConsentService to reduce class complexity.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/consent-management/spec.md
 * @spec openspec/specs/consent-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Service for updating and querying consent records
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ConsentUpdateHandler {
	/**
	 * Fields the server alone owns; a caller may echo them but never change them.
	 *
	 * @var string[]
	 */
	private const SERVER_OWNED_FIELDS = [
		'policyMatch',
		'matchKind',
	];

	/**
	 * Constructor for ConsentUpdateHandler
	 *
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param DocumentObjectServiceResolver $objects Resolves the OpenRegister object service
	 * @param ConsentStatusEvents $statusEvents Declared status moves, recorded as events
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly DocumentObjectServiceResolver $objects,
		private readonly ConsentStatusEvents $statusEvents = new ConsentStatusEvents(),
	) {

	}//end __construct()

	/**
	 * Update consent status for a consent record
	 *
	 * @param RegisterObjectRef   $consent Where the consent record lives
	 * @param ConsentStatusChange $change  The proposed update and who makes it
	 *
	 * @return array<string, mixed> The updated consent record
	 *
	 * @throws InvalidArgumentException With code 400 for an undeclared status move or missing evidence
	 * @throws Exception If update fails
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function updateConsentStatus(RegisterObjectRef $consent, ConsentStatusChange $change): array {
		try {
			return $this->saveConsentChange(consent: $consent, change: $change);
		} catch (InvalidArgumentException $e) {
			throw $e;
		} catch (Exception $e) {
			throw $this->updateFailure(error: $e, consentId: $consent->id);
		}//end try

	}//end updateConsentStatus()

	/**
	 * Find a consent record, apply the allowed change and save it.
	 *
	 * @param RegisterObjectRef   $consent The consent record.
	 * @param ConsentStatusChange $change  The requested change.
	 *
	 * @return array<string, mixed> The saved consent record.
	 *
	 * @throws InvalidArgumentException With code 400 for an undeclared status move or missing evidence
	 * @throws Exception When the record is not found or cannot be saved.
	 */
	private function saveConsentChange(RegisterObjectRef $consent, ConsentStatusChange $change): array {
		$objectService = $this->objects->resolve();
		$object = $this->findConsentObject(objectService: $objectService, consent: $consent);

		$existing = $object->getObject();
		$allowedData = $this->consentChanges(existing: $existing, change: $change);

		$savedObject = $objectService->saveObject(
			object: array_merge($existing, $allowedData),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $consent->register, schema: $consent->schema))
		);

		$this->logger->info(
			'Consent status updated',
			[
				'consentId' => $consent->id,
				'updatedKeys' => array_keys($allowedData),
			]
		);

		return $savedObject->getObject();
	}//end saveConsentChange()

	/**
	 * Find the consent object, letting OpenRegister enforce per-object RBAC and
	 * multitenancy access. Bypassing these (security finding #283) allowed any
	 * authenticated user to overwrite consent records owned by other users.
	 *
	 * @param object            $objectService The OpenRegister object service.
	 * @param RegisterObjectRef $consent       The consent record.
	 *
	 * @return object The consent object.
	 *
	 * @throws Exception When the record is not found.
	 */
	private function findConsentObject(object $objectService, RegisterObjectRef $consent): object {
		$object = $objectService->find(
			id: $consent->id,
			options: new ObjectFindOptions(register: $consent->register, schema: $consent->schema)
		);
		if ($object === null) {
			throw new Exception('Consent record not found: ' . $consent->id);
		}

		return $object;

	}//end findConsentObject()

	/**
	 * The fields an update may change, past the guards and with its status events.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param ConsentStatusChange  $change   The proposed update and who makes it.
	 *
	 * @return array<string, mixed> The changes to merge into the record.
	 *
	 * @throws InvalidArgumentException With code 400 for a guarded field, an undeclared status move or missing evidence.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	private function consentChanges(array $existing, ConsentStatusChange $change): array {
		$data = $change->data;

		// Whitelist the fields a consent update may mutate so callers
		// cannot rewrite arbitrary consent attributes (e.g. documentId,
		// entityText) or inject extra keys (security finding #283).
		$mutableFields = [
			'notificationStatus',
			'consentStatus',
			'publicationDecision',
			'objectionReason',
			'objectionDeadline',
		];
		$allowedData = array_intersect_key($data, array_flip($mutableFields));

		// Server-controlled-fields immutability gate: this always-on
		// guard runs AHEAD of the policy-pre-emption lock so a PATCH that
		// fabricates or swaps `policyMatch` / `matchKind` is rejected on
		// BOTH the matched and unmatched branches (PR #147 sixth-pass).
		// We pass the FULL inbound $data here (not the mutable-field
		// whitelist) because server-controlled fields are deliberately
		// absent from $mutableFields — checking the whitelist would never
		// see the injection attempt.
		$this->guardServerControlledFields(existing: $existing, data: $data);

		// Policy pre-emption lock: records bound to a prohibition /
		// standing-consent match must not have their transition fields
		// overridden by operators (restored after 917b80e7 wiped it).
		$this->guardPolicyPreemptedTransition(existing: $existing, data: $allowedData);

		return $this->statusEvents->apply(
			existing: $existing,
			changes: $allowedData,
			actor: $change->actor,
			evidence: (string) ($data['evidence'] ?? ''),
			now: new DateTimeImmutable(),
			via: $change->via
		);
	}//end consentChanges()

	/**
	 * Log a failed consent update and wrap it.
	 *
	 * @param Exception $error     What went wrong.
	 * @param string    $consentId The consent object UUID.
	 *
	 * @return Exception The wrapped failure, for the caller to throw.
	 */
	private function updateFailure(Exception $error, string $consentId): Exception {
		$this->logger->error(
			'Failed to update consent status: ' . $error->getMessage(),
			[
				'consentId' => $consentId,
				'exception' => $error,
			]
		);

		return new Exception(
			'Failed to update consent status: ' . $error->getMessage(),
			0,
			$error
		);
	}//end updateFailure()

	/**
	 * Reject any caller mutation of server-controlled consent fields.
	 *
	 * The fields `policyMatch` and `matchKind` are set exclusively by the
	 * server when a prohibition / standing-consent rule matches an entity.
	 * A caller may RE-SEND the current value (idempotent full-record PUTs),
	 * but may never change it to a different value — nor fabricate it on a
	 * record that does not yet carry it. This is an always-on immutability
	 * gate that runs AHEAD of `guardPolicyPreemptedTransition` so it cannot
	 * be bypassed on either the matched or the unmatched branch
	 * (PR #147 sixth-pass).
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param array<string, mixed> $data The proposed update.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a server-controlled field would be mutated.
	 */
	private function guardServerControlledFields(array $existing, array $data): void {
		// Fields the server alone owns. A caller may RE-SEND the current
		// value (idempotent full-record PUTs), but may never mutate them to
		// a different value — nor fabricate them on a record that does not
		// yet carry them. This guard is always-on and runs ahead of the
		// policy-pre-emption lock so it cannot be bypassed by either the
		// matched or the unmatched branch (PR #147 sixth-pass).
		$field = $this->changedServerField(existing: $existing, data: $data);
		if ($field === null) {
			return;
		}

		throw new InvalidArgumentException(
			message: sprintf(
				'%s is server-controlled and cannot be modified by the caller.',
				$field
			)
		);

	}//end guardServerControlledFields()

	/**
	 * The first server-owned field the update would change.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param array<string, mixed> $data     The proposed update.
	 *
	 * @return string|null The field, or null when the update leaves them all as they are.
	 */
	private function changedServerField(array $existing, array $data): ?string {
		foreach (self::SERVER_OWNED_FIELDS as $field) {
			if (array_key_exists($field, $data) === false) {
				continue;
			}

			if ($this->isUnchangedServerValue(proposed: $data[$field], current: ($existing[$field] ?? null)) === true) {
				continue;
			}

			return $field;
		}

		return null;

	}//end changedServerField()

	/**
	 * Whether a proposed value for a server-owned field leaves it as it is.
	 *
	 * @param mixed $proposed The value the caller sent.
	 * @param mixed $current  The value the record carries.
	 *
	 * @return bool True when the update does not change the field.
	 */
	private function isUnchangedServerValue(mixed $proposed, mixed $current): bool {
		// Equal values are a no-op for an immutable field — allow them so
		// idempotent clients that echo the full record state still work.
		if ($proposed === $current) {
			return true;
		}

		// Tolerate loose scalar equality (e.g. "" vs null) so a client
		// re-sending an empty marker against an unset field is not
		// rejected, while a genuine value change still trips.
		return ($proposed === null || $proposed === '')
			&& ($current === null || $current === '');

	}//end isUnchangedServerValue()

	/**
	 * Reject `consentStatus` changes on records pre-empted by a policy.
	 *
	 * When an existing consent record has a non-null `policyMatch`, its
	 * `consentStatus` is bound to the matched rule (prohibition → anonymized,
	 * standing consent → consent_given). Only updates that do NOT change
	 * `consentStatus` are permitted — including overrides like setting
	 * `publicationDecision: "anonymize"` on a standing-consent-matched record
	 * while leaving `consentStatus: "consent_given"` in place.
	 *
	 * Standing-consent carve-out: when `matchKind` is the persisted
	 * 'standing_consent' marker the operator MAY flip `publicationDecision`
	 * (e.g. consent_given → anonymize) as long as `consentStatus` itself is
	 * preserved. A prohibition match locks BOTH fields.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param array<string, mixed> $data The proposed update.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the update would change consentStatus on a policy-pre-empted record.
	 */
	private function guardPolicyPreemptedTransition(array $existing, array $data): void {
		$rejectedField = $this->rejectedPreemptedField(existing: $existing, data: $data);
		if ($rejectedField === null) {
			return;
		}

		throw new InvalidArgumentException(
			message: sprintf(
				'%s "%s" rejected on policy-pre-empted record (policyMatch=%s, current=%s).',
				$rejectedField,
				(string)$data[$rejectedField],
				(string)$existing['policyMatch'],
				(string)($existing[$rejectedField] ?? '')
			)
		);

	}//end guardPolicyPreemptedTransition()

	/**
	 * The transition field an update may not change on a policy-pre-empted record.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param array<string, mixed> $data     The proposed update.
	 *
	 * @return string|null The refused field, or null when the record is not pre-empted or the update is allowed.
	 */
	private function rejectedPreemptedField(array $existing, array $data): ?string {
		if ($this->isPolicyPreempted(existing: $existing) === false) {
			return null;
		}

		[$statusChanged, $decisionChanged] = $this->transitionChanges(existing: $existing, data: $data);

		if ($this->isStandingConsentOverride(
			existing: $existing,
			statusChanged: $statusChanged,
			decisionChanged: $decisionChanged
		) === true
		) {
			return null;
		}

		return $this->changedTransitionField(statusChanged: $statusChanged, decisionChanged: $decisionChanged);

	}//end rejectedPreemptedField()

	/**
	 * Whether a policy pre-empted the record.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 *
	 * @return bool True when the record carries a policy match.
	 */
	private function isPolicyPreempted(array $existing): bool {
		$existingMatch = ($existing['policyMatch'] ?? null);

		return $existingMatch !== null && $existingMatch !== '';

	}//end isPolicyPreempted()

	/**
	 * Whether the update changes `consentStatus` and `publicationDecision`.
	 *
	 * The prohibition lock applies to BOTH `consentStatus` AND
	 * `publicationDecision` — a record that's been pre-empted by a policy
	 * match must not be coaxed into "publish" via either field. Without this
	 * both-fields check, a PATCH carrying only `publicationDecision: "publish"`
	 * would bypass the lock.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param array<string, mixed> $data     The proposed update.
	 *
	 * @return array{0: bool, 1: bool} Whether the status and the decision change.
	 */
	private function transitionChanges(array $existing, array $data): array {
		$statusChanged = $this->isTransitionFieldChanged(
			existing: $existing,
			data: $data,
			field: 'consentStatus'
		);
		$decisionChanged = $this->isTransitionFieldChanged(
			existing: $existing,
			data: $data,
			field: 'publicationDecision'
		);

		return [$statusChanged, $decisionChanged];

	}//end transitionChanges()

	/**
	 * The field to refuse: the status when it changes, otherwise the decision when it changes.
	 *
	 * @param bool $statusChanged   Whether `consentStatus` changes.
	 * @param bool $decisionChanged Whether `publicationDecision` changes.
	 *
	 * @return string|null The field, or null when neither changes.
	 */
	private function changedTransitionField(bool $statusChanged, bool $decisionChanged): ?string {
		if ($statusChanged === true) {
			return 'consentStatus';
		}

		if ($decisionChanged === true) {
			return 'publicationDecision';
		}

		return null;

	}//end changedTransitionField()

	/**
	 * Determine whether an update actually changes a transition field.
	 *
	 * A field that is absent from the payload, or present with the same
	 * stringified value it already holds, is not a change.
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param array<string, mixed> $data The proposed update.
	 * @param string $field The transition field to inspect.
	 *
	 * @return bool True when the payload would change the field's value.
	 */
	private function isTransitionFieldChanged(array $existing, array $data, string $field): bool {
		if (array_key_exists($field, $data) === false) {
			return false;
		}

		return (string)$data[$field] !== (string)($existing[$field] ?? '');
	}//end isTransitionFieldChanged()

	/**
	 * Determine whether the update qualifies for the standing-consent carve-out.
	 *
	 * A record matched to a standing-consent rule (matchKind ===
	 * 'standing_consent') still permits the operator to flip
	 * `publicationDecision` (e.g. consent_given → anonymize) as long as
	 * `consentStatus` itself is preserved. Only a prohibition match locks both
	 * transition fields. The carve-out is driven by the PERSISTED `matchKind`
	 * marker (PR #147 Thread B regression: pre-fix the marker was never
	 * persisted, so the carve-out never fired and the override was 400-locked).
	 *
	 * @param array<string, mixed> $existing The record's current data.
	 * @param bool $statusChanged Whether consentStatus would change.
	 * @param bool $decisionChanged Whether publicationDecision would change.
	 *
	 * @return bool True when the update is an allowed standing-consent override.
	 */
	private function isStandingConsentOverride(
		array $existing,
		bool $statusChanged,
		bool $decisionChanged,
	): bool {
		if ((string)($existing['matchKind'] ?? '') !== 'standing_consent') {
			return false;
		}

		return ($statusChanged === false && $decisionChanged === true);
	}//end isStandingConsentOverride()

	/**
	 * Get all consent records for a specific document
	 *
	 * @param string $documentId The document UUID
	 * @param string $register The register ID
	 * @param string $schema The schema ID
	 * @param string|null $ownerUid UID to scope results to, or null for all
	 *
	 * @return array<int, array<string, mixed>> List of consent records
	 *
	 * @throws Exception If query fails
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function getConsentsByDocument(
		string $documentId,
		string $register,
		string $schema,
		?string $ownerUid = null,
	): array {
		try {
			$objectService = $this->objects->resolve();

			$results = $objectService->searchObjects(
				[
					'@self' => $this->ownerScope(scope: ['register' => $register, 'schema' => $schema], ownerUid: $ownerUid),
					'documentId' => $documentId,
				]
			);

			return array_map(fn (mixed $result): array => $this->consentData(result: $result), array_values((array) $results));
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to get consents for document: ' . $e->getMessage(),
				['documentId' => $documentId, 'exception' => $e]
			);
			throw new Exception('Failed to get consents for document: ' . $e->getMessage(), 0, $e);
		}//end try

	}//end getConsentsByDocument()

	/**
	 * The register and schema a consent search is scoped to, narrowed to one owner when given.
	 *
	 * Security (H1): a non-admin caller passes its own UID, so users cannot enumerate
	 * consent records that belong to other users via the byDocument endpoint.
	 *
	 * @param array<string, string> $scope    The `register` and `schema` of the search.
	 * @param string|null           $ownerUid The owner the search is limited to, null for every owner.
	 *
	 * @return array<string, string> The `@self` scope.
	 */
	private function ownerScope(array $scope, ?string $ownerUid): array {
		if ($ownerUid !== null) {
			$scope['owner'] = $ownerUid;
		}

		return $scope;

	}//end ownerScope()

	/**
	 * The data of one search result: an entity's object, or the row itself.
	 *
	 * @param mixed $result An ObjectEntity or a plain row.
	 *
	 * @return array<string, mixed> The consent record.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	private function consentData(mixed $result): array {
		if (is_object($result) === true && method_exists($result, 'getObject') === true) {
			return $result->getObject();
		}

		return (array) $result;

	}//end consentData()
}//end class
