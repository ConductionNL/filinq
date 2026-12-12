<?php

/**
 * OCR Word Reader
 *
 * Reads the words of a scanned file with their page and their box, so a caller
 * that redacts by position (OpenRegister's image seam, reached through
 * OpenCatalogi's Woo path) knows where each word is. Boxes are relative to the
 * page: x and w are fractions of its width, y and h of its height, so they hold
 * at any resolution the page is later rendered at.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Ocr
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Ocr;

use OCA\Filinq\Service\TesseractCommand;
use RuntimeException;

/**
 * The words of an image or a PDF, each with its page and a box relative to that page.
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 */
class OcrWordReader {

	/**
	 * Decimals a relative box coordinate is rounded to: well below a pixel at any scan resolution.
	 */
	private const BOX_PRECISION = 6;

	/**
	 * Constructor.
	 *
	 * @param TesseractCommand  $tesseract  Reads the words of a page image as TSV.
	 * @param PdfPageRasterizer $rasterizer Renders the pages of a PDF.
	 */
	public function __construct(
		private readonly TesseractCommand $tesseract,
		private readonly PdfPageRasterizer $rasterizer,
	) {

	}//end __construct()

	/**
	 * The words of a file: an image is one page, a PDF is rendered page by page.
	 *
	 * @param string $path      The local copy of the file.
	 * @param bool   $isPdf     Whether it is a PDF.
	 * @param string $languages Tesseract language codes.
	 * @param int    $dpi       The resolution pages are read at.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words in reading order.
	 *
	 * @throws RuntimeException When the pages of a PDF cannot be rendered.
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#requirement-ocr-answers-each-word-with-its-page-and-box-req-ocr-06
	 */
	public function read(string $path, bool $isPdf, string $languages, int $dpi): array {
		if ($isPdf === false) {
			return $this->ofImage(imagePath: $path, page: 1, languages: $languages, dpi: $dpi);
		}

		$directory = sys_get_temp_dir() . '/filinq_ocrwords_' . bin2hex(random_bytes(6));
		mkdir($directory, 0700, true);
		$words = [];
		try {
			$images = $this->rasterizer->pages(pdfPath: $path, dpi: $dpi, directory: $directory);
			foreach ($images as $index => $image) {
				array_push($words, ...$this->ofImage(imagePath: $image, page: $index + 1, languages: $languages, dpi: $dpi));
			}
		} finally {
			$this->remove(directory: $directory);
		}

		return $words;

	}//end read()

	/**
	 * Remove a directory of page images.
	 *
	 * @param string $directory The directory.
	 *
	 * @return void
	 */
	private function remove(string $directory): void {
		array_map('unlink', array_filter((array) glob($directory . '/*'), 'is_string'));
		rmdir($directory);

	}//end remove()

	/**
	 * The words of one page image, with boxes relative to the image's size.
	 *
	 * @param string $imagePath The page image.
	 * @param int    $page      Its one-based page number.
	 * @param string $languages Tesseract language codes.
	 * @param int    $dpi       The resolution.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words; none when Tesseract
	 *                                                                                                   reports no page size.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OcrPage's named constructor builds a value object from OCR
	 * output; an instance would add nothing.
	 */
	private function ofImage(string $imagePath, int $page, string $languages, int $dpi): array {
		$read = OcrPage::fromTsv(tsv: $this->tesseract->words(filePath: $imagePath, languages: $languages, dpi: $dpi));

		return $this->relative(page: $read, number: $page);

	}//end ofImage()

	/**
	 * A page's pixel boxes as fractions of the page.
	 *
	 * @param OcrPage $page   The words in pixels.
	 * @param int     $number The one-based page number.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words; none without a page size.
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/specs/ocr-document-scanning/spec.md#scenario-a-word-on-the-second-page-has-its-page-and-a-relative-box
	 */
	public function relative(OcrPage $page, int $number): array {
		if ($page->width <= 0 || $page->height <= 0) {
			return [];
		}

		$words = [];
		foreach ($page->words as $word) {
			$words[] = [
				'text' => $word['text'],
				'page' => $number,
				'box' => [
					'x' => round($word['left'] / $page->width, self::BOX_PRECISION),
					'y' => round($word['top'] / $page->height, self::BOX_PRECISION),
					'w' => round($word['width'] / $page->width, self::BOX_PRECISION),
					'h' => round($word['height'] / $page->height, self::BOX_PRECISION),
				],
			];
		}

		return $words;

	}//end relative()
}//end class
