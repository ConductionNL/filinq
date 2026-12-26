<?php

/**
 * PolicyRetroactiveService — applies rule mutations to in-flight workflow records.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec §5 of `entity-publication-policies`. The retroactive layer is asymmetric:
 *
 *   - **Prohibition INSERT / re-activation / scope widening** → all in-flight
 *     `scope: "document"` `publicationConsent` records (status in {pending,
 *     consent_given, objection_received, no_response}) whose entity now matches
 *     are force-resolved to `anonymized`. `notificationSentAt` /
 *     `objectionReceivedAt` are preserved for audit; `objectionDeadline` is cleared.
 *   - **Standing-consent INSERT / re-activation** → no-op. The standing consent
 *     applies to FUTURE detections only; existing decisions stand. The
 *     asymmetry is deliberate and matches the spec — "privacy default wins on
 *     retroactive sweep".
 *   - **Rule DELETE / expiry / deactivation** → no-op. Past records keep their
 *     final state with their `policyMatch` reference intact (the reference
 *     becomes dangling, which OpenRegister's referential-integrity surface
 *     handles separately).
 *
 * The actual matching is delegated to `PolicyMatchService::entityMatchesAnyRule()`
 * so the type-by-type semantics (`exact`, `normalized`, `bsn`, `kvk`) live in
 * exactly one place.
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
 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-adding-a-prohibition-must-force-resolve-in-flight-per-document-records
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use Exception;
use OCA\Filinq\Kernel\Contracts\PolicyRetroactiveServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Retroactive rule-mutation handler.
 */
class PolicyRetroactiveService implements PolicyRetroactiveServiceInterface {

	/**
	 * Statuses considered "in-flight" — eligible for retroactive force-resolve.
	 *
	 * `anonymized` is terminal (the goal state); excluded so we don't re-write
	 * already-resolved records. `published_*` derivatives, if they existed, would
	 * also be terminal — the current schema does not surface them as `consentStatus`
	 * values, so we don't filter on them here.
	 *
	 * @var array<int, string>
	 */
	private const IN_FLIGHT_STATUSES = [
		'pending',
		'consent_given',
		'objection_received',
		'no_response',
	];

	/**
	 * The logged seam the retroactive pass runs through.
	 *
	 * @var SystemContextSeam
	 */
	private readonly SystemContextSeam $seam;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Structured log sink.
	 * @param PolicyMatchService $policyMatcher Reusable rule-evaluation primitives.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object contract (ADR-084).
	 * @param ObjectResultExtractor $resultExtractor Coerces OpenRegister results to plain rows.
	 * @param SystemContextSeam|null $seam The one place Filinq relaxes OpenRegister enforcement; built from the logger when absent.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly PolicyMatchService $policyMatcher,
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectResultExtractor $resultExtractor = new ObjectResultExtractor(),
		?SystemContextSeam $seam = null,
	) {
		$this->seam = ($seam ?? new SystemContextSeam(logger: $logger));

	}//end __construct()

	/**
	 * Apply a prohibition mutation retroactively to in-flight workflow records.
	 *
	 * Call this after a `publicationProhibition` has been created OR updated to
	 * `active: true` OR had its `matchRules` widened OR had `validUntil` extended
	 * — the caller decides which updates qualify; this method is the worker.
	 *
	 * @param array<string, mixed> $prohibition The prohibition record's plain data.
	 *
	 * @return int Number of in-flight records that were force-resolved.
	 *
	 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/tasks.md#task-2.2
	 */
	public function applyProhibitionMutation(array $prohibition): int {
		$scope = $this->sweepScope(prohibition: $prohibition);
		if ($scope === null) {
			return 0;
		}

		[$prohibitionUuid, $matchRules, $organisation] = $scope;

		// The prohibition admins who may save a prohibition hold no read or
		// update of document consents. So the pass runs through the one logged
		// seam, never through a grant on the consent schema, and keeps to the
		// organisation itself because the seam lifts organisation filtering.
		$resolved = (int)$this->seam->run(
			objectService: $this->objectService,
			reason: 'a saved prohibition force-resolves the in-flight document consents it matches in its own organisation',
			operation: fn (): int => $this->sweepInFlightRecords(
				matchRules: $matchRules,
				entityType: (string)($prohibition['entityType'] ?? 'OTHER'),
				prohibitionUuid: $prohibitionUuid,
				organisation: $organisation
			)
		);

		$this->policyMatcher->invalidateCache();

		if ($resolved > 0) {
			$this->logger->info(
				'PolicyRetroactiveService: prohibition retroactively force-resolved records',
				['prohibitionUuid' => $prohibitionUuid, 'resolved' => $resolved]
			);
		}

		return $resolved;
	}//end applyProhibitionMutation()

	/**
	 * What a saved prohibition sweeps: its uuid, its match rules and its organisation, or null when it sweeps nothing.
	 *
	 * @param array<string, mixed> $prohibition The saved prohibition.
	 *
	 * @return array{0: string, 1: array<mixed>, 2: string}|null The uuid, match rules and organisation, or null.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function sweepScope(array $prohibition): ?array {
		$prohibitionUuid = $this->sweepUuid(prohibition: $prohibition);
		$matchRules = ($prohibition['matchRules'] ?? []);
		if ($prohibitionUuid === '' || is_array($matchRules) === false || count($matchRules) === 0) {
			return null;
		}

		$organisation = $this->sweepOrganisation(prohibitionUuid: $prohibitionUuid);
		if ($organisation === '') {
			return null;
		}

		return [$prohibitionUuid, $matchRules, $organisation];
	}//end sweepScope()

	/**
	 * The uuid of a prohibition that may sweep, or an empty string when it is not eligible or has none.
	 *
	 * @param array<string, mixed> $prohibition The saved prohibition.
	 *
	 * @return string The uuid, or '' when the prohibition sweeps nothing.
	 */
	private function sweepUuid(array $prohibition): string {
		if ($this->isProhibitionEligible(prohibition: $prohibition) === false) {
			return '';
		}

		$prohibitionUuid = $this->readRecordUuid(record: $prohibition);
		if ($prohibitionUuid === '') {
			$this->logger->warning(
				'PolicyRetroactiveService: prohibition has no UUID; skipping retroactive sweep'
			);
		}

		return $prohibitionUuid;
	}//end sweepUuid()

	/**
	 * The organisation a prohibition sweeps, or an empty string (logged) when it resolves to none.
	 *
	 * The pass resolves consents of the prohibition's own organisation
	 * only, as the organisation-scoped load did before it ran through the
	 * seam. The organisation is read in the saving user's own context; a
	 * prohibition that resolves to none sweeps nothing (fail-closed).
	 *
	 * @param string $prohibitionUuid The prohibition's uuid.
	 *
	 * @return string The organisation, or ''.
	 */
	private function sweepOrganisation(string $prohibitionUuid): string {
		$organisation = $this->prohibitionOrganisation(prohibitionUuid: $prohibitionUuid);
		if ($organisation === '') {
			$this->logger->warning(
				'PolicyRetroactiveService: prohibition has no organisation; skipping retroactive sweep',
				['prohibitionUuid' => $prohibitionUuid]
			);
		}

		return $organisation;
	}//end sweepOrganisation()

	/**
	 * Force-resolve every in-flight record the given rules now match.
	 *
	 * @param array<int, array<string, mixed>> $matchRules The prohibition's match rules.
	 * @param string $entityType Entity type the prohibition targets.
	 * @param string $prohibitionUuid UUID recorded on each resolved record.
	 * @param string $organisation The prohibition's organisation; records of any other are left alone.
	 *
	 * @return int Number of records that were successfully force-resolved.
	 */
	private function sweepInFlightRecords(
		array $matchRules,
		string $entityType,
		string $prohibitionUuid,
		string $organisation,
	): int {
		$resolved = 0;

		foreach ($this->loadInFlightDocumentRecords(entityType: $entityType, organisation: $organisation) as $candidate) {
			if ($this->candidateMatches(candidate: $candidate, matchRules: $matchRules) === false) {
				continue;
			}

			if ($this->forceResolveToAnonymized(
				record: $candidate,
				prohibitionUuid: $prohibitionUuid
			) === true
			) {
				$resolved++;
			}
		}

		return $resolved;
	}//end sweepInFlightRecords()

	/**
	 * Test one in-flight record against the prohibition's match rules.
	 *
	 * @param array<string, mixed> $candidate The in-flight record.
	 * @param array<int, array<string, mixed>> $matchRules The prohibition's match rules.
	 *
	 * @return bool True when the record's entity is covered by the rules.
	 */
	private function candidateMatches(array $candidate, array $matchRules): bool {
		$entityText = (string)($candidate['entityText'] ?? '');
		if ($entityText === '') {
			return false;
		}

		return $this->policyMatcher->entityMatchesAnyRule(
			matchRules: $matchRules,
			entityText: $entityText,
			resolvedIdentifiers: $this->extractIdentifiers(object: $candidate)
		);

	}//end candidateMatches()

	/**
	 * Read a record's UUID from its `@self` envelope or its top-level keys.
	 *
	 * @param array<string, mixed> $record The record's plain data.
	 *
	 * @return string The UUID, or an empty string when the record carries none.
	 */
	private function readRecordUuid(array $record): string {
		$self = ($record['@self'] ?? []);

		return (string)(
			$self['id'] ?? $self['uuid'] ?? $record['id'] ?? $record['uuid'] ?? ''
		);

	}//end readRecordUuid()

	/**
	 * The organisation a prohibition belongs to, read as the user who saved it.
	 *
	 * @param string $prohibitionUuid The prohibition's UUID.
	 *
	 * @return string The organisation UUID, or an empty string when the prohibition is not visible or carries none.
	 */
	private function prohibitionOrganisation(string $prohibitionUuid): string {
		try {
			$prohibition = $this->objectService->find(
				id: $prohibitionUuid,
				options: new ObjectFindOptions(register: 'filinq', schema: 'publicationProhibition')
			);
		} catch (Exception $e) {
			$this->logger->warning(
				'PolicyRetroactiveService: failed to read the prohibition organisation',
				['prohibitionUuid' => $prohibitionUuid, 'error' => $e->getMessage()]
			);
			return '';
		}

		return (string)($prohibition?->getOrganisation() ?? '');

	}//end prohibitionOrganisation()

	/**
	 * Standing-consent mutations are intentionally NOT applied retroactively.
	 *
	 * Future detections benefit; past detections retain their already-decided
	 * outcomes (spec §5.2). The only effect of this method is cache invalidation.
	 *
	 * @return void
	 */
	public function applyStandingConsentMutation(): void {
		$this->policyMatcher->invalidateCache();

	}//end applyStandingConsentMutation()

	/**
	 * Rule deletions / deactivations / expiries do NOT modify past records.
	 *
	 * Past `publicationConsent` records keep their final state and their
	 * `policyMatch` reference (which becomes dangling). Spec §5.3. Cache is
	 * invalidated so future detections see the rule absence.
	 *
	 * @return void
	 */
	public function applyRuleRemoval(): void {
		$this->policyMatcher->invalidateCache();

	}//end applyRuleRemoval()

	/**
	 * Decide whether a prohibition is eligible to drive a retroactive sweep.
	 *
	 * Inactive rules and rules outside their validity window are skipped — we
	 * only sweep when the rule would also produce new matches.
	 *
	 * @param array<string, mixed> $prohibition The prohibition's plain data.
	 *
	 * @return bool
	 */
	private function isProhibitionEligible(array $prohibition): bool {
		if (($prohibition['active'] ?? true) !== true) {
			return false;
		}

		$now = new DateTimeImmutable();
		$validFrom = $this->parseDateTime(value: (string)($prohibition['validFrom'] ?? ''));
		$validUntil = $this->parseDateTime(value: (string)($prohibition['validUntil'] ?? ''));

		if ($validFrom !== null && $validFrom > $now) {
			return false;
		}

		if ($validUntil !== null && $validUntil < $now) {
			return false;
		}

		return true;
	}//end isProhibitionEligible()

	/**
	 * Load in-flight `scope: "document"` `publicationConsent` records.
	 *
	 * Filters: scope=document, the given organisation, consentStatus in IN_FLIGHT_STATUSES, policyMatch
	 * not already set (records pre-empted by a different policy stay as-is and
	 * are not re-pointed by this routine).
	 *
	 * @param string $entityType   Optional entity-type filter.
	 * @param string $organisation Only records of this organisation are returned.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadInFlightDocumentRecords(string $entityType, string $organisation): array {
		try {
			// Push the scope filter down to the DB. The schema is shared
			// with scope=entity (standing-consent) records, so a naive
			// `findAll(register, schema)` loads every consent row across
			// every tenant / every file and discards most in PHP. Adding
			// `scope=document` to the filter bounds the result set to
			// what this method actually needs. The defensive PHP scope
			// check below is retained as a belt-and-braces.
			// No bypass flags (multi-tenant-hardening D2): the caller runs
			// this load and the writes through SystemContextSeam, because the
			// prohibition admin who saved the rule has no direct read or
			// update of document consents.
			$result = $this->objectService->findAll(
				config: ['filters' => ['register' => 'filinq', 'schema' => 'publicationConsent', 'scope' => 'document']],
			);

			$records = $this->resultExtractor->extractRows(result: $result);
			return array_values(
				array_filter(
					$records,
					self::candidateFilter(entityType: $entityType, organisation: $organisation)
				)
			);
		} catch (Exception $e) {
			$this->logger->warning(
				'PolicyRetroactiveService: failed to load in-flight records',
				['error' => $e->getMessage()]
			);
			return [];
		}//end try

	}//end loadInFlightDocumentRecords()

	/**
	 * The filter that keeps the in-flight document records this policy may still claim.
	 *
	 * The load runs as the system, which lifts organisation filtering; another
	 * organisation's consents stay as they are.
	 *
	 * @param string $entityType   The policy's entity type; OTHER matches every type.
	 * @param string $organisation The organisation the policy belongs to.
	 *
	 * @return callable(array<string, mixed>): bool True for a record in scope.
	 */
	private static function candidateFilter(string $entityType, string $organisation): callable {
		return static fn (array $record): bool => self::isUnclaimedInFlight(record: $record)
			&& (string)($record['@self']['organisation'] ?? '') === $organisation
			&& in_array($entityType, [(string)($record['entityType'] ?? ''), 'OTHER'], true);

	}//end candidateFilter()

	/**
	 * Whether a consent record is a document record still in flight that no policy claimed yet.
	 *
	 * @param array<string, mixed> $record The publicationConsent record.
	 *
	 * @return bool
	 */
	private static function isUnclaimedInFlight(array $record): bool {
		if (($record['scope'] ?? 'document') !== 'document') {
			return false;
		}

		$status = (string)($record['consentStatus'] ?? '');
		if (in_array($status, self::IN_FLIGHT_STATUSES, true) === false) {
			return false;
		}

		// An unset or null policyMatch is unclaimed, and so is an empty string, which isset() accepts.
		return isset($record['policyMatch']) === false || $record['policyMatch'] === '';

	}//end isUnclaimedInFlight()

	/**
	 * Persist the force-resolved state on a single record.
	 *
	 * Preserves: `notificationSentAt`, `objectionReceivedAt`, all entity fields,
	 * and the rest of the original payload. Sets: `consentStatus: "anonymized"`,
	 * `notificationStatus: "skipped"`, `publicationDecision: "anonymize"`,
	 * `objectionDeadline: null`, `policyMatch: <prohibition uuid>`.
	 *
	 * @param array<string, mixed> $record The current record data.
	 * @param string $prohibitionUuid UUID of the prohibition that triggered this.
	 *
	 * @return bool True on success, false on write failure.
	 */
	private function forceResolveToAnonymized(array $record, string $prohibitionUuid): bool {
		$self = ($record['@self'] ?? []);
		$uuid = (string)($self['id'] ?? $self['uuid'] ?? $record['id'] ?? $record['uuid'] ?? '');
		if ($uuid === '') {
			return false;
		}

		try {
			$this->objectService->saveObject(
				object: self::anonymizedState(record: $record, prohibitionUuid: $prohibitionUuid),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: 'filinq', schema: 'publicationConsent'),
					uuid: $uuid
				)
			);
			return true;
		} catch (Exception $e) {
			$this->logger->error(
				'PolicyRetroactiveService: failed to force-resolve record',
				['recordUuid' => $uuid, 'prohibitionUuid' => $prohibitionUuid, 'error' => $e->getMessage()]
			);
			return false;
		}//end try

	}//end forceResolveToAnonymized()

	/**
	 * The record as force-resolved to anonymized, without its @self envelope (OR adds it back).
	 *
	 * @param array<string, mixed> $record          The current record data.
	 * @param string               $prohibitionUuid UUID of the prohibition that triggered this.
	 *
	 * @return array<string, mixed> The record to save.
	 */
	private static function anonymizedState(array $record, string $prohibitionUuid): array {
		$newData = array_merge(
			$record,
			[
				'consentStatus' => 'anonymized',
				'notificationStatus' => 'skipped',
				'publicationDecision' => 'anonymize',
				'objectionDeadline' => null,
				'policyMatch' => $prohibitionUuid,
			]
		);
		unset($newData['@self']);

		return $newData;

	}//end anonymizedState()

	/**
	 * Pull `bsn` / `kvk` identifiers from a record if present.
	 *
	 * The schema does not currently formalise these fields on
	 * `publicationConsent`, but seed data and future extensions may. This
	 * method is forward-compatible — empty result is fine.
	 *
	 * @param array<string, mixed> $object The record.
	 *
	 * @return array<string, string>
	 */
	private function extractIdentifiers(array $object): array {
		$identifiers = [];
		if (isset($object['bsn']) === true && is_string($object['bsn']) === true) {
			$identifiers['bsn'] = $object['bsn'];
		}

		if (isset($object['kvk']) === true && is_string($object['kvk']) === true) {
			$identifiers['kvk'] = $object['kvk'];
		}

		$resolved = ($object['resolvedIdentifiers'] ?? null);
		if (is_array($resolved) === true) {
			foreach (['bsn', 'kvk'] as $key) {
				if (isset($resolved[$key]) === true && is_string($resolved[$key]) === true) {
					$identifiers[$key] = $resolved[$key];
				}
			}
		}

		return $identifiers;
	}//end extractIdentifiers()

	/**
	 * Parse ISO-8601 to DateTimeImmutable; null on failure.
	 *
	 * @param string $value Raw value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function parseDateTime(string $value): ?DateTimeImmutable {
		return (new PolicyRuleNormaliser())->parseDateTime(value: $value);

	}//end parseDateTime()
}//end class
