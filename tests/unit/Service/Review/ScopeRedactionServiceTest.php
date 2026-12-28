<?php

/**
 * A page, a range of pages or a whole document is redacted in one action:
 * the decision is validated, stored once, and committed either as full-page
 * regions on OpenRegister's image seam or as a withheld document without
 * output.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/image-redaction/spec.md#requirement-a-page-a-page-range-or-a-whole-document-is-redacted-in-one-action-req-ddimr-009
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\Review\DocumentPageCounter;
use OCA\Filinq\Service\Review\ImageSeamGateway;
use OCA\Filinq\Service\Review\ScopeDecisionRefusedException;
use OCA\Filinq\Service\Review\ScopeDecisionStore;
use OCA\Filinq\Service\Review\ScopeRedactionService;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ScopeRedactionService::class)]
#[CoversClass(ScopeDecisionRefusedException::class)]
#[UsesClass(DocumentPageCounter::class)]
class ScopeRedactionServiceTest extends TestCase {

	/**
	 * The decision store.
	 *
	 * @var ScopeDecisionStore&MockObject
	 */
	private ScopeDecisionStore&MockObject $store;

	/**
	 * The image seam.
	 *
	 * @var ImageSeamGateway&MockObject
	 */
	private ImageSeamGateway&MockObject $seam;

	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(ScopeDecisionStore::class);
		$this->seam = $this->createMock(ImageSeamGateway::class);

	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return ScopeRedactionService The service.
	 */
	private function service(): ScopeRedactionService {
		return new ScopeRedactionService(store: $this->store, seam: $this->seam);

	}//end service()

	/**
	 * A source file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return File&MockObject The file.
	 */
	private function file(int $fileId = 812005): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($fileId);
		$file->method('getMimeType')->willReturn('application/pdf');

		return $file;

	}//end file()

	public function testARangeBeyondTheLastPageIsRefused(): void {
		$this->expectException(ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage('The document has 4 pages, so pages 3 to 6 cannot be redacted.');

		$this->service()->validate(input: ['scope' => 'pageRange', 'fromPage' => 3, 'toPage' => 6, 'bases' => ['5.1.2.e']], pageCount: 4);

	}//end testARangeBeyondTheLastPageIsRefused()

	public function testAScopeNeedsAGround(): void {
		$this->store->expects($this->never())->method('append');

		try {
			$this->service()->record(fileId: 812005, input: ['scope' => 'page', 'fromPage' => 2, 'bases' => [' ']], pageCount: 4, userId: 'petra');
			$this->fail('A decision without a ground was stored.');
		} catch (ScopeDecisionRefusedException $e) {
			$this->assertSame('A redaction needs at least one ground.', $e->getMessage());
		}

	}//end testAScopeNeedsAGround()

	public function testARangeThatRunsBackwardsIsRefused(): void {
		$this->expectExceptionMessage('A range must start at or before its last page (5 is after 3).');

		$this->service()->validate(input: ['scope' => 'pageRange', 'fromPage' => 5, 'toPage' => 3, 'bases' => ['5.1.2.e']], pageCount: 7);

	}//end testARangeThatRunsBackwardsIsRefused()

	public function testAnUnknownScopeIsRefused(): void {
		$this->expectExceptionMessage('Unknown scope "section"; use page, pageRange or document.');

		$this->service()->validate(input: ['scope' => 'section', 'bases' => ['5.1.2.e']], pageCount: 7);

	}//end testAnUnknownScopeIsRefused()

	public function testAPageScopeOnADocumentWithoutKnownPagesIsRefused(): void {
		$this->expectExceptionMessage('The page count of this document is not known, so it cannot be redacted by page.');

		$this->service()->validate(input: ['scope' => 'page', 'fromPage' => 1, 'bases' => ['5.1.2.e']], pageCount: 0);

	}//end testAPageScopeOnADocumentWithoutKnownPagesIsRefused()

	public function testAPageDecisionIsNormalisedAndStored(): void {
		$this->store->expects($this->once())->method('append')
			->with(
				812005,
				$this->callback(
					function (array $decision): bool {
						$this->assertSame('page', $decision['scope']);
						$this->assertSame(3, $decision['fromPage']);
						$this->assertSame(3, $decision['toPage']);
						$this->assertSame(['5.1.2.e', '5.1.1.c'], $decision['bases']);
						$this->assertSame('petra', $decision['decidedBy']);
						$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $decision['decidedAt']);

						return true;
					}
				)
			)
			->willReturnArgument(1);

		$stored = $this->service()->record(
			fileId: 812005,
			input: ['scope' => 'page', 'fromPage' => '3', 'bases' => ['5.1.2.e', '5.1.1.c', '5.1.2.e']],
			pageCount: 7,
			userId: 'petra'
		);

		$this->assertSame(3, $stored['toPage']);

	}//end testAPageDecisionIsNormalisedAndStored()

	public function testADocumentScopeCarriesNoPages(): void {
		$decision = $this->service()->validate(input: ['scope' => 'document', 'fromPage' => 2, 'toPage' => 3, 'bases' => ['5.1.1.c']], pageCount: 0);

		$this->assertSame(['scope' => 'document', 'bases' => ['5.1.1.c']], $decision);

	}//end testADocumentScopeCarriesNoPages()

	public function testPagesBecomeFullPageRegions(): void {
		$file = $this->file();
		$output = $this->file(fileId: 812441);
		$this->seam->method('available')->willReturn(true);
		$this->seam->expects($this->once())->method('burn')
			->with(
				$file,
				[
					['page' => 3, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0]],
					['page' => 4, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0]],
					['page' => 5, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0]],
				],
				['5.1.2.e']
			)
			->willReturn($output);
		$this->store->expects($this->once())->method('recordBurn')->with(812005, 812441, 3);
		$this->store->expects($this->never())->method('withhold');

		$result = $this->service()->commit(
			file: $file,
			input: ['scope' => 'pageRange', 'fromPage' => 3, 'toPage' => 5, 'bases' => ['5.1.2.e']],
			pageCount: 7
		);

		$this->assertSame(['scope' => 'pageRange', 'withheld' => false, 'outputFileId' => 812441, 'burnedPages' => [3, 4, 5]], $result);

	}//end testPagesBecomeFullPageRegions()

	public function testAWholeDocumentIsWithheldWithoutOutput(): void {
		$file = $this->file();
		$this->seam->expects($this->never())->method('burn');
		$this->store->expects($this->once())->method('withhold')->with(812005, ['5.1.1.c'], 'petra');

		$result = $this->service()->commit(
			file: $file,
			input: ['scope' => 'document', 'bases' => ['5.1.1.c']],
			pageCount: 4,
			userId: 'petra'
		);

		$this->assertSame(['scope' => 'document', 'withheld' => true, 'outputFileId' => null, 'burnedPages' => []], $result);

	}//end testAWholeDocumentIsWithheldWithoutOutput()

	public function testPageScopesNeedTheSeam(): void {
		$this->seam->method('available')->willReturn(false);
		$this->seam->expects($this->never())->method('burn');
		$this->store->expects($this->never())->method('recordBurn');
		$this->store->expects($this->never())->method('withhold');

		$this->expectException(ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage("Page redaction needs OpenRegister's image seam, so nothing was written.");

		$this->service()->commit(file: $this->file(), input: ['scope' => 'page', 'fromPage' => 2, 'bases' => ['5.1.2.e']], pageCount: 4);

	}//end testPageScopesNeedTheSeam()

	public function testAWholeDocumentWithholdWorksWithoutTheSeam(): void {
		$this->seam->method('available')->willReturn(false);
		$this->store->expects($this->once())->method('withhold');

		$result = $this->service()->commit(file: $this->file(), input: ['scope' => 'document', 'bases' => ['5.1.1.c']], pageCount: 0);

		$this->assertTrue($result['withheld']);

	}//end testAWholeDocumentWithholdWorksWithoutTheSeam()

	public function testAnInvalidCommitTouchesNothing(): void {
		$this->seam->method('available')->willReturn(true);
		$this->seam->expects($this->never())->method('burn');
		$this->store->expects($this->never())->method('withhold');

		$this->expectException(ScopeDecisionRefusedException::class);

		$this->service()->commit(file: $this->file(), input: ['scope' => 'page', 'fromPage' => 9, 'bases' => ['5.1.2.e']], pageCount: 4);

	}//end testAnInvalidCommitTouchesNothing()
	/**
	 * An image file: one page, as the page counter knows without reading it.
	 *
	 * @return File&MockObject The image.
	 */
	private function image(): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(77);
		$file->method('getMimeType')->willReturn('image/png');

		return $file;

	}//end image()

	public function testTheStateCarriesDecisionsPagesAndSeam(): void {
		$this->store->method('decisionsFor')->with(77)->willReturn([['scope' => 'document']]);
		$this->seam->method('available')->willReturn(true);

		$this->assertSame(
			['decisions' => [['scope' => 'document']], 'pageCount' => 1, 'pageScopesAvailable' => true],
			$this->service()->state(file: $this->image())
		);

	}//end testTheStateCarriesDecisionsPagesAndSeam()

	public function testDecideCountsThePagesOfTheFile(): void {
		$this->store->expects($this->once())->method('append')
			->with(77, $this->callback(static fn (array $d): bool => $d['scope'] === 'page' && $d['fromPage'] === 1 && $d['toPage'] === 1 && $d['decidedBy'] === 'petra'))
			->willReturn(['id' => 'd-1']);

		$this->assertSame(['id' => 'd-1'], $this->service()->decide(file: $this->image(), input: ['scope' => 'page', 'fromPage' => '1', 'bases' => ['5.1.2.e']], userId: 'petra'));

	}//end testDecideCountsThePagesOfTheFile()

	public function testAPageBeyondTheCountedPagesIsRefusedOnDecide(): void {
		$this->store->expects($this->never())->method('append');
		$this->expectException(ScopeDecisionRefusedException::class);

		$this->service()->decide(file: $this->image(), input: ['scope' => 'page', 'fromPage' => 2, 'bases' => ['5.1.2.e']], userId: 'petra');

	}//end testAPageBeyondTheCountedPagesIsRefusedOnDecide()

	public function testCommitOnWithholdsTheWholeDocument(): void {
		$this->store->expects($this->once())->method('withhold')->with(77, ['5.1.1.c'], 'petra');

		$result = $this->service()->commitOn(file: $this->image(), input: ['scope' => 'document', 'bases' => ['5.1.1.c']], userId: 'petra');

		$this->assertSame(['scope' => 'document', 'withheld' => true, 'outputFileId' => null, 'burnedPages' => []], $result);

	}//end testCommitOnWithholdsTheWholeDocument()

	public function testADocumentDecisionHasNoFullPageRegions(): void {
		$this->assertSame([], $this->service()->fullPageRegions(decision: ['scope' => 'document', 'bases' => ['x']]));

	}//end testADocumentDecisionHasNoFullPageRegions()

	public function testGroundsThatAreNotAListAreNoGrounds(): void {
		$this->expectExceptionMessage('A redaction needs at least one ground.');

		$this->service()->validate(input: ['scope' => 'document', 'bases' => '5.1.1.c'], pageCount: 4);

	}//end testGroundsThatAreNotAListAreNoGrounds()

	/**
	 * Values that are not a page number from 1.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function notAPage(): array {
		return [
			'text' => ['two'],
			'a float' => [2.0],
			'zero' => [0],
			'zero as text' => ['0'],
		];

	}//end notAPage()

	/**
	 *
	 * @param mixed $value The entered page.
	 *
	 * @return void
	 */
	#[DataProvider('notAPage')]
	public function testAPageMustBeANumberFromOne(mixed $value): void {
		$this->expectException(ScopeDecisionRefusedException::class);
		$this->expectExceptionMessageMatches('/ must be a page number from 1\.$/');

		$this->service()->validate(input: ['scope' => 'page', 'fromPage' => $value, 'bases' => ['5.1.2.e']], pageCount: 4);

	}//end testAPageMustBeANumberFromOne()
}//end class
