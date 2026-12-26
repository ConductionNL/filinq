<?php

/**
 * Unit tests for OcrScanPositions
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Ocr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Ocr;

use InvalidArgumentException;
use OCA\Filinq\Service\Ocr\OcrScanPositions;
use OCA\Filinq\Service\Ocr\OcrTextLayerService;
use OCA\Filinq\Service\Ocr\OcrWordReader;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for OcrScanPositions
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Ocr
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\Ocr\OcrScanPositions
 */
class OcrScanPositionsTest extends TestCase {

	private OcrWordReader&MockObject $reader;

	private OcrTextLayerService&MockObject $layer;

	private LoggerInterface&MockObject $logger;

	private OcrScanPositions $positions;

	/**
	 * Build the class under test over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader    = $this->createMock(OcrWordReader::class);
		$this->layer     = $this->createMock(OcrTextLayerService::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->positions = new OcrScanPositions($this->reader, $this->layer, $this->logger);

	}//end setUp()

	/**
	 * Build a file double.
	 *
	 * @param string $mime    The mime type.
	 * @param string $content The content.
	 *
	 * @return File The file.
	 */
	private function file(string $mime, string $content='data'): File {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getContent')->willReturn($content);
		$file->method('getId')->willReturn(42);

		return $file;

	}//end file()

	/**
	 * The words come from the reader, run on a copy of the file's content.
	 *
	 * @return void
	 */
	public function testWordsReturnsWhatTheReaderFindsForAPdf(): void {
		$seen = [];
		$this->reader->expects($this->once())->method('read')->willReturnCallback(
            function (string $path, bool $isPdf, string $languages, int $dpi) use (&$seen): array {
                $seen = ['content' => file_get_contents($path), 'isPdf' => $isPdf, 'languages' => $languages, 'dpi' => $dpi];
                return [['text' => 'Hallo']];
            }
        );

		$words = $this->positions->words($this->file('application/pdf', 'PDFDATA'), 'nld+eng', 300);

		$this->assertSame([['text' => 'Hallo']], $words);
		$this->assertSame(['content' => 'PDFDATA', 'isPdf' => true, 'languages' => 'nld+eng', 'dpi' => 300], $seen);

	}//end testWordsReturnsWhatTheReaderFindsForAPdf()

	/**
	 * An image is read as an image, and the temporary copy is removed afterwards.
	 *
	 * @return void
	 */
	public function testWordsReadsAnImageAndRemovesTheTemporaryCopy(): void {
		$path  = '';
		$isPdf = null;
		$this->reader->method('read')->willReturnCallback(
            function (string $p, bool $pdf) use (&$path, &$isPdf): array {
                $path  = $p;
                $isPdf = $pdf;
                return [];
            }
        );

		$this->positions->words($this->file('image/png'), 'eng', 200);

		$this->assertFalse($isPdf);
		$this->assertNotSame('', $path);
		$this->assertFileDoesNotExist($path);

	}//end testWordsReadsAnImageAndRemovesTheTemporaryCopy()

	/**
	 * A reader failure gives no words and a logged warning.
	 *
	 * @return void
	 */
	public function testWordsReturnsNothingAndLogsWhenTheReaderFails(): void {
		$this->reader->method('read')->willThrowException(new RuntimeException('tesseract missing'));
		$this->logger->expects($this->once())->method('warning')->with(
            $this->stringContains('could not be read'),
            $this->callback(static fn (array $context): bool => $context['fileId'] === 42 && $context['exception'] === 'tesseract missing')
        );

		$this->assertSame([], $this->positions->words($this->file('application/pdf'), 'eng', 200));

	}//end testWordsReturnsNothingAndLogsWhenTheReaderFails()

	/**
	 * A text layer is only written onto a PDF.
	 *
	 * @return void
	 */
	public function testTextLayerRefusesAFileThatIsNotAPdf(): void {
		$this->layer->expects($this->never())->method('write');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('image/png');

		$this->positions->textLayer($this->file('image/png'), 'eng', 200);

	}//end testTextLayerRefusesAFileThatIsNotAPdf()

	/**
	 * The written counts come back when the layer was written.
	 *
	 * @return void
	 */
	public function testTextLayerReturnsThePageCountsWhenWritten(): void {
		$this->layer->method('write')->willReturn(
            ['status' => OcrTextLayerService::WRITTEN, 'pages' => 3, 'pagesWithText' => 2]
        );

		$result = $this->positions->textLayer($this->file('application/pdf'), 'eng', 200);

		$this->assertSame(['pages' => 3, 'pagesWithText' => 2], $result);

	}//end testTextLayerReturnsThePageCountsWhenWritten()

	/**
	 * Any other status is an error naming the file and the status.
	 *
	 * @return void
	 */
	public function testTextLayerThrowsWhenTheLayerWasNotWritten(): void {
		$this->layer->method('write')->willReturn(['status' => 'skipped', 'pages' => 0, 'pagesWithText' => 0]);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The text layer of file 42 was not written: skipped.');

		$this->positions->textLayer($this->file('application/pdf'), 'eng', 200);

	}//end testTextLayerThrowsWhenTheLayerWasNotWritten()
}//end class
