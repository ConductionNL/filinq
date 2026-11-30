<?php

/**
 * The person who anonymises differs from the person who checked (REQ-RWB-09).
 *
 * The admin's choice decides when the rule applies, a run's Woo flag or dossier
 * scope decides whether it is a Woo run, and OpenRegister refuses the write when
 * the checker is the one anonymising, or when nobody says who is.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\AnonymizeOptions;
use OCA\Filinq\Service\Redaction\FourEyesPolicy;
use OCA\Filinq\Service\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the four-eyes rule on filinq's side: FourEyesPolicy and AnonymizeRun::isWooRun().
 * The refusal itself is OpenRegister's RedactionReviewGate (REQ-RWB-02).
 */
class FourEyesTest extends TestCase {

	/**
	 * The policy over a stored admin choice.
	 *
	 * @param string $mode The choice.
	 *
	 * @return FourEyesPolicy
	 */
	private function policy(string $mode): FourEyesPolicy {
		return new FourEyesPolicy(settings: $this->createConfiguredMock(SettingsService::class, ['getFourEyesMode' => $mode]));
	}//end policy()

	/**
	 * Which runs each choice holds to four eyes.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: bool}>
	 */
	public static function choices(): array {
		return [
			'woo, Woo run'       => ['woo', true, true],
			'woo, other run'     => ['woo', false, false],
			'always, Woo run'    => ['always', true, true],
			'always, other run'  => ['always', false, true],
			'off, Woo run'       => ['off', true, false],
			'off, other run'     => ['off', false, false],
		];
	}//end choices()

	/**
	 * The admin's choice and the run's Woo flag decide whether four eyes apply.
	 *
	 * @param string $mode    The choice.
	 * @param bool   $wooRun  Whether the run is a Woo run.
	 * @param bool   $applies Whether four eyes are required.
	 *
	 * @return void
	 */
	#[DataProvider('choices')]
	public function testTheChoiceDecidesWhichRunsNeedFourEyes(string $mode, bool $wooRun, bool $applies): void {
		$this->assertSame($applies, $this->policy(mode: $mode)->appliesTo(wooRun: $wooRun));
	}//end testTheChoiceDecidesWhichRunsNeedFourEyes()

	/**
	 * A run is a Woo run when its caller says so or when it runs with dossier scope.
	 *
	 * @return void
	 */
	public function testAWooRunIsFlaggedOrDossierScoped(): void {
		$plain = new AnonymizeOptions();

		$this->assertFalse($plain->runFor(fileId: 1, entities: [])->isWooRun());
		$this->assertTrue($plain->withWooCase(wooCase: true)->runFor(fileId: 1, entities: [])->isWooRun());
		$this->assertTrue($plain->withScope(scope: 'dossier', dossierKey: null)->runFor(fileId: 1, entities: [])->isWooRun());
		$this->assertFalse($plain->withScope(scope: 'document', dossierKey: null)->runFor(fileId: 1, entities: [])->isWooRun());
	}//end testAWooRunIsFlaggedOrDossierScoped()
}//end class
