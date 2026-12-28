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

use OCA\Filinq\Service\MergedPdfDocument;
use OCA\Filinq\Service\PdfDocumentFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Appending no bytes is refused before anything is read; every page of a PDF is appended.
 */
#[CoversClass(PdfDocumentFactory::class)]
#[UsesClass(MergedPdfDocument::class)]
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

	/**
	 * Every page of the appended PDF lands in the document, each at its own orientation.
	 *
	 * @return void
	 */
	public function testEveryPageIsAppendedAtItsOwnOrientation(): void {
		$factory = new PdfDocumentFactory();
		$source  = $factory->create();
		$source->AddPage('P', 'A4');
		$source->AddPage('P', 'A4');
		$source->AddPage('L', 'A4');
		$pdf = $source->Output('S');

		$document = $factory->create();
		$appended = $factory->appendPages(document: $document, pdf: $pdf);

		self::assertSame(3, $appended);
		self::assertSame(3, $document->PageNo());
		// The last page was landscape in the source and stays landscape.
		self::assertGreaterThan($document->GetPageHeight(), $document->GetPageWidth());
	}//end testEveryPageIsAppendedAtItsOwnOrientation()
}//end class
