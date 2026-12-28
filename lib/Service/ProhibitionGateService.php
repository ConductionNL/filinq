<?php

/**
 * Prohibition Gate Service
 *
 * The publication-prohibition gate that runs before any OpenRegister
 * interaction on an anonymise call: it resolves the file's detected entities,
 * matches each against the active prohibition rules, validates the caller's
 * acknowledged overrides, checks that every high-confidence match is present
 * in the to-be-anonymised set, and commits the validated overrides (Filinq
 * audit entry followed by the OpenRegister PATCH).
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
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-4
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\ProhibitionGateException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Enforces the publication-prohibition gate before an anonymise call.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) WMC 50 at threshold 50 on
 * 2026-10-30. The fail-open and fail-closed paths of each backend are one
 * decision each; splitting them across classes would hide the order in which
 * the gate consults them.
 */
class ProhibitionGateService {
	/**
	 * Default prohibition high-confidence threshold (inclusive)
	 *
	 * @var float
	 */
	private const DEFAULT_HIGH_CONFIDENCE_THRESHOLD = 0.85;

	/**
	 * App config key for the high-confidence threshold
	 *
	 * @var string
	 */
	private const HIGH_CONFIDENCE_THRESHOLD_KEY = 'filinq.prohibition.high_confidence_threshold';

	/**
	 * App config key controlling the gate's fail-mode for backend errors.
	 *
	 * When `true` (default) any backend error inside the prohibition gate
	 * (PolicyMatchService unavailable, EntityRelationMapper lookup throws,
	 * per-entity matchProhibition throws) is treated as gate-firing: the
	 * call is rejected via ProhibitionGateException. This is the safety-
	 * critical default for a gate protecting witness/undercover-officer
	 * identities — silent fail-open would let any service outage disable
	 * the gate.
	 *
	 * Set to `false` to opt into the legacy fail-open behaviour for non-
	 * production environments.
	 *
	 * @var string
	 */
	private const FAIL_CLOSED_KEY = 'prohibition.fail_closed';

	/**
	 * Default for the fail-closed flag.
	 *
	 * @var bool
	 */
	private const DEFAULT_FAIL_CLOSED = true;

	/**
	 * Writes the audit entry + OpenRegister skip flag for released overrides.
	 *
	 * @var ProhibitionOverrideCommitter
	 */
	private readonly ProhibitionOverrideCommitter $committer;

	/**
	 * Constructor for ProhibitionGateService
	 *
	 * @param LoggerInterface $logger Logger for gate decisions and backend outages.
	 * @param IAppConfig $appConfig App configuration for threshold + fail-mode settings.
	 * @param ContainerInterface $container Container the PolicyMatchService is resolved from.
	 * @param OpenRegisterServiceLocator $locator Resolver for OpenRegister services and mappers.
	 * @param ProhibitionOverrideAuthority $authority Who may release a prohibition match.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly OpenRegisterServiceLocator $locator,
		private readonly ProhibitionOverrideAuthority $authority,
	) {
		$this->committer = new ProhibitionOverrideCommitter(
			logger: $logger,
			locator: $locator
		);

	}//end __construct()

	/**
	 * Run the prohibition gate before forwarding to OpenRegister.
	 *
	 * Resolves detected entities for the file, matches each against active
	 * prohibition rules, validates overrides, checks that high-confidence
	 * matches are present in the to-be-anonymised set, and commits validated
	 * overrides (Filinq audit entry + OR PATCH). Throws
	 * ProhibitionGateException when the gate blocks the call.
	 *
	 * @param int $fileId Nextcloud file ID.
	 * @param array<int, array<string, mixed>> $requestEntities User-submitted entities[] to anonymize.
	 * @param array<int, array<string, mixed>> $overrides Override entries {ruleId, entityId, reason?}.
	 * @param string $userId UID of the acting user.
	 *
	 * @return void
	 *
	 * @throws ProhibitionGateException When the gate blocks the call.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-4
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
	 */
	public function run(int $fileId, array $requestEntities, array $overrides, string $userId): void {
		$matches = $this->matchesFor(fileId: $fileId);
		if ($matches === []) {
			return;
		}

		$split = $this->withoutUnauthorisedReleases(
			split: $this->splitOverrides(matches: $matches, overrides: $overrides),
			userId: $userId
		);
		$missing = $this->collectMissingMatches(
			matches: $matches,
			request: ['released' => $split['released'], 'entities' => $requestEntities]
		);

		if ($missing !== [] || $split['rejected'] !== []) {
			$this->refuse(fileId: $fileId, refusal: new ProhibitionGateException(missingMatches: $missing, rejectedOverrides: $split['rejected']));
		}

		// Gate passes — commit validated overrides.
		if ($split['released'] !== []) {
			$this->committer->commit(
				released: $split['released'],
				fileId: $fileId,
				userId: $userId
			);
		}

	}//end run()

	/**
	 * Log the fired gate and refuse the anonymisation with a 422.
	 *
	 * @param int                      $fileId  Nextcloud file ID.
	 * @param ProhibitionGateException $refusal The prohibition matches the request leaves unredacted and
	 *                                          the overrides the user may not release.
	 *
	 * @return never
	 *
	 * @throws ProhibitionGateException Always.
	 */
	private function refuse(int $fileId, ProhibitionGateException $refusal): never {
		$missing = $refusal->getMissingProhibitionMatches();
		$this->logger->warning(
			'ProhibitionGate: 422 — prohibition gate fired',
			[
				'fileId' => $fileId,
				'missingCount' => count($missing),
				'rejectedOverrideCount' => count($refusal->getRejectedOverrides()),
				'ruleIds' => array_column($missing, 'ruleId'),
				'entityIds' => array_column($missing, 'entityId'),
			]
		);

		throw $refusal;
	}//end refuse()

	/**
	 * The file's prohibition matches, or none when the gate fails open.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return array<int, array<string, mixed>> Match entries with ruleId, ruleName, entityId,
	 *                                          entityRelationId, confidence, entityValue.
	 *
	 * @throws ProhibitionGateException When the gate is fail-closed and a backend is unavailable.
	 */
	private function matchesFor(int $fileId): array {
		$policyService = $this->resolvePolicyService(fileId: $fileId);
		if ($policyService === null) {
			return [];
		}

		$rawEntities = $this->loadFileEntities(fileId: $fileId);
		if ($rawEntities === null) {
			return [];
		}

		// Build prohibition matches: [ruleId, ruleName, entityId, entityRelationId, confidence, entityValue].
		return $this->buildProhibitionMatches(
			rawEntities: $rawEntities,
			policyService: $policyService
		);

	}//end matchesFor()

	/**
	 * Move every release to the rejected list unless the user may override.
	 *
	 * @param array<string, array<mixed>> $split  The overrides as splitOverrides() divided them.
	 * @param string                      $userId The acting user.
	 *
	 * @return array<string, array<mixed>> The same shape, with unauthorised releases rejected.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	private function withoutUnauthorisedReleases(array $split, string $userId): array {
		if ($split['released'] === [] || $this->authority->mayOverride(userId: $userId) === true) {
			return $split;
		}

		foreach ($split['released'] as $override) {
			$split['rejected'][] = [
				'ruleId' => $override['match']['ruleId'],
				'entityId' => $override['match']['entityId'],
				'reason' => 'only a policy admin may override a publication prohibition',
			];
		}

		$split['released'] = [];

		return $split;

	}//end withoutUnauthorisedReleases()

	/**
	 * Read the high-confidence threshold from app config.
	 *
	 * Default 0.85; configurable via filinq.prohibition.high_confidence_threshold.
	 *
	 * @return float Threshold value (inclusive boundary).
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
	 */
	public function getHighConfidenceThreshold(): float {
		return $this->appConfig->getValueFloat(
			app: 'filinq',
			key: self::HIGH_CONFIDENCE_THRESHOLD_KEY,
			default: self::DEFAULT_HIGH_CONFIDENCE_THRESHOLD
		);

	}//end getHighConfidenceThreshold()

	/**
	 * Read the fail-closed flag from app config.
	 *
	 * Defaults to TRUE — the gate fails closed by default for any backend
	 * outage path. Operators can flip to false for non-production via
	 * filinq.prohibition.fail_closed.
	 *
	 * @return bool True when a backend outage must reject the call.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 */
	public function isFailClosed(): bool {
		return $this->appConfig->getValueBool(
			app: 'filinq',
			key: self::FAIL_CLOSED_KEY,
			default: self::DEFAULT_FAIL_CLOSED
		);

	}//end isFailClosed()

	/**
	 * Resolve PolicyMatchService, honouring the configured fail-mode.
	 *
	 * PolicyMatchService not available — fail-CLOSED by default for a
	 * privacy-critical safety gate. Silent fail-open would let any service
	 * outage disable witness/undercover-officer protection. Operators can opt
	 * into legacy fail-open via filinq.prohibition.fail_closed=false in
	 * non-production environments.
	 *
	 * @param int $fileId Nextcloud file ID (for the log context).
	 *
	 * @return mixed The PolicyMatchService, or null when the gate must fail open.
	 *
	 * @throws ProhibitionGateException When the gate is fail-closed and the service is absent.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 */
	private function resolvePolicyService(int $fileId): mixed {
		try {
			return $this->container->get('OCA\Filinq\Service\PolicyMatchService');
		} catch (Throwable) {
			// Fall through to the fail-mode handling below.
		}

		if ($this->isFailClosed() === true) {
			$this->logger->warning(
				'ProhibitionGate: PolicyMatchService unavailable — failing closed',
				['fileId' => $fileId]
			);
			throw new ProhibitionGateException(
				missingMatches: [],
				rejectedOverrides: [],
				backendUnavailable: 'PolicyMatchService unavailable'
			);
		}

		$this->logger->warning(
			'ProhibitionGate: PolicyMatchService unavailable — fail-open (legacy mode)',
			['fileId' => $fileId]
		);

		return null;
	}//end resolvePolicyService()

	/**
	 * Load the file's detected entity relations, honouring the fail-mode.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return array<int, mixed>|null The raw relation rows, or null when the gate must fail open.
	 *
	 * @throws ProhibitionGateException When the gate is fail-closed and the lookup fails.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 */
	private function loadFileEntities(int $fileId): ?array {
		try {
			$entityRelationMapper = $this->locator->get(
				className: 'OCA\OpenRegister\Db\EntityRelationMapper'
			);
			return $entityRelationMapper->findEntitiesForFile($fileId);
		} catch (Throwable $e) {
			if ($this->isFailClosed() === true) {
				$this->logger->warning(
					'ProhibitionGate: failed to load entities for file — failing closed',
					['fileId' => $fileId, 'error' => $e->getMessage()]
				);
				throw new ProhibitionGateException(
					missingMatches: [],
					rejectedOverrides: [],
					backendUnavailable: 'EntityRelationMapper unavailable: ' . $e->getMessage()
				);
			}

			$this->logger->warning(
				'ProhibitionGate: failed to load entities for file — fail-open (legacy mode)',
				['fileId' => $fileId, 'error' => $e->getMessage()]
			);

			return null;
		}//end try

	}//end loadFileEntities()

	/**
	 * Build prohibition matches from raw EntityRelation data.
	 *
	 * For each raw entity, calls PolicyMatchService::matchProhibition and
	 * collects matches into a structured list.
	 *
	 * @param array<int, mixed> $rawEntities Raw EntityRelation rows from findEntitiesForFile.
	 * @param mixed $policyService PolicyMatchService instance.
	 *
	 * @return array<int, array<string, mixed>> Match entries with ruleId, ruleName, entityId,
	 *                                          entityRelationId, confidence, entityValue.
	 *
	 * @throws ProhibitionGateException When fail-closed and a per-entity match throws.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 */
	private function buildProhibitionMatches(array $rawEntities, mixed $policyService): array {
		$run = new ProhibitionMatchRun();
		$run->policyService = $policyService;
		$run->failClosed = $this->isFailClosed();

		$matches = [];
		foreach ($rawEntities as $raw) {
			$match = $this->prohibitionMatchFor(entityData: $this->entityDataOf(raw: $raw), run: $run);
			if ($match !== null) {
				$matches[] = $match;
			}
		}

		return $matches;
	}//end buildProhibitionMatches()

	/**
	 * A detected entity as an array.
	 *
	 * @param mixed $raw The detected entity: an array, or an object that serialises to one.
	 *
	 * @return array<string, mixed> The entity's fields.
	 */
	private function entityDataOf(mixed $raw): array {
		if (is_object($raw) === true && method_exists($raw, 'jsonSerialize') === true) {
			return $raw->jsonSerialize();
		}

		return (array)$raw;
	}//end entityDataOf()

	/**
	 * The prohibition match for one entity, when the policy prohibits it.
	 *
	 * @param array<string, mixed> $entityData The entity's fields.
	 * @param ProhibitionMatchRun  $run        The policy service and fail mode of this pass.
	 *
	 * @return array<string, mixed>|null The match, or null when the entity has no value or is not prohibited.
	 *
	 * @throws ProhibitionGateException When the policy lookup fails and the gate fails closed.
	 */
	private function prohibitionMatchFor(array $entityData, ProhibitionMatchRun $run): ?array {
		$entityValue = (string)($entityData['entity_value'] ?? $entityData['entityValue'] ?? '');
		if ($entityValue === '') {
			return null;
		}

		$match = $this->policyMatchFor(entityData: $entityData, run: $run);
		if ($match === null) {
			return null;
		}

		return $this->prohibitionMatchRow(match: $match, entityData: $entityData);
	}//end prohibitionMatchFor()

	/**
	 * Ask the policy whether it prohibits the entity, escalating a failing lookup by the fail mode.
	 *
	 * @param array<string, mixed> $entityData The entity's fields.
	 * @param ProhibitionMatchRun  $run        The policy service and fail mode of this pass.
	 *
	 * @return array<string, mixed>|null The matched rule, or null.
	 *
	 * @throws ProhibitionGateException When the policy lookup fails and the gate fails closed.
	 */
	private function policyMatchFor(array $entityData, ProhibitionMatchRun $run): ?array {
		return $this->matchOrEscalate(
			policyService: $run->policyService,
			entityType: (string)($entityData['entity_type'] ?? $entityData['entityType'] ?? 'UNKNOWN'),
			entityValue: (string)($entityData['entity_value'] ?? $entityData['entityValue'] ?? ''),
			entityId: (int)($entityData['entity_id'] ?? $entityData['entityId'] ?? 0),
			failClosed: $run->failClosed
		);
	}//end policyMatchFor()

	/**
	 * The stored shape of one prohibition match.
	 *
	 * @param array<string, mixed> $match      The matched prohibition rule.
	 * @param array<string, mixed> $entityData The entity's fields.
	 *
	 * @return array<string, mixed> The match row.
	 */
	private function prohibitionMatchRow(array $match, array $entityData): array {
		return [
			'ruleId' => (string)($match['ruleId'] ?? ''),
			'ruleName' => (string)($match['ruleName'] ?? ''),
			'entityId' => (int)($entityData['entity_id'] ?? $entityData['entityId'] ?? 0),
			'entityRelationId' => (int)($entityData['relation_id'] ?? $entityData['relationId'] ?? 0),
			'confidence' => (float)($entityData['confidence'] ?? 0.0),
			'entityValue' => (string)($entityData['entity_value'] ?? $entityData['entityValue'] ?? ''),
		];
	}//end prohibitionMatchRow()

	/**
	 * Match one entity against the prohibition rules, escalating when fail-closed.
	 *
	 * A per-entity match failure under fail-closed is escalated so run() surfaces
	 * a 422/503 rather than silently skipping the entity (which would allow the
	 * anonymise call to proceed without a check).
	 *
	 * @param mixed $policyService PolicyMatchService instance.
	 * @param string $entityType The occurrence's entity type.
	 * @param string $entityValue The occurrence's detected text.
	 * @param int $entityId The global entity id (for the log context).
	 * @param bool $failClosed Whether a backend error must reject the call.
	 *
	 * @return array<string, mixed>|null The rule match, or null when there is none.
	 *
	 * @throws ProhibitionGateException When fail-closed and the match throws.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 */
	private function matchOrEscalate(
		mixed $policyService,
		string $entityType,
		string $entityValue,
		int $entityId,
		bool $failClosed,
	): ?array {
		try {
			return $policyService->matchProhibitionHint(entityType: $entityType, entityValue: $entityValue);
		} catch (Throwable $e) {
			return $this->skipFailedMatch(e: $e, entity: ['id' => $entityId, 'type' => $entityType, 'failClosed' => $failClosed]);
		}

	}//end matchOrEscalate()

	/**
	 * Answer a failed per-entity match: escalate under fail-closed, else skip the entity.
	 *
	 * @param Throwable $e          What the match threw.
	 * @param array{id: int, type: string, failClosed: bool} $entity The entity id and type (for the log context), and
	 *                                                              whether a backend error must reject the call.
	 *
	 * @return null Always null when the entity is skipped (legacy fail-open).
	 *
	 * @throws ProhibitionGateException When fail-closed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-3
	 */
	private function skipFailedMatch(Throwable $e, array $entity): null {
		if ($entity['failClosed'] === true) {
			$this->logger->warning(
				'ProhibitionGate: matchProhibitionHint threw — failing closed',
				['entityId' => $entity['id'], 'entityType' => $entity['type'], 'exception' => $e->getMessage()]
			);
			throw self::backendUnavailable(e: $e);
		}

		$this->logger->debug(
			'ProhibitionGate: matchProhibitionHint threw; skipping entity (legacy fail-open)',
			['exception' => $e->getMessage()]
		);

		return null;

	}//end skipFailedMatch()

	/**
	 * The exception for a policy backend that threw under fail-closed.
	 *
	 * @param Throwable $e What the match threw.
	 *
	 * @return ProhibitionGateException The exception to throw.
	 */
	private static function backendUnavailable(Throwable $e): ProhibitionGateException {
		return new ProhibitionGateException(
			missingMatches: [],
			rejectedOverrides: [],
			backendUnavailable: 'PolicyMatchService::matchProhibitionHint threw: ' . $e->getMessage()
		);

	}//end backendUnavailable()

	/**
	 * Split acknowledged overrides into released and rejected sets.
	 *
	 * A non-matching (ruleId, entityId) combination is silently ignored; an
	 * override on a high-confidence match is rejected; an override on a
	 * low-confidence match releases that match.
	 *
	 * @param array<int, array<string, mixed>> $matches Prohibition matches for the file.
	 * @param array<int, array<string, mixed>> $overrides Override entries {ruleId, entityId, reason?}.
	 *
	 * @return array{released: array<string, array<string, mixed>>,
	 *               rejected: array<int, array<string, mixed>>} Released overrides keyed by
	 *                                                           'ruleId|entityId', plus the rejections.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	private function splitOverrides(array $matches, array $overrides): array {
		$threshold = $this->getHighConfidenceThreshold();
		$released = [];
		$rejected = [];

		foreach ($overrides as $override) {
			$overrideRuleId = (string)($override['ruleId'] ?? '');
			$overrideEntityId = (int)($override['entityId'] ?? 0);

			$foundMatch = $this->findMatch(matches: $matches, ruleId: $overrideRuleId, entityId: $overrideEntityId);

			// Non-matching combination: silently ignore.
			if ($foundMatch === null) {
				continue;
			}

			// High-confidence match: override is rejected.
			if ((float)$foundMatch['confidence'] >= $threshold) {
				$rejected[] = ['ruleId' => $overrideRuleId, 'entityId' => $overrideEntityId, 'reason' => 'override not allowed for high-confidence matches'];
				continue;
			}

			// Low-confidence match: override is valid — mark as released.
			$released[$overrideRuleId . '|' . $overrideEntityId] = [
				'match' => $foundMatch,
				'reason' => (string)($override['reason'] ?? ''),
			];
		}//end foreach

		return ['released' => $released, 'rejected' => $rejected];
	}//end splitOverrides()

	/**
	 * Find the prohibition match for a (ruleId, entityId) pair.
	 *
	 * @param array<int, array<string, mixed>> $matches Prohibition matches for the file.
	 * @param string $ruleId The rule id being looked up.
	 * @param int $entityId The entity id being looked up.
	 *
	 * @return array<string, mixed>|null The match, or null when the pair does not occur.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	private function findMatch(array $matches, string $ruleId, int $entityId): ?array {
		foreach ($matches as $match) {
			if ($match['ruleId'] === $ruleId && (int)$match['entityId'] === $entityId) {
				return $match;
			}
		}

		return null;
	}//end findMatch()

	/**
	 * Identify high-confidence matches missing from the to-be-anonymised set.
	 *
	 * $request carries the overrides released by splitOverrides() (`released`)
	 * and the user-submitted entities[] (`entities`).
	 *
	 * @param array<int, array<string, mixed>>                                                                $matches Prohibition matches.
	 * @param array{released: array<string, array<string, mixed>>, entities: array<int, array<string, mixed>>} $request Overrides, entities.
	 *
	 * @return array<int, array<string, mixed>> Missing entries for the 422 body.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-4
	 */
	private function collectMissingMatches(array $matches, array $request): array {
		$threshold = $this->getHighConfidenceThreshold();

		$requestValues = $this->requestValueSet(entities: $request['entities']);
		$requestIds = $this->requestIdSet(entities: $request['entities']);

		$missing = [];
		foreach ($matches as $match) {
			$key = $match['ruleId'] . '|' . (int)$match['entityId'];

			// Released by a valid override, or low-confidence with no override:
			// not required in entities[].
			if (isset($request['released'][$key]) === true || (float)$match['confidence'] < $threshold) {
				continue;
			}

			// High-confidence match — must be in entities[], by its id or by its text.
			if (isset($requestIds[(int)$match['entityId']]) === true) {
				continue;
			}

			$entityValue = (string)($match['entityValue'] ?? '');
			if (isset($requestValues[mb_strtolower($entityValue)]) === true) {
				continue;
			}

			$missing[] = $this->missingEntry(match: $match);
		}

		return $missing;
	}//end collectMissingMatches()

	/**
	 * The 422 body entry for a high-confidence match missing from entities[].
	 *
	 * @param array<string, mixed> $match The prohibition match.
	 *
	 * @return array<string, mixed> The entity, its name, the rule and the confidence.
	 */
	private function missingEntry(array $match): array {
		$resolvedEntityName = $this->tryGetEntityCanonicalName(entityId: (int)$match['entityId']);
		if ($resolvedEntityName === '') {
			$resolvedEntityName = (string)($match['entityValue'] ?? '');
		}

		return [
			'entityId' => (int)$match['entityId'],
			'entityName' => $resolvedEntityName,
			'ruleId' => $match['ruleId'],
			'ruleName' => $match['ruleName'],
			'confidence' => (float)$match['confidence'],
		];
	}//end missingEntry()

	/**
	 * The lower-cased entity values of a request, as a set for fast lookup.
	 *
	 * @param array<int, array<string, mixed>> $entities The request's entities[].
	 *
	 * @return array<string, bool> Lower-cased value => true.
	 */
	private function requestValueSet(array $entities): array {
		$values = [];
		foreach ($entities as $ent) {
			$val = (string)($ent['value'] ?? $ent['text'] ?? '');
			if ($val !== '') {
				$values[mb_strtolower($val)] = true;
			}
		}

		return $values;

	}//end requestValueSet()

	/**
	 * The entity ids a request names, as a set for fast lookup.
	 *
	 * The gate compares them with the matches of this file only, so an id the file holds no
	 * relation for covers nothing.
	 *
	 * @param array<int, array<string, mixed>> $entities The request's entities[].
	 *
	 * @return array<int, bool> Entity id => true.
	 */
	private function requestIdSet(array $entities): array {
		$ids = [];
		foreach ($entities as $ent) {
			$id = (int)($ent['entityId'] ?? 0);
			if ($id > 0) {
				$ids[$id] = true;
			}
		}

		return $ids;
	}//end requestIdSet()

	/**
	 * Try to get the canonical name of an OR Entity record.
	 *
	 * Best-effort: returns empty string when OR is unavailable or the entity
	 * has no canonical name field. The gate falls back to the detected text
	 * when this returns empty.
	 *
	 * @param int $entityId OR Entity record ID.
	 *
	 * @return string Canonical name, or empty string on failure.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-4
	 */
	private function tryGetEntityCanonicalName(int $entityId): string {
		if ($entityId <= 0) {
			return '';
		}

		try {
			$objectService = $this->locator->get(
				className: 'OCA\OpenRegister\Service\ObjectService'
			);
			$entity = $objectService->find(
				id: (string)$entityId,
				options: new ObjectFindOptions(register: 'entities', schema: 'entity')
			);

			// ObjectService::find() answers an ObjectEntity (or null), not an array.
			if (is_object($entity) === true && method_exists($entity, 'jsonSerialize') === true) {
				$entity = $entity->jsonSerialize();
			}

			if (is_array($entity) === false) {
				return '';
			}

			return (string)(
				$entity['canonicalName'] ?? $entity['canonical_name'] ?? $entity['name'] ?? $entity['displayName'] ?? $entity['primaryName'] ?? ''
			);
		} catch (Throwable) {
			return '';
		}//end try

	}//end tryGetEntityCanonicalName()
}//end class
