<?php

/**
 * Unit tests for PdfPageRasterizer, over the Imagick doubles.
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

use OCA\Filinq\Service\Ocr\PdfPageRasterizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/ImagickPdfDoubles.php';

/**
 * One PNG per page, named by page index, and a plain refusal without Imagick.
 */
#[CoversClass(PdfPageRasterizer::class)]
class PdfPageRasterizerTest extends TestCase {

	/**
	 * Forget what the doubles were told.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ImagickPdfWorld::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without Imagick the rasterizer refuses with a message that names the extension.
	 *
	 * @return void
	 */
	public function testWithoutImagickTheRasterizerRefuses(): void {
		ImagickPdfWorld::$extensionLoaded = false;

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The Imagick extension is not loaded.');

		(new PdfPageRasterizer())->pages(pdfPath: '/nonexistent.pdf', dpi: 300, directory: sys_get_temp_dir());
	}//end testWithoutImagickTheRasterizerRefuses()

	/**
	 * Every page is written as page_<index>.png in the directory, in order.
	 *
	 * @return void
	 */
	public function testEveryPageIsWrittenAsAPngInTheDirectory(): void {
		if (\extension_loaded('imagick') === true) {
			$this->markTestSkipped('The real Imagick is loaded; the page-count double is not in play.');
		}

		ImagickPdfWorld::$extensionLoaded = true;
		ImagickPdfWorld::$pages = 3;

		$paths = (new PdfPageRasterizer())->pages(pdfPath: '/in.pdf', dpi: 150, directory: '/work');

		$this->assertSame(['/work/page_0.png', '/work/page_1.png', '/work/page_2.png'], $paths);
		$this->assertSame(
			[['writeImage', '/work/page_0.png'], ['writeImage', '/work/page_1.png'], ['writeImage', '/work/page_2.png']],
			ImagickPdfWorld::$calls
		);
	}//end testEveryPageIsWrittenAsAPngInTheDirectory()

	/**
	 * A PDF without pages yields no images.
	 *
	 * @return void
	 */
	public function testAPdfWithoutPagesYieldsNoImages(): void {
		if (\extension_loaded('imagick') === true) {
			$this->markTestSkipped('The real Imagick is loaded; the page-count double is not in play.');
		}

		ImagickPdfWorld::$extensionLoaded = true;

		$this->assertSame([], (new PdfPageRasterizer())->pages(pdfPath: '/in.pdf', dpi: 150, directory: '/work'));
	}//end testAPdfWithoutPagesYieldsNoImages()
}//end class
