<?php

/**
 * Entity Consolidation Service
 *
 * Merges entity detections from every extracted file in a batch into a
 * single de-duplicated list. Entities are grouped by lower-cased value,
 * counted across files, and marked as "included" (subject to anonymization)
 * based on the WOO profile and a minimum-confidence threshold.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-consolidated-entity-list-endpoint
 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-2
 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\EntityConsolidationServiceInterface;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Consolidates per-file entity detections into a unified batch-level list.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
 */
class EntityConsolidationService implements EntityConsolidationServiceInterface {
	/**
	 * App config key for the high-confidence threshold.
	 *
	 * Mirrors AnonymizationService::HIGH_CONFIDENCE_THRESHOLD_KEY.
	 */
	private const HIGH_CONFIDENCE_THRESHOLD_KEY = 'filinq.prohibition.high_confidence_threshold';

	/**
	 * Default threshold value (inclusive boundary).
	 */
	private const DEFAULT_HIGH_CONFIDENCE_THRESHOLD = 0.85;

	/**
	 * App manager used to check for OpenRegister availability.
	 *
	 * @var IAppManager
	 */
	private readonly IAppManager $appManager;

	/**
	 * DI container used to resolve OpenRegister mappers at runtime.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * Constructor for EntityConsolidationService
	 *
	 * @param LoggerInterface $logger Logger for error reporting.
	 * @param WooProfileService $wooProfile Profile service describing which entity types to anonymize.
	 * @param OpenRegisterAccess $openRegister The app manager and container OpenRegister is reached through
	 * @param PolicyMatchService $policyMatch Policy matcher for per-entity prohibition lookups.
	 * @param BasesResolverService $basesResolver Resolver for suggested dossier bases.
	 * @param IAppConfig $appConfig Tenant configuration (high-confidence threshold).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly WooProfileService $wooProfile,
		OpenRegisterAccess $openRegister,
		private readonly PolicyMatchService $policyMatch,
		private readonly BasesResolverService $basesResolver,
		private readonly IAppConfig $appConfig,
	) {
		$this->appManager = $openRegister->apps;
		$this->container = $openRegister->container;

	}//end __construct()

	/**
	 * Consolidate entity detections across every extracted file in a batch.
	 *
	 * Entities below the supplied confidence threshold are kept in the
	 * result but flagged as `included => false` so the UI can still show
	 * them for manual review.
	 *
	 * Each returned entity also carries:
	 *   - `prohibitionMatch` — `null` or `{ruleId, ruleName, highConfidence}`.
	 *   - `standingConsentMatch` — `null` or `{ruleId, ruleName}`; a match pre-sets
	 *                          `included => false` (prohibitions win on conflict).
	 *   - `suggestedBases`   — array of dossier-derived Woo Art. 5 grondslag
	 *                          UUIDs/slugs (empty when no dossier is found).
	 *
	 * Both additions are non-breaking (strict superset of the pre-change shape).
	 *
	 * @param array<string, mixed> $batch Batch record whose file list should be consolidated.
	 * @param float $minConfidence Minimum confidence required for an entity to be included by default.
	 *
	 * @return array<int, array<string, mixed>> Consolidated, confidence-sorted list of entities.
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-consolidated-entity-list-endpoint
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.1
	 */
	public function consolidateEntities(array $batch, float $minConfidence = 0.0): array {
		$map = $this->extractedEntityMap(batch: $batch);

		foreach ($map as $k => $e) {
			if ($e['highestConfidence'] < $minConfidence) {
				$map[$k]['included'] = false;
			}
		}

		$result = array_values($map);
		usort($result, static fn ($a, $b) => $b['highestConfidence'] <=> $a['highestConfidence']);

		// Enrich: suggestedBases is the same for every entity in the batch.
		$suggestedBases = $this->basesResolver->resolveBasesForBatch(batch: $batch);
		$threshold = $this->getHighConfidenceThreshold();

		foreach ($result as $index => $entity) {
			$result[$index] = $this->enriched(entity: $entity, batch: ['suggestedBases' => $suggestedBases, 'threshold' => $threshold]);
		}

		return $result;
	}//end consolidateEntities()

	/**
	 * Add the prohibition hint, standing-consent hint and suggested bases to one entity.
	 *
	 * @param array<string, mixed> $entity Consolidated entity entry.
	 * @param array{suggestedBases: mixed, threshold: float} $batch The batch's suggested bases and the high-confidence threshold (inclusive).
	 *
	 * @return array<string, mixed> The enriched entity; a standing consent excludes it.
	 */
	private function enriched(array $entity, array $batch): array {
		$entity['prohibitionMatch'] = $this->computeProhibitionMatch(entity: $entity, threshold: $batch['threshold']);
		$entity['standingConsentMatch'] = $this->computeStandingConsentMatch(
			entity: $entity,
			prohibitionMatch: $entity['prohibitionMatch']
		);
		if ($entity['standingConsentMatch'] !== null) {
			$entity['included'] = false;
		}

		$entity['suggestedBases'] = $batch['suggestedBases'];

		return $entity;

	}//end enriched()

	/**
	 * The entities of every extracted file in the batch, merged into one consolidation map.
	 *
	 * @param array<string, mixed> $batch The batch, with its files.
	 *
	 * @return array<string, array<string, mixed>> The consolidation map.
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-consolidated-entity-list-endpoint
	 */
	private function extractedEntityMap(array $batch): array {
		$map = [];
		foreach ($batch['files'] as $file) {
			if ($file['status'] !== 'extracted') {
				continue;
			}

			foreach ($this->getEntitiesForFile(fileId: (int)$file['fileId']) as $entity) {
				$map = $this->mergeEntity(map: $map, entity: $entity);
			}
		}

		return $map;

	}//end extractedEntityMap()

	/**
	 * Read the type, value and confidence from a raw entity detection.
	 *
	 * @param mixed $entity Raw entity detection (object or array-like).
	 *
	 * @return array{type: mixed, value: mixed, conf: float} The detection fields.
	 */
	private function detectionOf(mixed $entity): array {
		$data = (array)$entity;
		if (is_object($entity) === true && method_exists($entity, 'jsonSerialize') === true) {
			$data = $entity->jsonSerialize();
		}

		return [
			'type' => ($data['entity_type'] ?? $data['entityType'] ?? 'UNKNOWN'),
			'value' => ($data['entity_value'] ?? $data['entityValue'] ?? ''),
			'conf' => (float)($data['confidence'] ?? 0.0),
		];

	}//end detectionOf()

	/**
	 * Merge a single entity detection into the running consolidation map.
	 *
	 * Entries are keyed by lower-cased entity value. Duplicate detections
	 * bump the file count and keep the highest confidence seen so far.
	 *
	 * @param array<string, array<string, mixed>> $map Running consolidation map keyed by lower-cased value.
	 * @param mixed $entity Raw entity detection (object or array-like).
	 *
	 * @return array<string, array<string, mixed>> Updated consolidation map.
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-consolidated-entity-list-endpoint
	 */
	private function mergeEntity(array $map, mixed $entity): array {
		['type' => $type, 'value' => $value, 'conf' => $conf] = $this->detectionOf(entity: $entity);
		$key = mb_strtolower((string)$value);
		if ($key === '') {
			return $map;
		}

		if (isset($map[$key]) === false) {
			$map[$key] = [
				'type' => $type,
				'value' => $value,
				'highestConfidence' => $conf,
				'fileCount' => 1,
				'included' => $this->wooProfile->shouldAnonymize((string)$type),
			];

			return $map;
		}

		$map[$key]['fileCount']++;
		if ($conf > $map[$key]['highestConfidence']) {
			$map[$key]['highestConfidence'] = $conf;
		}

		return $map;
	}//end mergeEntity()

	/**
	 * Compute the `prohibitionMatch` value for a single consolidated entity.
	 *
	 * Uses `highestConfidence` (the worst-case confidence across the batch)
	 * for the `highConfidence` flag so a single high-confidence detection in
	 * any file marks the whole rollup as high-confidence.
	 *
	 * @param array<string, mixed> $entity Consolidated entity entry.
	 * @param float $threshold High-confidence threshold (inclusive).
	 *
	 * @return array<string, mixed>|null Match object or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-2
	 */
	private function computeProhibitionMatch(array $entity, float $threshold): ?array {
		try {
			$match = $this->policyMatch->matchProhibitionHint(
				entityType: (string)($entity['type'] ?? ''),
				entityValue: (string)($entity['value'] ?? '')
			);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'EntityConsolidationService: matchProhibition threw; returning null',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		if ($match === null) {
			return null;
		}

		$highestConfidence = (float)($entity['highestConfidence'] ?? 0.0);

		return [
			'ruleId' => $match['ruleId'] ?? null,
			'ruleName' => $match['ruleName'] ?? null,
			'highConfidence' => $highestConfidence >= $threshold,
		];

	}//end computeProhibitionMatch()

	/**
	 * Compute the `standingConsentMatch` value for a single consolidated entity.
	 *
	 * Null whenever a prohibition matched: prohibitions win on conflict. The
	 * matcher itself applies the same precedence, so this is belt and braces.
	 *
	 * @param array<string, mixed>      $entity           Consolidated entity entry.
	 * @param array<string, mixed>|null $prohibitionMatch The entity's prohibition hint.
	 *
	 * @return array{ruleId: string, ruleName: string}|null Match object or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.1
	 */
	private function computeStandingConsentMatch(array $entity, array|null $prohibitionMatch): array|null {
		if ($prohibitionMatch !== null) {
			return null;
		}

		try {
			$match = $this->policyMatch->matchStandingConsentHint(
				entityType: (string)($entity['type'] ?? ''),
				entityValue: (string)($entity['value'] ?? '')
			);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'EntityConsolidationService: standing-consent match threw; returning null',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		if ($match === null) {
			return null;
		}

		return [
			'ruleId' => (string)$match['ruleId'],
			'ruleName' => (string)$match['ruleName'],
		];

	}//end computeStandingConsentMatch()

	/**
	 * Read the high-confidence threshold from app config.
	 *
	 * Mirrors AnonymizationService; uses the same config key so one admin
	 * setting covers both surfaces.
	 *
	 * @return float Threshold value (inclusive boundary).
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-2
	 */
	private function getHighConfidenceThreshold(): float {
		return $this->appConfig->getValueFloat(
			app: 'filinq',
			key: self::HIGH_CONFIDENCE_THRESHOLD_KEY,
			default: self::DEFAULT_HIGH_CONFIDENCE_THRESHOLD
		);

	}//end getHighConfidenceThreshold()

	/**
	 * Fetch the entity detections stored for a single file by OpenRegister.
	 *
	 * Returns an empty array and logs a warning when OpenRegister is not
	 * installed or the lookup fails — callers treat missing entities as a
	 * non-fatal condition.
	 *
	 * @param int $fileId Nextcloud file ID whose entities should be fetched.
	 *
	 * @return array<int, mixed> Raw entity detections, or an empty array on failure.
	 *
	 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-consolidated-entity-list-endpoint
	 */
	private function getEntitiesForFile(int $fileId): array {
		try {
			if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
				throw new RuntimeException('OpenRegister not available');
			}

			return $this->container->get('OCA\\OpenRegister\\Db\\EntityRelationMapper')->findEntitiesForFile($fileId);
		} catch (RuntimeException $e) {
			$this->logger->warning('Could not get entities: ' . $e->getMessage(), ['fileId' => $fileId]);
			return [];
		}

	}//end getEntitiesForFile()
}//end class
