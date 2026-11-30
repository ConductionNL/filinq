<?php

/**
 * filinq's checked gate is carried over to OpenRegister once, and only where it held.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Repair;

use OCA\Filinq\Repair\CarryCheckedGateToTheEngine;
use OCA\Filinq\Service\Review\DocumentReviewService;
use OCA\Filinq\Service\Review\EngineReviewSetting;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CarryCheckedGateToTheEngine and EngineReviewSetting.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class CarryCheckedGateToTheEngineTest extends TestCase {

	/**
	 * The stored app config, by "app key".
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * An enforced filinq gate switches OpenRegister's review on, keeping its other settings; a second run changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAnEnforcedGateIsCarriedOverOnce(): void {
		$this->stored['openregister fileManagement'] = '{"anonymisation":{"fourEyes":false},"upload":{"maxSize":5}}';
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info');
		$step = new CarryCheckedGateToTheEngine(appConfig: $this->config());

		$step->run(output: $output);
		$after = $this->stored['openregister fileManagement'];
		$step->run(output: $output);

		$this->assertSame(['anonymisation' => ['fourEyes' => false, 'requireReview' => true], 'upload' => ['maxSize' => 5]], json_decode($after, true));
		$this->assertSame($after, $this->stored['openregister fileManagement']);
		$this->assertSame(DocumentReviewService::MODE_ENFORCED, EngineReviewSetting::gateMode(config: $this->config()));
		$this->assertNotSame('', $step->getName());

	}//end testAnEnforcedGateIsCarriedOverOnce()

	/**
	 * An advisory filinq gate, or a choice already made in OpenRegister, is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAnAdvisoryGateOrAnEngineChoiceStays(): void {
		$this->stored['filinq filinq.review.checked_gate'] = 'advisory';
		$this->assertFalse(EngineReviewSetting::carryOver(config: $this->config()));
		$this->assertArrayNotHasKey('openregister fileManagement', $this->stored);
		$this->assertSame(DocumentReviewService::MODE_ADVISORY, EngineReviewSetting::gateMode(config: $this->config()));

		unset($this->stored['filinq filinq.review.checked_gate']);
		$this->stored['openregister fileManagement'] = '{"anonymisation":{"requireReview":false}}';
		$this->assertFalse(EngineReviewSetting::carryOver(config: $this->config()));
		$this->assertSame('{"anonymisation":{"requireReview":false}}', $this->stored['openregister fileManagement']);

	}//end testAnAdvisoryGateOrAnEngineChoiceStays()

	/**
	 * An instance without OpenRegister file settings gets them with review on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testNoStoredSettingsGetReviewOn(): void {
		$this->assertTrue(EngineReviewSetting::carryOver(config: $this->config()));
		$this->assertSame('{"anonymisation":{"requireReview":true}}', $this->stored['openregister fileManagement']);

	}//end testNoStoredSettingsGetReviewOn()

	/**
	 * An app config over the stored array.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$app . ' ' . $key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$app . ' ' . $key] = $value;
				return true;
			}
		);

		return $config;

	}//end config()
}//end class

