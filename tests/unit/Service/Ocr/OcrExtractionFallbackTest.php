<?php

/**
 * Unit tests for OcrExtractionFallback: when it runs OCR, and what it says when OpenRegister cannot take the text.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Ocr
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Ocr;

use OCA\Filinq\Service\Ocr\OcrExtractionFallback;
use OCA\Filinq\Service\Ocr\OcrResultRepository;
use OCA\Filinq\Service\Ocr\OcrRunService;
use OCA\Filinq\Service\OcrService;
use OCA\Filinq\Service\OpenRegisterTextExtractionCall;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The fallback's edges.
 */
#[CoversClass(OcrExtractionFallback::class)]
#[UsesClass(OpenRegisterTextExtractionCall::class)]
class OcrExtractionFallbackTest extends TestCase {

	/**
	 * @var OcrService&MockObject
	 */
	private OcrService&MockObject $ocr;

	/**
	 * @var OcrRunService&MockObject
	 */
	private OcrRunService&MockObject $runs;

	/**
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $root;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ocr = $this->createMock(OcrService::class);
		$this->runs = $this->createMock(OcrRunService::class);
		$this->root = $this->createMock(IRootFolder::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The fallback under test.
	 *
	 * @return OcrExtractionFallback The fallback.
	 */
	private function fallback(): OcrExtractionFallback {
		return new OcrExtractionFallback(
			ocr: $this->ocr,
			runs: $this->runs,
			results: $this->createMock(OcrResultRepository::class),
			rootFolder: $this->root,
			logger: $this->logger
		);
	}//end fallback()

	/**
	 * A scanned PDF file.
	 *
	 * @return File&MockObject The file.
	 */
	private function scan(): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('application/pdf');
		return $file;
	}//end scan()

	/**
	 * A file id that cannot be looked up does nothing.
	 *
	 * @return void
	 */
	public function testAFailingLookupDoesNothing(): void {
		$this->root->method('getFirstNodeById')->willThrowException(new RuntimeException('storage'));
		$this->runs->expects($this->never())->method('run');

		$this->assertSame([], $this->fallback()->afterExtraction(fileId: 4, textExtractor: new \stdClass(), force: false));
	}//end testAFailingLookupDoesNothing()

	/**
	 * A folder is not OCR'd.
	 *
	 * @return void
	 */
	public function testAFolderIsNotOcred(): void {
		$this->root->method('getFirstNodeById')->willReturn($this->createMock(Folder::class));
		$this->runs->expects($this->never())->method('run');

		$this->assertSame([], $this->fallback()->afterExtraction(fileId: 4, textExtractor: new \stdClass(), force: false));
	}//end testAFolderIsNotOcred()

	/**
	 * A file whose extracted text suffices is not OCR'd; the extractor's text is what is judged.
	 *
	 * @return void
	 */
	public function testAFileWithTextIsNotOcred(): void {
		$this->root->method('getFirstNodeById')->willReturn($this->scan());
		$this->ocr->expects($this->once())->method('needsOcr')->with('application/pdf', 'a full page of text')->willReturn(false);
		$this->runs->expects($this->never())->method('run');
		$extractor = new class {
			/**
			 * @param int $fileId The file.
			 *
			 * @return string The text.
			 */
			public function getExtractedText(int $fileId): string {
				return 'a full page of text';
			}
		};

		$this->assertSame([], $this->fallback()->afterExtraction(fileId: 4, textExtractor: $extractor, force: false));
	}//end testAFileWithTextIsNotOcred()

	/**
	 * When OpenRegister refuses the OCR text, detection stays pending and the refusal is logged.
	 *
	 * @return void
	 */
	public function testARefusedIngestLeavesDetectionPending(): void {
		$this->root->method('getFirstNodeById')->willReturn($this->scan());
		$this->ocr->method('needsOcr')->willReturn(true);
		$this->runs->method('run')->willReturn(
			[
				'processed' => true,
				'text' => 'scanned words',
				'result' => ['confidence' => 0.9, 'textLength' => 13, 'ocrProcessedAt' => '2026-12-08T10:00:00+00:00'],
			]
		);
		$this->logger->expects($this->once())->method('warning')
			->with('OpenRegister did not take the OCR text', ['fileId' => 4, 'exception' => 'extractor offline']);
		$extractor = new class {
			/**
			 * @param int    $fileId The file.
			 * @param string $text   The text.
			 *
			 * @return void
			 */
			public function extractFromProvidedText(int $fileId, string $text): void {
				throw new RuntimeException('extractor offline');
			}
		};

		$result = $this->fallback()->afterExtraction(fileId: 4, textExtractor: $extractor, force: true);

		$this->assertSame(
			[
				'ocr' => ['ran' => true, 'ingested' => false, 'confidence' => 0.9, 'textLength' => 13, 'ocrProcessedAt' => '2026-12-08T10:00:00+00:00'],
				'ocrDetectionPending' => true,
			],
			$result
		);
	}//end testARefusedIngestLeavesDetectionPending()
}//end class
