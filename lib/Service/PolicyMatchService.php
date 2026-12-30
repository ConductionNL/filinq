<?php

/**
 * PolicyMatchService — detection-time matcher for the publication policy layer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Loads two policy surfaces from the consent register at first call:
 *
 *   - **Prohibitions** — `publicationProhibition` records with `active: true`
 *     and time bounds open. A match resolves to "anonymise" (deny-list).
 *   - **Standing consents** — `publicationConsent` records with `scope: "entity"`,
 *     `active: true`, and time bounds open. A match resolves to "consent_given"
 *     (allow-list, but the per-document workflow may still override).
 *
 * Match-types supported in v1: `exact`, `normalized`, `bsn`, `kvk`. Unknown
 * types are logged and skipped (defence-in-depth — the schema rejects them at
 * write time).
 *
 * Conflict resolution: prohibitions are consulted first. On multi-prohibition
 * match, the rule with the lexicographically lowest UUID wins (deterministic).
 *
 * The service caches loaded rules per-request. Cache invalidation on
 * upstream rule changes is deferred to Nextcloud event-listener wiring
 * (task 3.5). Within a single request the cache is stable; across requests
 * (one per HTTP call) the cache is rebuilt on first use.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Service\Redaction\EngineTermRules;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Detection-time policy matcher.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity is the sum of small independent
 * checks of one review (findings, decisions and the checked gate).
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
 */
class PolicyMatchService {

	/**
	 * The Filinq app id, used as the app-config namespace.
	 */
	private const APP_ID = 'filinq';

	/**
	 * Match result kind — prohibition (force anonymise).
	 */
	public const KIND_PROHIBITION = 'prohibition';

	/**
	 * Match result kind — standing consent (allow publication).
	 */
	public const KIND_STANDING_CONSENT = 'standing_consent';

	/**
	 * Lazily-built cache: list of normalised rule records.
	 *
	 * Each entry: [
	 *   'uuid'        => string,
	 *   'kind'        => self::KIND_PROHIBITION | self::KIND_STANDING_CONSENT,
	 *   'entityType'  => 'PERSON' | 'ORGANIZATION' | 'OTHER',
	 *   'matchRules'  => array<int, array{type: string, value: string}>,
	 *   'validFrom'   => ?DateTimeInterface,
	 *   'validUntil'  => ?DateTimeInterface,
	 *   'primaryName' => string (for response/audit context),
	 * ]
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $rulesCache = null;

	/**
	 * Runs the rule load as the system, so every user's anonymisation applies every rule.
	 *
	 * @var SystemContextSeam
	 */
	private readonly SystemContextSeam $seam;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Structured log sink.
	 * @param IAppConfig $config App config (prohibition high-confidence threshold).
	 * @param ObjectServiceInterface $objectService OpenRegister's published object contract (ADR-084).
	 * @param ObjectResultExtractor $resultExtractor Coerces OpenRegister results to plain rows.
	 * @param TextNormaliser $textNormaliser Accent-stripping text normaliser.
	 * @param PolicyRuleNormaliser $ruleNormaliser Admission + normalisation of stored policy rows.
	 * @param SystemContextSeam|null $seam The one place Filinq relaxes OpenRegister enforcement; built from the logger when absent.
	 * @param PolicyRuleScope|null $scope Whose rules apply: the user's active organisation, or every organisation's without a
	 *                                    user session. Null applies every organisation's, as on a non-user path.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $config,
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectResultExtractor $resultExtractor = new ObjectResultExtractor(),
		private readonly TextNormaliser $textNormaliser = new TextNormaliser(),
		private readonly PolicyRuleNormaliser $ruleNormaliser = new PolicyRuleNormaliser(),
		?SystemContextSeam $seam = null,
		private readonly ?PolicyRuleScope $scope = null,
	) {
		$this->seam = ($seam ?? new SystemContextSeam(logger: $logger));

	}//end __construct()

	/**
	 * The confidence at or above which a prohibition match is "absolute".
	 *
	 * A prohibition match with detection confidence >= this threshold cannot be
	 * released by `force`; below it, `force` may release the skip. Read at call
	 * time so a runtime app-config change propagates without a restart. Same
	 * threshold governs `highConfidence` in the extract response and the gate.
	 *
	 * @return float The configured threshold (default 0.85).
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#requirement-overrides-must-only-release-low-confidence-prohibition-matches
	 */
	public function highConfidenceThreshold(): float {
		return (float)$this->config->getValueString(
			self::APP_ID,
			'filinq.prohibition.high_confidence_threshold',
			'0.85'
		);

	}//end highConfidenceThreshold()

	/**
	 * Match a detected entity against the policy layer.
	 *
	 * @param string $entityText Detected entity text (e.g. "Pieter de Vries").
	 * @param string $entityType 'PERSON', 'ORGANIZATION', or 'OTHER'.
	 * @param array<string, mixed> $resolvedIdentifiers Optional structured identifiers
	 *                                                  attached to the entity (BSN, KvK, etc.).
	 *                                                  Shape: `['bsn' => '123456789', 'kvk' => '12345678']`.
	 *
	 * @return array<string, mixed>|null Match data, or null when no rule matches.
	 *
	 * @phpstan-return null|array{
	 *   uuid: string,
	 *   kind: 'prohibition'|'standing_consent',
	 *   entityType: string,
	 *   primaryName: string,
	 *   bases?: list<string>
	 * }
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function match(
		string $entityText,
		string $entityType,
		array $resolvedIdentifiers = [],
	): ?array {
		$entity = new PolicyEntity(
			text: $entityText,
			type: $entityType,
			identifiers: $resolvedIdentifiers,
			normalised: $this->textNormaliser->normalise(value: $entityText)
		);

		// Prohibitions win on conflict — split into two passes.
		$prohibitionMatch = $this->firstMatchOf(kind: self::KIND_PROHIBITION, entity: $entity);

		if ($prohibitionMatch !== null) {
			return $prohibitionMatch;
		}

		return $this->firstMatchOf(kind: self::KIND_STANDING_CONSENT, entity: $entity);

	}//end match()

	/**
	 * Match a detected entity against the prohibition layer only.
	 *
	 * Unlike {@see match}, this never returns a standing-consent match: the
	 * prohibition gate (anonymisation-prohibition-gate) is read-only safety
	 * layered on generic anonymisation and MUST NOT consult standing consents.
	 * Same return shape as {@see match}.
	 *
	 * @param string $entityText Detected entity text.
	 * @param string $entityType 'PERSON', 'ORGANIZATION', or 'OTHER'.
	 * @param array<string, mixed> $resolvedIdentifiers Optional structured identifiers (BSN, KvK).
	 *
	 * @return array<string, mixed>|null Prohibition match, or null when none matches.
	 *
	 * @phpstan-return null|array{uuid: string, kind: 'prohibition', entityType: string, primaryName: string, bases?: list<string>}
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function matchProhibition(
		string $entityText,
		string $entityType,
		array $resolvedIdentifiers = [],
	): ?array {
		return $this->firstMatchOf(
			kind: self::KIND_PROHIBITION,
			entity: new PolicyEntity(
				text: $entityText,
				type: $entityType,
				identifiers: $resolvedIdentifiers,
				normalised: $this->textNormaliser->normalise(value: $entityText)
			)
		);

	}//end matchProhibition()

	/**
	 * Find the first rule of the given kind that matches the entity.
	 *
	 * Sorts candidates by UUID lexicographically so multi-match resolution
	 * is deterministic.
	 *
	 * @param string       $kind   Rule kind to scan.
	 * @param PolicyEntity $entity The detected entity.
	 *
	 * @return array<string, mixed>|null
	 */
	private function firstMatchOf(string $kind, PolicyEntity $entity): ?array {
		foreach ($this->candidatesOf(kind: $kind, entity: $entity) as $rule) {
			foreach ($rule['matchRules'] as $matchRule) {
				$candidate = new PolicyMatchRule(type: $matchRule['type'] ?? '', value: $matchRule['value'] ?? '');
				if ($this->ruleMatches(rule: $candidate, entity: $entity) === true) {
					return [
						'uuid' => $rule['uuid'],
						'kind' => $rule['kind'],
						'entityType' => $rule['entityType'],
						'primaryName' => $rule['primaryName'],
						'bases' => ($rule['bases'] ?? []),
					];
				}
			}
		}

		return null;

	}//end firstMatchOf()

	/**
	 * The rules of a kind that apply to the entity's type (or to any type), by uuid.
	 *
	 * @param string       $kind   Rule kind to scan.
	 * @param PolicyEntity $entity The detected entity.
	 *
	 * @return array<int, array<string, mixed>> The candidate rules, sorted by uuid.
	 */
	private function candidatesOf(string $kind, PolicyEntity $entity): array {
		$matchesKind = static function (array $r) use ($kind, $entity): bool {
			if ($r['kind'] !== $kind) {
				return false;
			}

			return $r['entityType'] === $entity->type || $r['entityType'] === 'OTHER';
		};

		$candidates = array_values(array_filter($this->loadRules(), $matchesKind));

		usort(
			$candidates,
			static fn (array $a, array $b): int => strcmp($a['uuid'], $b['uuid'])
		);

		return $candidates;

	}//end candidatesOf()

	/**
	 * Test whether any rule in a `matchRules` array matches the given entity.
	 *
	 * Public so the retroactive layer (`PolicyRetroactiveService`) can ask the
	 * inverse question — "does this new rule match this existing entity?" —
	 * without duplicating the type-by-type semantics.
	 *
	 * @param array<int, array<string, mixed>> $matchRules List of {type, value} rules.
	 * @param string $entityText Entity literal text.
	 * @param array<string, mixed> $resolvedIdentifiers Structured identifiers (BSN, KvK).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function entityMatchesAnyRule(
		array $matchRules,
		string $entityText,
		array $resolvedIdentifiers = [],
	): bool {
		$entity = new PolicyEntity(
			text: $entityText,
			type: '',
			identifiers: $resolvedIdentifiers,
			normalised: $this->textNormaliser->normalise(value: $entityText)
		);
		foreach ($matchRules as $rule) {
			$candidate = new PolicyMatchRule(type: (string)($rule['type'] ?? ''), value: (string)($rule['value'] ?? ''));
			if ($this->ruleMatches(rule: $candidate, entity: $entity) === true) {
				return true;
			}
		}

		return false;
	}//end entityMatchesAnyRule()

	/**
	 * Test a single match rule against an entity.
	 *
	 * @param PolicyMatchRule $rule   The match type and value.
	 * @param PolicyEntity    $entity The detected entity.
	 *
	 * @return bool
	 */
	private function ruleMatches(PolicyMatchRule $rule, PolicyEntity $entity): bool {
		$value = $rule->value;
		switch ($rule->type) {
			case 'exact':
				return $entity->text === $value;
			case 'normalized':
				return $entity->normalised === $this->textNormaliser->normalise(value: $value);
			case 'bsn':
				return self::identifierMatches(identifier: (string) ($entity->identifiers['bsn'] ?? ''), value: $value);
			case 'kvk':
				return self::identifierMatches(identifier: (string) ($entity->identifiers['kvk'] ?? ''), value: $value);
			default:
				$this->logger->warning(
					'PolicyMatchService: unknown match type, skipping',
					['type' => $rule->type]
				);
				return false;
		}//end switch

	}//end ruleMatches()

	/**
	 * Whether an entity identifier is set and equals the rule value, or the rule value is a wildcard.
	 *
	 * @param string $identifier The entity's identifier ('' when it has none).
	 * @param string $value      The rule value.
	 *
	 * @return bool
	 */
	private static function identifierMatches(string $identifier, string $value): bool {
		if ($identifier === '') {
			return false;
		}

		return $value === '*' || $identifier === $value;

	}//end identifierMatches()

	/**
	 * Load both rule sources and normalise into a single cache.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadRules(): array {
		if ($this->rulesCache !== null) {
			return $this->rulesCache;
		}

		[$organisation, $withConsents] = $this->ruleScope();
		$this->rulesCache = $this->loadRulesAsSystem(organisation: $organisation, withConsents: $withConsents);
		return $this->rulesCache;
	}//end loadRules()

	/**
	 * The organisation the rules are kept to, and whether standing consents apply.
	 *
	 * The seam lifts organisation filtering, so the rules are kept to the
	 * user's own organisation here (REQ-DDMTH-003). Without a user session
	 * (a background job) every organisation's rules apply. A user whose
	 * organisation cannot be resolved gets every organisation's
	 * prohibitions and no standing consent: a deny-list fails closed.
	 *
	 * @return array{0: ?string, 1: bool} The organisation (null: every one) and the consent flag.
	 */
	private function ruleScope(): array {
		$organisation = $this->scope?->organisation();
		if ($organisation === '') {
			$this->logger->info('PolicyMatchService: no active organisation; every prohibition and no standing consent applies');
			return [null, false];
		}

		return [$organisation, true];
	}//end ruleScope()

	/**
	 * Load and fold both rule sources as the system, or no rules when the load fails.
	 *
	 * The rules are a safety policy, not data the user reads: the schemas
	 * grant read to policy admins only, and an ordinary user's anonymisation
	 * must still apply every prohibition and standing consent of their
	 * organisation. So the load runs as the system, through the one logged
	 * seam, instead of passing bypass flags.
	 *
	 * @param string|null $organisation The organisation the rules are kept to, null for every one.
	 * @param bool        $withConsents Whether standing consents are loaded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadRulesAsSystem(?string $organisation, bool $withConsents): array {
		try {
			$loaded = $this->foldRulesAsSystem(organisation: $organisation, withConsents: $withConsents);
		} catch (Exception $e) {
			$this->logRuleLoadFailure(exception: $e);
			return [];
		}

		if (is_array($loaded) === false) {
			return [];
		}

		return $loaded;
	}//end loadRulesAsSystem()

	/**
	 * Fold both rule sources through the logged system seam.
	 *
	 * @param string|null $organisation The organisation the rules are kept to, null for every one.
	 * @param bool        $withConsents Whether standing consents are loaded.
	 *
	 * @return mixed The folded rules, as the seam returns them.
	 *
	 * @throws Exception When the load fails.
	 */
	private function foldRulesAsSystem(?string $organisation, bool $withConsents) {
		return $this->seam->run(
			objectService: $this->objectService,
			reason: 'anonymisation applies every prohibition and standing consent, whatever the user may read',
			operation: fn (): array => $this->foldRules(organisation: $organisation, withConsents: $withConsents)
		);
	}//end foldRulesAsSystem()

	/**
	 * Log that the rules could not be loaded, so the match falls through to none.
	 *
	 * @param Exception $exception Why the load failed.
	 *
	 * @return void
	 */
	private function logRuleLoadFailure(Exception $exception): void {
		$this->logger->warning(
			'PolicyMatchService: failed to load rules — falling through to no-match',
			['error' => $exception->getMessage()]
		);
	}//end logRuleLoadFailure()

	/**
	 * Fold filinq's own rules and OpenRegister's term rules into one list.
	 *
	 * @param string|null $organisation The organisation the rules are kept to, null for every one.
	 * @param bool        $withConsents Whether standing consents are loaded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function foldRules(?string $organisation, bool $withConsents): array {
		return (new EngineTermRules(normaliser: $this->ruleNormaliser))->fold(
			filinqRules: array_merge(
				$this->loadProhibitions(organisation: $organisation),
				$this->consentsIf(load: $withConsents, organisation: $organisation)
			),
			engineRows: $this->loadEngineTermRules(),
			withConsents: $withConsents
		);

	}//end foldRules()

	/**
	 * OpenRegister's term rules, the always and never lists every path redacts by (REQ-RWB-10).
	 *
	 * An OpenRegister without the redaction-policy register has no lists; filinq's
	 * own rules then apply as they are.
	 *
	 * @return array<int, array<string, mixed>> The `termRule` objects.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	private function loadEngineTermRules(): array {
		return (new EngineTermRules(normaliser: $this->ruleNormaliser))->load(
			objects: $this->objectService,
			extractor: $this->resultExtractor
		);
	}//end loadEngineTermRules()

	/**
	 * Load active prohibition records.
	 *
	 * @param string|null $organisation Only this organisation's records; null for every organisation's.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadProhibitions(?string $organisation): array {
		// OR's findAll/searchObjects require NUMERIC register/schema ids and
		// silently return nothing for slugs; searchObjectsBySlug resolves the
		// slugs first (same call PolicyCrudService uses for the admin list).
		// It runs inside the seam (loadRules()), so it passes no bypass flag.
		$result = (new SlugSearch(objects: $this->objectService))->search(
			register: 'filinq',
			schema: 'publicationProhibition',
			filters: self::organisationFilter(organisation: $organisation)
		);
		if (is_int($result) === true) {
			$result = [];
		}

		$rules = [];
		foreach ($this->resultExtractor->extractRows(result: $result) as $obj) {
			if (self::inScope(row: $obj, organisation: $organisation) === false) {
				continue;
			}

			$normalised = $this->ruleNormaliser->normaliseRule(
				kind: self::KIND_PROHIBITION,
				object: $obj
			);
			if ($normalised !== null) {
				$rules[] = $normalised;
			}
		}

		return $rules;
	}//end loadProhibitions()

	/**
	 * Load active standing-consent records (scope=entity).
	 *
	 * @param string|null $organisation Only this organisation's records; null for every organisation's.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadStandingConsents(?string $organisation): array {
		// Push the scope filter down to the DB. The schema is shared with
		// scope=document records, so a naive `findAll(register, schema)` loads
		// every consent record across every tenant and every file, then
		// discards most of them in PHP. Adding `scope=entity` to the filter
		// bounds the result to standing-consent rows and lets ObjectService
		// index on the column. The defensive PHP scope check is retained as
		// a belt-and-braces in case the filter is later dropped.
		$result = (new SlugSearch(objects: $this->objectService))->search(
			register: 'filinq',
			schema: 'publicationConsent',
			filters: ['scope' => 'entity', 'active' => true] + self::organisationFilter(organisation: $organisation)
		);
		if (is_int($result) === true) {
			$result = [];
		}

		$rules = [];
		foreach ($this->resultExtractor->extractRows(result: $result) as $obj) {
			if (($obj['scope'] ?? 'document') !== 'entity' || self::inScope(row: $obj, organisation: $organisation) === false) {
				continue;
			}

			$normalised = $this->ruleNormaliser->normaliseRule(
				kind: self::KIND_STANDING_CONSENT,
				object: $obj
			);
			if ($normalised !== null) {
				$rules[] = $normalised;
			}
		}

		return $rules;
	}//end loadStandingConsents()

	/**
	 * The active standing consents, or none when consents must not apply.
	 *
	 * @param bool        $load         Whether standing consents apply.
	 * @param string|null $organisation Only this organisation's records; null for every organisation's.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function consentsIf(bool $load, ?string $organisation): array {
		if ($load === false) {
			return [];
		}

		return $this->loadStandingConsents(organisation: $organisation);
	}//end consentsIf()

	/**
	 * Whether a loaded rule belongs to the organisation whose rules apply.
	 *
	 * @param array<string, mixed> $row          The stored rule.
	 * @param string|null          $organisation The organisation, or null for every organisation.
	 *
	 * @return bool
	 */
	private static function inScope(array $row, ?string $organisation): bool {
		if ($organisation === null) {
			return true;
		}

		$self = ($row['@self'] ?? []);
		if (is_array($self) === false) {
			return false;
		}

		// The query is filtered on the organisation (organisationFilter()), and
		// a row read inside the seam carries only its id in `@self`: a row
		// without an organisation was matched by that filter. One that names
		// another organisation is still refused.
		$owner = (string)($self['organisation'] ?? '');

		return $owner === '' || $owner === $organisation;
	}//end inScope()

	/**
	 * The search filter that keeps the rules to one organisation, pushed down
	 * to OpenRegister's metadata filter; none when every organisation applies.
	 *
	 * @param string|null $organisation The organisation UUID, or null for every organisation.
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/specs/multi-tenant-hardening/spec.md
	 */
	private static function organisationFilter(?string $organisation): array {
		if ($organisation === null) {
			return [];
		}

		return ['@self' => ['organisation' => $organisation]];
	}//end organisationFilter()

	/**
	 * Match a detected entity against prohibition rules only.
	 *
	 * Convenience wrapper used by the extract and consolidated-entities
	 * endpoints. Returns only prohibition matches (standing-consent matches
	 * are excluded).
	 *
	 * @param string $entityType 'PERSON', 'ORGANIZATION', or 'OTHER'.
	 * @param string $entityValue Detected entity text (e.g. "Pieter de Vries").
	 *
	 * @return array<string, mixed>|null `{ruleId, ruleName}` when a prohibition
	 *                                   rule matches, null otherwise.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-entity-review-prohibition-hints/tasks.md#task-1
	 */
	public function matchProhibitionHint(string $entityType, string $entityValue): ?array {
		$result = $this->match(entityText: $entityValue, entityType: $entityType);
		if ($result === null || $result['kind'] !== self::KIND_PROHIBITION) {
			return null;
		}

		return [
			'ruleId' => (string)$result['uuid'],
			'ruleName' => (string)$result['primaryName'],
		];

	}//end matchProhibitionHint()

	/**
	 * Match a detected entity and return a standing-consent hint only.
	 *
	 * Runs the same {@see match} pass as {@see matchProhibitionHint}, so a
	 * prohibition matching the same entity wins and this returns null.
	 *
	 * @param string $entityType 'PERSON', 'ORGANIZATION', or 'OTHER'.
	 * @param string $entityValue Detected entity text.
	 *
	 * @return array{ruleId: string, ruleName: string, bases: list<string>}|null The hint, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.1
	 */
	public function matchStandingConsentHint(string $entityType, string $entityValue): ?array {
		$result = $this->match(entityText: $entityValue, entityType: $entityType);
		if ($result === null || $result['kind'] !== self::KIND_STANDING_CONSENT) {
			return null;
		}

		return [
			'ruleId' => (string)$result['uuid'],
			'ruleName' => (string)$result['primaryName'],
			'bases' => array_values(($result['bases'] ?? [])),
		];

	}//end matchStandingConsentHint()

	/**
	 * Invalidate the in-memory rule cache.
	 *
	 * Public so an external event subscriber can call it when policy records
	 * change. Until that wiring lands (task 3.5), the cache is naturally
	 * stable within a single request and rebuilt on the next one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function invalidateCache(): void {
		$this->rulesCache = null;

	}//end invalidateCache()
}//end class
