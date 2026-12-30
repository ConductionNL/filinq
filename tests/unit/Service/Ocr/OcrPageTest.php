<?php

/**
 * Unit tests for OcrPage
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

use OCA\Filinq\Service\Ocr\OcrPage;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OcrPage
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Ocr
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\Ocr\OcrPage
 */
class OcrPageTest extends TestCase {

	/**
	 * Build one Tesseract TSV row.
	 *
	 * @param int    $level  The level column.
	 * @param int    $left   The left column.
	 * @param int    $top    The top column.
	 * @param int    $width  The width column.
	 * @param int    $height The height column.
	 * @param string $text   The text column.
	 *
	 * @return string The row.
	 */
	private function row(int $level, int $left, int $top, int $width, int $height, string $text=''): string {
		return implode("\t", [$level, 1, 1, 1, 1, 1, $left, $top, $width, $height, 96, $text]);

	}//end row()

	/**
	 * The page size comes from the first level-1 row and the words from level-5 rows.
	 *
	 * @return void
	 */
	public function testFromTsvReadsThePageSizeAndTheWords(): void {
		$tsv = implode(
            "\n",
            [
                'level	page_num	block_num	par_num	line_num	word_num	left	top	width	height	conf	text',
                $this->row(1, 0, 0, 1240, 1754),
                $this->row(4, 10, 10, 300, 40),
                $this->row(5, 12, 14, 80, 30, 'Hallo'),
                $this->row(5, 100, 14, 90, 30, 'wereld'),
            ]
        );

		$page = OcrPage::fromTsv($tsv);

		$this->assertSame(1240, $page->width);
		$this->assertSame(1754, $page->height);
		$this->assertSame(
			[
				['text' => 'Hallo', 'left' => 12, 'top' => 14, 'width' => 80, 'height' => 30],
				['text' => 'wereld', 'left' => 100, 'top' => 14, 'width' => 90, 'height' => 30],
			],
			$page->words
		);

	}//end testFromTsvReadsThePageSizeAndTheWords()

	/**
	 * Rows without text or without a box are not words.
	 *
	 * @return void
	 */
	public function testFromTsvSkipsEmptyAndZeroSizedWords(): void {
		$tsv = implode(
            "\r\n",
            [
                $this->row(1, 0, 0, 500, 700),
                $this->row(5, 1, 1, 50, 20, '   '),
                $this->row(5, 1, 1, 0, 20, 'flat'),
                $this->row(5, 1, 1, 50, 0, 'thin'),
                $this->row(5, 1, 1, 50, 20, ' kept '),
            ]
        );

		$page = OcrPage::fromTsv($tsv);

		$this->assertSame(['kept'], array_column($page->words, 'text'));

	}//end testFromTsvSkipsEmptyAndZeroSizedWords()

	/**
	 * Only the first level-1 row sets the size, and short or non-numeric rows are ignored.
	 *
	 * @return void
	 */
	public function testFromTsvKeepsTheFirstPageSizeAndIgnoresMalformedRows(): void {
		$tsv = implode(
            "\n",
            [
                $this->row(1, 0, 0, 500, 700),
                $this->row(1, 0, 0, 900, 900),
                "5\t1\t1",
                'x'."\t".implode("\t", array_fill(0, 11, '1')),
                '',
            ]
        );

		$page = OcrPage::fromTsv($tsv);

		$this->assertSame(500, $page->width);
		$this->assertSame(700, $page->height);
		$this->assertSame([], $page->words);

	}//end testFromTsvKeepsTheFirstPageSizeAndIgnoresMalformedRows()

	/**
	 * Text that itself contains tabs is kept whole.
	 *
	 * @return void
	 */
	public function testFromTsvKeepsTextWithATab(): void {
		$page = OcrPage::fromTsv($this->row(5, 1, 2, 30, 10, "a\tb"));

		$this->assertSame('a'."\t".'b', $page->words[0]['text']);
		$this->assertSame(0, $page->width);

	}//end testFromTsvKeepsTextWithATab()

	/**
	 * Empty input gives an empty page.
	 *
	 * @return void
	 */
	public function testFromTsvOfNothingIsAnEmptyPage(): void {
		$page = OcrPage::fromTsv('');

		$this->assertSame([0, 0, []], [$page->width, $page->height, $page->words]);

	}//end testFromTsvOfNothingIsAnEmptyPage()
}//end class
