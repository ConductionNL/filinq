<?php

/**
 * Unit tests for DocumentTextSource: embedded PDF text first, OCR as the fallback.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentTextSource;
use OCA\Filinq\Service\OcrService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Which text a file yields, and the confidence reported with it.
 *
 * @covers \OCA\Filinq\Service\DocumentTextSource
 * @uses \OCA\Filinq\Service\SessionUserFile
 */
class DocumentTextSourceTest extends TestCase {

	/**
	 * @var OcrService|MockObject
	 */
	private OcrService|MockObject $ocr;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $logger;

	/**
	 * @var Folder|MockObject
	 */
	private Folder|MockObject $userFolder;

	/**
	 * The PATH before a test put a fake pdftotext in front of it.
	 *
	 * @var string|null
	 */
	private ?string $path = null;

	/**
	 * The directory holding the fake pdftotext.
	 *
	 * @var string|null
	 */
	private ?string $binDir = null;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ocr = $this->createMock(OcrService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userFolder = $this->createMock(Folder::class);
	}//end setUp()

	/**
	 * Put the original PATH back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->path !== null) {
			putenv('PATH=' . $this->path);
			$this->path = null;
		}

		if ($this->binDir !== null) {
			@unlink($this->binDir . '/pdftotext');
			@rmdir($this->binDir);
			$this->binDir = null;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A fake pdftotext first on PATH that prints the given text and exits with the given code.
	 *
	 * @param string $stdout The text.
	 * @param int    $exit   The exit code.
	 *
	 * @return void
	 */
	private function fakePdftotext(string $stdout, int $exit): void {
		$this->binDir = sys_get_temp_dir() . '/fake-pdftotext-' . uniqid();
		mkdir($this->binDir);
		file_put_contents($this->binDir . '/pdftotext', "#!/bin/sh\nprintf '%s' " . escapeshellarg($stdout) . "\nexit " . $exit . "\n");
		chmod($this->binDir . '/pdftotext', 0755);
		$this->path = (string) getenv('PATH');
		putenv('PATH=' . $this->binDir . ':' . $this->path);
	}//end fakePdftotext()

	/**
	 * The source, with a signed-in user whose folder answers with the given nodes.
	 *
	 * @param array<int, mixed> $nodes The nodes getById returns.
	 * @param bool              $user  Whether someone is signed in.
	 *
	 * @return DocumentTextSource The source.
	 */
	private function source(array $nodes, bool $user = true): DocumentTextSource {
		$this->userFolder->method('getById')->willReturn($nodes);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($this->userFolder);
		$sessionUser = $this->createMock(IUser::class);
		$sessionUser->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(($user === true) ? $sessionUser : null);

		return new DocumentTextSource(rootFolder: $root, userSession: $session, ocrService: $this->ocr, logger: $this->logger);
	}//end source()

	/**
	 * A file of the given mime type and content.
	 *
	 * @param string $mime    The mime type.
	 * @param string $name    The file name.
	 * @param string $content The content.
	 *
	 * @return File|MockObject The file.
	 */
	private function file(string $mime, string $name = 'doc.pdf', string $content = '%PDF'): File|MockObject {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getName')->willReturn($name);
		$file->method('getContent')->willReturn($content);
		return $file;
	}//end file()

	/**
	 * Ids that cannot name a file are not readable and yield no text.
	 *
	 * @return void
	 */
	public function testNonPositiveIdsYieldNothing(): void {
		$source = $this->source(nodes: [$this->file(mime: 'application/pdf')]);

		$this->assertFalse($source->readable(fileId: 0));
		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $source->resolveText(fileId: null));
		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $source->resolveText(fileId: -1));
	}//end testNonPositiveIdsYieldNothing()

	/**
	 * A file the user cannot see is not readable and yields no text.
	 *
	 * @return void
	 */
	public function testAnUnknownFileYieldsNothing(): void {
		$source = $this->source(nodes: []);

		$this->assertFalse($source->readable(fileId: 5));
		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $source->resolveText(fileId: 5));
	}//end testAnUnknownFileYieldsNothing()

	/**
	 * A found file is readable.
	 *
	 * @return void
	 */
	public function testAFoundFileIsReadable(): void {
		$this->assertTrue($this->source(nodes: [$this->file(mime: 'application/pdf')])->readable(fileId: 5));
	}//end testAFoundFileIsReadable()

	/**
	 * Embedded PDF text that makes OCR unnecessary is returned with full confidence.
	 *
	 * @return void
	 */
	public function testEmbeddedPdfTextIsUsedWhenOcrIsNotNeeded(): void {
		$this->fakePdftotext(stdout: "  Factuur 2026\n", exit: 0);
		$this->ocr->expects($this->once())->method('needsOcr')
			->with('application/pdf', 'Factuur 2026')
			->willReturn(false);
		$this->ocr->expects($this->never())->method('isTesseractAvailable');

		$result = $this->source(nodes: [$this->file(mime: 'application/pdf')])->resolveText(fileId: 5);

		$this->assertSame(['text' => 'Factuur 2026', 'ocrConfidence' => 1.0], $result);
	}//end testEmbeddedPdfTextIsUsedWhenOcrIsNotNeeded()

	/**
	 * A failing pdftotext gives no embedded text; without tesseract that empty text comes back.
	 *
	 * @return void
	 */
	public function testAFailingPdftotextAndNoTesseractYieldsEmptyText(): void {
		$this->fakePdftotext(stdout: 'garbage', exit: 1);
		$this->ocr->expects($this->once())->method('needsOcr')->with('application/pdf', '')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(false);
		$this->ocr->expects($this->never())->method('extractTextFromPdf');

		$result = $this->source(nodes: [$this->file(mime: 'application/pdf')])->resolveText(fileId: 5);

		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $result);
	}//end testAFailingPdftotextAndNoTesseractYieldsEmptyText()

	/**
	 * A PDF that needs OCR is read by the PDF OCR, its confidence scaled to 0..1.
	 *
	 * @return void
	 */
	public function testAPdfIsOcredAsAPdf(): void {
		$this->fakePdftotext(stdout: '', exit: 0);
		$this->ocr->method('needsOcr')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(true);
		$this->ocr->method('getOcrLanguages')->willReturn('nld');
		$this->ocr->method('getOcrDpi')->willReturn(300);
		$this->ocr->expects($this->once())->method('extractTextFromPdf')
			->with($this->stringEndsWith('.pdf'), 'nld', 300)
			->willReturn(['text' => 'gescand', 'confidence' => 80]);
		$this->ocr->expects($this->never())->method('extractTextFromImage');

		$result = $this->source(nodes: [$this->file(mime: 'application/pdf')])->resolveText(fileId: 5);

		$this->assertSame(['text' => 'gescand', 'ocrConfidence' => 0.8], $result);
	}//end testAPdfIsOcredAsAPdf()

	/**
	 * An image is read by the image OCR, and its staged copy is removed afterwards.
	 *
	 * @return void
	 */
	public function testAnImageIsOcredAsAnImageAndTheStagedCopyRemoved(): void {
		$staged = null;
		$this->ocr->expects($this->once())->method('needsOcr')->with('image/png', '')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(true);
		$this->ocr->method('getOcrLanguages')->willReturn('eng');
		$this->ocr->method('getOcrDpi')->willReturn(200);
		$this->ocr->method('extractTextFromPdf')->willReturn(['text' => 'pdf', 'confidence' => 10]);
		$this->ocr->expects($this->once())->method('extractTextFromImage')
			->willReturnCallback(
				function (string $filePath) use (&$staged): array {
					$staged = $filePath;
					$this->assertSame('PNGDATA', file_get_contents($filePath));
					return ['text' => 'foto', 'confidence' => 50];
				}
			);

		$result = $this->source(nodes: [$this->file(mime: 'image/png', name: 'scan.png', content: 'PNGDATA')])->resolveText(fileId: 5);

		$this->assertSame(['text' => 'foto', 'ocrConfidence' => 0.5], $result);
		$this->assertIsString($staged);
		$this->assertFileDoesNotExist($staged);
	}//end testAnImageIsOcredAsAnImageAndTheStagedCopyRemoved()

	/**
	 * A failing OCR falls back to the embedded text with zero confidence, and is logged.
	 *
	 * @return void
	 */
	public function testAFailingOcrFallsBackToTheEmbeddedText(): void {
		$this->fakePdftotext(stdout: 'kort', exit: 0);
		$this->ocr->method('needsOcr')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(true);
		$this->ocr->method('extractTextFromPdf')->willThrowException(new RuntimeException('tesseract crashed'));
		$this->logger->expects($this->once())->method('warning')
			->with('Filinq: document text OCR failed: tesseract crashed');

		$result = $this->source(nodes: [$this->file(mime: 'application/pdf')])->resolveText(fileId: 5);

		$this->assertSame(['text' => 'kort', 'ocrConfidence' => 0.0], $result);
	}//end testAFailingOcrFallsBackToTheEmbeddedText()

	/**
	 * A file whose content cannot be read yields no embedded text and no OCR, only a warning.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileIsNotStaged(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('getName')->willReturn('doc.pdf');
		$file->method('getContent')->willThrowException(new RuntimeException('storage offline'));
		$this->ocr->expects($this->once())->method('needsOcr')->with('application/pdf', '')->willReturn(true);
		$this->ocr->method('isTesseractAvailable')->willReturn(true);
		$this->ocr->expects($this->never())->method('extractTextFromPdf');
		$this->logger->expects($this->once())->method('warning')
			->with('Filinq: document text could not stage file for OCR: storage offline');

		$result = $this->source(nodes: [$file])->resolveText(fileId: 5);

		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $result);
	}//end testAnUnreadableFileIsNotStaged()

	/**
	 * A plain-text file is read as it is, with full confidence and without OCR.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/plain-text-extraction/specs/financial-document-field-extraction/spec.md
	 */
	public function testAPlainTextFileIsRead(): void {
		$this->ocr->expects($this->never())->method('needsOcr');
		$this->ocr->expects($this->never())->method('isTesseractAvailable');
		$file = $this->file(mime: 'text/plain', name: 'factuur.txt', content: "  Factuurnummer 2026-0412\nTotaal EUR 121,00\n");

		$result = $this->source(nodes: [$file])->resolveText(fileId: 5);

		$this->assertSame(['text' => "Factuurnummer 2026-0412\nTotaal EUR 121,00", 'ocrConfidence' => 1.0], $result);
	}//end testAPlainTextFileIsRead()

	/**
	 * Another text type (CSV) is read the same way.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/plain-text-extraction/specs/financial-document-field-extraction/spec.md
	 */
	public function testAnotherTextTypeIsRead(): void {
		$file = $this->file(mime: 'text/csv', name: 'regels.csv', content: "a;b\n1;2");

		$result = $this->source(nodes: [$file])->resolveText(fileId: 5);

		$this->assertSame(['text' => "a;b\n1;2", 'ocrConfidence' => 1.0], $result);
	}//end testAnotherTextTypeIsRead()

	/**
	 * A text file over the size cap is left unread, with a warning.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/plain-text-extraction/specs/financial-document-field-extraction/spec.md
	 */
	public function testATextFileOverTheCapIsLeftUnread(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('text/plain');
		$file->method('getSize')->willReturn(DocumentTextSource::MAX_PLAIN_TEXT_BYTES + 1);
		$file->expects($this->never())->method('getContent');
		$this->logger->expects($this->once())->method('warning');

		$result = $this->source(nodes: [$file])->resolveText(fileId: 5);

		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $result);
	}//end testATextFileOverTheCapIsLeftUnread()

	/**
	 * A text file whose content cannot be read yields no text, with a warning.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/plain-text-extraction/specs/financial-document-field-extraction/spec.md
	 */
	public function testAnUnreadableTextFileYieldsNothing(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('text/plain');
		$file->method('getContent')->willThrowException(new RuntimeException('storage offline'));
		$this->logger->expects($this->once())->method('warning')
			->with('Filinq: plain-text file could not be read: storage offline');

		$result = $this->source(nodes: [$file])->resolveText(fileId: 5);

		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0], $result);
	}//end testAnUnreadableTextFileYieldsNothing()

	/**
	 * A type with no text path yields no text and names itself, and is not sent to OCR.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/plain-text-extraction/specs/financial-document-field-extraction/spec.md
	 */
	public function testATypeWithNoTextPathNamesItself(): void {
		$this->ocr->expects($this->never())->method('needsOcr');
		$this->ocr->expects($this->never())->method('extractTextFromPdf');

		$result = $this->source(nodes: [$this->file(mime: 'application/zip', name: 'archief.zip', content: 'PK')])->resolveText(fileId: 5);

		$this->assertSame(['text' => '', 'ocrConfidence' => 0.0, 'unsupportedType' => 'application/zip'], $result);
	}//end testATypeWithNoTextPathNamesItself()
}//end class
