<?php

/**
 * Anonymization Persistence Service
 *
 * Persists the by-products of a successful anonymisation run: the idempotent
 * source↔anonymised file link in OpenRegister, and the publicationConsent
 * records for entities the operator chose to publish unredacted. Both are
 * best-effort — the anonymised file already exists when they run, so a
 * persistence failure never alters the anonymise response.
 *
 * Extracted verbatim from AnonymizationService.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 * @spec openspec/changes/publication-clearance-anonymise-payload/tasks.md#task-3
 * @spec openspec/changes/publication-clearance-anonymise-payload/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Audit\DocumentActionAudit;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Records the anonymisation link and the unredacted-publication consents.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 */
class AnonymizationPersistenceService {
	/**
	 * Constructor for AnonymizationPersistenceService
	 *
	 * @param LoggerInterface $logger Logger for best-effort persistence failures.
	 * @param OpenRegisterServiceLocator $locator Resolver for OpenRegister services and mappers.
	 * @param ConsentCrudService $consentCrud Consent CRUD service for register/schema config.
	 * @param ConsentService $consentService Consent service for creating publication consents.
	 * @param DocumentActionAudit|null $audit Writes the anonymisation into the source document's trail; null writes nothing.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterServiceLocator $locator,
		private readonly ConsentCrudService $consentCrud,
		private readonly ConsentService $consentService,
		private readonly ?DocumentActionAudit $audit = null,
	) {

	}//end __construct()

	/**
	 * Persist or update the mapping between a source file and its anonymised counterpart.
	 *
	 * Idempotent UPSERT keyed on `sourceFileId`: the first successful
	 * anonymisation of a file creates an `anonymizationLink` object in the
	 * `document` register; every subsequent re-anonymisation of the same
	 * source file updates that same record (preserving its `@self`, which
	 * triggers OpenRegister's update path) and increments `runCount`. Both
	 * `sourceFileId` and `anonymizedFileId` are facetable on the schema so
	 * OR's search API resolves the link in both directions.
	 *
	 * Best-effort: the anonymised file already exists and the run has
	 * succeeded, so a persistence failure here MUST NOT abort or alter the
	 * response. Failures are caught, logged at warning level, and the
	 * unmodified `$resultInfo` is returned (without an `anonymizationLinkId`
	 * key).
	 *
	 * @param int $fileId The source (unanonymised) Nextcloud file ID.
	 * @param mixed $sourceNode The source file node (used for name/path/owner metadata).
	 * @param array<string, mixed> $resultInfo Current result; carries anonymizedFileId/Name/Path + replacementCount.
	 *
	 * @return array<string, mixed> The `$resultInfo`, enriched with `anonymizationLinkId` on success.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function recordAnonymizationLink(int $fileId, mixed $sourceNode, array $resultInfo): array {
		try {
			$objectService = $this->locator->get(
				className: 'OCA\OpenRegister\Service\ObjectService'
			);

			$object = $this->buildLinkObject(
				objectService: $objectService,
				fileId: $fileId,
				resultInfo: $resultInfo
			);
			$object = $this->applySourceNodeMetadata(object: $object, sourceNode: $sourceNode);

			$saved = $objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: 'filinq', schema: 'anonymizationLink'),
					actor: new SaveActor(unowned: true)
				),
				_rbac: false
			);
			$linkId = $this->extractSavedObjectId(saved: $saved);
			if ($linkId !== null) {
				$resultInfo['anonymizationLinkId'] = $linkId;
			}

			// The source document's own trail says it was anonymised
			// (specify-capability-rows REQ-SCR-007). Best-effort like the
			// link: the audit never throws for a failed write.
			$this->audit?->record(
				fileId: $fileId,
				action: 'anonymised',
				context: ['anonymizedFileId' => $object['anonymizedFileId'], 'runCount' => $object['runCount']]
			);

			$this->logger->info(
				'Anonymisation link recorded',
				[
					'sourceFileId' => $fileId,
					'anonymizedFileId' => $object['anonymizedFileId'],
					'runCount' => $object['runCount'],
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'recordAnonymizationLink failed; anonymisation result is unaffected: ' . $e->getMessage(),
				['fileId' => $fileId, 'exception' => $e]
			);
		}//end try

		return $resultInfo;
	}//end recordAnonymizationLink()

	/**
	 * Point a source file's anonymisation link at the key its last run kept.
	 *
	 * A second write after recordAnonymizationLink(), because the key names the
	 * link and so can only be stored once the link has a uuid. The existing
	 * record is written back whole with its `@self`, which is OpenRegister's
	 * update path, so nothing else on the link changes and `runCount` does not
	 * move. An empty `$mappingRef` says the last run kept no key.
	 *
	 * Unlike recordAnonymizationLink() this one throws: a link that points at a
	 * deleted key, or at none while one exists, is exactly the drift the caller
	 * has to report rather than swallow.
	 *
	 * @param int $fileId The source Nextcloud file id.
	 * @param string $mappingRef The pseudonymMap uuid, or '' for none.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the link cannot be found or written.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	public function setMappingRef(int $fileId, string $mappingRef): void {
		$objectService = $this->locator->get(className: 'OCA\OpenRegister\Service\ObjectService');
		$existing = $this->existingLink(objectService: $objectService, fileId: $fileId);

		if ($existing === [] || (int) ($existing['sourceFileId'] ?? 0) !== $fileId) {
			throw new RuntimeException('No anonymisation link for file ' . $fileId . ' to point at its key.');
		}

		$existing['mappingRef'] = $mappingRef;
		$objectService->saveObject(
			object: $existing,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'filinq', schema: 'anonymizationLink')),
			_rbac: false
		);

	}//end setMappingRef()

	/**
	 * Record what the run did to the file's image content on its link.
	 *
	 * Only `imageRedactionPending` and `burnedRegionCount` are written, on the
	 * link the run just wrote. Best-effort like the link itself: the run's own
	 * result already carries the flag, so a failed write is logged, never
	 * turned into a clean success.
	 *
	 * @param int                  $fileId The source Nextcloud file id.
	 * @param array<string, mixed> $fields `imageRedactionPending` and `burnedRegionCount`.
	 *
	 * @return bool True when the link was updated.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.3
	 */
	public function recordImageRedaction(int $fileId, array $fields): bool {
		$fields = array_intersect_key($fields, ['imageRedactionPending' => true, 'burnedRegionCount' => true]);
		try {
			$objectService = $this->locator->get(className: 'OCA\OpenRegister\Service\ObjectService');
			$existing = $this->existingLink(objectService: $objectService, fileId: $fileId);
			if ($fields === [] || (int) ($existing['sourceFileId'] ?? 0) !== $fileId) {
				return false;
			}

			$objectService->saveObject(
				object: array_merge($existing, $fields),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'filinq', schema: 'anonymizationLink')),
				_rbac: false
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[AnonymizationPersistenceService] could not record the image redaction state on the link',
				['fileId' => $fileId, 'error' => $e->getMessage()]
			);

			return false;
		}//end try

		return true;

	}//end recordImageRedaction()

	/**
	 * Create publicationConsent records for each unredacted entity after a successful anonymise run.
	 *
	 * Calls ConsentService::createConsentRequest() once per entry. Any consent-creation
	 * failure is logged but does NOT abort the response — the consent failure is surfaced as
	 * a structured error entry in createdConsents[].
	 *
	 * @param array<string, mixed> $resultInfo Current anonymization result.
	 * @param array<int, array<string, mixed>> $unredactedEntities Validated unredacted-entity entries.
	 *
	 * @return array<string, mixed> Result enriched with createdConsents[] field.
	 *
	 * @spec openspec/changes/publication-clearance-anonymise-payload/tasks.md#task-3
	 * @spec openspec/changes/publication-clearance-anonymise-payload/tasks.md#task-4
	 */
	public function createConsentsForUnredactedEntities(array $resultInfo, array $unredactedEntities): array {
		$config = $this->consentCrud->getConsentConfig();
		if ($config === null) {
			$this->logger->warning(
				'Publication consent register/schema not configured; skipping consent creation for unredacted entities.'
			);
			$resultInfo['createdConsents'] = [];
			return $resultInfo;
		}

		$documentId = (string)($resultInfo['anonymizedFileId'] ?? '');
		$createdConsents = [];

		foreach ($unredactedEntities as $entry) {
			$createdConsents[] = $this->createOneConsent(
				entry: $entry,
				documentId: $documentId,
				config: $config
			);
		}

		$resultInfo['createdConsents'] = $createdConsents;
		return $resultInfo;
	}//end createConsentsForUnredactedEntities()

	/**
	 * Create the publicationConsent record for one unredacted entity.
	 *
	 * @param array<string, mixed> $entry The unredacted-entity entry.
	 * @param string $documentId The anonymised document id the consent belongs to.
	 * @param array<string, string> $config Resolved consent register/schema configuration.
	 *
	 * @return array<string, mixed> The created-consent descriptor, or its structured failure entry.
	 *
	 * @spec openspec/changes/publication-clearance-anonymise-payload/tasks.md#task-3
	 */
	private function createOneConsent(array $entry, string $documentId, array $config): array {
		$entityText = (string)($entry['entityText'] ?? '');
		$extra = [
			'publicationBases' => ($entry['publicationBases'] ?? []),
		];

		if (empty($entry['contactEmail']) === false) {
			$extra['contactEmail'] = (string)$entry['contactEmail'];
		}

		if (empty($entry['contactAddress']) === false) {
			$extra['contactAddress'] = (string)$entry['contactAddress'];
		}

		try {
			$consent = $this->consentService->createConsentRequest(
				documentId: $documentId,
				entityType: (string)($entry['entityType'] ?? ''),
				entityText: $entityText,
				register: $config['register'],
				schema: $config['schema'],
				extra: $extra
			);

			return [
				'entityId' => ($entry['entityId'] ?? null),
				'entityText' => $entityText,
				'consentId' => ($consent['id'] ?? $consent['uuid'] ?? null),
				'consentStatus' => ($consent['consentStatus'] ?? 'pending'),
				'action' => 'created',
			];
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to create consent for unredacted entity: ' . $e->getMessage(),
				['entityText' => $entityText, 'exception' => $e]
			);

			return [
				'entityId' => ($entry['entityId'] ?? null),
				'entityText' => $entityText,
				'action' => 'failed',
				'error' => 'Consent creation failed.',
			];
		}//end try

	}//end createOneConsent()

	/**
	 * Build the anonymizationLink object, reusing the existing record when present.
	 *
	 * @param mixed $objectService OpenRegister ObjectService.
	 * @param int $fileId The source Nextcloud file id.
	 * @param array<string, mixed> $resultInfo The anonymise result.
	 *
	 * @return array<string, mixed> The object ready to be saved.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function buildLinkObject(mixed $objectService, int $fileId, array $resultInfo): array {
		$object = $this->linkForRun(
			fileId: $fileId,
			existing: $this->existingLink(objectService: $objectService, fileId: $fileId)
		);
		$object = $this->applyRunResult(object: $object, resultInfo: $resultInfo);
		$object = $this->applyVerification(
			object: $object,
			verification: ($resultInfo['redactionVerification'] ?? null)
		);

		// Tag counts, loss reasons and per-type entity counts only, never an entity value; absent when the run recorded none.
		// The review rendition names the reviewed PDF (REQ-DDARW-012); absent when none was prepared.
		$recorded = ['structurePreservation' => true, 'entityTypeCounts' => true, 'reviewRendition' => true];
		return array_merge($object, array_intersect_key($resultInfo, $recorded));
	}//end buildLinkObject()

	/**
	 * The stored link of a source file, read by slug.
	 *
	 * @param mixed $objectService OpenRegister's ObjectService.
	 * @param int $fileId The source file id.
	 *
	 * @return array<string, mixed> The first matching link's data including its `@self`, or [] when there is none.
	 */
	private function existingLink(mixed $objectService, int $fileId): array {
		// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
		// `searchObjects` answers `filinq` / `anonymizationLink` with zero
		// rows and no error, so `$existing` was always empty: `runCount`
		// stayed 1 and re-anonymising the same source file wrote a new link
		// row every time instead of updating the one already there.
		//
		// The `@self` literal in linkForRun() belongs to the SAVED OBJECT,
		// not to a query, and must stay.
		$results = (new SlugSearch(objects: $objectService))->search(
			register: 'filinq',
			schema: 'anonymizationLink',
			filters: ['sourceFileId' => $fileId]
		);

		$candidate = null;
		if (is_array($results) === true) {
			$candidate = ($results[0] ?? null);
		}

		if (is_array($candidate) === true) {
			return $candidate;
		}

		if (is_object($candidate) === true) {
			return $this->extractObjectPayload(candidate: $candidate);
		}

		return [];
	}//end existingLink()

	/**
	 * The link to update with this run: the stored link of this file with its run count raised, or a new one.
	 *
	 * @param int $fileId The source file id.
	 * @param array<string, mixed> $existing The stored link, or [] when there is none.
	 *
	 * @return array<string, mixed> The link object before this run's fields are set.
	 */
	private function linkForRun(int $fileId, array $existing): array {
		// An empty link, or one without a file id, never matches a file id.
		if ((int) ($existing['sourceFileId'] ?? -1) !== $fileId) {
			return [
				'@self' => [
					'register' => 'filinq',
					'schema' => 'anonymizationLink',
				],
				'sourceFileId' => $fileId,
				'runCount' => 1,
			];
		}

		$existing['runCount'] = ((int)($existing['runCount'] ?? 0) + 1);
		return $existing;
	}//end linkForRun()

	/**
	 * Set the anonymised file's metadata and the run stats on the link.
	 *
	 * Only successful runs reach this method, so status is always 'anonymized'.
	 *
	 * @param array<string, mixed> $object The link object.
	 * @param array<string, mixed> $resultInfo The run result.
	 *
	 * @return array<string, mixed> The link object with the run's fields set.
	 */
	private function applyRunResult(array $object, array $resultInfo): array {
		$anonymizedName = (string)($resultInfo['anonymizedFileName'] ?? '');
		$object['anonymizedFileId'] = (int)$resultInfo['anonymizedFileId'];
		$object['anonymizedFileName'] = $anonymizedName;
		$object['anonymizedFilePath'] = (string)($resultInfo['anonymizedFilePath'] ?? '');
		$object['status'] = 'anonymized';
		$object['replacementCount'] = (int)($resultInfo['replacementCount'] ?? 0);
		$object['anonymizedAt'] = date(format: 'c');

		$extension = strtolower(pathinfo($anonymizedName, PATHINFO_EXTENSION));
		if (in_array($extension, ['pdf', 'docx', 'odt', 'txt', 'html'], true) === true) {
			$object['outputFormat'] = $extension;
		}

		return $object;
	}//end applyRunResult()

	/**
	 * Set the redaction verification verdict on the link.
	 *
	 * @param array<string, mixed> $object The link object.
	 * @param mixed $verification The run's redactionVerification, when it has one.
	 *
	 * @return array<string, mixed> The link object, with the verdict fields when a verification is present.
	 */
	private function applyVerification(array $object, mixed $verification): array {
		// 🔴 THE VERDICT IS WRITTEN EVEN WHEN IT IS `unverifiable`. An empty
		// field and a clean verdict look the same to anything that filters on
		// "was this copy checked", and one of them means nobody looked.
		if (is_array($verification) === false) {
			return $object;
		}

		$object['verificationVerdict'] = (string)($verification['verdict'] ?? '');
		$object['verificationOutputMode'] = (string)($verification['outputMode'] ?? '');
		$object['verificationRoutes'] = implode(',', (array)($verification['routesChecked'] ?? []));
		$object['verificationLeakRoutes'] = implode(
			',',
			array_column((array)($verification['findings'] ?? []), 'route')
		);
		$object['verifiedAt'] = date(format: 'c');

		return $object;
	}//end applyVerification()

	/**
	 * Apply best-effort source-node metadata (name, path, owner) to a link object.
	 *
	 * Each accessor is guarded with method_exists so the method tolerates any
	 * file-node-like object (and mocks in unit tests) without fataling.
	 *
	 * @param array<string, mixed> $object The link object being built.
	 * @param mixed $sourceNode The source file node.
	 *
	 * @return array<string, mixed> The object with any resolvable source metadata applied.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function applySourceNodeMetadata(array $object, mixed $sourceNode): array {
		if (is_object($sourceNode) === false) {
			return $object;
		}

		$object = $this->withSourceNames(object: $object, sourceNode: $sourceNode);

		$owner = $this->ownerOf(sourceNode: $sourceNode);
		if ($owner !== null && method_exists(object_or_class: $owner, method: 'getUID') === true) {
			$object['anonymizedBy'] = (string)$owner->getUID();
		}

		return $object;
	}//end applySourceNodeMetadata()

	/**
	 * Apply the source node's name and path, where the node offers them.
	 *
	 * @param array<string, mixed> $object     The link object being built.
	 * @param object               $sourceNode The source file node.
	 *
	 * @return array<string, mixed> The object with the name and path applied.
	 */
	private function withSourceNames(array $object, object $sourceNode): array {
		if (method_exists(object_or_class: $sourceNode, method: 'getName') === true) {
			$object['sourceFileName'] = (string)$sourceNode->getName();
		}

		if (method_exists(object_or_class: $sourceNode, method: 'getPath') === true) {
			$object['sourceFilePath'] = (string)$sourceNode->getPath();
		}

		return $object;
	}//end withSourceNames()

	/**
	 * The source node's owner, where the node offers one.
	 *
	 * @param object $sourceNode The source file node.
	 *
	 * @return mixed The owner, or null.
	 */
	private function ownerOf(object $sourceNode): mixed {
		if (method_exists(object_or_class: $sourceNode, method: 'getOwner') === true) {
			return $sourceNode->getOwner();
		}

		return null;
	}//end ownerOf()

	/**
	 * Read an OR entity object's payload, restoring its `@self` id when absent.
	 *
	 * @param object $candidate The OR entity object.
	 *
	 * @return array<string, mixed> The payload, or an empty array when it cannot be read.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function extractObjectPayload(object $candidate): array {
		return (new ObjectResultExtractor())->extractRow(candidate: $candidate);
	}//end extractObjectPayload()

	/**
	 * Extract the persisted object's identifier from a saveObject() return value.
	 *
	 * @param mixed $saved The value returned by ObjectService::saveObject.
	 *
	 * @return string|null The object id/uuid, or null when it cannot be determined.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function extractSavedObjectId(mixed $saved): ?string {
		return (new SavedObjectReader())->savedId(saved: $saved);
	}//end extractSavedObjectId()
}//end class
