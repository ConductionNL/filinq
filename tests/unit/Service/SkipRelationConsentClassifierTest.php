<?php

/**
 * Skip-marked relation consent classifier tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Filinq\Service\SkipRelationConsentClassifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which consent records of skip-marked relations block an anonymise call.
 */
#[CoversClass(SkipRelationConsentClassifier::class)]
class SkipRelationConsentClassifierTest extends TestCase {

	/**
	 * The classifier's answer for one skipped value and the given records, at 2026-12-27.
	 *
	 * @param array<int, array<string, mixed>> $consents The records.
	 * @param list<string>                     $skipped  The skipped entity texts.
	 *
	 * @return array{blocking: list<array<string, mixed>>, missing: list<string>}
	 */
	private function classify(array $consents, array $skipped=['Anneke Jansen']): array {
		return (new SkipRelationConsentClassifier(now: new DateTimeImmutable('2026-12-27T12:00:00+00:00')))->classify(
			skippedValues: $skipped,
			consents: $consents
		);
	}

	/**
	 * A record for Anneke with the given state.
	 *
	 * @param array<string, mixed> $state Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function consent(array $state): array {
		return array_replace(['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'publicationDecision' => 'pending'], $state);
	}

	/**
	 * A pending request with its deadline ahead blocks, with the 422 entry shape.
	 *
	 * @return void
	 */
	public function testAPendingConsentInsideItsWindowBlocks(): void {
		$verdict = $this->classify([$this->consent(['objectionDeadline' => '2027-01-06T12:00:00+00:00'])]);

		$this->assertSame(
			[['consentId' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2027-01-06T12:00:00+00:00', 'reason' => 'objection_window_open']],
			$verdict['blocking']
		);
	}

	/**
	 * A pending request whose deadline has passed lets the call go on.
	 *
	 * @return void
	 */
	public function testAPendingConsentPastItsWindowPasses(): void {
		$this->assertSame([], $this->classify([$this->consent(['objectionDeadline' => '2026-12-20T12:00:00+00:00'])])['blocking']);
	}

	/**
	 * Agreed or anonymised records and a closed no-response pass whatever their deadline.
	 *
	 * @return void
	 */
	public function testResolvedStatesPass(): void {
		foreach (['consent_given', 'anonymized', 'no_response'] as $status) {
			$verdict = $this->classify([$this->consent(['consentStatus' => $status, 'objectionDeadline' => '2027-01-06T12:00:00+00:00'])]);
			$this->assertSame([], $verdict['blocking'], $status);
		}
	}

	/**
	 * An objection nobody decided on blocks; one decided either way passes.
	 *
	 * @return void
	 */
	public function testAnObjectionBlocksUntilItIsDecided(): void {
		$open = $this->classify([$this->consent(['consentStatus' => 'objection_received'])]);
		$this->assertSame('objection_under_review', $open['blocking'][0]['reason']);

		foreach (['anonymize', 'publish_with_consent'] as $decision) {
			$decided = $this->classify([$this->consent(['consentStatus' => 'objection_received', 'publicationDecision' => $decision])]);
			$this->assertSame([], $decided['blocking'], $decision);
		}
	}

	/**
	 * A skipped value with no record is reported missing and never blocks.
	 *
	 * @return void
	 */
	public function testAValueWithoutARecordIsMissingNotBlocking(): void {
		$verdict = $this->classify([], ['Anneke Jansen', ' bert de vries ']);

		$this->assertSame([], $verdict['blocking']);
		$this->assertSame(['anneke jansen', 'bert de vries'], $verdict['missing']);
	}

	/**
	 * Three skipped relations in mixed states: only the one inside its window is listed.
	 *
	 * @return void
	 */
	public function testMixedStatesListOnlyTheBlockingRecord(): void {
		$verdict = $this->classify(
			[
				$this->consent(['id' => 'a', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'consent_given']),
				$this->consent(['id' => 'b', 'entityText' => 'Bert de Vries', 'objectionDeadline' => '2027-01-06T12:00:00+00:00']),
				$this->consent(['id' => 'c', 'entityText' => 'Cor Smit', 'objectionDeadline' => '2026-12-01T12:00:00+00:00']),
			],
			['Anneke Jansen', 'bert de vries', 'Cor Smit']
		);

		$this->assertSame(['b'], array_column($verdict['blocking'], 'consentId'));
		$this->assertSame([], $verdict['missing']);
	}

	/**
	 * A standing consent (scope entity) is a rule, not a request, and is not matched.
	 *
	 * @return void
	 */
	public function testAStandingConsentIsNotARequest(): void {
		$verdict = $this->classify([$this->consent(['scope' => 'entity', 'objectionDeadline' => '2027-01-06T12:00:00+00:00'])]);

		$this->assertSame([], $verdict['blocking']);
		$this->assertSame(['anneke jansen'], $verdict['missing']);
	}
}
