<?php

/**
 * Unit tests for the Service bulk generation and run carriers
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use Mpdf\Mpdf;
use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\EmlRenderRun;
use OCA\Filinq\Service\GeneratedDocumentLogger;
use OCA\Filinq\Service\OcrOptions;
use OCA\Filinq\Service\PdfOcrRun;
use OCA\Filinq\Service\SubjectErasure\DocumentErasureRun;
use OCA\Filinq\Service\SyncBulkGeneration;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the synchronous bulk generation and the OCR, EML and erasure run carriers
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\SyncBulkGeneration
 * @covers \OCA\Filinq\Service\PdfOcrRun
 * @covers \OCA\Filinq\Service\EmlRenderRun
 * @covers \OCA\Filinq\Service\SubjectErasure\DocumentErasureRun
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\OcrOptions::class)]
class BulkGenerationAndRunsTest extends TestCase {

	/**
	 * Each object is generated once, keyed by its register and schema, and the counts add up.
	 *
	 * @return void
	 */
	public function testBulkRunCountsSuccessesAndFailures(): void {
		$documents = $this->createMock(DocumentService::class);
		$logger    = $this->createMock(GeneratedDocumentLogger::class);
		$seen      = [];
		$documents->method('generateDocument')->willReturnCallback(
			function (string $templateId, array $dataRefs, array $options) use (&$seen): array {
				$seen[] = [$templateId, $dataRefs];
				if ($dataRefs[0]['id'] === 'bad') {
					throw new Exception('template broke');
				}

				return ['warnings' => ['w'], 'content' => 'BYTES', 'output' => ['mode' => 'return']];
			}
		);
		$logger->expects($this->once())->method('logFailure')->with(
			['templateId' => 't1', 'dataRefs' => [['register' => 'r', 'schema' => 's', 'id' => 'bad']], 'format' => 'docx', 'userId' => 'u9'],
			'template broke'
		);

		$out = (new SyncBulkGeneration($documents, $logger))->run('t1', ['ok', 'bad'], ['register' => 'r', 'schema' => 's', 'format' => 'docx', 'userId' => 'u9']);

		$this->assertSame(
			[
				['objectId' => 'ok', 'status' => 'success', 'warnings' => ['w'], 'content' => 'BYTES'],
				['objectId' => 'bad', 'status' => 'error', 'error' => 'template broke'],
			],
			$out['results']
		);
		$this->assertSame(2, $out['total']);
		$this->assertSame(1, $out['completed']);
		$this->assertSame(1, $out['errors']);
		$this->assertSame([['t1', [['register' => 'r', 'schema' => 's', 'id' => 'ok']]], ['t1', [['register' => 'r', 'schema' => 's', 'id' => 'bad']]]], $seen);
	}//end testBulkRunCountsSuccessesAndFailures()

	/**
	 * A failure without options logs the default format and an empty user.
	 *
	 * @return void
	 */
	public function testBulkFailureDefaultsFormatAndUser(): void {
		$documents = $this->createMock(DocumentService::class);
		$documents->method('generateDocument')->willThrowException(new Exception('x'));
		$logger = $this->createMock(GeneratedDocumentLogger::class);
		$logger->expects($this->once())->method('logFailure')->with(
			['templateId' => 't', 'dataRefs' => [['register' => '', 'schema' => '', 'id' => 7]], 'format' => DocumentService::DEFAULT_FORMAT, 'userId' => ''],
			'x'
		);

		$out = (new SyncBulkGeneration($documents, $logger))->run('t', [7], []);
		$this->assertSame(0, $out['completed']);
		$this->assertSame(1, $out['errors']);
	}//end testBulkFailureDefaultsFormatAndUser()

	/**
	 * The output mode decides whether content, file details or both are returned.
	 *
	 * @return void
	 */
	public function testBulkOutputModes(): void {
		$files = ['fileId' => 4, 'path' => '/p', 'name' => 'n', 'size' => 9, 'secret' => 'no'];
		$cases = [
			'return' => ['content' => 'C'],
			'files'  => ['fileId' => 4, 'path' => '/p', 'name' => 'n', 'size' => 9],
			'both'   => ['content' => 'C', 'fileId' => 4, 'path' => '/p', 'name' => 'n', 'size' => 9],
		];
		foreach ($cases as $mode => $extra) {
			$documents = $this->createMock(DocumentService::class);
			$documents->method('generateDocument')->willReturn(['warnings' => [], 'content' => 'C', 'output' => ['mode' => $mode] + $files]);
			$out = (new SyncBulkGeneration($documents, $this->createMock(GeneratedDocumentLogger::class)))->run('t', ['o'], []);
			$this->assertSame(['objectId' => 'o', 'status' => 'success', 'warnings' => []] + $extra, $out['results'][0], $mode);
		}
	}//end testBulkOutputModes()

	/**
	 * A result without an output mode returns the content.
	 *
	 * @return void
	 */
	public function testBulkMissingModeReturnsContent(): void {
		$documents = $this->createMock(DocumentService::class);
		$documents->method('generateDocument')->willReturn(['warnings' => [], 'content' => 'C']);
		$out = (new SyncBulkGeneration($documents, $this->createMock(GeneratedDocumentLogger::class)))->run('t', ['o'], []);
		$this->assertSame('C', $out['results'][0]['content']);
	}//end testBulkMissingModeReturnsContent()

	/**
	 * An empty id list is an empty run.
	 *
	 * @return void
	 */
	public function testBulkEmptyRun(): void {
		$out = (new SyncBulkGeneration($this->createMock(DocumentService::class), $this->createMock(GeneratedDocumentLogger::class)))->run('t', [], []);
		$this->assertSame(['results' => [], 'total' => 0, 'completed' => 0, 'errors' => 0], $out);
	}//end testBulkEmptyRun()

	/**
	 * The OCR run reads the page count and averages confidence over the pages.
	 *
	 * @return void
	 */
	public function testPdfOcrRunAverageConfidence(): void {
		$imagick = new class() {
			public function getNumberImages(): int {
				return 4;
			}
		};
		$run = new PdfOcrRun($imagick, new OcrOptions('nld', 300));
		$this->assertSame(4, $run->pageCount);
		$this->assertSame(0.0, $run->averageConfidence());
		$run->totalConfidence = 300.0;
		$this->assertSame(75.0, $run->averageConfidence());
		$this->assertStringContainsString('filinq_ocr_', $run->tempDir);
		$this->assertSame('', $run->text);
	}//end testPdfOcrRunAverageConfidence()

	/**
	 * A document without pages averages to zero rather than dividing by zero.
	 *
	 * @return void
	 */
	public function testPdfOcrRunWithoutPages(): void {
		$imagick = new class() {
			public function getNumberImages(): int {
				return 0;
			}
		};
		$run = new PdfOcrRun($imagick, new OcrOptions('nld', 300));
		$run->totalConfidence = 50.0;
		$this->assertSame(0.0, $run->averageConfidence());
	}//end testPdfOcrRunWithoutPages()

	/**
	 * A nested EML render keeps everything but is no longer the root.
	 *
	 * @return void
	 */
	public function testEmlRenderRunNested(): void {
		$mpdf = $this->createMock(Mpdf::class);
		$root = new EmlRenderRun($mpdf, ['a' => 1], true, 1000, true);
		$nested = $root->nested();

		$this->assertNotSame($root, $nested);
		$this->assertTrue($root->isRoot);
		$this->assertFalse($nested->isRoot);
		$this->assertSame($mpdf, $nested->mpdf);
		$this->assertSame(['a' => 1], $nested->options);
		$this->assertTrue($nested->appendPages);
		$this->assertSame(1000, $nested->maxSize);
	}//end testEmlRenderRunNested()

	/**
	 * The erasure run starts blank.
	 *
	 * @return void
	 */
	public function testDocumentErasureRunStartsBlank(): void {
		$run = new DocumentErasureRun();
		$this->assertSame(0, $run->fileId);
		$this->assertSame([], $run->document);
		$this->assertSame([], $run->values);
		$this->assertSame('', $run->requestUuid);
		$this->assertSame('', $run->userId);
		$this->assertSame([], $run->result);
	}//end testDocumentErasureRunStartsBlank()
}//end class
