<?php

/**
 * Disclosure Decision Context Builder
 *
 * Checks a Woo decision against the `woo-decision` data contract and gives
 * the templates its grounds in words.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Disclosure
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Disclosure;

use OCA\Filinq\Exception\DisclosureDecisionContractException;
use OCA\Filinq\Service\Grounds\RefusalGroundsResolver;

/**
 * Builds the render context of a `woo-decision` template, or refuses it.
 *
 * Nothing is rendered from a decision that fails the contract: a letter that
 * withholds a document without a ground, or that numbers two documents the
 * same, is a decision the organisation cannot defend. Every problem is named
 * in one refusal, so the caller fixes them in one pass.
 *
 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-the-woo-decision-data-contract-is-checked-before-anything-is-rendered-req-ddwrw-010
 */
class DisclosureDecisionContextBuilder {

	/**
	 * The data contract this builder serves.
	 *
	 * @var string
	 */
	public const CONTRACT = 'woo-decision';

	/**
	 * The decision kinds.
	 *
	 * @var array<int, string>
	 */
	public const DECISION_KINDS = ['disclose', 'partially-disclose', 'withhold', 'not-held'];

	/**
	 * The assessments of one document.
	 *
	 * @var array<int, string>
	 */
	public const ASSESSMENTS = ['disclose', 'partially-disclose', 'withhold'];

	/**
	 * The text keys a decision carries.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_KEYS = ['reference', 'subject', 'organisation'];

	/**
	 * The date keys a decision carries.
	 *
	 * @var array<int, string>
	 */
	private const DATE_KEYS = ['receivedAt', 'decisionDate'];

	/**
	 * Constructor.
	 *
	 * @param RefusalGroundsResolver $grounds The refusal grounds.
	 */
	public function __construct(
		private readonly RefusalGroundsResolver $grounds,
	) {
	}//end __construct()

	/**
	 * The checked decision, each document carrying its grounds as {code, article, label}.
	 *
	 * @param mixed $wooDecision         The caller's `data.wooDecision`.
	 * @param bool  $allowRetiredGrounds Whether a retired ground may be cited, to redraft an old decision.
	 *
	 * @return array<string, mixed> The decision for the templates.
	 *
	 * @throws DisclosureDecisionContractException Naming every problem found.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag only widens which grounds count as
	 * known (a redraft may cite a retired one); every other check is the same, so splitting
	 * build() in two would duplicate the whole contract check.
	 *
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-the-woo-decision-data-contract-is-checked-before-anything-is-rendered-req-ddwrw-010
	 */
	public function build(mixed $wooDecision, bool $allowRetiredGrounds = false): array {
		if (is_array($wooDecision) === false) {
			throw new DisclosureDecisionContractException(problems: ['data.wooDecision is missing.']);
		}

		$problems = self::topLevelProblems(decision: $wooDecision);

		$documents = ($wooDecision['documents'] ?? null);
		if (is_array($documents) === false || array_is_list($documents) === false) {
			$problems[] = 'documents is missing or is not a list.';
			$documents = [];
		}

		[$built, $documentProblems] = $this->documents(documents: $documents, allowRetiredGrounds: $allowRetiredGrounds);
		$problems = array_merge($problems, $documentProblems);

		if ($problems !== []) {
			throw new DisclosureDecisionContractException(problems: array_values(array_unique($problems)));
		}

		$wooDecision['documents'] = $built;

		return $wooDecision;
	}//end build()

	/**
	 * Every document checked, its grounds resolved, and inventory numbers checked for reuse.
	 *
	 * @param array<int, mixed> $documents           The decision's documents.
	 * @param bool              $allowRetiredGrounds Whether a retired ground may be cited.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} The documents and their problems.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Passed through to document(); see build().
	 *
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-the-woo-decision-data-contract-is-checked-before-anything-is-rendered-req-ddwrw-010
	 */
	private function documents(array $documents, bool $allowRetiredGrounds): array {
		$built = [];
		$problems = [];
		foreach ($documents as $position => $document) {
			if (is_array($document) === false) {
				$problems[] = 'Document ' . ($position + 1) . ' is not an object.';
				continue;
			}

			$label = self::labelOf(position: $position, document: $document);
			[$document, $documentProblems] = $this->document(label: $label, document: $document, allowRetiredGrounds: $allowRetiredGrounds);
			$problems = array_merge($problems, self::reuseProblems(document: $document, earlier: $built), $documentProblems);
			$built[] = $document;
		}

		return [$built, $problems];
	}//end documents()

	/**
	 * How the problems name a document: by its inventory number, else by its position.
	 *
	 * @param int                  $position The document's position, from 0.
	 * @param array<string, mixed> $document The document.
	 *
	 * @return string
	 */
	private static function labelOf(int $position, array $document): string {
		$number = self::inventoryNumber(document: $document);
		if ($number === '') {
			return 'Document ' . ($position + 1);
		}

		return 'Document ' . $number;

	}//end labelOf()

	/**
	 * The problem when an earlier document already carries this document's inventory number.
	 *
	 * @param array<string, mixed>             $document The document.
	 * @param array<int, array<string, mixed>> $earlier  The documents checked before it.
	 *
	 * @return array<int, string> No problem, or the one.
	 */
	private static function reuseProblems(array $document, array $earlier): array {
		$number = self::inventoryNumber(document: $document);
		$used = array_map(static fn (array $other): string => self::inventoryNumber(document: $other), $earlier);
		if ($number === '' || in_array($number, $used, true) === false) {
			return [];
		}

		return ['Inventory number ' . $number . ' is used by more than one document.'];

	}//end reuseProblems()

	/**
	 * A document's inventory number, trimmed; empty when it has none.
	 *
	 * @param array<string, mixed> $document The document.
	 *
	 * @return string
	 */
	private static function inventoryNumber(array $document): string {
		return trim((string)($document['inventoryNumber'] ?? ''));

	}//end inventoryNumber()

	/**
	 * The problems with the decision's own keys.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return array<int, string> The problems.
	 */
	private static function topLevelProblems(array $decision): array {
		$problems = self::textProblems(decision: $decision);
		foreach (self::DATE_KEYS as $key) {
			if (self::isDate(value: ($decision[$key] ?? null)) === false) {
				$problems[] = $key . ' is missing or is not a date.';
			}
		}

		if (in_array(($decision['decisionKind'] ?? null), self::DECISION_KINDS, true) === false) {
			$problems[] = 'decisionKind must be one of ' . implode(', ', self::DECISION_KINDS) . '.';
		}

		return $problems;
	}//end topLevelProblems()

	/**
	 * The text keys of the decision that are missing or blank.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return array<int, string> The problems.
	 */
	private static function textProblems(array $decision): array {
		$problems = [];
		foreach (self::TEXT_KEYS as $key) {
			if (is_string($decision[$key] ?? null) === false || trim($decision[$key]) === '') {
				$problems[] = $key . ' is missing.';
			}
		}

		return $problems;

	}//end textProblems()

	/**
	 * One document checked, its grounds resolved.
	 *
	 * @param string               $label               How the problems name it.
	 * @param array<string, mixed> $document            The document.
	 * @param bool                 $allowRetiredGrounds Whether a retired ground may be cited.
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, string>} The document and its problems.
	 *
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-grounds-are-printed-by-label-and-article-never-as-a-bare-code-req-ddwrw-011
	 */
	private function document(string $label, array $document, bool $allowRetiredGrounds): array {
		$problems = [];
		if (trim((string)($document['inventoryNumber'] ?? '')) === '') {
			$problems[] = $label . ' has no inventory number.';
		}

		if (trim((string)($document['title'] ?? '')) === '') {
			$problems[] = $label . ' has no title.';
		}

		$assessment = ($document['assessment'] ?? null);
		if (in_array($assessment, self::ASSESSMENTS, true) === false) {
			$problems[] = $label . ' has assessment ' . json_encode($assessment) . '; it must be one of ' . implode(', ', self::ASSESSMENTS) . '.';
		}

		$codes = array_map(static fn (mixed $code): string => trim((string)$code), (array)($document['groundCodes'] ?? []));
		$codes = array_values(array_filter($codes, static fn (string $code): bool => $code !== ''));
		if ($codes === [] && in_array($assessment, ['partially-disclose', 'withhold'], true) === true) {
			$problems[] = $label . ' is assessed ' . $assessment . ' but cites no ground.';
		}

		[$document['grounds'], $groundProblems] = $this->resolvedGrounds(codes: $codes, allowRetiredGrounds: $allowRetiredGrounds);
		$problems = array_merge($problems, self::labelled(label: $label, problems: $groundProblems));

		return [$document, $problems];
	}//end document()

	/**
	 * Problems prefixed with the document's label.
	 *
	 * @param string             $label    How the problems name the document.
	 * @param array<int, string> $problems The problems without the label.
	 *
	 * @return array<int, string>
	 */
	private static function labelled(string $label, array $problems): array {
		return array_map(static fn (string $problem): string => $label . ' ' . $problem, $problems);

	}//end labelled()

	/**
	 * The cited grounds resolved to code, article and label; an unknown or retired one is a problem.
	 *
	 * @param array<int, string> $codes               The cited ground codes.
	 * @param bool               $allowRetiredGrounds Whether a retired ground may be cited.
	 *
	 * @return array{0: array<int, array{code: string, article: string, label: string}>, 1: array<int, string>} Grounds, unlabelled problems.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Passed through from build(); see there.
	 *
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-grounds-are-printed-by-label-and-article-never-as-a-bare-code-req-ddwrw-011
	 */
	private function resolvedGrounds(array $codes, bool $allowRetiredGrounds): array {
		$grounds  = [];
		$problems = [];
		foreach ($codes as $code) {
			$ground = $this->resolvedGround(code: $code, allowRetiredGrounds: $allowRetiredGrounds);
			if (is_string($ground) === true) {
				$problems[] = $ground;
				continue;
			}

			$grounds[] = $ground;
		}

		return [$grounds, $problems];
	}//end resolvedGrounds()

	/**
	 * One cited ground resolved to code, article and label, or the problem with it.
	 *
	 * @param string $code                The cited ground code.
	 * @param bool   $allowRetiredGrounds Whether a retired ground may be cited.
	 *
	 * @return array{code: string, article: string, label: string}|string The ground, or the problem without the document's label.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Passed through from build(); see there.
	 *
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-grounds-are-printed-by-label-and-article-never-as-a-bare-code-req-ddwrw-011
	 */
	private function resolvedGround(string $code, bool $allowRetiredGrounds): array|string {
		$ground = $this->grounds->byCode(code: $code);
		if ($ground === null) {
			return 'cites ground ' . $code . ', which is not in the list of refusal grounds.';
		}

		if (($ground['status'] ?? 'active') !== 'active' && $allowRetiredGrounds === false) {
			return 'cites ground ' . $code . ', which is retired; set allowRetiredGrounds to redraft an old decision.';
		}

		return [
			'code' => $code,
			'article' => (string)($ground['article'] ?? ''),
			'label' => (string)($ground['label'] ?? ''),
		];

	}//end resolvedGround()

	/**
	 * Whether a value is a date (`Y-m-d`, optionally with a time).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when it is.
	 */
	private static function isDate(mixed $value): bool {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return false;
		}

		[$year, $month, $day] = array_map(callback: 'intval', array: explode(separator: '-', string: substr(string: $value, offset: 0, length: 10)));
		return checkdate(month: $month, day: $day, year: $year);
	}//end isDate()
}//end class
