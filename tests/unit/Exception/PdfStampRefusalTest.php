<?php

/**
 * Unit tests for PdfStampRefusal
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

use OCA\Filinq\Exception\PdfStampRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A stamp refusal carries its code, its reason, 422 and the failure behind it.
 */
#[CoversClass(PdfStampRefusal::class)]
class PdfStampRefusalTest extends TestCase {

	/**
	 * The refusal exposes the code, the reason, HTTP 422 and the previous failure.
	 *
	 * @return void
	 */
	public function testTheRefusalCarriesCodeReasonStatusAndCause(): void {
		$cause = new RuntimeException('boom');
		$refusal = new PdfStampRefusal(refusalCode: PdfStampRefusal::FAILED, reason: 'The PDF could not be stamped.', previous: $cause);

		$this->assertSame(
			[PdfStampRefusal::FAILED, 'The PDF could not be stamped.', 422, $cause],
			[$refusal->getRefusalCode(), $refusal->getMessage(), $refusal->getCode(), $refusal->getPrevious()]
		);
	}//end testTheRefusalCarriesCodeReasonStatusAndCause()
}//end class
