<?php

/**
 * Redaction Not Reviewed Exception Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Exception
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Exception;

use OCA\Filinq\Exception\RedactionNotReviewedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The exception carries every reason field it was built with.
 */
#[CoversClass(RedactionNotReviewedException::class)]
class RedactionNotReviewedExceptionTest extends TestCase {

	/**
	 * Every accessor returns the value passed to the constructor.
	 *
	 * @return void
	 */
	public function testAccessorsReturnTheConstructorValues(): void {
		$e = new RedactionNotReviewedException(
			reason: 'stale',
			message: 'Review again',
			document: 'doc-1',
			checkedRun: 'run-a',
			currentRun: 'run-b',
			instruction: 'Open the workbench'
		);

		self::assertSame(expected: 'stale', actual: $e->getReason());
		self::assertSame(expected: 'Review again', actual: $e->getMessage());
		self::assertSame(expected: 'doc-1', actual: $e->getDocument());
		self::assertSame(expected: 'run-a', actual: $e->getCheckedRun());
		self::assertSame(expected: 'run-b', actual: $e->getCurrentRun());
		self::assertSame(expected: 'Open the workbench', actual: $e->getInstruction());
	}//end testAccessorsReturnTheConstructorValues()
}//end class
