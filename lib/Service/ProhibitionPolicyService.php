<?php

/**
 * Prohibition Policy Service
 *
 * Publication-policy decisions around detected entities: the post-detection
 * policy pass (prohibition hints + standing-consent auto-skip), the guarded
 * per-relation skip decision from the review UI, the pre-redaction backstop for
 * absolute-tier matches, and the unredacted-publication prohibition check.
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
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-5
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Exception\ProhibitionGateException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Applies publication policy to detected entities and guards skip decisions.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-5
 */
class ProhibitionPolicyService {

	/**
	 * Constructor for ProhibitionPolicyService
	 *
	 * `$skipDecisions` is INJECTED rather than constructed here. It used to be
	 * `new`ed in this constructor, which meant every dependency it needed had to
	 * be threaded through this class as well — adding its authorisation
	 * collaborators (IUserSession + IRootFolder) that way pushed this class over
	 * PHPMD's CouplingBetweenObjects limit for dependencies it never uses.
	 * Letting the container build it keeps that coupling where it belongs.
	 *
	 * @param LoggerInterface $logger Logger for best-effort policy failures.
	 * @param ContainerInterface $container Container the PolicyMatchService is resolved from.
	 * @param OpenRegisterServiceLocator $locator Resolver for OpenRegister services and mappers.
	 * @param ProhibitionGateService $gate The gate that runs before any OpenRegister
	 *                                     interaction on an anonymise call.
	 * @param RelationSkipDecisionService $skipDecisions Guard + apply for the per-relation skip decision.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly OpenRegisterServiceLocator $locator,
		private readonly ProhibitionGateService $gate,
		private readonly RelationSkipDecisionService $skipDecisions,
	) {
	}//end __construct()

	/**
	 * Run the publication-prohibition gate for an anonymise call.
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
	 */
	public function runGate(int $fileId, array $requestEntities, array $overrides, string $userId): void {
		$this->gate->run(
			fileId: $fileId,
			requestEntities: $requestEntities,
			overrides: $overrides,
			userId: $userId
		);

	}//end runGate()

	/**
	 * Apply publication policy to freshly-detected, normalized entities.
	 *
	 * Runs `PolicyMatchService::match()` (prohibition precedence) per entity:
	 *  - a standing-consent winner is auto-skipped (`skip_anonymization = true`
	 *    on the relation, via OpenRegister) unless it is already skipped;
	 *  - a prohibition winner gets a read-only `prohibitionMatch`
	 *    (`{ruleId, ruleName, highConfidence}`) for the review UI and is never
	 *    auto-skipped.
	 *
	 * Every returned entity gains a `prohibitionMatch` and a `standingConsentMatch`
	 * key (null when none). A standing-consent winner is pre-set `included: false`,
	 * a prohibition winner `included: true`; a matched rule's `bases` fill an empty
	 * grondslag decision. Best-effort: policy failures are logged and never block
	 * detection.
	 *
	 * @param array<int, array<string, mixed>> $entities Normalized entities.
	 * @param mixed $entityRelationMapper OpenRegister EntityRelationMapper (DI).
	 *
	 * @return array<int, array<string, mixed>> Entities with `prohibitionMatch` attached.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.1
	 */
	public function applyPolicyDecisions(array $entities, mixed $entityRelationMapper): array {
		$policy = $this->resolvePolicyMatcher();
		if ($policy === null) {
			foreach ($entities as &$plain) {
				$plain['prohibitionMatch'] = ($plain['prohibitionMatch'] ?? null);
				$plain['standingConsentMatch'] = ($plain['standingConsentMatch'] ?? null);
			}

			unset($plain);
			return $entities;
		}

		foreach ($entities as &$entity) {
			$entity = $this->applyPolicyToEntity(
				entity: $entity,
				policy: ($policy + ['relations' => $entityRelationMapper])
			);
		}

		unset($entity);

		return $entities;
	}//end applyPolicyDecisions()

	/**
	 * Guard + apply a per-relation skip/include decision from the review UI.
	 *
	 * @param int $relationId The EntityRelation id.
	 * @param bool $skip The requested skipAnonymization value.
	 * @param array|null $bases Optional bases to set alongside the decision.
	 * @param bool $force Release a sub-threshold prohibition match.
	 *
	 * @return array{status: 200|404|422, body: array<string, mixed>} HTTP status + response body.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	public function applyRelationSkipDecision(int $relationId, bool $skip, ?array $bases, bool $force): array {
		return $this->skipDecisions->apply(
			relationId: $relationId,
			skip: $skip,
			bases: $bases,
			force: $force
		);

	}//end applyRelationSkipDecision()

	/**
	 * Defence-in-depth backstop: absolute prohibition matches left un-redacted.
	 *
	 * OpenRegister's generic relation PATCH stays open, so a caller could skip a
	 * prohibited relation directly, bypassing the Filinq skip endpoint. Before
	 * redaction, this returns any prohibition-matched occurrence at confidence
	 * >= threshold that is being left un-redacted (skipped). Only the absolute
	 * tier is enforced here — the primary decision-time guard covers the rest.
	 *
	 * "Skipped" = detected for the file but absent from the anonymise set
	 * (`findEntitiesForAnonymization`, which already excludes skipAnonymization).
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<int, array<string, mixed>> Absolute-tier violations (may be empty).
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-7
	 */
	public function absoluteProhibitionViolations(int $fileId): array {
		$matcher = $this->backstopMatcher();
		if ($matcher === null) {
			return [];
		}

		$mapper = $this->locator->get(className: EntityRelationReads::MAPPER_NAME);
		$reads = EntityRelationReads::fromLocator(locator: $this->locator);

		$sources = ['matcher' => $matcher, 'mapper' => $mapper, 'reads' => $reads];

		return (new ProhibitionBackstopScan(logger: $this->logger))->scan(sources: $sources, fileId: $fileId);
	}//end absoluteProhibitionViolations()

	/**
	 * The policy matcher for the backstop, or null (with a warning) when it cannot be resolved.
	 *
	 * @return mixed The PolicyMatchService, or null.
	 */
	private function backstopMatcher(): mixed {
		try {
			return $this->container->get('OCA\Filinq\Service\PolicyMatchService');
		} catch (Exception $e) {
			$this->logger->warning(
				'Policy matcher unavailable; prohibition backstop is a no-op',
				['exception' => $e->getMessage()]
			);
			return null;
		}

	}//end backstopMatcher()

	/**
	 * Check unredacted entities against publication-prohibition rules.
	 *
	 * Returns an array of violation records (one per matching entity).
	 * An empty array means no violations — all entries may proceed to consent creation.
	 * Uses PolicyMatchService at any confidence (operator made an explicit decision;
	 * the 0.85-threshold logic of the regular gate does NOT apply here — D2).
	 *
	 * @param array<int, array<string, mixed>> $unredactedEntities Entries from the unredactedEntities[] payload field.
	 *
	 * @return array<int, array<string, mixed>> Violation records: [{entityId, entityText, ruleId, ruleName}]
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-2
	 */
	public function checkUnredactedProhibitions(array $unredactedEntities): array {
		$policyService = $this->tryGetPolicyMatchService();
		if ($policyService === null) {
			return [];
		}

		$violations = [];
		foreach ($unredactedEntities as $entry) {
			$violation = $this->violationOf(policyService: $policyService, entry: $entry);
			if ($violation !== null) {
				$violations[] = $violation;
			}
		}

		return $violations;
	}//end checkUnredactedProhibitions()

	/**
	 * The prohibition one unredacted entity violates, or null when it violates none or the match failed.
	 *
	 * @param mixed                $policyService OpenRegister's PolicyMatchService.
	 * @param array<string, mixed> $entry         The unredacted entity.
	 *
	 * @return array<string, mixed>|null The violation.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-2
	 */
	private function violationOf(mixed $policyService, array $entry): ?array {
		$match = $this->prohibitionHint(policyService: $policyService, entry: $entry);
		if ($match === null) {
			return null;
		}

		return [
			'entityId' => $entry['entityId'] ?? null,
			'entityText' => (string)($entry['entityText'] ?? ''),
			'ruleId' => $match['ruleId'] ?? null,
			'ruleName' => $match['ruleName'] ?? null,
		];

	}//end violationOf()

	/**
	 * The prohibition hint OpenRegister's matcher gives for one entity, or null.
	 *
	 * A matcher that throws leaves the entity unmatched: it is skipped, not a violation.
	 *
	 * @param mixed                $policyService OpenRegister's PolicyMatchService.
	 * @param array<string, mixed> $entry         The unredacted entity.
	 *
	 * @return array<string, mixed>|null The matched rule, or null.
	 */
	private function prohibitionHint(mixed $policyService, array $entry): ?array {
		$hint = null;
		try {
			$hint = $policyService->matchProhibitionHint(
				entityType: (string)($entry['entityType'] ?? ''),
				entityValue: (string)($entry['entityText'] ?? '')
			);
		} catch (Throwable $e) {
			$this->logger->debug('PolicyMatchService::matchProhibitionHint threw during unredacted check; skipping', ['exception' => $e->getMessage()]);
		}

		if (is_array($hint) === false) {
			return null;
		}

		return $hint;

	}//end prohibitionHint()

	/**
	 * Try to get PolicyMatchService from the container without throwing.
	 *
	 * Returns null when the service is not registered (before anonymisation-prohibition-gate lands).
	 *
	 * @return mixed PolicyMatchService instance or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-2
	 */
	private function tryGetPolicyMatchService(): mixed {
		try {
			return $this->container->get('OCA\Filinq\Service\PolicyMatchService');
		} catch (Throwable) {
			return null;
		}

	}//end tryGetPolicyMatchService()

	/**
	 * Resolve the policy matcher together with its high-confidence threshold.
	 *
	 * Both the container lookup and the threshold read share one guard, so a
	 * failure in either degrades the whole policy pass to a no-op rather than
	 * bubbling out of detection.
	 *
	 * @return array{matcher: mixed, threshold: float}|null The matcher + threshold, or null when
	 *                                                      the policy pass must be skipped.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
	 */
	private function resolvePolicyMatcher(): ?array {
		try {
			$matcher = $this->container->get('OCA\Filinq\Service\PolicyMatchService');
			return [
				'matcher' => $matcher,
				'threshold' => (float)$matcher->highConfidenceThreshold(),
			];
		} catch (Exception $e) {
			$this->logger->warning(
				'Policy matcher unavailable; skipping publication-policy pass',
				['exception' => $e->getMessage()]
			);
			return null;
		}

	}//end resolvePolicyMatcher()

	/**
	 * Apply the policy decision for one normalized entity.
	 *
	 * $policy carries the resolved matcher and threshold, and under `relations`
	 * OpenRegister's EntityRelationMapper (DI) for the standing-consent auto-skip.
	 *
	 * @param array<string, mixed>                                   $entity The normalized entity.
	 * @param array{matcher: mixed, threshold: float, relations: mixed} $policy The matcher, threshold and relation mapper.
	 *
	 * @return array<string, mixed> The entity with `prohibitionMatch` (and possibly the auto-skip) applied.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
	 */
	private function applyPolicyToEntity(array $entity, array $policy): array {
		$entity['prohibitionMatch'] = null;
		$entity['standingConsentMatch'] = null;
		$value = (string)($entity['value'] ?? '');
		if ($value === '') {
			return $entity;
		}

		try {
			$match = $policy['matcher']->match(
				entityText: $value,
				entityType: (string)($entity['type'] ?? 'OTHER')
			);
		} catch (Exception $e) {
			$this->logger->warning('Policy match failed for entity', ['exception' => $e->getMessage()]);
			return $entity;
		}

		if ($match === null) {
			return $entity;
		}

		return $this->withMatch(entity: $entity, policy: ['match' => $match] + $policy);
	}//end applyPolicyToEntity()

	/**
	 * Apply what a policy match says: a prohibition includes the entity, a standing consent skips it.
	 *
	 * @param array<string, mixed>                                                    $entity The normalized entity.
	 * @param array{matcher: mixed, threshold: float, relations: mixed, match: array} $policy The matcher, threshold and relation mapper,
	 *                                                                               with the matched rule (kind, uuid, primaryName) under `match`.
	 *
	 * @return array<string, mixed> The entity with the match applied.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
	 */
	private function withMatch(array $entity, array $policy): array {
		return match ($policy['match']['kind']) {
			PolicyMatchService::KIND_PROHIBITION => $this->withProhibitionMatch(entity: $entity, policy: $policy),
			PolicyMatchService::KIND_STANDING_CONSENT => $this->withStandingConsentMatch(entity: $entity, policy: $policy),
			default => $entity,
		};
	}//end withMatch()

	/**
	 * Include an entity a prohibition matched, high-confidence when its confidence reaches the threshold.
	 *
	 * @param array<string, mixed>                                    $entity The normalized entity.
	 * @param array{threshold: float, match: array<string, mixed>} $policy The threshold and the matched rule.
	 *
	 * @return array<string, mixed> The entity with `prohibitionMatch` set.
	 */
	private function withProhibitionMatch(array $entity, array $policy): array {
		$match = $policy['match'];
		$entity['prohibitionMatch'] = [
			'ruleId' => $match['uuid'],
			'ruleName' => $match['primaryName'],
			'highConfidence' => (((float)($entity['confidence'] ?? 0.0)) >= $policy['threshold']),
		];
		$entity['included'] = true;
		return $this->withRuleBases(entity: $entity, match: $match);
	}//end withProhibitionMatch()

	/**
	 * Skip an entity a standing consent matched.
	 *
	 * @param array<string, mixed>                                $entity The normalized entity.
	 * @param array{relations: mixed, match: array<string, mixed>} $policy The relation mapper and the matched rule.
	 *
	 * @return array<string, mixed> The entity with `standingConsentMatch` set and the auto-skip applied.
	 */
	private function withStandingConsentMatch(array $entity, array $policy): array {
		$match = $policy['match'];
		$entity['standingConsentMatch'] = [
			'ruleId' => $match['uuid'],
			'ruleName' => $match['primaryName'],
		];
		$entity['included'] = false;
		$entity = $this->withRuleBases(entity: $entity, match: $match);
		return $this->autoSkipStandingConsent(
			entity: $entity,
			entityRelationMapper: $policy['relations']
		);
	}//end withStandingConsentMatch()

	/**
	 * Pre-fill the matched rule's grondslagen when the entity has none (fill-only-when-empty).
	 *
	 * A reviewer's or a proposal's bases already on the entity always win; the
	 * rule's `bases` only fill an empty decision. `basesSource` marks the fill so
	 * the review UI can show it as proposed.
	 *
	 * @param array<string, mixed> $entity The normalized entity.
	 * @param array<string, mixed> $match The matcher result.
	 *
	 * @return array<string, mixed> The entity, with the rule's bases when they filled an empty decision.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.1
	 */
	private function withRuleBases(array $entity, array $match): array {
		$ruleBases = ($match['bases'] ?? []);
		$current = ($entity['bases'] ?? null);
		if (is_array($ruleBases) === false || count($ruleBases) === 0
			|| (is_array($current) === true && count($current) > 0)
		) {
			return $entity;
		}

		$entity['bases'] = array_values($ruleBases);
		$entity['basesSource'] = 'rule';
		return $entity;

	}//end withRuleBases()

	/**
	 * Auto-skip a standing-consent occurrence unless it is already skipped.
	 *
	 * @param array<string, mixed> $entity The normalized entity.
	 * @param mixed $entityRelationMapper OpenRegister EntityRelationMapper (DI).
	 *
	 * @return array<string, mixed> The entity, with `skipAnonymization` set when the write succeeded.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
	 */
	private function autoSkipStandingConsent(array $entity, mixed $entityRelationMapper): array {
		if (((bool)($entity['skipAnonymization'] ?? false)) === true
			|| ($entity['relationId'] ?? null) === null
		) {
			return $entity;
		}

		try {
			$relation = $entityRelationMapper->find((int)$entity['relationId']);
			if (self::reviewerIncluded(relation: $relation) === true) {
				// The reviewer overrode the consent: the override is kept (REQ-DDARW-004).
				$entity['included'] = true;
				return $entity;
			}

			$entityRelationMapper->updateDecisionMetadata($relation, ['skipAnonymization' => true]);
			$entity['skipAnonymization'] = true;
		} catch (Exception $e) {
			$this->logger->warning(
				'Failed to auto-skip standing-consent entity',
				['relationId' => $entity['relationId'], 'exception' => $e->getMessage()]
			);
		}

		return $entity;
	}//end autoSkipStandingConsent()

	/**
	 * Whether a person chose to anonymise this occurrence.
	 *
	 * A term rule pre-sets `redact` with no decider; a reviewer's include is
	 * `redact` with the reviewer as decider. Only the latter overrides a
	 * standing consent.
	 *
	 * @param mixed $relation The EntityRelation.
	 *
	 * @return bool True when a person decided to redact it.
	 *
	 * @spec openspec/specs/anonymization-review-workbench/spec.md#scenario-overriding-a-pre-applied-rule-and-its-badge
	 */
	private static function reviewerIncluded(mixed $relation): bool {
		if (is_object($relation) === false
			|| is_callable([$relation, 'getRedactionDecision']) === false
			|| is_callable([$relation, 'getDecidedBy']) === false
		) {
			return false;
		}

		return $relation->getRedactionDecision() === 'redact'
			&& (string)($relation->getDecidedBy() ?? '') !== '';

	}//end reviewerIncluded()
}//end class
