<?php

/**
 * Tests for ScanOcrText: whether OCR recovered text from a scan.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Kernel\Contracts\OcrResultRepositoryInterface;
use OCA\Filinq\Service\OcrService;
use OCA\Filinq\Service\Review\ScanOcrText;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A scan has an OCR text layer from a stored result or a fresh run, and none otherwise.
 */
#[CoversClass(ScanOcrText::class)]
class ScanOcrTextTest extends TestCase {

	/**
	 * The OCR service double.
	 *
	 * @var OcrService&MockObject
	 */
	private OcrService&MockObject $ocr;

	/**
	 * The stored results double.
	 *
	 * @var OcrResultRepositoryInterface&MockObject
	 */
	private OcrResultRepositoryInterface&MockObject $results;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var ScanOcrText
	 */
	private ScanOcrText $scanText;

	/**
	 * Build the class with doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->ocr      = $this->createMock(OcrService::class);
		$this->results  = $this->createMock(OcrResultRepositoryInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->scanText = new ScanOcrText(ocr: $this->ocr, ocrResults: $this->results, logger: $this->logger);

	}//end setUp()

	/**
	 * A scan file with an id.
	 *
	 * @param int $id The file id.
	 *
	 * @return File&MockObject The file.
	 */
	private function scan(int $id): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);

		return $file;

	}//end scan()

	/**
	 * A stored result with text counts; one without text or an unreadable store does not.
	 *
	 * @return void
	 */
	public function testStoredNeedsAResultWithText(): void {
		$this->results->method('findForFile')->willReturnMap(
			[
				[1, ['textLength' => 12]],
				[2, ['textLength' => 0]],
				[3, null],
			]
		);
		$this->assertTrue($this->scanText->stored(source: $this->scan(1)));
		$this->assertFalse($this->scanText->stored(source: $this->scan(2)));
		$this->assertFalse($this->scanText->stored(source: $this->scan(3)));

		$broken = $this->createMock(OcrResultRepositoryInterface::class);
		$broken->method('findForFile')->willThrowException(new \RuntimeException('gone'));
		$scanText = new ScanOcrText(ocr: $this->ocr, ocrResults: $broken, logger: $this->logger);
		$this->assertFalse($scanText->stored(source: $this->scan(4)));

	}//end testStoredNeedsAResultWithText()

	/**
	 * A stored result answers without running OCR.
	 *
	 * @return void
	 */
	public function testRecoveredUsesTheStoredResultFirst(): void {
		$this->results->method('findForFile')->willReturn(['textLength' => 5]);
		$this->ocr->expects($this->never())->method('processNode');

		$this->assertTrue($this->scanText->recovered(source: $this->scan(1)));

	}//end testRecoveredUsesTheStoredResultFirst()

	/**
	 * Without a stored result, OCR must be enabled and available before it runs.
	 *
	 * @return void
	 */
	public function testRecoveredSkipsOcrThatIsOffOrMissing(): void {
		$this->results->method('findForFile')->willReturn(null);
		$this->ocr->method('isOcrEnabled')->willReturnOnConsecutiveCalls(false, true);
		$this->ocr->method('isTesseractAvailable')->willReturn(false);
		$this->ocr->expects($this->never())->method('processNode');

		$this->assertFalse($this->scanText->recovered(source: $this->scan(1)));
		$this->assertFalse($this->scanText->recovered(source: $this->scan(1)));

	}//end testRecoveredSkipsOcrThatIsOffOrMissing()

	/**
	 * A fresh run counts when it returns text, not when the text is blank.
	 *
	 * @return void
	 */
	public function testRecoveredRunsOcrAndReadsItsText(): void {
		$this->results->method('findForFile')->willReturn(null);
		$this->ocr->method('isOcrEnabled')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(true);
		$this->ocr->method('processNode')->willReturnOnConsecutiveCalls(['text' => 'hello'], ['text' => "  \n"]);

		$this->assertTrue($this->scanText->recovered(source: $this->scan(1)));
		$this->assertFalse($this->scanText->recovered(source: $this->scan(1)));

	}//end testRecoveredRunsOcrAndReadsItsText()

	/**
	 * A failing OCR run is logged and leaves the scan without a text layer.
	 *
	 * @return void
	 */
	public function testRecoveredLogsAFailedRunAndAnswersFalse(): void {
		$this->results->method('findForFile')->willReturn(null);
		$this->ocr->method('isOcrEnabled')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(true);
		$this->ocr->method('processNode')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse($this->scanText->recovered(source: $this->scan(7)));

	}//end testRecoveredLogsAFailedRunAndAnswersFalse()
}//end class
