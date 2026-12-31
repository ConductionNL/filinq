<?php

/**
 * Unit tests for FourEyesPolicy.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Redaction
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\Redaction\FourEyesPolicy;
use OCA\Filinq\Service\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The admin's four-eyes mode decides whether the checker and the anonymiser must differ.
 */
class FourEyesPolicyTest extends TestCase {

	/**
	 * Build the policy over a settings double that answers one mode.
	 *
	 * @param string $mode The stored four-eyes mode.
	 *
	 * @return FourEyesPolicy
	 */
	private function make(string $mode): FourEyesPolicy {
		$settings = $this->createStub(originalClassName: SettingsService::class);
		$settings->method('getFourEyesMode')->willReturn($mode);

		return new FourEyesPolicy(settings: $settings);
	}//end make()

	/**
	 * Every mode against both kinds of run.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: bool}>
	 */
	public static function modes(): array {
		return [
			'always applies to a Woo run' => ['always', true, true],
			'always applies to any other run' => ['always', false, true],
			'off applies to a Woo run never' => ['off', true, false],
			'off applies to any other run never' => ['off', false, false],
			'woo follows a Woo run' => ['woo', true, true],
			'woo leaves any other run' => ['woo', false, false],
		];
	}//end modes()

	/**
	 * The mode and the kind of run give whether four eyes are required.
	 *
	 * @param string $mode     The stored mode.
	 * @param bool   $wooRun   Whether the run is a Woo run.
	 * @param bool   $expected Whether four eyes are required.
	 *
	 * @return void
	 */
	#[DataProvider('modes')]
	public function testAppliesTo(string $mode, bool $wooRun, bool $expected): void {
		$this->assertSame(expected: $expected, actual: $this->make(mode: $mode)->appliesTo(wooRun: $wooRun));
	}//end testAppliesTo()
}//end class
