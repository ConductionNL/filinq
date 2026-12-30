<?php

/**
 * Unit tests for GrondslagenSummaryAttacher: where the legal-bases summary goes, and what a failure says.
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

use Exception;
use OCA\Filinq\Service\GrondslagenSummaryAttacher;
use OCA\Filinq\Service\LegalBasesSummaryService;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A PDF gets the summary appended; anything else gets it beside the file.
 */
#[CoversClass(GrondslagenSummaryAttacher::class)]
class GrondslagenSummaryAttacherTest extends TestCase {

	/**
	 * @var LegalBasesSummaryService&MockObject
	 */
	private LegalBasesSummaryService&MockObject $summary;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->summary = $this->createMock(LegalBasesSummaryService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The attacher under test.
	 *
	 * @return GrondslagenSummaryAttacher The attacher.
	 */
	private function attacher(): GrondslagenSummaryAttacher {
		return new GrondslagenSummaryAttacher(logger: $this->logger, grondslagenSummary: $this->summary);
	}//end attacher()

	/**
	 * An anonymised file of the given type.
	 *
	 * @param string $mime The MIME type.
	 *
	 * @return File&MockObject The file.
	 */
	private function anonymised(string $mime): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getId')->willReturn(31);
		return $file;
	}//end anonymised()

	/**
	 * A result that is not a file is passed back with a warning.
	 *
	 * @return void
	 */
	public function testAResultThatIsNotAFileIsSkipped(): void {
		$this->summary->expects($this->never())->method('appendSummaryToPdf');

		$result = $this->attacher()->attachGrondslagenSummary(anonymisedNode: $this->createMock(Folder::class), sourceFileId: 7, resultInfo: ['id' => 1]);

		$this->assertSame(['id' => 1, 'warning' => 'grondslagen_summary_skipped: anonymised result is not a File node'], $result);
	}//end testAResultThatIsNotAFileIsSkipped()

	/**
	 * A PDF gets the summary appended, with the placeholder map.
	 *
	 * @return void
	 */
	public function testAPdfGetsTheSummaryAppended(): void {
		$file = $this->anonymised(mime: 'application/pdf');
		$this->summary->expects($this->once())->method('appendSummaryToPdf')->with($file, 7, ['[NAAM-1]' => 'naam']);
		$this->summary->expects($this->never())->method('renderSummaryBesideFile');

		$result = $this->attacher()->attachGrondslagenSummary(anonymisedNode: $file, sourceFileId: 7, resultInfo: [], placeholderMap: ['[NAAM-1]' => 'naam']);

		$this->assertSame(['summaryAppended' => true], $result);
	}//end testAPdfGetsTheSummaryAppended()

	/**
	 * Another document gets the summary as a file beside it.
	 *
	 * @return void
	 */
	public function testAnotherDocumentGetsTheSummaryBesideIt(): void {
		$summaryFile = $this->createMock(File::class);
		$summaryFile->method('getId')->willReturn(99);
		$summaryFile->method('getPath')->willReturn('/alice/files/brief - grondslagen.pdf');
		$this->summary->method('renderSummaryBesideFile')->willReturn($summaryFile);

		$result = $this->attacher()->attachGrondslagenSummary(anonymisedNode: $this->anonymised(mime: 'application/vnd.oasis.opendocument.text'), sourceFileId: 7, resultInfo: []);

		$this->assertSame(['summaryAppended' => false, 'summaryFileId' => 99, 'summaryFilePath' => '/alice/files/brief - grondslagen.pdf'], $result);
	}//end testAnotherDocumentGetsTheSummaryBesideIt()

	/**
	 * A failed summary is a logged warning on the result, never a failed anonymisation.
	 *
	 * @return void
	 */
	public function testAFailedSummaryIsAWarning(): void {
		$this->summary->method('appendSummaryToPdf')->willThrowException(new Exception('font missing'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Grondslagen summary attach failed',
			['fileId' => 31, 'sourceFileId' => 7, 'isPdf' => true, 'error' => 'font missing']
		);

		$result = $this->attacher()->attachGrondslagenSummary(anonymisedNode: $this->anonymised(mime: 'application/pdf'), sourceFileId: 7, resultInfo: []);

		$this->assertSame(['warning' => 'grondslagen_summary_failed: font missing'], $result);
	}//end testAFailedSummaryIsAWarning()
}//end class
