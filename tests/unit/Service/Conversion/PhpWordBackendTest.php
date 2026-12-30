<?php

/**
 * Unit tests for PhpWordBackend
 *
 * Covers supported MIME types, rejected MIME types, isAvailable() paths,
 * and the convert() flow (via mocks — PhpWord is not actually invoked).
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Conversion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-pdf-conversion-service/tasks.md#task-11
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service\Conversion;

use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\Conversion\PhpWordBackend;
use OCA\Filinq\Service\Conversion\PhpWordIo;
use OCA\Filinq\Service\PdfService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\ITempManager;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for PhpWordBackend
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Conversion
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PhpWordBackendTest extends TestCase {

	/**
	 * App config mock.
	 *
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $appConfig;

	/**
	 * Temp manager mock.
	 *
	 * @var ITempManager|MockObject
	 */
	private ITempManager|MockObject $tempManager;

	/**
	 * PdfService mock.
	 *
	 * @var PdfService|MockObject
	 */
	private PdfService|MockObject $pdfService;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $logger;

	/**
	 * Backend under test.
	 *
	 * @var PhpWordBackend
	 */
	private PhpWordBackend $backend;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->tempManager = $this->createMock(originalClassName: ITempManager::class);
		$this->pdfService = $this->createMock(originalClassName: PdfService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->backend = new PhpWordBackend(
			appConfig: $this->appConfig,
			tempManager: $this->tempManager,
			pdfService: $this->pdfService,
			logger: $this->logger,
		);

	}//end setUp()

	/**
	 * Test that name() returns the stable identifier 'phpword'
	 *
	 * @return void
	 */
	public function testNameReturnsPhpword(): void {
		$this->assertSame(expected: 'phpword', actual: $this->backend->name());

	}//end testNameReturnsPhpword()

	/**
	 * Test that isAvailable() returns false when tenant flag is 'false'
	 *
	 * @return void
	 */
	public function testIsUnavailableWhenFlagFalse(): void {
		$this->appConfig->method('getValueString')->willReturn('false');
		$this->assertFalse(condition: $this->backend->isAvailable());

	}//end testIsUnavailableWhenFlagFalse()

	/**
	 * Test that isAvailable() returns true when flag is 'true' and PhpWord class exists
	 *
	 * @return void
	 */
	public function testIsAvailableWhenFlagTrueAndClassExists(): void {
		$this->appConfig->method('getValueString')->willReturn('true');
		$this->assertTrue(condition: $this->backend->isAvailable());

	}//end testIsAvailableWhenFlagTrueAndClassExists()

	/**
	 * Test that canHandle() returns true for DOCX MIME
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-supports-docx-odt-rtf-html
	 */
	public function testCanHandleDocxMime(): void {
		$this->assertTrue(
			condition: $this->backend->canHandle(
				mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				extension: 'docx'
			)
		);

	}//end testCanHandleDocxMime()

	/**
	 * Test that canHandle() returns true for ODT MIME
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-supports-docx-odt-rtf-html
	 */
	public function testCanHandleOdtMime(): void {
		$this->assertTrue(
			condition: $this->backend->canHandle(
				mimeType: 'application/vnd.oasis.opendocument.text',
				extension: 'odt'
			)
		);

	}//end testCanHandleOdtMime()

	/**
	 * Test that canHandle() returns true for RTF MIME
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-supports-docx-odt-rtf-html
	 */
	public function testCanHandleRtfMime(): void {
		$this->assertTrue(
			condition: $this->backend->canHandle(mimeType: 'application/rtf', extension: 'rtf')
		);

	}//end testCanHandleRtfMime()

	/**
	 * Test that canHandle() returns true for text/html MIME
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-supports-docx-odt-rtf-html
	 */
	public function testCanHandleHtmlMime(): void {
		$this->assertTrue(
			condition: $this->backend->canHandle(mimeType: 'text/html', extension: 'html')
		);

	}//end testCanHandleHtmlMime()

	/**
	 * Test that canHandle() returns true for .docx extension
	 *
	 * @return void
	 */
	public function testCanHandleDocxExtension(): void {
		$this->assertTrue(
			condition: $this->backend->canHandle(mimeType: 'application/octet-stream', extension: 'docx')
		);

	}//end testCanHandleDocxExtension()

	/**
	 * Test that canHandle() returns false for XLSX (spreadsheet format)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-backend-cannot-handle-unsupported-mime
	 */
	public function testCannotHandleXlsxMime(): void {
		$this->assertFalse(
			condition: $this->backend->canHandle(
				mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				extension: 'xlsx'
			)
		);

	}//end testCannotHandleXlsxMime()

	/**
	 * Test that canHandle() returns false for image/png
	 *
	 * @return void
	 */
	public function testCannotHandleImageMime(): void {
		$this->assertFalse(
			condition: $this->backend->canHandle(mimeType: 'image/png', extension: 'png')
		);

	}//end testCannotHandleImageMime()

	/**
	 * Test that canHandle() refuses legacy DOC, by MIME type and by extension, so the
	 * cascade moves on to the next backend (PhpWord's MsDoc reader is not production grade).
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-rejects-legacy-doc
	 *
	 * @return void
	 */
	public function testRejectsLegacyDoc(): void {
		$this->assertFalse(
			condition: $this->backend->canHandle(mimeType: 'application/msword', extension: 'doc')
		);
		$this->assertFalse(
			condition: $this->backend->canHandle(mimeType: 'application/octet-stream', extension: 'doc')
		);
		$this->assertFalse(
			condition: $this->backend->canHandle(mimeType: 'application/msword', extension: '')
		);

	}//end testRejectsLegacyDoc()

	/**
	 * Test that canHandle() returns true for text/rtf MIME
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-supports-docx-odt-rtf-html
	 */
	public function testCanHandleTextRtfMime(): void {
		$this->assertTrue(
			condition: $this->backend->canHandle(mimeType: 'text/rtf', extension: 'rtf')
		);

	}//end testCanHandleTextRtfMime()

	/**
	 * Build a minimal real .docx and return its bytes.
	 *
	 * @return string DOCX file content.
	 */
	private function makeDocxBytes(): string {
		$phpWord = new PhpWord();
		$section = $phpWord->addSection();
		$section->addText('Hello world');

		$tmp = tempnam(sys_get_temp_dir(), 'ddtest_') . '.docx';
		IOFactory::createWriter($phpWord, 'Word2007')->save($tmp);
		$bytes = (string)file_get_contents($tmp);
		@unlink($tmp);

		return $bytes;
	}//end makeDocxBytes()

	/**
	 * convert() must request PDF/A output (pdfa=true, format=A4, title=basename)
	 * from PdfService and write the returned bytes as <basename>.pdf.
	 *
	 * @return void
	 */
	public function testConvertRequestsPdfAOutput(): void {
		$docxBytes = $this->makeDocxBytes();

		// ITempManager hands back a real writable temp path for the source.
		$sourceTmp = tempnam(sys_get_temp_dir(), 'ddsrc_') . '.docx';
		$tempManager = $this->createMock(ITempManager::class);
		$tempManager->method('getTemporaryFile')->willReturn($sourceTmp);

		// PdfService: assert it receives the PDF/A options, return fake bytes.
		$pdfService = $this->createMock(PdfService::class);
		$pdfService->expects($this->once())
			->method('generatePdfFromHtml')
			->with(
				$this->isType('string'),
				$this->callback(
					static function (array $options): bool {
						return ($options['pdfa'] ?? null) === true
							&& ($options['format'] ?? null) === 'A4'
							&& ($options['title'] ?? null) === 'sample';
					}
				)
			)
			->willReturn('PDF-BYTES');

		// Output folder: no pre-existing file; newFile returns a File stub.
		$resultFile = $this->createMock(File::class);
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->with('sample.pdf')->willReturn(false);
		$parent->expects($this->once())
			->method('newFile')
			->with('sample.pdf', 'PDF-BYTES')
			->willReturn($resultFile);

		// Source file node.
		$source = $this->createMock(File::class);
		$source->method('getName')->willReturn('sample.docx');
		$source->method('getContent')->willReturn($docxBytes);
		$source->method('getParent')->willReturn($parent);

		$backend = new PhpWordBackend(
			appConfig: $this->createMock(IAppConfig::class),
			tempManager: $tempManager,
			pdfService: $pdfService,
			logger: $this->createMock(LoggerInterface::class),
		);

		$out = $backend->convert($source);
		$this->assertSame($resultFile, $out);

		@unlink($sourceTmp);

	}//end testConvertRequestsPdfAOutput()

	/**
	 * A backend over the given reader/writer, with a temp file and a parent that has the old PDF.
	 *
	 * @param PhpWordIo $io     The reader/writer double.
	 * @param Folder    $parent The source's parent folder.
	 *
	 * @return array{0: PhpWordBackend, 1: File, 2: string} The backend, the source and the temp path.
	 */
	private function backendOver(PhpWordIo $io, Folder $parent): array {
		$sourceTmp = tempnam(sys_get_temp_dir(), 'ddsrc_') . '.docx';
		$tempManager = $this->createMock(ITempManager::class);
		$tempManager->method('getTemporaryFile')->willReturn($sourceTmp);
		$pdfService = $this->createMock(PdfService::class);
		$pdfService->method('generatePdfFromHtml')->willReturn('PDF-BYTES');
		$source = $this->createMock(File::class);
		$source->method('getName')->willReturn('sample.docx');
		$source->method('getContent')->willReturn('docx-bytes');
		$source->method('getParent')->willReturn($parent);
		$backend = new PhpWordBackend(
			appConfig: $this->createMock(IAppConfig::class),
			tempManager: $tempManager,
			pdfService: $pdfService,
			logger: $this->createMock(LoggerInterface::class),
			phpWordIo: $io,
		);
		return [$backend, $source, $sourceTmp];

	}//end backendOver()

	/**
	 * Each reader/writer failure carries its message, one attempt record and its cause.
	 *
	 * @return void
	 */
	public function testReaderAndWriterFailuresAreRecorded(): void {
		$cases = [
			'load' => [new \RuntimeException('bad zip'), null, 'PhpWord could not read source (Word2007): bad zip', 'reader load failed: bad zip', true],
			'html' => [null, new \RuntimeException('writer broke'), 'PhpWord HTML writer failed: writer broke', 'HTML writer getContent failed: writer broke', true],
			'empty' => [null, '@page { size: A4; }', 'PhpWord HTML writer produced empty output.', 'HTML writer getContent returned empty', false],
		];
		foreach ($cases as $name => [$loadFails, $html, $message, $reason, $hasCause]) {
			$io = $this->createMock(PhpWordIo::class);
			if ($loadFails !== null) {
				$io->method('load')->willThrowException($loadFails);
			} else {
				$io->method('load')->willReturn(new PhpWord());
			}

			if ($html instanceof \Throwable) {
				$io->method('toHtml')->willThrowException($html);
			} else {
				$io->method('toHtml')->willReturn((string) $html);
			}

			[$backend, $source, $sourceTmp] = $this->backendOver(io: $io, parent: $this->createMock(Folder::class));
			try {
				$backend->convert($source);
				$this->fail($name . ': expected a conversion failure');
			} catch (ConversionFailedException $e) {
				$this->assertSame($message, $e->getMessage(), $name);
				$this->assertSame([['name' => 'phpword', 'available' => true, 'supports' => true, 'reason' => $reason]], $e->getAttempts(), $name);
				$this->assertSame($hasCause, $e->getPrevious() !== null, $name);
			}

			@unlink($sourceTmp);
		}//end foreach

	}//end testReaderAndWriterFailuresAreRecorded()

	/**
	 * An earlier PDF of the same name is deleted before the new one is written.
	 *
	 * @return void
	 */
	public function testAnEarlierPdfIsReplaced(): void {
		$io = $this->createMock(PhpWordIo::class);
		$io->method('load')->willReturn(new PhpWord());
		$io->method('toHtml')->willReturn('<p>hi</p>');
		$old = $this->createMock(File::class);
		$old->expects($this->once())->method('delete');
		$written = $this->createMock(File::class);
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->with('sample.pdf')->willReturn(true);
		$parent->method('get')->with('sample.pdf')->willReturn($old);
		$parent->expects($this->once())->method('newFile')->with('sample.pdf', 'PDF-BYTES')->willReturn($written);

		[$backend, $source, $sourceTmp] = $this->backendOver(io: $io, parent: $parent);
		$this->assertSame($written, $backend->convert($source));
		@unlink($sourceTmp);

	}//end testAnEarlierPdfIsReplaced()
}//end class
