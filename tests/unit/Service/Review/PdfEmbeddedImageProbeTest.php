<?php

/**
 * A PDF with an embedded image is found from its bytes; anything else,
 * or a file that cannot be read, is not.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\Review\PdfEmbeddedImageProbe;
use OCP\Files\File;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdfEmbeddedImageProbe::class)]
class PdfEmbeddedImageProbeTest extends TestCase {

	/**
	 * A file of a type whose stream holds the given bytes.
	 *
	 * @param string $mime  The MIME type.
	 * @param string $bytes The content.
	 *
	 * @return File The file.
	 */
	private function file(string $mime, string $bytes): File {
		$handle = fopen('php://memory', 'r+');
		fwrite($handle, $bytes);
		rewind($handle);
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('fopen')->willReturn($handle);

		return $file;

	}//end file()

	/**
	 * A PDF with an image XObject carries images.
	 *
	 * @return void
	 */
	public function testAPdfWithAnImageXObjectCarriesImages(): void {
		$pdf = "%PDF-1.7\n5 0 obj\n<< /Type /XObject /Subtype /Image /Width 10 /Height 10 /Length 3 >>\nstream\nabc\nendstream\nendobj\n";

		$this->assertTrue(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $this->file(mime: 'application/pdf', bytes: $pdf)));

	}//end testAPdfWithAnImageXObjectCarriesImages()

	/**
	 * The marker is found without spaces between its names.
	 *
	 * @return void
	 */
	public function testAMarkerWithoutSpacesIsFound(): void {
		$file = $this->file(mime: 'application/pdf', bytes: '<</Subtype/Image/Width 1>>');

		$this->assertTrue(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $file));

	}//end testAMarkerWithoutSpacesIsFound()

	/**
	 * A PDF with only fonts and form XObjects carries no images.
	 *
	 * @return void
	 */
	public function testATextOnlyPdfCarriesNone(): void {
		$pdf = "%PDF-1.7\n4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n6 0 obj\n<< /Type /XObject /Subtype /Form >>\nendobj\n";

		$this->assertFalse(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $this->file(mime: 'application/pdf', bytes: $pdf)));

	}//end testATextOnlyPdfCarriesNone()

	/**
	 * A name that only starts with Image is not an image XObject.
	 *
	 * @return void
	 */
	public function testASimilarNameIsNotAnImage(): void {
		$file = $this->file(mime: 'application/pdf', bytes: '<< /Subtype /ImageMask >>');

		$this->assertFalse(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $file));

	}//end testASimilarNameIsNotAnImage()

	/**
	 * A file that is not a PDF is not read at all.
	 *
	 * @return void
	 */
	public function testANonPdfIsNotRead(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMimeType')->willReturn('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
		$file->expects($this->never())->method('fopen');

		$this->assertFalse(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $file));

	}//end testANonPdfIsNotRead()

	/**
	 * A file that refuses to open answers false.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileCarriesNone(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('fopen')->willThrowException(new NotPermittedException('locked'));

		$this->assertFalse(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $file));

	}//end testAnUnreadableFileCarriesNone()

	/**
	 * A file that gives no stream answers false.
	 *
	 * @return void
	 */
	public function testAFileWithoutAStreamCarriesNone(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('fopen')->willReturn(false);

		$this->assertFalse(condition: (new PdfEmbeddedImageProbe())->carriesImages(file: $file));

	}//end testAFileWithoutAStreamCarriesNone()

	/**
	 * A marker split over two reads is still found.
	 *
	 * @return void
	 */
	public function testAMarkerSplitOverTwoReadsIsFound(): void {
		$bytes = str_repeat('x', (1048576 - 8)).'/Subtype /Image >>';
		$handle = fopen('php://memory', 'r+');
		fwrite($handle, $bytes);
		rewind($handle);

		$this->assertTrue(condition: PdfEmbeddedImageProbe::streamCarriesImages(handle: $handle));

	}//end testAMarkerSplitOverTwoReadsIsFound()

	/**
	 * An empty stream carries no images.
	 *
	 * @return void
	 */
	public function testAnEmptyStreamCarriesNone(): void {
		$this->assertFalse(condition: PdfEmbeddedImageProbe::streamCarriesImages(handle: fopen('php://memory', 'r')));

	}//end testAnEmptyStreamCarriesNone()
}//end class
