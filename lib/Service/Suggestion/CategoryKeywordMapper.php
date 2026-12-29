<?php

/**
 * Category Keyword Mapper
 *
 * Pure, side-effect-free helper implementing the cold-start GL-account
 * fallback: matches admin-editable keyword/category rules against a
 * supplier name or document text when no booking history exists
 * (REQ-GLS-03). Filinq ships zero rules — the rule table is entirely
 * tenant-authored, so no chart of accounts is ever hardcoded here.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Suggestion
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Suggestion;

/**
 * Matches admin-edited keyword/category rules against free text.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Suggestion
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
 */
class CategoryKeywordMapper {

	/**
	 * Fixed confidence assigned to a cold-start keyword-rule match — always
	 * lower than a meaningfully history-backed suggestion.
	 *
	 * @var float
	 */
	public const COLD_START_CONFIDENCE = 0.4;

	/**
	 * Match the highest-priority enabled rule whose keyword substring-matches
	 * the given text.
	 *
	 * @param string $text Supplier name and/or document text to match
	 *                     against (case-insensitive).
	 * @param array<int, array<string, mixed>> $rules Admin-authored mapping rules (each `{keywords[],
	 *                                                accountCode, accountLabel?, priority?,
	 *                                                enabled?}`), in any order.
	 *
	 * @return array<string, mixed>|null The matched suggestion (`{code, label, confidence, rationale}`),
	 *                                   or null when no enabled rule matches.
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
	 */
	public function match(string $text, array $rules): ?array {
		$haystack = mb_strtolower($text);
		if ($haystack === '' || $rules === []) {
			return null;
		}

		return $this->firstMatch(haystack: $haystack, rules: $rules);
	}//end match()

	/**
	 * The suggestion of the first rule, by priority, that matches the lowercased text, or null.
	 *
	 * @param string                           $haystack The lowercased text.
	 * @param array<int, array<string, mixed>> $rules    The rules.
	 *
	 * @return array<string, mixed>|null The suggestion.
	 */
	private function firstMatch(string $haystack, array $rules): ?array {
		foreach ($this->byPriority(rules: $rules) as $rule) {
			$match = $this->matchRule(haystack: $haystack, rule: $rule);
			if ($match !== null) {
				return $match;
			}
		}

		return null;
	}//end firstMatch()

	/**
	 * The rules, highest priority first.
	 *
	 * @param array<int, array<string, mixed>> $rules The mapping rules, in any order.
	 *
	 * @return array<int, array<string, mixed>> The same rules, ordered.
	 */
	private function byPriority(array $rules): array {
		usort(
			$rules,
			static fn (array $left, array $right): int => (int)($right['priority'] ?? 0) <=> (int)($left['priority'] ?? 0)
		);

		return $rules;

	}//end byPriority()

	/**
	 * Attempt to match a single rule's keywords against the haystack.
	 *
	 * @param string $haystack Lower-cased search text.
	 * @param array<string, mixed> $rule Candidate rule (`{keywords[], accountCode, accountLabel?,
	 *                                   priority?, enabled?}`).
	 *
	 * @return array<string, mixed>|null The matched suggestion, or null when this rule does not match.
	 */
	private function matchRule(string $haystack, array $rule): ?array {
		if (($rule['enabled'] ?? true) === false) {
			return null;
		}

		$keywords = ($rule['keywords'] ?? []);
		foreach ($keywords as $keyword) {
			if (self::contains(haystack: $haystack, keyword: $keyword) === true) {
				return self::suggestion(rule: $rule, keyword: $keyword);
			}
		}

		return null;
	}//end matchRule()

	/**
	 * Whether the lowercased text contains a non-empty keyword, case-insensitively.
	 *
	 * @param string $haystack The lowercased text.
	 * @param mixed  $keyword  The keyword.
	 *
	 * @return bool True when the keyword occurs.
	 */
	private static function contains(string $haystack, mixed $keyword): bool {
		$needle = mb_strtolower((string)$keyword);

		return $needle !== '' && str_contains($haystack, $needle) === true;
	}//end contains()

	/**
	 * The suggestion a matched keyword yields.
	 *
	 * @param array<string, mixed> $rule    The matched rule.
	 * @param mixed                $keyword The keyword that matched.
	 *
	 * @return array<string, mixed> The suggestion.
	 */
	private static function suggestion(array $rule, mixed $keyword): array {
		$code = (string)($rule['accountCode'] ?? '');
		return [
			'code' => $code,
			'label' => ($rule['accountLabel'] ?? null),
			'confidence' => self::COLD_START_CONFIDENCE,
			'rationale' => sprintf("Keyword '%s' matched mapping rule \u{2192} %s", $keyword, $code),
		];
	}//end suggestion()
}//end class
