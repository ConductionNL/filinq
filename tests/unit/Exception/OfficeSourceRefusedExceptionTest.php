<?php

/**
 * Unit tests for OfficeSourceRefusedException
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Exception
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

namespace OCA\Filinq\Tests\Unit\Exception;

use OCA\Filinq\Exception\OfficeSourceRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OfficeSourceRefusedException
 */
#[CoversClass(OfficeSourceRefusedException::class)]
class OfficeSourceRefusedExceptionTest extends TestCase {

	/**
	 * A refusal without tags is a 422 naming only its reason.
	 *
	 * @return void
	 */
	public function testRefusalWithoutTagsNamesOnlyTheReason(): void {
		$e = new OfficeSourceRefusedException('Macros are not allowed.', OfficeSourceRefusedException::REASON_MACRO);

		$this->assertSame('Macros are not allowed.', $e->getMessage());
		$this->assertSame(422, $e->getCode());
		$this->assertSame('macro', $e->getReason());
		$this->assertSame(['reason' => 'macro'], $e->getErrorDetails());
	}//end testRefusalWithoutTagsNamesOnlyTheReason()

	/**
	 * A refusal for unknown tags names them.
	 *
	 * @return void
	 */
	public function testRefusalWithTagsNamesThem(): void {
		$e = new OfficeSourceRefusedException('Unknown tags.', OfficeSourceRefusedException::REASON_UNKNOWN_TAGS, ['foo', 'bar']);

		$this->assertSame('unknownTags', $e->getReason());
		$this->assertSame(['reason' => 'unknownTags', 'unknownTags' => ['foo', 'bar']], $e->getErrorDetails());
	}//end testRefusalWithTagsNamesThem()
}//end class
