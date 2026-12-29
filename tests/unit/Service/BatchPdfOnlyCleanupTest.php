<?php

/**
 * Unit tests for the per-file native-intermediate cleanup of a pdf-only batch
 *
 * A batch runs every file through the same PDF gate, so the batch rules are
 * asserted by driving that gate once per file, in order, the way the batch loop does.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/batch-anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymisedPdfOutputService;
use OCA\Filinq\Service\PdfConversionService;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the pdf-only cleanup across the files of one batch
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class BatchPdfOnlyCleanupTest extends TestCase {

	/**
	 * Build a File double with a mime type.
	 *
	 * @param string $mime The mime type the node reports.
	 *
	 * @return File The node double.
	 */
	private function node(string $mime): File {
		$node = $this->createMock(File::class);
		$node->method('getMimeType')->willReturn($mime);

		return $node;
	}//end node()

	/**
	 * Both converted files are PDFs and neither native intermediate is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-the-batch-anonymise-endpoint-must-accept-outputformat-pdf-only-and-default-to-it
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-batch-default-mode-is-pdf-only
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-batch-pdf-only-deletes-each-native-intermediate
	 */
	public function testEveryNativeIntermediateOfABatchIsDeleted(): void {
		$docx = $this->node('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
		$odt = $this->node('application/vnd.oasis.opendocument.text');
		$docxPdf = $this->node('application/pdf');
		$odtPdf = $this->node('application/pdf');
		$docx->expects($this->once())->method('delete');
		$odt->expects($this->once())->method('delete');
		$docxPdf->expects($this->never())->method('delete');
		$odtPdf->expects($this->never())->method('delete');

		$cascade = $this->createMock(PdfConversionService::class);
		$cascade->method('convertToPdf')->willReturnMap([[$docx, $docxPdf], [$odt, $odtPdf]]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$gate = new AnonymisedPdfOutputService(logger: $logger, pdfConversion: $cascade);

		$this->assertSame($docxPdf, $gate->convertResultToPdf($docx, 'pdf-only', 1));
		$this->assertSame($odtPdf, $gate->convertResultToPdf($odt, 'pdf-only', 2));
	}//end testEveryNativeIntermediateOfABatchIsDeleted()

	/**
	 * One failing delete is logged and changes neither that file's outcome nor the next file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-the-batch-anonymise-endpoint-must-accept-outputformat-pdf-only-and-default-to-it
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-one-files-cleanup-failure-does-not-affect-the-others
	 */
	public function testOneFilesCleanupFailureLeavesTheOthersUntouched(): void {
		$first = $this->node('application/msword');
		$second = $this->node('application/msword');
		$firstPdf = $this->node('application/pdf');
		$secondPdf = $this->node('application/pdf');
		$first->expects($this->once())->method('delete')->willThrowException(new \RuntimeException('locked'));
		$second->expects($this->once())->method('delete');

		$cascade = $this->createMock(PdfConversionService::class);
		$cascade->method('convertToPdf')->willReturnMap([[$first, $firstPdf], [$second, $secondPdf]]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('failed to delete native anonymised intermediate'),
			$this->callback(static fn (array $c): bool => $c['fileId'] === 1 && $c['exception'] === \RuntimeException::class)
		);
		$gate = new AnonymisedPdfOutputService(logger: $logger, pdfConversion: $cascade);

		$this->assertSame($firstPdf, $gate->convertResultToPdf($first, 'pdf-only', 1));
		$this->assertSame($secondPdf, $gate->convertResultToPdf($second, 'pdf-only', 2));
	}//end testOneFilesCleanupFailureLeavesTheOthersUntouched()
}//end class
