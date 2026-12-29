<?php

/**
 * ConsentRecordWriter — OpenRegister persistence for the consent workflow.
 *
 * Owns every OpenRegister read/write behind `ConsentService::createConsentRequest()`:
 * the idempotency lookup on `(documentId, entityKey|entityText, scope=document)`,
 * the idempotent-re-submit update path, and the create path.
 *
 * The two write paths share one "request context" array, documented on
 * {@see ConsentRecordWriter::createNewConsent()}, which carries the caller's
 * inputs plus the already-resolved policy-match discriminators. Passing that
 * context keeps the write signatures small and keeps the policy vocabulary
 * (which rule kinds exist) in ConsentService, where the matcher lives.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/consent-management/spec.md
 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Service\Support\ConsentRecordRules;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Persistence layer for publicationConsent workflow records.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/consent-management/spec.md
 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-1
 */
class ConsentRecordWriter {

	/**
	 * Workflow-state fields that MUST NOT be overwritten on update.
	 *
	 * @var string[]
	 */
	private const PRESERVED_FIELDS = [
		'notificationStatus',
		'notificationSentAt',
		'objectionDeadline',
		'objectionReceivedAt',
		'objectionReason',
		'consentStatus',
		'publicationDecision',
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for error reporting.
	 * @param OpenRegisterAccess $openRegister The app manager and container that reach OpenRegister.
	 * @param ConsentRecordRules $rules The deadline, notes, scope and referent rules a record is built and checked by.
	 * @param ObjectResultExtractor $resultExtractor Coerces OpenRegister results to rows.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterAccess $openRegister,
		private readonly ConsentRecordRules $rules,
		private readonly ObjectResultExtractor $resultExtractor = new ObjectResultExtractor(),
	) {

	}//end __construct()

	/**
	 * Assert that OpenRegister is installed and reachable.
	 *
	 * Callers use this to fail fast, before any other work, exactly where the
	 * pre-extraction code resolved the ObjectService up front.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If OpenRegister is not available.
	 *
	 * @spec exclude infrastructure guard — asserts OpenRegister availability, no product behaviour
	 */
	public function requireOpenRegister(): void {
		$this->getObjectService();

	}//end requireOpenRegister()

	/**
	 * Validate publication consent data against the scope rules.
	 *
	 * @param array<string, mixed> $data Consent data to validate.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When data violates scope constraints.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
	 */
	public function validatePublicationConsentData(array $data): void {
		$this->rules->referentValidator->validatePublicationConsentData(data: $data);

	}//end validatePublicationConsentData()

	/**
	 * Load a consent record's plain data by UUID.
	 *
	 * @param string $consentId The consent object UUID.
	 * @param string $register The register ID.
	 * @param string $schema The schema ID.
	 *
	 * @return array<string, mixed> The record's stored data.
	 *
	 * @throws Exception When the record does not exist.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function loadConsentRecord(string $consentId, string $register, string $schema): array {
		$object = $this->getObjectService()->find(
			id: $consentId,
			options: new ObjectFindOptions(register: $register, schema: $schema)
		);

		if ($object === null) {
			throw new Exception('Consent record not found: ' . $consentId);
		}

		return $object->getObject();
	}//end loadConsentRecord()

	/**
	 * Look up an existing scope=document consent record by idempotency key.
	 *
	 * Primary key: (documentId, entityKey, scope=document).
	 * Fallback key when entityKey is null: (documentId, entityText, scope=document).
	 * scope=entity records are excluded from matching.
	 *
	 * @param array<string, mixed> $context The consent-request context: documentId, entityKey
	 *                                      (OR entity UUID, or null), entityText, register and schema.
	 *
	 * @return array<string, mixed>|null Existing record data or null if not found.
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-1
	 */
	public function findExistingConsent(array $context): ?array {
		$filter = $this->buildIdempotencyFilter(context: $context);

		try {
			$results = $this->getObjectService()->searchObjects(query: $filter);
		} catch (Exception $e) {
			// A failed lookup is non-fatal — fall through to create path.
			$this->logger->warning(
				message: 'ConsentService: idempotency lookup failed, falling through to create',
				context: ['documentId' => $context['documentId'], 'error' => $e->getMessage()]
			);
			return null;
		}

		foreach ($this->resultExtractor->extractRows(result: $results) as $data) {
			// Belt-and-braces: confirm scope=document (the filter should have
			// already excluded scope=entity, but defence-in-depth matters here).
			if (($data['scope'] ?? 'document') !== 'entity') {
				return $data;
			}
		}

		return null;
	}//end findExistingConsent()

	/**
	 * Build the idempotency-lookup filter.
	 *
	 * @param array<string, mixed> $context The consent-request context: documentId, entityKey,
	 *                                      entityText, register and schema.
	 *
	 * @return array<string, mixed> The searchObjects() query.
	 */
	private function buildIdempotencyFilter(array $context): array {
		$entityKey = $context['entityKey'];
		$filter = [
			'@self' => [
				'register' => $context['register'],
				'schema' => $context['schema'],
			],
			'documentId' => $context['documentId'],
			'scope' => 'document',
		];

		if ($entityKey !== null && $entityKey !== '') {
			$filter['entityKey'] = $entityKey;
			return $filter;
		}

		$filter['entityText'] = $context['entityText'];
		return $filter;
	}//end buildIdempotencyFilter()

	/**
	 * Update an existing consent record (idempotent re-submit path).
	 *
	 * Preserves workflow state fields; updates operator-set fields.
	 * Re-evaluates policyMatch: sets it if newly applicable, never clears it.
	 *
	 * @param array<string, mixed> $existing Current record data.
	 * @param array<string, mixed> $context The consent-request context, including the register and schema.
	 *
	 * @return array<string, mixed> Updated record with `wasUpdated: true`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-2
	 */
	public function updateExistingConsent(array $existing, array $context): array {
		$updated = $this->mergeResubmission(existing: $existing, context: $context);

		$savedObject = $this->getObjectService()->saveObject(
			object: $updated,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $context['register'], schema: $context['schema'])),
			_rbac: false
		);

		$this->logger->info(
			message: 'Consent request updated (idempotent re-submit)',
			context: ['documentId' => $updated['documentId'] ?? '']
		);

		$result = $savedObject->getObject();
		$result['wasUpdated'] = true;
		return $result;
	}//end updateExistingConsent()

	/**
	 * Merge a re-submitted request into the stored record.
	 *
	 * Operator-set fields take the new values, the policy match is set when
	 * newly applicable and never cleared, and workflow fields keep their
	 * stored values.
	 *
	 * @param array<string, mixed> $existing Current record data.
	 * @param array<string, mixed> $context The consent-request context.
	 *
	 * @return array<string, mixed> The record to save.
	 */
	private function mergeResubmission(array $existing, array $context): array {
		// Start from the preserved record so all stored values survive.
		$updated = $existing;

		// Update operator-set fields.
		$updated['entityType'] = $context['entityType'];

		// Resolve legalBasis + notes from publicationBases.
		[$legalBasis, $additionalBases] = $this->splitPublicationBases(publicationBases: $context['publicationBases']);
		if ($legalBasis !== null) {
			$updated['legalBasis'] = $legalBasis;
		}

		$updated['notes'] = $this->rules->notesHelper->updateSentinelRegion(
			currentNotes: (string)($existing['notes'] ?? ''),
			additionalBases: $additionalBases
		);

		$updated = $this->withNewPolicyMatch(record: $this->withContacts(record: $updated, context: $context), context: $context);

		return $this->withPreservedFields(updated: $updated, existing: $existing);
	}//end mergeResubmission()

	/**
	 * Split the publication bases into the legal basis and the bases that go to the notes.
	 *
	 * @param array<int, string> $publicationBases The bases, the first one being the legal basis.
	 *
	 * @return array{0: string|null, 1: array<int, string>} The truncated legal basis (null when there are no
	 *                                                      bases) and the additional bases.
	 */
	private function splitPublicationBases(array $publicationBases): array {
		if (count($publicationBases) === 0) {
			return [null, []];
		}

		return [
			$this->rules->notesHelper->truncateAtWordBoundary(value: $publicationBases[0]),
			array_slice(array: $publicationBases, offset: 1),
		];
	}//end splitPublicationBases()

	/**
	 * Set the contact email and address the context carries.
	 *
	 * @param array<string, mixed> $record  The record being built.
	 * @param array<string, mixed> $context The submission context.
	 *
	 * @return array<string, mixed> The record with the given contact fields.
	 */
	private function withContacts(array $record, array $context): array {
		if ($context['contactEmail'] !== null) {
			$record['contactEmail'] = $context['contactEmail'];
		}

		if ($context['contactAddress'] !== null) {
			$record['contactAddress'] = $context['contactAddress'];
		}

		return $record;
	}//end withContacts()

	/**
	 * Set the policy match on a resubmitted record that has none yet.
	 *
	 * Re-evaluate pre-emption discriminator: set policyMatch when newly
	 * applicable; never clear it when previously set (D2). Persist the
	 * matchKind marker alongside it so the standing-consent carve-out in
	 * ConsentUpdateHandler can fire on the idempotent-update path too.
	 *
	 * @param array<string, mixed> $record  The resubmitted record.
	 * @param array<string, mixed> $context The submission context.
	 *
	 * @return array<string, mixed> The record with the match when it applies.
	 */
	private function withNewPolicyMatch(array $record, array $context): array {
		if ($context['policyMatchUuid'] !== null && ($record['policyMatch'] ?? null) === null) {
			$record['policyMatch'] = $context['policyMatchUuid'];
			$record['matchKind'] = (string)$context['policyMatchKind'];
		}

		return $record;
	}//end withNewPolicyMatch()

	/**
	 * Keep the stored workflow fields; a resubmission never overwrites them.
	 *
	 * @param array<string, mixed> $updated  The resubmitted record.
	 * @param array<string, mixed> $existing The stored record.
	 *
	 * @return array<string, mixed> The record with the stored workflow fields.
	 */
	private function withPreservedFields(array $updated, array $existing): array {
		foreach (self::PRESERVED_FIELDS as $field) {
			if (isset($existing[$field]) === true) {
				$updated[$field] = $existing[$field];
			}
		}

		return $updated;
	}//end withPreservedFields()

	/**
	 * Store how a consent request went on its record: the channel, when, and the
	 * objection deadline counted from then; or why nothing was sent.
	 *
	 * @param array<string, mixed> $record   The stored record (carries its id).
	 * @param array<string, mixed> $fields   The outcome fields.
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 *
	 * @return array<string, mixed> The record as stored.
	 *
	 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/specs/consent-management/spec.md
	 */
	public function recordNotification(array $record, array $fields, string $register, string $schema): array {
		$updated = array_replace($record, $fields);
		unset($updated['wasUpdated']);

		$savedObject = $this->getObjectService()->saveObject(
			object: $updated,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		return $savedObject->getObject();
	}//end recordNotification()

	/**
	 * Create a brand-new consent record.
	 *
	 * On the WOO fall-through path (no policy match) the record is created with
	 * notificationStatus=pending and a computed objectionDeadline. No email or
	 * postal notification is dispatched (CONS-049).
	 *
	 * On a standing-consent match the record is instead pre-empted — see
	 * {@see buildNewConsentPayload()} — and carries no objection deadline.
	 *
	 * The `$context` array carries the caller's inputs plus the resolved
	 * policy discriminators:
	 *   - `documentId`, `entityType`, `entityText` (string)
	 *   - `entityKey`, `contactEmail`, `contactAddress` (string|null)
	 *   - `publicationBases` (string[]): [0] → legalBasis, [1..] → notes sentinel
	 *   - `policyMatchUuid`, `policyMatchKind` (string|null): any policy match
	 *   - `standingConsentUuid` (string|null): set only when the match was a
	 *     standing consent, i.e. the only kind persisted on a new record
	 *   - `register`, `schema` (string): where the record is written
	 *
	 * @param array<string, mixed> $context The consent-request context.
	 *
	 * @return array<string, mixed> Created record with `wasUpdated: false`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-5
	 */
	public function createNewConsent(array $context): array {
		$consentData = $this->buildNewConsentPayload(context: $context);

		// Service-level scope contract (publication-consent-policy-fields
		// task 5): the schema cannot express "matchRules required when
		// scope=entity but forbidden when scope=document". The validator
		// throws InvalidArgumentException on violations, which the
		// controller surfaces as HTTP 400.
		$this->rules->scopeValidator->assertValid($consentData);

		// Save WITHOUT the bypass flags so OpenRegister stamps `@self.owner`
		// from the session user — that ownership stamp is what the read guard
		// in `ConsentController::canAccessConsent()` later compares against,
		// and it is the half of #283 that this call really delivers.
		//
		// ⚠️ The word "RBAC" was in this comment and has been removed: the
		// `publicationConsent` schema declares `"authorization": null`, so
		// OpenRegister's per-object RBAC permits this write for anyone
		// authenticated. Ownership is RECORDED here, not ENFORCED here.
		$savedObject = $this->getObjectService()->saveObject(
			object: $consentData,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $context['register'], schema: $context['schema']))
		);

		$this->logger->info(
			message: 'Consent request created',
			context: ['documentId' => $context['documentId']]
		);

		$result = $savedObject->getObject();
		$result['wasUpdated'] = false;
		return $result;
	}//end createNewConsent()

	/**
	 * Assemble the payload for a brand-new consent record.
	 *
	 * Two mutually exclusive outcomes, both mandated by the canonical specs:
	 *
	 * - **No policy match** — the WOO objection workflow runs:
	 *   `consentStatus/publicationDecision/notificationStatus: "pending"` plus a
	 *   computed `objectionDeadline` (`entity-publication-policies`, scenario
	 *   "No policy match falls through to WOO workflow").
	 * - **Standing-consent match** — the record is policy-pre-empted:
	 *   `consentStatus: "consent_given"`, `publicationDecision:
	 *   "publish_with_consent"`, `notificationStatus: "skipped"` and NO
	 *   objection deadline (`consent-management`, scenario "Standing-consent
	 *   match resolves to existing 'consent_given' status"; and
	 *   `entity-publication-policies`, scenario "Standing consent match
	 *   short-circuits when no prohibition match").
	 *
	 * The pre-empted branch was previously unimplemented: every new record got
	 * the `pending` triple, so a matched standing consent silently started the
	 * WOO objection clock it is supposed to short-circuit. A prohibition match
	 * never reaches here — it aborts in `ConsentService` with a
	 * `PolicyRejectedException` — so `standingConsentUuid` is the only match
	 * kind this method has to resolve.
	 *
	 * @param array<string, mixed> $context The consent-request context.
	 *
	 * @return array<string, mixed> The payload to persist.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function buildNewConsentPayload(array $context): array {
		$deadline = $this->rules->deadlineChecker->calculateDeadline();
		$basisFields = $this->basisFields(context: $context);

		$consentData = $this->withStandingConsentPreEmption(
			consentData: $this->pendingConsent(context: $context, deadline: $deadline),
			context: $context
		);

		$entityKey = $context['entityKey'];
		if ($entityKey !== null && $entityKey !== '') {
			$consentData['entityKey'] = $entityKey;
		}

		return $this->withContacts(record: array_merge($consentData, $basisFields), context: $context);
	}//end buildNewConsentPayload()

	/**
	 * The legal basis and notes of a new record, from its publication bases.
	 *
	 * @param array<string, mixed> $context The submission context.
	 *
	 * @return array<string, string> The legal basis when there is one, and the notes when they are not empty.
	 */
	private function basisFields(array $context): array {
		[$legalBasis, $additionalBases] = $this->splitPublicationBases(publicationBases: $context['publicationBases']);
		$notes = $this->rules->notesHelper->updateSentinelRegion(
			currentNotes: '',
			additionalBases: $additionalBases
		);

		$fields = [];
		if ($legalBasis !== null) {
			$fields['legalBasis'] = $legalBasis;
		}

		if ($notes !== '') {
			$fields['notes'] = $notes;
		}

		return $fields;
	}//end basisFields()

	/**
	 * A new record as it starts: pending, with the objection deadline.
	 *
	 * @param array<string, mixed> $context  The submission context.
	 * @param \DateTime            $deadline The objection deadline.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function pendingConsent(array $context, \DateTime $deadline): array {
		return [
			'documentId' => $context['documentId'],
			'entityType' => $context['entityType'],
			'entityText' => $context['entityText'],
			'scope' => 'document',
			'notificationStatus' => 'pending',
			'consentStatus' => 'pending',
			'publicationDecision' => 'pending',
			'objectionDeadline' => $deadline->format(format: 'c'),
		];
	}//end pendingConsent()

	/**
	 * Apply standing-consent pre-emption to a new-record payload.
	 *
	 * A standing consent short-circuits the WOO objection workflow: the record
	 * is born in its terminal state and carries no objection deadline. Both
	 * canonical specs state the same triple —
	 * `consentStatus: "consent_given"`, `publicationDecision:
	 * "publish_with_consent"`, `notificationStatus: "skipped"`, with
	 * `objectionDeadline: null` and `policyMatch` referencing the rule.
	 *
	 * No-op when the entity matched no standing consent, in which case the
	 * caller's WOO defaults (`pending` + computed deadline) stand.
	 *
	 * @param array<string, mixed> $consentData The payload assembled so far.
	 * @param array<string, mixed> $context The consent-request context.
	 *
	 * @return array<string, mixed> The payload, pre-empted where applicable.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function withStandingConsentPreEmption(array $consentData, array $context): array {
		if ($context['standingConsentUuid'] === null) {
			return $consentData;
		}

		$consentData['consentStatus'] = 'consent_given';
		$consentData['publicationDecision'] = 'publish_with_consent';
		$consentData['notificationStatus'] = 'skipped';
		unset($consentData['objectionDeadline']);

		$consentData['policyMatch'] = $context['standingConsentUuid'];

		// Persist the match discriminator so the standing-consent carve-out in
		// ConsentUpdateHandler::guardPolicyPreemptedTransition can fire (PR #147
		// Thread B regression: the carve-out keyed on `matchKind`, which was
		// never persisted here, so the operator override on publicationDecision
		// was 400-locked).
		$consentData['matchKind'] = (string)$context['policyMatchKind'];

		return $consentData;
	}//end withStandingConsentPreEmption()

	/**
	 * Get the ObjectService from OpenRegister.
	 *
	 * @return \OCA\OpenRegister\Service\ObjectService The ObjectService instance.
	 *
	 * @throws RuntimeException If OpenRegister is not available.
	 */
	private function getObjectService(): \OCA\OpenRegister\Service\ObjectService {
		if (in_array(needle: 'openregister', haystack: $this->openRegister->apps->getInstalledApps(), strict: true) === true) {
			return $this->openRegister->container->get(id: 'OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException(message: 'OpenRegister service is not available.');
	}//end getObjectService()
}//end class
