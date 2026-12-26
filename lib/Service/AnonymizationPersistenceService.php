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
 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Audit\DocumentActionAudit;
use Exception;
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
	use AnonymizationLinkShape;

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
			$linkId = $this->saveLink(fileId: $fileId, source: ['node' => $sourceNode, 'result' => $resultInfo]);
			if ($linkId !== null) {
				$resultInfo['anonymizationLinkId'] = $linkId;
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'recordAnonymizationLink failed; anonymisation result is unaffected: ' . $e->getMessage(),
				['fileId' => $fileId, 'exception' => $e]
			);
		}//end try

		return $resultInfo;
	}//end recordAnonymizationLink()

	/**
	 * Save the anonymisation link object and note it in the log.
	 *
	 * @param int                                              $fileId The anonymised file.
	 * @param array{node: mixed, result: array<string, mixed>} $source The source node (when known) and the anonymisation result.
	 *
	 * @return string|null The saved link's id, when one came back.
	 */
	private function saveLink(int $fileId, array $source): ?string {
		$objectService = $this->locator->get(className: 'OCA\OpenRegister\Service\ObjectService');
		$object        = $this->applySourceNodeMetadata(
			object: $this->buildLinkObject(objectService: $objectService, fileId: $fileId, resultInfo: $source['result']),
			sourceNode: $source['node']
		);

		$saved = $objectService->saveObject(
			object: $object,
			options: $this->linkSaveOptions(actor: new SaveActor(unowned: true)),
			_rbac: false
		);
		$linkId = $this->extractSavedObjectId(saved: $saved);

		$this->noteLinkRecorded(fileId: $fileId, object: $object);

		return $linkId;

	}//end saveLink()

	/**
	 * Say on the source document's own trail, and in the log, that it was anonymised.
	 *
	 * The trail entry is specify-capability-rows REQ-SCR-007. Best-effort like the
	 * link: the audit never throws for a failed write.
	 *
	 * @param int                  $fileId The source file.
	 * @param array<string, mixed> $object The link as saved (anonymizedFileId, runCount).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function noteLinkRecorded(int $fileId, array $object): void {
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

	}//end noteLinkRecorded()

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
			options: $this->linkSaveOptions(),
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
				options: $this->linkSaveOptions(),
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
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-4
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
				target: ['documentId' => $documentId, 'register' => $config['register'], 'schema' => $config['schema']]
			);
		}

		$resultInfo['createdConsents'] = $createdConsents;
		return $resultInfo;
	}//end createConsentsForUnredactedEntities()

	/**
	 * Create the publicationConsent record for one unredacted entity.
	 *
	 * $target names the anonymised document the consent belongs to (`documentId`)
	 * and the resolved consent register and schema.
	 *
	 * @param array<string, mixed>                                        $entry  The unredacted-entity entry.
	 * @param array{documentId: string, register: string, schema: string} $target The document, register and schema.
	 *
	 * @return array<string, mixed> The created-consent descriptor, or its structured failure entry.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
	 */
	private function createOneConsent(array $entry, array $target): array {
		$entityText = (string)($entry['entityText'] ?? '');

		try {
			$consent = $this->consentService->createConsentRequest(
				documentId: $target['documentId'],
				entityType: (string)($entry['entityType'] ?? ''),
				entityText: $entityText,
				register: $target['register'],
				schema: $target['schema'],
				extra: $this->consentExtra(entry: $entry)
			);

			return self::createdOutcome(entry: $entry, consent: $consent);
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
	 * The outcome row for a consent request that was created.
	 *
	 * @param array<string, mixed> $entry   The unredacted entity.
	 * @param array<string, mixed> $consent The stored consent request.
	 *
	 * @return array<string, mixed> The entity, the consent id and status, and action `created`.
	 */
	private static function createdOutcome(array $entry, array $consent): array {
		return [
			'entityId' => ($entry['entityId'] ?? null),
			'entityText' => (string)($entry['entityText'] ?? ''),
			'consentId' => ($consent['id'] ?? $consent['uuid'] ?? null),
			'consentStatus' => ($consent['consentStatus'] ?? 'pending'),
			'action' => 'created',
		];

	}//end createdOutcome()

	/**
	 * The extra fields a consent request carries: the publication bases and any contact details.
	 *
	 * @param array<string, mixed> $entry The unredacted-entity entry.
	 *
	 * @return array<string, mixed> The extra fields.
	 */
	private function consentExtra(array $entry): array {
		$extra = [
			'publicationBases' => ($entry['publicationBases'] ?? []),
		];

		if (empty($entry['contactEmail']) === false) {
			$extra['contactEmail'] = (string)$entry['contactEmail'];
		}

		if (empty($entry['contactAddress']) === false) {
			$extra['contactAddress'] = (string)$entry['contactAddress'];
		}

		return $extra;

	}//end consentExtra()
}//end class
