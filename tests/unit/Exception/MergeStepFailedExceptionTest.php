<?php

/**
 * Unit tests for MergeStepFailedException.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Exception
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-merge/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Exception;

use OCA\Filinq\Exception\MergeStepFailedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A failed merge step carries the reason the job records.
 */
class MergeStepFailedExceptionTest extends TestCase {

	/**
	 * The message is the recorded reason and the previous error is chained.
	 *
	 * @return void
	 */
	public function testCarriesReasonAndPrevious(): void {
		$previous = new RuntimeException('disk full');
		$error = new MergeStepFailedException('The output could not be written', 3, $previous);

		$this->assertInstanceOf(RuntimeException::class, $error);
		$this->assertSame('The output could not be written', $error->getMessage());
		$this->assertSame(3, $error->getCode());
		$this->assertSame($previous, $error->getPrevious());
	}
}//end class
