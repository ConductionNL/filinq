<?php

/**
 * The in-process loop guard: producing() marks the process as writing output
 * for exactly the duration of the work, also when the work throws.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Flow;

use OCA\Filinq\Flow\FlowOutputGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for FlowOutputGuard.
 */
#[CoversClass(FlowOutputGuard::class)]
class FlowOutputGuardTest extends TestCase {

	/**
	 * The guard is up while the work runs and down afterwards; the result is passed through.
	 *
	 * @return void
	 */
	public function testProducingWrapsTheWork(): void {
		$this->assertFalse(FlowOutputGuard::isProducing());

		$seen = [];
		$result = FlowOutputGuard::producing(
			static function () use (&$seen): string {
				$seen[] = FlowOutputGuard::isProducing();
				$seen[] = FlowOutputGuard::producing(static fn (): bool => FlowOutputGuard::isProducing());
				$seen[] = FlowOutputGuard::isProducing();
				return 'done';
			}
		);

		$this->assertSame('done', $result);
		$this->assertSame([true, true, true], $seen);
		$this->assertFalse(FlowOutputGuard::isProducing());

	}//end testProducingWrapsTheWork()

	/**
	 * A throwing work still lowers the guard.
	 *
	 * @return void
	 */
	public function testTheGuardIsLoweredWhenTheWorkThrows(): void {
		try {
			FlowOutputGuard::producing(static fn (): never => throw new RuntimeException('boom'));
			$this->fail('The exception should propagate.');
		} catch (RuntimeException $e) {
			$this->assertSame('boom', $e->getMessage());
		}

		$this->assertFalse(FlowOutputGuard::isProducing());

	}//end testTheGuardIsLoweredWhenTheWorkThrows()
}//end class
