<?php

/**
 * OcrWordReader: each word with its one-based page and a box relative to that page.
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

use OCA\Filinq\Service\Ocr\OcrPage;
use OCA\Filinq\Service\Ocr\OcrWordReader;
use OCA\Filinq\Service\Ocr\PdfPageRasterizer;
use OCA\Filinq\Service\TesseractCommand;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * OcrWordReader.
 */
class OcrWordReaderTest extends TestCase {

	/**
	 * Tesseract TSV of a 2480 x 3508 page with the given words.
	 *
	 * @param list<array{0: string, 1: int, 2: int, 3: int, 4: int}> $words Text, left, top, width, height.
	 *
	 * @return string The TSV.
	 */
	private static function tsv(array $words): string {
		$rows = [
			"level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext",
			"1\t1\t0\t0\t0\t0\t0\t0\t2480\t3508\t-1\t",
		];
		foreach ($words as $index => [$text, $left, $top, $width, $height]) {
			$rows[] = "5\t1\t1\t1\t1\t" . ($index + 1) . "\t$left\t$top\t$width\t$height\t95.0\t$text";
		}

		return implode("\n", $rows);

	}//end tsv()

	/**
	 * A reader over a rasterizer that renders the given number of pages and a Tesseract answering per image.
	 *
	 * @param array<string, string> $tsvByImage TSV by image basename.
	 * @param int                   $pages      Pages the rasterizer renders.
	 * @param array|null            $asked      Filled with the basename, languages and DPI of each Tesseract call.
	 *
	 * @return OcrWordReader
	 */
	private function reader(array $tsvByImage, int $pages = 0, ?array &$asked = null): OcrWordReader {
		$asked = [];
		$rasterizer = $this->createMock(originalClassName: PdfPageRasterizer::class);
		$rasterizer->method('pages')->willReturnCallback(
			static function (string $pdfPath, int $dpi, string $directory) use ($pages): array {
				$paths = [];
				for ($page = 0; $page < $pages; $page++) {
					$paths[] = $directory . '/page_' . $page . '.png';
					file_put_contents(end($paths), 'png');
				}

				return $paths;
			}
		);
		$tesseract = $this->createMock(originalClassName: TesseractCommand::class);
		$tesseract->method('words')->willReturnCallback(
			static function (string $filePath, string $languages, int $dpi) use ($tsvByImage, &$asked): string {
				$asked[] = [basename($filePath), $languages, $dpi];
				return $tsvByImage[basename($filePath)] ?? '';
			}
		);

		return new OcrWordReader(tesseract: $tesseract, rasterizer: $rasterizer);

	}//end reader()

	/**
	 * A word on the second page of a PDF carries page 2 and a box in fractions of that page.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#scenario-a-word-on-the-second-page-has-its-page-and-a-relative-box
	 */
	public function testAWordOnTheSecondPageHasItsPageAndARelativeBox(): void {
		$before = glob(sys_get_temp_dir() . '/filinq_ocrwords_*');
		$reader = $this->reader(
			tsvByImage: [
				'page_0.png' => self::tsv(words: [['Geachte', 248, 351, 496, 70]]),
				'page_1.png' => self::tsv(words: [['Jan', 310, 351, 248, 70], ['Vries', 620, 351, 248, 70]]),
			],
			pages: 2,
			asked: $asked
		);

		$words = $reader->read(path: '/tmp/scan.pdf', isPdf: true, languages: 'nld+eng', dpi: 300);

		$this->assertSame(expected: ['Geachte', 'Jan', 'Vries'], actual: array_column($words, 'text'));
		$this->assertSame(expected: [1, 2, 2], actual: array_column($words, 'page'));
		$this->assertSame(
			expected: ['text' => 'Vries', 'page' => 2, 'box' => ['x' => 0.25, 'y' => 0.100057, 'w' => 0.1, 'h' => 0.019954]],
			actual: $words[2]
		);
		$this->assertSame(expected: [['page_0.png', 'nld+eng', 300], ['page_1.png', 'nld+eng', 300]], actual: $asked);
		$this->assertSame(expected: $before, actual: glob(sys_get_temp_dir() . '/filinq_ocrwords_*'), message: 'The page images are removed.');

	}//end testAWordOnTheSecondPageHasItsPageAndARelativeBox()

	/**
	 * An image is read as it is, as page 1, without rendering anything.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.1
	 */
	public function testAnImageIsPageOne(): void {
		$rasterizer = $this->createMock(originalClassName: PdfPageRasterizer::class);
		$rasterizer->expects($this->never())->method('pages');
		$tesseract = $this->createMock(originalClassName: TesseractCommand::class);
		$tesseract->expects($this->once())->method('words')->with('/tmp/foto.jpg', 'nld', 200)
			->willReturn(self::tsv(words: [['Bezwaar', 1240, 1754, 620, 175]]));

		$words = (new OcrWordReader(tesseract: $tesseract, rasterizer: $rasterizer))->read(path: '/tmp/foto.jpg', isPdf: false, languages: 'nld', dpi: 200);

		$this->assertSame(expected: [['text' => 'Bezwaar', 'page' => 1, 'box' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.25, 'h' => 0.049886]]], actual: $words);

	}//end testAnImageIsPageOne()

	/**
	 * Without a page size Tesseract reported, no box can be made, so no word is answered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.1
	 */
	public function testAPageWithoutASizeAnswersNoWords(): void {
		$reader = $this->reader(tsvByImage: []);

		$sizeless = new OcrPage(width: 0, height: 0, words: [['text' => 'x', 'left' => 1, 'top' => 1, 'width' => 5, 'height' => 5]]);
		$this->assertSame(expected: [], actual: $reader->relative(page: $sizeless, number: 1));
		$this->assertSame(expected: [], actual: $reader->read(path: '/tmp/leeg.png', isPdf: false, languages: 'nld', dpi: 300));

	}//end testAPageWithoutASizeAnswersNoWords()

	/**
	 * A PDF that cannot be rendered throws, and leaves no temporary directory behind.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.1
	 */
	public function testARenderFailureThrowsAndCleansUp(): void {
		$before = glob(sys_get_temp_dir() . '/filinq_ocrwords_*');
		$rasterizer = $this->createMock(originalClassName: PdfPageRasterizer::class);
		$rasterizer->method('pages')->willThrowException(new RuntimeException('The Imagick extension is not loaded.'));
		$reader = new OcrWordReader(tesseract: $this->createMock(originalClassName: TesseractCommand::class), rasterizer: $rasterizer);

		try {
			$reader->read(path: '/tmp/scan.pdf', isPdf: true, languages: 'nld', dpi: 300);
			$this->fail(message: 'A render failure was not thrown.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'The Imagick extension is not loaded.', actual: $e->getMessage());
		}

		$this->assertSame(expected: $before, actual: glob(sys_get_temp_dir() . '/filinq_ocrwords_*'));

	}//end testARenderFailureThrowsAndCleansUp()
}//end class
