<?php

/**
 * OcrService::processFile() answers the words with their positions, and addTextLayer() lays text over a redacted scan.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Ocr
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md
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
use OCA\Filinq\Service\OcrService;
use OCA\Filinq\Service\SessionUserFile;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * OcrService::processFile() words and OcrService::addTextLayer().
 */
class OcrServiceWordsTest extends TestCase {

	use OcrDoubles;

	/**
	 * The word "Vries" on page 2.
	 */
	private const VRIES = ['text' => 'Vries', 'page' => 2, 'box' => ['x' => 0.25, 'y' => 0.100057, 'w' => 0.1, 'h' => 0.019954]];

	/**
	 * The service over a session user whose folder holds the given file, with Tesseract present.
	 *
	 * @param File|null           $file      The file id 812004 resolves to; null finds nothing.
	 * @param OcrWordReader       $words     The word reader.
	 * @param OcrTextLayerService $textLayer The text layer writer.
	 * @param bool                $enabled   Whether OCR is switched on.
	 *
	 * @return OcrService&MockObject The service with its engine calls stubbed.
	 */
	private function serviceFor(?File $file, OcrWordReader $words, OcrTextLayerService $textLayer, bool $enabled = true): OcrService {
		$folder = $this->createMock(originalClassName: Folder::class);
		$found = [];
		if ($file !== null) {
			$found = [$file];
		}

		$folder->method('getById')->willReturn($found);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('noor');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'ocr.default_languages' => 'nld+eng',
				'ocr.default_dpi' => '300',
				default => $default,
			}
		);

		$service = $this->getMockBuilder(className: OcrService::class)
			->setConstructorArgs(
				[
					new NullLogger(),
					$config,
					new SessionUserFile(rootFolder: $root, userSession: $session),
					new OcrScanPositions(wordReader: $words, textLayer: $textLayer, logger: new NullLogger()),
				]
			)
			->onlyMethods(['isTesseractAvailable', 'isOcrEnabled', 'extractTextFromImage', 'extractTextFromPdf'])
			->getMock();
		$service->method('isTesseractAvailable')->willReturn(true);
		$service->method('isOcrEnabled')->willReturn($enabled);

		return $service;

	}//end serviceFor()

	/**
	 * A scanned PDF's answer carries its words, read from a local copy with the run's languages and DPI.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#scenario-a-word-on-the-second-page-has-its-page-and-a-relative-box
	 */
	public function testProcessFileAddsTheWords(): void {
		$words = $this->createMock(originalClassName: OcrWordReader::class);
		$words->expects($this->once())->method('read')->willReturnCallback(
			function (string $path, bool $isPdf, string $languages, int $dpi): array {
				$this->assertSame(expected: ['%PDF-1.4 scanned', true, 'nld+eng', 300], actual: [(string) file_get_contents($path), $isPdf, $languages, $dpi]);
				return [self::VRIES];
			}
		);
		$ocr = $this->serviceFor(file: $this->ocrFile(), words: $words, textLayer: $this->createMock(originalClassName: OcrTextLayerService::class));
		$ocr->method('extractTextFromPdf')->willReturn(['text' => 'Geachte heer De Vries', 'confidence' => 91.4]);

		$this->assertSame(
			expected: ['text' => 'Geachte heer De Vries', 'confidence' => 91.4, 'ocrProcessed' => true, 'words' => [self::VRIES]],
			actual: $ocr->processFile(fileId: 812004)
		);

	}//end testProcessFileAddsTheWords()

	/**
	 * Text read without positions answers no words key: neither on a failed pass nor on an empty one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#scenario-text-without-positions-carries-no-words
	 */
	public function testWithoutPositionsTheWordsKeyIsAbsent(): void {
		foreach ([new RuntimeException('The Imagick extension is not loaded.'), []] as $outcome) {
			$words = $this->createMock(originalClassName: OcrWordReader::class);
			if ($outcome instanceof RuntimeException) {
				$words->method('read')->willThrowException($outcome);
			} else {
				$words->method('read')->willReturn($outcome);
			}

			$layer = $this->createMock(originalClassName: OcrTextLayerService::class);
			$ocr = $this->serviceFor(file: $this->ocrFile(mimeType: 'image/png'), words: $words, textLayer: $layer);
			$ocr->method('extractTextFromImage')->willReturn(['text' => 'brief', 'confidence' => 70.0]);

			$this->assertSame(expected: ['text' => 'brief', 'confidence' => 70.0, 'ocrProcessed' => true], actual: $ocr->processFile(fileId: 812004));
		}

	}//end testWithoutPositionsTheWordsKeyIsAbsent()

	/**
	 * When OCR read no text, the word pass is not run at all.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.2
	 */
	public function testNoTextNoWordPass(): void {
		$words = $this->createMock(originalClassName: OcrWordReader::class);
		$words->expects($this->never())->method('read');
		$ocr = $this->serviceFor(file: $this->ocrFile(), words: $words, textLayer: $this->createMock(originalClassName: OcrTextLayerService::class));
		$ocr->method('extractTextFromPdf')->willReturn(['text' => '', 'confidence' => 0.0]);

		$this->assertSame(expected: ['text' => '', 'confidence' => 0.0, 'ocrProcessed' => false], actual: $ocr->processFile(fileId: 812004));

	}//end testNoTextNoWordPass()

	/**
	 * A written layer answers the file, its page count and the pages that carry text now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#scenario-a-three-page-redacted-scan-becomes-searchable
	 */
	public function testAddTextLayerAnswersThePageCounts(): void {
		$file = $this->ocrFile();
		$layer = $this->createMock(originalClassName: OcrTextLayerService::class);
		$layer->expects($this->once())->method('write')->with($file, 'nld+eng', 300)
			->willReturn(['status' => OcrTextLayerService::WRITTEN, 'pages' => 3, 'pagesWithText' => 3]);
		$ocr = $this->serviceFor(file: $file, words: $this->createMock(originalClassName: OcrWordReader::class), textLayer: $layer);

		$this->assertSame(expected: ['fileId' => 812004, 'pages' => 3, 'pagesWithText' => 3], actual: $ocr->addTextLayer(fileId: 812004));

	}//end testAddTextLayerAnswersThePageCounts()

	/**
	 * Every outcome but a written layer throws with its reason.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#scenario-a-layer-that-is-not-written-is-never-an-answer
	 */
	public function testAddTextLayerThrowsWhenTheLayerIsNotWritten(): void {
		foreach ([OcrTextLayerService::SKIP_PROTECTED, OcrTextLayerService::SKIP_NO_WORDS, OcrTextLayerService::SKIP_FAILED] as $status) {
			$layer = $this->createMock(originalClassName: OcrTextLayerService::class);
			$layer->method('write')->willReturn(['status' => $status, 'pages' => 0, 'pagesWithText' => 0]);
			$ocr = $this->serviceFor(file: $this->ocrFile(), words: $this->createMock(originalClassName: OcrWordReader::class), textLayer: $layer);

			try {
				$ocr->addTextLayer(fileId: 812004);
				$this->fail(message: 'A ' . $status . ' layer was answered.');
			} catch (RuntimeException $e) {
				$this->assertSame(expected: 'The text layer of file 812004 was not written: ' . $status . '.', actual: $e->getMessage());
			}
		}

	}//end testAddTextLayerThrowsWhenTheLayerIsNotWritten()

	/**
	 * No PDF, no file, or no OCR: refused before any layer is built.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-2.2
	 */
	public function testAddTextLayerRefusesWhatIsNotAPdf(): void {
		$cases = [
			[$this->ocrFile(mimeType: 'image/png'), true, InvalidArgumentException::class, 'A text layer is written onto a PDF, not onto image/png.'],
			[null, true, 'Exception', 'File 812004 was not found.'],
			[$this->ocrFile(), false, 'Exception', 'OCR is not available: it is switched off or Tesseract is not installed.'],
		];
		foreach ($cases as [$file, $enabled, $exception, $message]) {
			$layer = $this->createMock(originalClassName: OcrTextLayerService::class);
			$layer->expects($this->never())->method('write');
			$ocr = $this->serviceFor(file: $file, words: $this->createMock(originalClassName: OcrWordReader::class), textLayer: $layer, enabled: $enabled);

			try {
				$ocr->addTextLayer(fileId: 812004);
				$this->fail(message: $message . ' was not refused.');
			} catch (\Exception $e) {
				$this->assertSame(expected: $exception, actual: $e::class);
				$this->assertSame(expected: $message, actual: $e->getMessage());
			}
		}

	}//end testAddTextLayerRefusesWhatIsNotAPdf()
}//end class
