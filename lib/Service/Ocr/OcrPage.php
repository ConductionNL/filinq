<?php

/**
 * OCR Page
 *
 * One page as Tesseract read it: the size of the image it read, in pixels,
 * and each recognised word with its box in that image.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Ocr
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Ocr;

/**
 * The words of one page and the pixel size they are measured in.
 */
final class OcrPage {

	/**
	 * Constructor.
	 *
	 * @param int $width The image width in pixels.
	 * @param int $height The image height in pixels.
	 * @param list<array{text: string, left: int, top: int, width: int, height: int}> $words The words, in reading order.
	 */
	public function __construct(
		public readonly int $width,
		public readonly int $height,
		public readonly array $words,
	) {

	}//end __construct()

	/**
	 * The page read from Tesseract's TSV output.
	 *
	 * The level-1 row gives the image size; each level-5 row with text is a word.
	 * A row read through exec() has lost its trailing tab, so a row without text
	 * is accepted with eleven cells.
	 *
	 * @param string $tsv The TSV text, header line first.
	 *
	 * @return self The page; without a level-1 row its size is 0 x 0.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Each branch skips one kind of malformed TSV row;
	 * they are independent checks of one line.
	 *
	 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#task-1.1
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.1
	 */
	public static function fromTsv(string $tsv): self {
		$width  = 0;
		$height = 0;
		$words  = [];
		$lines = preg_split('/\r?\n/', $tsv);
		if ($lines === false) {
			$lines = [];
		}

		foreach ($lines as $line) {
			$cells = self::cellsOf(line: $line);
			if ($cells === null) {
				continue;
			}

			if ($cells[0] === '1' && $width === 0) {
				$width  = (int) $cells[8];
				$height = (int) $cells[9];
				continue;
			}

			$word = self::wordOf(cells: $cells);
			if ($word !== null) {
				$words[] = $word;
			}
		}

		return new self(width: $width, height: $height, words: $words);

	}//end fromTsv()

	/**
	 * The cells of one TSV row, or null for a header or short row.
	 *
	 * A row without text ends in a tab that exec() strips, so the size row has 11 cells, not 12.
	 *
	 * @param string $line One TSV line.
	 *
	 * @return array<int, string>|null The cells, or null when the row carries no level.
	 */
	private static function cellsOf(string $line): ?array {
		$cells = explode("\t", $line);
		if (count($cells) < 10 || ctype_digit($cells[0]) === false) {
			return null;
		}

		return $cells;

	}//end cellsOf()

	/**
	 * The word a level-5 row describes, or null for any other row, an empty word or a zero-sized box.
	 *
	 * @param array<int, string> $cells The cells of one TSV row.
	 *
	 * @return array{text: string, left: int, top: int, width: int, height: int}|null The word.
	 */
	private static function wordOf(array $cells): ?array {
		$text = trim(implode("\t", array_slice($cells, 11)));
		if ($cells[0] !== '5' || $text === '' || (int) $cells[8] <= 0 || (int) $cells[9] <= 0) {
			return null;
		}

		return [
			'text' => $text,
			'left' => (int) $cells[6],
			'top' => (int) $cells[7],
			'width' => (int) $cells[8],
			'height' => (int) $cells[9],
		];

	}//end wordOf()
}//end class
