<?php

/**
 * OcrService's failure paths: a Tesseract run that fails is reported with
 * its cause, and a file that cannot be copied to a temporary location stops
 * the scan before anything is recognised.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Ocr;

use Exception;
use OCA\Filinq\Service\Ocr\OcrScanPositions;
use OCA\Filinq\Service\OcrService;
use OCA\Filinq\Service\OcrSettings;
use OCA\Filinq\Service\SessionUserFile;
use OCA\Filinq\Service\TesseractCommand;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for OcrService's failure branches.
 */
#[CoversClass(OcrService::class)]
#[UsesClass(SessionUserFile::class)]
#[UsesClass(TesseractCommand::class)]
#[UsesClass(OcrSettings::class)]
class OcrServiceFailuresTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The PATH before the test, restored afterwards.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * A directory holding a fake `tesseract`, removed afterwards.
	 *
	 * @var string
	 */
	private string $bin = '';

	/**
	 * The service under test.
	 *
	 * @return OcrService
	 */
	private function service(): OcrService {
		$this->logger = $this->createMock(LoggerInterface::class);

		return new OcrService(
			logger: $this->logger,
			config: $this->createMock(IAppConfig::class),
			userFiles: new SessionUserFile(rootFolder: $this->createMock(IRootFolder::class), userSession: $this->createMock(IUserSession::class)),
			positions: $this->createMock(OcrScanPositions::class)
		);

	}//end service()

	/**
	 * Restore PATH and remove the fake binary.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->path !== '') {
			putenv('PATH=' . $this->path);
		}

		if ($this->bin !== '') {
			@unlink($this->bin . '/tesseract');
			@rmdir($this->bin);
		}

	}//end tearDown()

	/**
	 * A Tesseract run that fails is logged and rethrown with its cause.
	 *
	 * @return void
	 */
	public function testAFailingTesseractRunIsReported(): void {
		// A `tesseract` that answers --version, so the service believes it is installed.
		$this->bin = sys_get_temp_dir() . '/fqtess-' . uniqid();
		mkdir($this->bin);
		file_put_contents($this->bin . '/tesseract', "#!/bin/sh\necho 'tesseract 5.3.0'\nexit 0\n");
		chmod($this->bin . '/tesseract', 0755);
		$this->path = (string) getenv('PATH');
		putenv('PATH=' . $this->bin . ':' . $this->path);

		$service = $this->service();
		$missing = sys_get_temp_dir() . '/fq-no-such-image-' . uniqid() . '.png';
		$this->logger->expects($this->once())->method('error')->with(
			'OCR extraction failed for image',
			$this->callback(static fn (array $context): bool => $context['filePath'] === $missing && $context['exception'] !== '')
		);

		try {
			$service->extractTextFromImage(filePath: $missing);
			$this->fail('Expected an exception');
		} catch (Exception $e) {
			$this->assertStringStartsWith('OCR extraction failed: ', $e->getMessage());
			$this->assertNotNull($e->getPrevious());
		}

	}//end testAFailingTesseractRunIsReported()

	/**
	 * A file that cannot be written to a temporary location stops the scan.
	 *
	 * @return void
	 */
	public function testAFileThatCannotBeCopiedStopsTheScan(): void {
		$file = $this->createMock(File::class);
		// An extension longer than any file system allows in a name.
		$file->method('getName')->willReturn('scan.' . str_repeat('x', 300));
		$file->method('getContent')->willReturn('bytes');
		$file->expects($this->never())->method('getMimeType');

		// file_put_contents() also raises a PHP warning for the name; keep it out of the run.
		set_error_handler(static fn (int $no): bool => $no === E_WARNING);
		try {
			$this->service()->processNode($file);
			$this->fail('Expected an exception');
		} catch (Exception $e) {
			$this->assertSame('Failed to write file to temporary location', $e->getMessage());
		} finally {
			restore_error_handler();
		}

	}//end testAFileThatCannotBeCopiedStopsTheScan()
}//end class
