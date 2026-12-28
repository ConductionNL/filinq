<?php

/**
 * Unit tests for FlowOperationOutcome
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Flow;

use OCA\Filinq\Flow\FlowOperationOutcome;
use OCA\Filinq\Flow\FlowRunStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for FlowOperationOutcome
 */
#[CoversClass(FlowOperationOutcome::class)]
class FlowOperationOutcomeTest extends TestCase {

	/**
	 * A success carries its summary and produced file.
	 *
	 * @return void
	 */
	public function testSucceededCarriesSummaryAndFile(): void {
		$o = FlowOperationOutcome::succeeded(['pages' => 3], 42);

		$this->assertSame(FlowRunStatus::SUCCEEDED, $o->status);
		$this->assertSame(['pages' => 3], $o->resultSummary);
		$this->assertSame(42, $o->producedFileId);
		$this->assertNull($o->reason);
		$this->assertNull($o->errorMessage);
	}//end testSucceededCarriesSummaryAndFile()

	/**
	 * A failure carries its reason, message and summary.
	 *
	 * @return void
	 */
	public function testFailedCarriesReasonAndMessage(): void {
		$o = FlowOperationOutcome::failed('boom', 'It broke.', ['step' => 1]);

		$this->assertSame(FlowRunStatus::FAILED, $o->status);
		$this->assertSame('boom', $o->reason);
		$this->assertSame('It broke.', $o->errorMessage);
		$this->assertSame(['step' => 1], $o->resultSummary);
		$this->assertNull($o->producedFileId);
	}//end testFailedCarriesReasonAndMessage()

	/**
	 * A skip carries only its reason.
	 *
	 * @return void
	 */
	public function testSkippedCarriesOnlyReason(): void {
		$o = FlowOperationOutcome::skipped('nothing');

		$this->assertSame(FlowRunStatus::SKIPPED, $o->status);
		$this->assertSame('nothing', $o->reason);
		$this->assertSame([], $o->resultSummary);
	}//end testSkippedCarriesOnlyReason()
}//end class
