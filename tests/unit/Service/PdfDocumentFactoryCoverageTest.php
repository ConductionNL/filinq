<?php

/**
 * Unit tests for PdfDocumentFactory refusing empty input.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\PdfDocumentFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Appending no bytes is refused before anything is read.
 *
 * @covers \OCA\Filinq\Service\PdfDocumentFactory
 * @uses   \OCA\Filinq\Service\MergedPdfDocument
 */
class PdfDocumentFactoryCoverageTest extends TestCase {

	/**
	 * An empty byte string is refused with its reason.
	 *
	 * @return void
	 */
	public function testEmptyBytesAreRefused(): void {
		$factory  = new PdfDocumentFactory();
		$document = $factory->create();

		try {
			$factory->appendPages(document: $document, pdf: '');
			self::fail('Empty bytes must be refused.');
		} catch (RuntimeException $e) {
			self::assertSame('There are no bytes to append.', $e->getMessage());
		}
	}//end testEmptyBytesAreRefused()
}//end class
