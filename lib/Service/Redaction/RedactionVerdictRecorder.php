<?php

/**
 * OpenRegister's irreversibility verdict, written where a published copy can be asked about it.
 *
 * 🔴 FILINQ DOES NOT VERIFY A REDACTED COPY ITSELF (decision D2). OpenRegister's
 * `FileService::anonymizeDocument()` verifies the copy it wrote and returns the
 * verdict as `verification` (REQ-RRS-001). Two verifiers that can disagree are
 * worse than one, so filinq stores the engine's answer and nothing of its own.
 *
 * 🔴 A MISSING VERIFICATION IS `unverifiable`, NEVER ABSENT. An empty field and
 * a clean verdict look the same to anything that filters on "was it checked",
 * and one of them means nobody looked. An unknown verdict word is also
 * `unverifiable`: a word nobody declared is not a clean bill.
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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

/**
 * Puts the engine's verdict in the run result.
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/specs/redaction-output-guarantee/spec.md
 */
class RedactionVerdictRecorder {

	/**
	 * The copy cannot be read back.
	 *
	 * @var string
	 */
	public const CLEAN = 'clean';

	/**
	 * A redacted value can still be recovered from the copy.
	 *
	 * @var string
	 */
	public const LEAKING = 'leaking';

	/**
	 * Nobody could tell.
	 *
	 * @var string
	 */
	public const UNVERIFIABLE = 'unverifiable';

	/**
	 * The verdicts OpenRegister answers with (REQ-RRS-001).
	 *
	 * @var string[]
	 */
	public const VERDICTS = [self::CLEAN, self::LEAKING, self::UNVERIFIABLE];

	/**
	 * The finding route for values OpenRegister still found in the written copy.
	 *
	 * @var string
	 */
	public const RESIDUAL_ROUTE = 'residual_values';

	/**
	 * Record OpenRegister's verification of the written copy on the run result.
	 *
	 * @param array<string, mixed> $resultInfo   The run result so far.
	 * @param mixed                $verification OpenRegister's `verification` for this run, null when it gave none.
	 *
	 * @return array<string, mixed> The result, carrying `redactionVerification`.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	public function record(array $resultInfo, mixed $verification): array {
		$resultInfo['redactionVerification'] = $this->withResiduals(
			verdict: $this->normalise(verification: $verification),
			residualCount: (int) ($resultInfo['residualCount'] ?? 0)
		);

		return $resultInfo;

	}//end record()

	/**
	 * A copy in which OpenRegister itself still finds values is leaking.
	 *
	 * OpenRegister answers two things about the copy it wrote: `verification`
	 * and its residual list (values it still found in the written text). Seen
	 * live on a scanned PDF with an OCR text layer: verification `clean`,
	 * residuals 2, and the BSN was still in the copy. When the engine's own
	 * residuals say a value is left, the verdict is `leaking` with a
	 * `residual_values` finding that carries the count, never a value, so
	 * publication readiness (which accepts only `clean`) refuses the copy.
	 * filinq still verifies nothing itself; it stops trusting the weaker of
	 * the engine's two answers.
	 *
	 * @param array<string, mixed> $verdict       The normalised verdict.
	 * @param int                  $residualCount How many values OpenRegister still found in the copy.
	 *
	 * @return array<string, mixed> The verdict, downgraded to leaking when values are left.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-values-the-engine-still-finds-make-the-copy-leaking-req-rwb-11
	 */
	private function withResiduals(array $verdict, int $residualCount): array {
		if ($residualCount <= 0) {
			return $verdict;
		}

		$verdict['verdict'] = self::LEAKING;
		$verdict['mayBePublished'] = false;
		$verdict['findings'][] = ['route' => self::RESIDUAL_ROUTE, 'count' => $residualCount];

		return $verdict;

	}//end withResiduals()

	/**
	 * The engine's verification in the shape the link stores, or `unverifiable`.
	 *
	 * @param mixed $verification OpenRegister's `verification`.
	 *
	 * @return array<string, mixed> Verdict, mayBePublished, outputMode, routesChecked, findings and, when unverifiable, why.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	public function normalise(mixed $verification): array {
		if (is_array($verification) === false) {
			return self::noVerification();
		}

		$verdict = self::verdictOf(word: ($verification['verdict'] ?? null));

		return [
			'verdict' => $verdict,
			'outputMode' => (string) ($verification['outputMode'] ?? ''),
			'routesChecked' => array_values(array_filter((array) ($verification['routesChecked'] ?? []), 'is_string')),
			'findings' => self::findingsOf(findings: ($verification['findings'] ?? [])),
			// Only a clean verdict may be published, whatever the flag says.
			'mayBePublished' => $verdict === self::CLEAN && ($verification['mayBePublished'] ?? false) === true,
		];

	}//end normalise()

	/**
	 * The verdict stored when OpenRegister returned no verification at all.
	 *
	 * @return array<string, mixed> An `unverifiable` verdict that may not be published.
	 */
	private static function noVerification(): array {
		return [
			'verdict' => self::UNVERIFIABLE,
			'outputMode' => '',
			'routesChecked' => [],
			'findings' => [],
			'mayBePublished' => false,
			'why' => 'OpenRegister returned no verification for this copy, so nobody checked it',
		];
	}//end noVerification()

	/**
	 * The engine's verdict word, or `unverifiable` for one nobody declared.
	 *
	 * @param mixed $word The verdict OpenRegister gave.
	 *
	 * @return string One of VERDICTS.
	 *
	 * @spec exclude Reduction helper behind normalise().
	 */
	private static function verdictOf(mixed $word): string {
		if (in_array($word, self::VERDICTS, true) === true) {
			return $word;
		}

		return self::UNVERIFIABLE;

	}//end verdictOf()

	/**
	 * The findings as route and count, dropping anything without a route.
	 *
	 * @param mixed $findings OpenRegister's findings.
	 *
	 * @return list<array{route: string, count: int}> The findings.
	 *
	 * @spec exclude Reduction helper behind normalise().
	 */
	private static function findingsOf(mixed $findings): array {
		$out = [];
		foreach ((array) $findings as $finding) {
			if (is_string($finding['route'] ?? null) === true) {
				$out[] = ['route' => $finding['route'], 'count' => (int) ($finding['count'] ?? 0)];
			}
		}

		return $out;

	}//end findingsOf()
}//end class
