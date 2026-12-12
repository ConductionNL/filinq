<?php

/**
 * OpenRegister's always and never lists, folded into the rules filinq matches with.
 *
 * The term lists live in the engine (REQ-RWB-10): what OpenRegister redacts on
 * every path is what its `termRule` objects say. filinq's own prohibitions and
 * standing consents are imported there by the repair step, each engine rule
 * carrying the filinq uuid it came from as `source`. So the matcher folds the
 * two together:
 *
 * - a filinq rule with an engine copy is matched as the engine holds it (its
 *   match rules, validity and active flag): the preview shows what the engine
 *   will do, under the filinq rule's uuid and name, so its organisation scope,
 *   audit trail and links keep working;
 * - a filinq rule without an engine copy stays as it is and stays enforced (a
 *   rule the engine could not express, or an OpenRegister without the lists);
 * - an engine rule of the engine's own (no `source`) applies as well; an
 *   always rule always, a never rule only where standing consents apply.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use OCA\Filinq\Service\ObjectResultExtractor;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\PolicyRuleNormaliser;
use OCA\Filinq\Service\SlugSearch;
use Throwable;

/**
 * Folds OpenRegister's term rules into filinq's normalised rules.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Redaction
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
final class EngineTermRules {

	/**
	 * OpenRegister's policy register.
	 */
	public const REGISTER = 'redaction-policy';

	/**
	 * OpenRegister's term rule schema.
	 */
	public const SCHEMA = 'termRule';

	/**
	 * Constructor.
	 *
	 * @param PolicyRuleNormaliser $normaliser Admits and normalises a stored rule.
	 */
	public function __construct(
		private readonly PolicyRuleNormaliser $normaliser = new PolicyRuleNormaliser(),
	) {

	}//end __construct()

	/**
	 * filinq's rules with the engine's copies and the engine's own rules folded in.
	 *
	 * @param array<int, array<string, mixed>> $filinqRules  filinq's normalised rules, already scoped to the organisation.
	 * @param array<int, array<string, mixed>> $engineRows   OpenRegister's `termRule` objects as stored.
	 * @param bool                             $withConsents Whether never rules (standing consents) apply.
	 *
	 * @return array<int, array<string, mixed>> The rules to match with.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function fold(array $filinqRules, array $engineRows, bool $withConsents): array {
		[$copies, $own] = self::split(engineRows: $engineRows);

		return array_merge(
			$this->asHeld(filinqRules: $filinqRules, copies: $copies),
			$this->ownRules(own: $own, withConsents: $withConsents)
		);

	}//end fold()

	/**
	 * OpenRegister's term rules, read with the given object service; none when it holds no lists.
	 *
	 * @param object          $objects   OpenRegister's object service (searchObjectsBySlug).
	 * @param ObjectResultExtractor $extractor Coerces OpenRegister's result to rows.
	 *
	 * @return array<int, array<string, mixed>> The `termRule` objects.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function load(object $objects, ObjectResultExtractor $extractor): array {
		try {
			$result = (new SlugSearch(objects: $objects))->search(register: self::REGISTER, schema: self::SCHEMA);
		} catch (Throwable) {
			return [];
		}

		if (is_int($result) === true) {
			return [];
		}

		return $extractor->extractRows(result: $result);

	}//end load()

	/**
	 * The engine rows split into copies of filinq rules (by filinq uuid) and the engine's own rules.
	 *
	 * @param array<int, mixed> $engineRows The `termRule` objects.
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<int, array<string, mixed>>} Copies and own rules.
	 */
	private static function split(array $engineRows): array {
		$copies = [];
		$own    = [];
		foreach (array_filter($engineRows, 'is_array') as $row) {
			$source = (string)($row['source'] ?? '');
			if ($source === '') {
				$own[] = $row;
				continue;
			}

			$copies[$source] = $row;
		}

		return [$copies, $own];

	}//end split()

	/**
	 * filinq's rules, each as the engine holds it where the engine has a copy.
	 *
	 * @param array<int, array<string, mixed>>    $filinqRules filinq's normalised rules.
	 * @param array<string, array<string, mixed>> $copies      The engine's copies, by filinq uuid.
	 *
	 * @return array<int, array<string, mixed>> The rules that apply.
	 */
	private function asHeld(array $filinqRules, array $copies): array {
		$rules = [];
		foreach ($filinqRules as $rule) {
			$copy = ($copies[(string)($rule['uuid'] ?? '')] ?? null);
			if ($copy !== null) {
				$rule = $this->asTheEngineHoldsIt(rule: $rule, copy: $copy);
			}

			if ($rule !== null) {
				$rules[] = $rule;
			}
		}

		return $rules;

	}//end asHeld()

	/**
	 * The engine's own rules that apply: always rules always, never rules where consents apply.
	 *
	 * @param array<int, array<string, mixed>> $own          The engine's own rules.
	 * @param bool                             $withConsents Whether never rules apply.
	 *
	 * @return array<int, array<string, mixed>> The rules, normalised.
	 */
	private function ownRules(array $own, bool $withConsents): array {
		$rules = [];
		foreach ($own as $row) {
			$kind = self::kindOf(row: $row);
			if (self::applies(kind: $kind, withConsents: $withConsents) === false) {
				continue;
			}

			$normalised = $this->normaliser->normaliseRule(kind: $kind, object: self::named(row: $row));
			if ($normalised !== null) {
				$rules[] = $normalised;
			}
		}

		return $rules;

	}//end ownRules()

	/**
	 * A filinq rule as the engine holds it, or null when the engine has it off.
	 *
	 * @param array<string, mixed> $rule The filinq rule, normalised.
	 * @param array<string, mixed> $copy The engine's copy of it.
	 *
	 * @return array<string, mixed>|null The rule.
	 */
	private function asTheEngineHoldsIt(array $rule, array $copy): ?array {
		$kind = (self::kindOf(row: $copy) ?? (string)($rule['kind'] ?? ''));
		$copy['@self'] = ['id' => (string)$rule['uuid']];
		$copy['primaryName'] = (string)($rule['primaryName'] ?? '');

		$normalised = $this->normaliser->normaliseRule(kind: $kind, object: $copy);
		if ($normalised === null) {
			return null;
		}

		if ($normalised['bases'] === [] && is_array($rule['bases'] ?? null) === true) {
			$normalised['bases'] = $rule['bases'];
		}

		return $normalised;

	}//end asTheEngineHoldsIt()

	/**
	 * Whether an engine rule of this kind applies: always rules always, never rules where consents apply.
	 *
	 * @param string|null $kind         The matcher's kind, null for an unknown list.
	 * @param bool        $withConsents Whether never rules apply.
	 *
	 * @return bool True when it applies.
	 */
	private static function applies(?string $kind, bool $withConsents): bool {
		return $kind !== null && ($kind !== PolicyMatchService::KIND_STANDING_CONSENT || $withConsents === true);

	}//end applies()

	/**
	 * The matcher's kind for an engine list, or null for an unknown list.
	 *
	 * @param array<string, mixed> $row The engine rule.
	 *
	 * @return string|null The kind.
	 */
	private static function kindOf(array $row): ?string {
		return match ($row['list'] ?? null) {
			'always' => PolicyMatchService::KIND_PROHIBITION,
			'never' => PolicyMatchService::KIND_STANDING_CONSENT,
			default => null,
		};

	}//end kindOf()

	/**
	 * An engine rule with a name the officer can read: its first match value.
	 *
	 * @param array<string, mixed> $row The engine rule.
	 *
	 * @return array<string, mixed> The rule with a `primaryName`.
	 */
	private static function named(array $row): array {
		$first = ($row['matchRules'][0]['value'] ?? '');
		$row['primaryName'] = (string)($row['reason'] ?? '');
		if (is_string($first) === true && $first !== '') {
			$row['primaryName'] = $first;
		}

		return $row;

	}//end named()
}//end class
