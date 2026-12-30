<?php

/**
 * Unit tests for WaarmerkRefusedException
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Exception
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-document-waarmerk-certification/specs/document-waarmerk-certification/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Exception;

use OCA\Filinq\Exception\WaarmerkRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The refusal carries its message, HTTP status (also as code), details and cause.
 */
#[CoversClass(WaarmerkRefusedException::class)]
class WaarmerkRefusedExceptionTest extends TestCase {

	/**
	 * Defaults: 422 and no details.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$e = new WaarmerkRefusedException(message: 'Not finalised');

		$this->assertSame('Not finalised', $e->getMessage());
		$this->assertSame(422, $e->getStatus());
		$this->assertSame(422, $e->getCode());
		$this->assertSame([], $e->getDetails());
		$this->assertNull($e->getPrevious());

	}//end testDefaults()

	/**
	 * Explicit status, details and cause are kept.
	 *
	 * @return void
	 */
	public function testExplicitValuesAreKept(): void {
		$cause = new RuntimeException('key missing');
		$e = new WaarmerkRefusedException(message: 'No key', status: 503, details: ['openSigners' => ['a']], previous: $cause);

		$this->assertSame(503, $e->getStatus());
		$this->assertSame(503, $e->getCode());
		$this->assertSame(['openSigners' => ['a']], $e->getDetails());
		$this->assertSame($cause, $e->getPrevious());

	}//end testExplicitValuesAreKept()
}//end class
