<?php

/**
 * The usual anonymise run burns the reviewer's stored page scopes into its
 * output, and refuses or removes the output when it cannot.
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
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\AnonymiserBackendStateClient;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeOptions;
use OCA\Filinq\Service\AnonymizeRun;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\EntityDetectionService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ProhibitionGateService;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCA\Filinq\Service\ProhibitionPolicyService;
use OCA\Filinq\Service\Redaction\FourEyesPolicy;
use OCA\Filinq\Service\RelationSkipDecisionService;
use OCA\Filinq\Service\Review\ImageRedactionService;
use OCA\Filinq\Service\Review\ImageSeamGateway;
use OCA\Filinq\Service\Review\PageScopeBurner;
use OCA\Filinq\Service\Review\ScopeDecisionRefusedException;
use OCA\Filinq\Service\Review\ScopeDecisionStore;
use OCA\Filinq\Service\Review\ScopeRedactionService;
use OCA\Filinq\Tests\Unit\Service\BuildsAnonymizationService;
use OCP\App\IAppManager;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Stored page and range decisions reach OpenRegister's seam through every anonymise path.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(AnonymizationService::class)]
#[CoversClass(ImageRedactionService::class)]
#[CoversClass(PageScopeBurner::class)]
#[UsesClass(ScopeDecisionRefusedException::class)]
#[UsesClass(AnonymiserBackendStateClient::class)]
#[UsesClass(AnonymizeOptions::class)]
#[UsesClass(AnonymizeRun::class)]
#[UsesClass(EntityDetectionService::class)]
#[UsesClass(OpenRegisterServiceLocator::class)]
#[UsesClass(ProhibitionGateService::class)]
#[UsesClass(ProhibitionOverrideCommitter::class)]
#[UsesClass(ProhibitionPolicyService::class)]
#[UsesClass(RelationSkipDecisionService::class)]
#[UsesClass(FourEyesPolicy::class)]
class AnonymizationServicePageScopeTest extends TestCase {

	use BuildsAnonymizationService;

	/**
	 * The source document.
	 */
	private const SOURCE = 812004;

	/**
	 * The output the run writes.
	 */
	private const OUTPUT = 812441;

	/**
	 * Pages 3 to 5 withheld on a ground.
	 *
	 * @var array<string, mixed>
	 */
	private const RANGE = ['scope' => 'pageRange', 'fromPage' => 3, 'toPage' => 5, 'bases' => ['5.1.2.e']];

	/**
	 * The source PDF.
	 *
	 * @var File&MockObject
	 */
	private File&MockObject $source;

	/**
	 * The anonymised PDF.
	 *
	 * @var File&MockObject
	 */
	private File&MockObject $output;

	/**
	 * A source and an output PDF.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->source = $this->file(id: self::SOURCE, mime: 'application/pdf');
		$this->output = $this->file(id: self::OUTPUT, mime: 'application/pdf');

	}//end setUp()

	/**
	 * Every decided page, once and in order, is burned into the output; the link counts them.
	 *
	 * @return void
	 */
	public function testDecidedPagesAreBurnedIntoTheRunsOutput(): void {
		$seam = $this->seam(burns: true);
		$seam->expects($this->once())->method('burnPdfBytes')
			->with(
				$this->output,
				$this->callback(callback: static fn (array $regions): bool => array_column($regions, 'page') === [3, 4, 5, 7]
					&& $regions[0]['box'] === ScopeRedactionService::FULL_PAGE),
				['5.1.2.e', '5.1.1.c']
			)
			->willReturn('BURNED');
		$this->output->expects($this->once())->method('putContent')->with('BURNED');
		$this->output->expects($this->never())->method('delete');
		$scopes = $this->scopesWith(
			decisions: [
				self::RANGE,
				['scope' => 'page', 'fromPage' => 5, 'toPage' => 5, 'bases' => ['5.1.2.e']],
				['scope' => 'page', 'fromPage' => 7, 'toPage' => 7, 'bases' => ['5.1.1.c']],
			]
		);
		$scopes->expects($this->never())->method('withhold');
		$runner = $this->runner();
		$runner->expects($this->once())->method('recordImageRedaction')->with(self::SOURCE, ['burnedRegionCount' => 4]);

		$result = $this->service(seam: $seam, scopes: $scopes, runner: $runner)->anonymizeDocument(fileId: self::SOURCE, entities: []);

		$this->assertArrayNotHasKey(key: 'withheld', array: $result);
		$this->assertSame(expected: self::OUTPUT, actual: $result['anonymizedFileId']);
		$this->assertSame(expected: 4, actual: $result['burnedRegionCount']);

	}//end testDecidedPagesAreBurnedIntoTheRunsOutput()

	/**
	 * Without a seam that burns PDF pages, a stored page scope refuses the run before anything is written.
	 *
	 * @return void
	 */
	public function testAPageScopeWithoutTheSeamIsRefusedBeforeAnythingIsWritten(): void {
		$runner = $this->runner();
		$runner->expects($this->never())->method('run');

		$this->expectException(exception: ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage(message: ScopeRedactionService::NO_SEAM);

		$this->service(seam: $this->seam(burns: false), scopes: $this->scopesWith(decisions: [self::RANGE]), runner: $runner)
			->anonymizeDocument(fileId: self::SOURCE, entities: []);

	}//end testAPageScopeWithoutTheSeamIsRefusedBeforeAnythingIsWritten()

	/**
	 * A stored page scope on a document that is no PDF refuses the run before anything is written.
	 *
	 * @return void
	 */
	public function testAPageScopeOnADocumentThatIsNoPdfIsRefused(): void {
		$this->source = $this->file(id: self::SOURCE, mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
		$runner = $this->runner();
		$runner->expects($this->never())->method('run');

		$this->expectException(exception: ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage(message: PageScopeBurner::NOT_A_PDF);

		$this->service(seam: $this->seam(burns: true), scopes: $this->scopesWith(decisions: [self::RANGE]), runner: $runner)
			->anonymizeDocument(fileId: self::SOURCE, entities: []);

	}//end testAPageScopeOnADocumentThatIsNoPdfIsRefused()

	/**
	 * A burn the seam refuses removes the output and marks the link pending.
	 *
	 * @return void
	 */
	public function testAFailedBurnRemovesTheOutputAndMarksTheLinkPending(): void {
		$seam = $this->seam(burns: true);
		$refusal = new ScopeDecisionRefusedException(message: 'OpenRegister could not burn these pages: page 9 does not exist.');
		$seam->method('burnPdfBytes')->willThrowException($refusal);
		$this->output->expects($this->never())->method('putContent');
		$this->output->expects($this->once())->method('delete');
		$scopes = $this->scopesWith(decisions: [self::RANGE]);
		$scopes->expects($this->once())->method('markPending')->with(self::SOURCE);
		$runner = $this->runner();
		$runner->expects($this->never())->method('recordImageRedaction');

		$this->expectException(exception: ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage(
			message: 'The decided pages could not be burned, so the anonymised copy was removed: '
				. 'OpenRegister could not burn these pages: page 9 does not exist.'
		);

		$this->service(seam: $seam, scopes: $scopes, runner: $runner)->anonymizeDocument(fileId: self::SOURCE, entities: []);

	}//end testAFailedBurnRemovesTheOutputAndMarksTheLinkPending()

	/**
	 * An output that is no PDF (the run converted it) cannot take a page burn: it is removed.
	 *
	 * @return void
	 */
	public function testAnOutputThatIsNoPdfIsRemoved(): void {
		$this->output = $this->file(id: self::OUTPUT, mime: 'application/vnd.oasis.opendocument.text');
		$this->output->expects($this->once())->method('delete');
		$seam = $this->seam(burns: true);
		$seam->expects($this->never())->method('burnPdfBytes');

		$this->expectException(exception: ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage(message: 'the output of this run is not a PDF.');

		$this->service(seam: $seam, scopes: $this->scopesWith(decisions: [self::RANGE]), runner: $this->runner())
			->anonymizeDocument(fileId: self::SOURCE, entities: []);

	}//end testAnOutputThatIsNoPdfIsRemoved()

	/**
	 * Without page scopes the output is left as the run wrote it.
	 *
	 * @return void
	 */
	public function testWithoutPageScopesNothingIsBurned(): void {
		$seam = $this->seam(burns: false);
		$seam->expects($this->never())->method('burnPdfBytes');
		$this->output->expects($this->never())->method('putContent');
		$runner = $this->runner();
		$runner->expects($this->once())->method('run');

		$result = $this->service(seam: $seam, scopes: $this->scopesWith(decisions: []), runner: $runner)
			->anonymizeDocument(fileId: self::SOURCE, entities: []);

		$this->assertArrayNotHasKey(key: 'burnedRegionCount', array: $result);

	}//end testWithoutPageScopesNothingIsBurned()

	/**
	 * The decided pages merge every page and range decision, skip whole-document and malformed ones.
	 *
	 * @return void
	 */
	public function testDecidedPagesMergeTheDecisions(): void {
		$burner = new PageScopeBurner(
			seam: $this->seam(burns: true),
			scopes: $this->scopesWith(
				decisions: [
					['scope' => 'pageRange', 'fromPage' => 4, 'toPage' => 6, 'bases' => ['5.1.2.e', ['no']]],
					['scope' => 'page', 'fromPage' => 2, 'bases' => ['5.1.2.e']],
					['scope' => 'document', 'bases' => ['5.1.1.c']],
					['scope' => 'pageRange', 'fromPage' => 6, 'toPage' => 3, 'bases' => ['x']],
					['scope' => 'page', 'fromPage' => 0, 'bases' => ['y']],
				]
			)
		);

		$this->assertSame(expected: ['pages' => [2, 4, 5, 6], 'bases' => ['5.1.2.e']], actual: $burner->decidedPages(fileId: self::SOURCE));

	}//end testDecidedPagesMergeTheDecisions()

	/**
	 * A run that wrote no output cannot have its decided pages burned.
	 *
	 * @return void
	 */
	public function testARunWithoutOutputIsRefused(): void {
		$burner = new PageScopeBurner(seam: $this->seam(burns: true), scopes: $this->scopesWith(decisions: [self::RANGE]));

		$this->expectException(exception: ScopeDecisionRefusedException::class);
		$this->expectExceptionMessage(message: 'the run wrote no output');

		$burner->burnInto(sourceFileId: self::SOURCE, output: null);

	}//end testARunWithoutOutputIsRefused()

	/**
	 * Without the store the image leg reads no page scope and burns nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheStoreNoPageIsBurned(): void {
		$images = new ImageRedactionService(seam: $this->seam(burns: false));
		$images->assertPageScopesBurnable(source: $this->source);

		$this->assertSame(expected: 0, actual: $images->burnPageScopes(sourceFileId: self::SOURCE, output: $this->output));

	}//end testWithoutTheStoreNoPageIsBurned()

	/**
	 * An unreadable source is not checked for page scopes here: its run fails on its own.
	 *
	 * @return void
	 */
	public function testAnUnreadableSourceIsNotCheckedForPageScopes(): void {
		$scopes = $this->createMock(originalClassName: ScopeDecisionStore::class);
		$scopes->expects($this->never())->method('decisionsFor');

		(new ImageRedactionService(seam: $this->seam(burns: false), scopes: $scopes))->assertPageScopesBurnable(source: null);

	}//end testAnUnreadableSourceIsNotCheckedForPageScopes()

	/**
	 * A file double.
	 *
	 * @param int    $id   Its id.
	 * @param string $mime Its type.
	 *
	 * @return File&MockObject The file.
	 */
	private function file(int $id, string $mime): File&MockObject {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getName')->willReturn('besluit.pdf');

		return $file;

	}//end file()

	/**
	 * A seam double that can, or cannot, burn PDF pages.
	 *
	 * @param bool $burns Whether it burns PDF pages.
	 *
	 * @return ImageSeamGateway&MockObject The seam.
	 */
	private function seam(bool $burns): ImageSeamGateway&MockObject {
		$seam = $this->createMock(originalClassName: ImageSeamGateway::class);
		$seam->method('available')->willReturn($burns);
		$seam->method('burnsPdfPages')->willReturn($burns);
		$seam->method('decidedRegionCount')->willReturn(0);

		return $seam;

	}//end seam()

	/**
	 * A store that holds the given decisions for the source.
	 *
	 * @param list<array<string, mixed>> $decisions The decisions, oldest first.
	 *
	 * @return ScopeDecisionStore&MockObject The store.
	 */
	private function scopesWith(array $decisions): ScopeDecisionStore&MockObject {
		$scopes = $this->createMock(originalClassName: ScopeDecisionStore::class);
		$scopes->method('decisionsFor')->with(self::SOURCE)->willReturn($decisions);

		return $scopes;

	}//end scopesWith()

	/**
	 * A runner that writes the output.
	 *
	 * @return DocumentAnonymizeRunner&MockObject The runner.
	 */
	private function runner(): DocumentAnonymizeRunner&MockObject {
		$runner = $this->createMock(originalClassName: DocumentAnonymizeRunner::class);
		$runner->method('run')->willReturn(['anonymizedFileId' => self::OUTPUT, 'replacementCount' => 0]);

		return $runner;

	}//end runner()

	/**
	 * The service over OpenRegister's FileService resolving the source and the output.
	 *
	 * @param ImageSeamGateway        $seam   The seam.
	 * @param ScopeDecisionStore      $scopes The scope decisions.
	 * @param DocumentAnonymizeRunner $runner The runner.
	 *
	 * @return AnonymizationService The service.
	 */
	private function service(ImageSeamGateway $seam, ScopeDecisionStore $scopes, DocumentAnonymizeRunner $runner): AnonymizationService {
		$files = [self::SOURCE => $this->source, self::OUTPUT => $this->output];
		$fileService = new class ($files) {

			/**
			 * Constructor.
			 *
			 * @param array<int, File> $files The files by id.
			 */
			public function __construct(private readonly array $files) {
			}

			/**
			 * A file by id.
			 *
			 * @param int $fileId The id.
			 *
			 * @return File The file.
			 */
			public function getFileById(int $fileId): File {
				return $this->files[$fileId];
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $class) => match ($class) {
				'OCA\OpenRegister\Service\FileService' => $fileService,
				default => throw new \RuntimeException('Unknown service: ' . $class),
			}
		);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		return $this->makeAnonymizationServiceFrom(
			deps: [
				'container' => $container,
				'appManager' => $apps,
				'images' => new ImageRedactionService(seam: $seam, scopes: $scopes),
				'anonymizeRunner' => $runner,
			]
		);

	}//end service()
}//end class
