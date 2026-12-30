<?php

/**
 * Unit tests for ScanSplitFailedException.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Exception
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Exception;

use OCA\Filinq\Exception\ScanSplitFailedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A failed split step carries the reason the batch records.
 */
class ScanSplitFailedExceptionTest extends TestCase {

	/**
	 * The message is the recorded reason and the previous error is chained.
	 *
	 * @return void
	 */
	public function testCarriesReasonAndPrevious(): void {
		$previous = new RuntimeException('no pages');
		$error = new ScanSplitFailedException('The scan could not be split', 2, $previous);

		$this->assertInstanceOf(RuntimeException::class, $error);
		$this->assertSame('The scan could not be split', $error->getMessage());
		$this->assertSame(2, $error->getCode());
		$this->assertSame($previous, $error->getPrevious());
	}
}//end class
