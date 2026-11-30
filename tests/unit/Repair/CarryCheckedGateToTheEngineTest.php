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
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info');
		$step = new CarryCheckedGateToTheEngine(appConfig: $this->config());

		$step->run(output: $output);
		$after = $this->stored['openregister fileManagement'];
		$step->run(output: $output);

		$this->assertSame(
			expected: ['anonymisation' => ['fourEyes' => false, 'requireReview' => true], 'upload' => ['maxSize' => 5]],
			actual: json_decode($after, true)
		);
		$this->assertSame(expected: $after, actual: $this->stored['openregister fileManagement']);
		$this->assertSame(expected: DocumentReviewService::MODE_ENFORCED, actual: (new EngineReviewSetting(config: $this->config()))->gateMode());
		$this->assertNotSame(expected: '', actual: $step->getName());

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
		$this->assertFalse(condition: $this->carried());
		$this->assertArrayNotHasKey(key: 'openregister fileManagement', array: $this->stored);
		$this->assertSame(expected: DocumentReviewService::MODE_ADVISORY, actual: (new EngineReviewSetting(config: $this->config()))->gateMode());

		unset($this->stored['filinq filinq.review.checked_gate']);
		$this->stored['openregister fileManagement'] = '{"anonymisation":{"requireReview":false}}';
		$this->assertFalse(condition: $this->carried());
		$this->assertSame(expected: '{"anonymisation":{"requireReview":false}}', actual: $this->stored['openregister fileManagement']);

	}//end testAnAdvisoryGateOrAnEngineChoiceStays()

	/**
	 * An instance without OpenRegister file settings gets them with review on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testNoStoredSettingsGetReviewOn(): void {
		$this->assertTrue(condition: $this->carried());
		$this->assertSame(expected: '{"anonymisation":{"requireReview":true}}', actual: $this->stored['openregister fileManagement']);

	}//end testNoStoredSettingsGetReviewOn()

	/**
	 * Run the step once and say whether it wrote OpenRegister's setting.
	 *
	 * @return bool True when it wrote.
	 */
	private function carried(): bool {
		$before = ($this->stored['openregister fileManagement'] ?? null);
		(new CarryCheckedGateToTheEngine(appConfig: $this->config()))->run(output: $this->createMock(originalClassName: IOutput::class));

		return ($this->stored['openregister fileManagement'] ?? null) !== $before;

	}//end carried()

	/**
	 * An app config over the stored array.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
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

