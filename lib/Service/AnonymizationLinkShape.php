<?php

/**
 * Anonymization Link Shape
 *
 * The anonymizationLink record a run writes: read back by slug, raised or
 * started for this run, filled with the run's result and the source file's
 * metadata, and the options it is saved with.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Builds and reads the anonymizationLink record (used by AnonymizationPersistenceService).
 *
 * @spec openspec/specs/anonymization/spec.md
 */
trait AnonymizationLinkShape
{

	/**
	 * The options an anonymizationLink is saved with.
	 *
	 * @param SaveActor $actor Who the record is saved as; the caller by default.
	 *
	 * @return ObjectSaveOptions The options.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function linkSaveOptions(SaveActor $actor=new SaveActor()): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: 'filinq', schema: 'anonymizationLink'),
			actor: $actor
		);

	}//end linkSaveOptions()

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
}//end trait
