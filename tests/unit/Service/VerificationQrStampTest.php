<?php

/**
 * Unit tests for VerificationQrStamp.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Mpdf\Mpdf;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\PdfStreamReaderFactory;
use OCA\Filinq\Service\Qr\QrCodeEncoder;
use OCA\Filinq\Service\TemplateRenderer;
use OCA\Filinq\Service\VerificationQrStamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The stamp keeps every page and draws the QR code on the last one.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(VerificationQrStamp::class)]
#[UsesClass(PdfService::class)]
#[UsesClass(PdfStreamReaderFactory::class)]
#[UsesClass(QrCodeEncoder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Qr\QrErrorCorrection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Qr\QrFormatBits::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Qr\QrMaskPenalty::class)]
class VerificationQrStampTest extends TestCase {

	/**
	 * The link stamped throughout.
	 *
	 * @var string
	 */
	private const URL = 'https://cloud.example.nl/apps/filinq/verify/0123456789abcdef0123456789abcdef';

	/**
	 * The stamp over the real PDF service and encoder.
	 *
	 * @return VerificationQrStamp
	 */
	private function stamp(): VerificationQrStamp {
		return new VerificationQrStamp(
			pdfService: new PdfService(logger: new NullLogger(), templateRenderer: $this->createMock(TemplateRenderer::class)),
			streamReaders: new PdfStreamReaderFactory(),
			encoder: new QrCodeEncoder()
		);
	}//end stamp()

	/**
	 * A PDF of a number of pages.
	 *
	 * @param int $pages The page count.
	 *
	 * @return string The PDF bytes.
	 */
	private static function pdf(int $pages): string {
		$mpdf = new Mpdf(['tempDir' => sys_get_temp_dir() . '/mpdf']);
		$mpdf->WriteHTML(implode('<pagebreak />', array_map(static fn (int $page): string => '<p>Page ' . $page . '</p>', range(1, $pages))));

		return $mpdf->Output('', 'S');
	}//end pdf()

	/**
	 * How many filled rectangles each content stream of a PDF draws.
	 *
	 * @param string $pdf The PDF bytes.
	 *
	 * @return array<int, int> The count of filled rectangles ("re" then "f") per stream.
	 */
	private static function rectanglesPerPage(string $pdf): array {
		$counts = [];
		preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
		foreach ($streams[1] as $stream) {
			$content = @gzuncompress($stream);
			if ($content === false) {
				$content = $stream;
			}

			$counts[] = preg_match_all('/ re\s+f/', $content);
		}

		return $counts;
	}//end rectanglesPerPage()

	/**
	 * Every page is kept and the last one carries one rectangle per dark
	 * module plus the light background.
	 *
	 * @return void
	 */
	public function testThePagesAreKeptAndTheLastCarriesTheCode(): void {
		$source = self::pdf(pages: 2);
		$dark = array_sum(array_map(static fn (array $row): int => count(array_filter($row)), (new QrCodeEncoder())->encode(text: self::URL)));

		$stamped = $this->stamp()->stamp(pdf: $source, url: self::URL, caption: 'Verify this document');

		$reader = new Mpdf(['tempDir' => sys_get_temp_dir() . '/mpdf']);
		$this->assertSame(2, $reader->setSourceFile((new PdfStreamReaderFactory())->fromString(content: $stamped)));
		$this->assertContains(($dark + 1), self::rectanglesPerPage(pdf: $stamped), 'the QR code is drawn as its dark modules on a light square');
		$this->assertNotContains(($dark + 1), self::rectanglesPerPage(pdf: $source));

	}//end testThePagesAreKeptAndTheLastCarriesTheCode()

	/**
	 * Only an unencrypted PDF can be stamped.
	 *
	 * @return void
	 */
	public function testOnlyAnUnencryptedPdfCanBeStamped(): void {
		$stamp = $this->stamp();

		$this->assertTrue($stamp->canStamp(content: self::pdf(pages: 1)));
		$this->assertFalse($stamp->canStamp(content: 'PK zip bytes'));
		$this->assertFalse($stamp->canStamp(content: "%PDF-1.7\n1 0 obj << /Encrypt 5 0 R >> endobj"));

	}//end testOnlyAnUnencryptedPdfCanBeStamped()

	/**
	 * Bytes that are not a PDF are refused, not passed to mPDF.
	 *
	 * @return void
	 */
	public function testANonPdfIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Only an unencrypted PDF can carry the verification QR code');

		$this->stamp()->stamp(pdf: 'Hello', url: self::URL, caption: 'Verify this document');

	}//end testANonPdfIsRefused()

	/**
	 * A PDF mPDF cannot read is refused with the reason.
	 *
	 * @return void
	 */
	public function testAnUnreadablePdfIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The verification QR code could not be stamped: ');

		$this->stamp()->stamp(pdf: "%PDF-1.7\nnot really a pdf", url: self::URL, caption: 'Verify this document');

	}//end testAnUnreadablePdfIsRefused()
	/**
	 * A PDF that parses but has no pages is refused as such.
	 *
	 * @return void
	 */
	public function testAPdfWithoutPagesIsRefused(): void {
		$objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [] /Count 0 >>'];
		$pdf = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
		}

		$xref = strlen($pdf);
		$pdf .= "xref\n0 3\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		$pdf .= "trailer\n<< /Size 3 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('The PDF has no pages');

		$this->stamp()->stamp(pdf: $pdf, url: 'https://example.org/v/1', caption: 'Controleer');
	}//end testAPdfWithoutPagesIsRefused()

	/**
	 * Each dark module is filled at the stamp's corner plus the quiet-zone offset plus its own row and column.
	 *
	 * @return void
	 */
	public function testEachDarkModuleIsFilledAtItsOwnPosition(): void {
		$step = VerificationQrStamp::MODULE_MM;
		$drawn = [];
		$mpdf = $this->createMock(Mpdf::class);
		$mpdf->method('Rect')->willReturnCallback(
			function (float $x, float $y, float $w, float $h, string $style) use (&$drawn): void {
				$drawn[] = [round($x, 4), round($y, 4), $w, $h, $style];
			}
		);

		$method = new \ReflectionMethod(VerificationQrStamp::class, 'drawModules');
		$method->invoke(
			$this->stamp(),
			$mpdf,
			['matrix' => [[true, false], [false, true]], 'left' => 100.0, 'top' => 200.0, 'origin' => 1.0]
		);

		$this->assertSame(
			[
				[101.0, 201.0, $step, $step, 'F'],
				[round(101.0 + $step, 4), round(201.0 + $step, 4), $step, $step, 'F'],
			],
			$drawn
		);
	}//end testEachDarkModuleIsFilledAtItsOwnPosition()
}//end class
