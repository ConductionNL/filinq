<?php

/**
 * Unit tests for MovePoliciesToTheEngine when moving the term lists throws.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Repair;

use OCA\Filinq\Repair\MovePoliciesToTheEngine;
use OCA\Filinq\Service\Redaction\EnginePolicyMove;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A failure to move the term lists is reported as a warning and the profile still moves.
 */
#[CoversClass(MovePoliciesToTheEngine::class)]
class MovePoliciesToTheEngineCoverageTest extends TestCase {

	/**
	 * The thrown message is named in the warning; the upgrade goes on to the profile.
	 *
	 * @return void
	 */
	public function testAFailedTermMoveIsReportedAndTheProfileStillMoves(): void {
		$move = $this->createMock(EnginePolicyMove::class);
		$move->expects(self::once())->method('moveTerms')->willThrowException(new RuntimeException('engine down'));
		$move->expects(self::once())->method('moveProfile')->willReturn(EnginePolicyMove::PROFILE_HELD);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning')
			->with('The term lists were not moved to OpenRegister: engine down. filinq keeps applying them.');
		$output->expects(self::never())->method('info');

		(new MovePoliciesToTheEngine(move: $move))->run(output: $output);
	}//end testAFailedTermMoveIsReportedAndTheProfileStillMoves()
}//end class
