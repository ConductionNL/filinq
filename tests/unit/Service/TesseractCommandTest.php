<?php

/**
 * The tesseract command line as OcrService uses it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\TesseractCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The hOCR confidence mean, and answers that hold with or without tesseract installed.
 */
#[CoversClass(TesseractCommand::class)]
class TesseractCommandTest extends TestCase {

	/**
	 * hOCR fragments and their mean word confidence.
	 *
	 * @return array<string, array{0: string, 1: float}>
	 */
	public static function hocr(): array {
		$word = static fn (int $conf): string => "<span class='ocrx_word' title='bbox 1 2 3 4; x_wconf " . $conf . "'>w</span>";
		return [
			'no words' => ['<div class="ocr_page"></div>', 0.0],
			'empty output' => ['', 0.0],
			'one word' => [$word(87), 87.0],
			'a mean rounded to one decimal' => [$word(90) . $word(85) . $word(80), 85.0],
			'a mean that needs rounding' => [$word(90) . $word(91) . $word(91), 90.7],
			'a zero confidence counts' => [$word(0) . $word(100), 50.0],
			'several spaces before the number' => ['x_wconf    42', 42.0],
			'a line break before the number' => ["x_wconf\n64", 64.0],
			'no space is no match' => ['x_wconf42', 0.0],
			'a negative sign is no match' => ['x_wconf -5', 0.0],
			'words on separate lines' => [$word(70) . "\n" . $word(71), 70.5],
		];
	}//end hocr()

	/**
	 * The mean of the x_wconf values.
	 *
	 * @param string $content The hOCR.
	 * @param float $expected The mean.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('hocr')]
	public function testAverageConfidence(string $content, float $expected): void {
		$this->assertSame($expected, (new TesseractCommand(logger: new NullLogger()))->averageConfidence(hocrContent: $content));
	}//end testAverageConfidence()

	/**
	 * Recognising a file that does not exist reports no confidence.
	 *
	 * @return void
	 */
	public function testAMissingFileHasNoConfidence(): void {
		$command = new TesseractCommand(logger: new NullLogger());
		$this->assertSame(0.0, $command->confidence(filePath: '/nonexistent/' . uniqid() . '.png', languages: 'nld+eng', dpi: 300));
	}//end testAMissingFileHasNoConfidence()

	/**
	 * A version is reported exactly when the binary is available.
	 *
	 * @return void
	 */
	public function testAVersionExactlyWhenAvailable(): void {
		$command = new TesseractCommand(logger: new NullLogger());
		$version = $command->version();
		$this->assertSame($command->isAvailable(), $version !== null);
		if ($version !== null) {
			$this->assertSame(trim($version), $version);
			$this->assertNotSame('', $version);
		}
	}//end testAVersionExactlyWhenAvailable()
	/**
	 * The PATH before a test put a fake tesseract in front of it.
	 *
	 * @var string|null
	 */
	private ?string $path = null;

	/**
	 * The directory holding the fake tesseract.
	 *
	 * @var string|null
	 */
	private ?string $binDir = null;

	/**
	 * Put the original PATH back and drop the fake binary.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->path !== null) {
			putenv('PATH=' . $this->path);
			$this->path = null;
		}

		if ($this->binDir !== null) {
			@unlink($this->binDir . '/tesseract');
			@rmdir($this->binDir);
			$this->binDir = null;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Put a fake tesseract first on PATH that prints the given text and exits with the given code.
	 *
	 * @param string $stdout The text it prints.
	 * @param int    $exit   Its exit code.
	 *
	 * @return void
	 */
	private function fakeTesseract(string $stdout, int $exit): void {
		$this->binDir = sys_get_temp_dir() . '/fake-tesseract-' . uniqid();
		mkdir($this->binDir);
		file_put_contents(
			$this->binDir . '/tesseract',
			"#!/bin/sh\nif [ \"$1\" = --version ]; then echo 'tesseract 5.3.0'; exit " . $exit . "; fi\n"
			. "printf '%s' " . escapeshellarg($stdout) . "\nexit " . $exit . "\n"
		);
		chmod($this->binDir . '/tesseract', 0755);
		$this->path = (string) getenv('PATH');
		putenv('PATH=' . $this->binDir . ':' . $this->path);
	}//end fakeTesseract()

	/**
	 * The words come back as the TSV tesseract printed.
	 *
	 * @return void
	 */
	public function testWordsReturnTheTsvTesseractPrinted(): void {
		$this->fakeTesseract(stdout: "level\tleft\ttext\n5\t10\tHallo", exit: 0);
		$command = new TesseractCommand(logger: new NullLogger());

		$this->assertSame("level\tleft\ttext\n5\t10\tHallo", $command->words(filePath: '/tmp/x.png', languages: 'nld', dpi: 300));
		$this->assertSame('tesseract 5.3.0', $command->version());
		$this->assertTrue($command->isAvailable());
	}//end testWordsReturnTheTsvTesseractPrinted()

	/**
	 * A failing tesseract reads no words, and says so in the debug log.
	 *
	 * @return void
	 */
	public function testAFailingTesseractReadsNoWords(): void {
		$this->fakeTesseract(stdout: 'partial', exit: 3);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('Tesseract could not read the words of an image', ['returnCode' => 3]);

		$command = new TesseractCommand(logger: $logger);

		$this->assertSame('', $command->words(filePath: '/tmp/x.png', languages: 'nld', dpi: 300));
		$this->assertNull($command->version());
		$this->assertSame(0.0, $command->confidence(filePath: '/tmp/x.png', languages: 'nld', dpi: 300));
	}//end testAFailingTesseractReadsNoWords()

	/**
	 * The confidence is the mean of the hOCR tesseract printed.
	 *
	 * @return void
	 */
	public function testConfidenceIsTheMeanOfThePrintedHocr(): void {
		$this->fakeTesseract(stdout: "x_wconf 80 x_wconf 90", exit: 0);

		$this->assertSame(85.0, (new TesseractCommand(logger: new NullLogger()))->confidence(filePath: '/tmp/x.png', languages: 'nld+eng', dpi: 300));
	}//end testConfidenceIsTheMeanOfThePrintedHocr()
}//end class
