<?php

/**
 * The PDF/UA attach check, over the real check, the veraPDF stand-in, an
 * in-memory register and an in-memory system tag store: one verdict tag per
 * file, `pdfua-niet-gecontroleerd` and no report when there is no verdict.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\BackgroundJob
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\BackgroundJob;

use OCA\Filinq\BackgroundJob\AttachedPdfUaCheck;
use OCA\Filinq\BackgroundJob\JobQueue;
use OCA\Filinq\BackgroundJob\PdfUaAttachCheckJob;
use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceReportRepository;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCA\Filinq\Service\VeraPdf\AccessibilityGuidance;
use OCA\Filinq\Service\VeraPdf\ConformanceGuidance;
use OCA\Filinq\Service\VeraPdf\PdfUaVerdictTagger;
use OCA\Filinq\Service\VeraPdf\VeraPdfProcess;
use OCA\Filinq\Service\VeraPdf\VeraPdfReportParser;
use OCA\Filinq\Service\VeraPdf\VeraPdfService;
use OCA\Filinq\Tests\Unit\Service\SubjectErasure\SubjectErasureDoubles;
use OCA\Filinq\Tests\Unit\Service\VeraPdf\VeraPdfDoubles;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[CoversClass(PdfUaAttachCheckJob::class)]
#[CoversClass(PdfUaVerdictTagger::class)]
#[UsesClass(AccessibilityConformanceService::class)]
#[UsesClass(AccessibilityConformanceReportRepository::class)]
#[UsesClass(AccessibilityGuidance::class)]
#[UsesClass(AttachedPdfUaCheck::class)]
#[UsesClass(JobQueue::class)]
#[UsesClass(VeraPdfException::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(ConformanceGuidance::class)]
#[UsesClass(VeraPdfProcess::class)]
#[UsesClass(VeraPdfReportParser::class)]
#[UsesClass(VeraPdfService::class)]
class PdfUaAttachCheckJobTest extends TestCase {
	use SubjectErasureDoubles;
	use VeraPdfDoubles;

	/**
	 * System tags by name => id.
	 *
	 * @var array<string, string>
	 */
	private array $systemTags = [];

	/**
	 * Tag ids assigned per file id.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $assigned = [];

	/**
	 * The visibility each tag was created with: name => [visible, assignable].
	 *
	 * @var array<string, array{0: bool, 1: bool}>
	 */
	private array $created = [];

	/**
	 * The reasons the attach check gave the system seam, in order.
	 *
	 * @var array<int, string>
	 */
	private array $systemReasons = [];

	protected function tearDown(): void {
		putenv('FAKE_VERAPDF_REPORT');
		foreach ($this->tempFiles as $path) {
			@unlink($path);
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * An in-memory system tag store.
	 *
	 * @return PdfUaVerdictTagger The real tagger over it.
	 */
	private function tagger(): PdfUaVerdictTagger {
		$tagOf = function (string $name): ISystemTag {
			$tag = $this->createMock(ISystemTag::class);
			$tag->method('getId')->willReturn($this->systemTags[$name]);
			$tag->method('getName')->willReturn($name);

			return $tag;
		};
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('getTag')->willReturnCallback(
			function (string $name) use ($tagOf): ISystemTag {
				if (isset($this->systemTags[$name]) === false) {
					throw new TagNotFoundException($name);
				}

				return $tagOf($name);
			}
		);
		$manager->method('createTag')->willReturnCallback(
			function (string $name, bool $visible, bool $assignable) use ($tagOf): ISystemTag {
				$this->systemTags[$name] = (string) (count($this->systemTags) + 1);
				$this->created[$name] = [$visible, $assignable];

				return $tagOf($name);
			}
		);
		$mapper = $this->createMock(ISystemTagObjectMapper::class);
		$mapper->method('assignTags')->willReturnCallback(
			function (string $objId, string $type, $tagIds): void {
				$this->assertSame('files', $type);
				$this->assigned[$objId] = array_values(array_unique(array_merge($this->assigned[$objId] ?? [], (array) $tagIds)));
			}
		);
		$mapper->method('unassignTags')->willReturnCallback(
			function (string $objId, string $type, $tagIds): void {
				$this->assertSame('files', $type);
				$this->assigned[$objId] = array_values(array_diff($this->assigned[$objId] ?? [], (array) $tagIds));
			}
		);

		return new PdfUaVerdictTagger($manager, $mapper);

	}//end tagger()

	/**
	 * The tag names on a file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array<int, string> The names.
	 */
	private function tagsOn(int $fileId): array {
		$names = array_flip($this->systemTags);
		$on = array_map(static fn (string $id): string => $names[$id], $this->assigned[(string) $fileId] ?? []);
		sort($on);

		return $on;

	}//end tagsOn()

	/**
	 * The object resolver over the doubles, with a seam that runs the operation and records its reason.
	 *
	 * @return DocumentObjectServiceResolver The resolver.
	 */
	private function resolverWithSeam(): DocumentObjectServiceResolver {
		$resolver = $this->getMockBuilder(className: DocumentObjectServiceResolver::class)
			->setConstructorArgs(arguments: [$this->container(), $this->apps()])
			->onlyMethods(methods: ['acrossOrganisations'])
			->getMock();
		$resolver->method('acrossOrganisations')->willReturnCallback(
			callback: function (string $reason, callable $operation): mixed {
				$this->systemReasons[] = $reason;
				return $operation();
			}
		);

		return $resolver;

	}//end resolverWithSeam()

	/**
	 * Run the job once for a file.
	 *
	 * @param int                                  $fileId The file id.
	 * @param AccessibilityConformanceService|null $check  The check to use instead of the real one.
	 *
	 * @return void
	 */
	private function runJob(int $fileId, ?AccessibilityConformanceService $check = null): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($fileId);
		$file->method('getMimetype')->willReturn('application/pdf');
		$file->method('getContent')->willReturn("%PDF-1.7\n<< /Creator (Word) >>");
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(static fn (int $id): ?File => ($id === $fileId ? $file : null));
		$check ??= new AccessibilityConformanceService(
			$this->veraPdf(),
			new AccessibilityGuidance(new ConformanceGuidance()),
			new AccessibilityConformanceReportRepository(new DocumentObjectServiceResolver($this->container(), $this->apps())),
			$this->clock()
		);

		$job = new PdfUaAttachCheckJob(
			clock: $this->createMock(originalClassName: ITimeFactory::class),
			conformance: new AttachedPdfUaCheck(conformance: $check, objects: $this->resolverWithSeam()),
			tagger: $this->tagger(),
			rootFolder: $root,
			logger: new NullLogger()
		);
		(new ReflectionMethod($job, 'run'))->invoke($job, ['fileId' => $fileId]);

	}//end runJob()

	/**
	 * The stored PDF/UA reports.
	 *
	 * @return array<int, array<string, mixed>> The reports.
	 */
	private function storedReports(): array {
		return array_values($this->rows[AccessibilityConformanceReportRepository::SCHEMA] ?? []);

	}//end storedReports()

	public function testACompliantFileIsTaggedConform(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-conformant.json');

		$this->runJob(fileId: 812);

		$this->assertSame([PdfUaVerdictTagger::CONFORM], $this->tagsOn(fileId: 812));
		$this->assertTrue($this->storedReports()[0]['compliant']);
		$this->assertSame(AccessibilityConformanceService::TRIGGER_ATTACH, $this->storedReports()[0]['trigger']);
		$this->assertSame([true, false], $this->created[PdfUaVerdictTagger::CONFORM], 'Visible, but only the server assigns it.');

	}//end testACompliantFileIsTaggedConform()

	public function testANonCompliantFileIsTaggedNietConform(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');

		$this->runJob(fileId: 812);

		$this->assertSame([PdfUaVerdictTagger::NOT_CONFORM], $this->tagsOn(fileId: 812));
		$this->assertFalse($this->storedReports()[0]['compliant']);

	}//end testANonCompliantFileIsTaggedNietConform()

	/**
	 * Without a validator the file is tagged as not checked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfua-verapdf-matterhorn/spec.md#scenario-exactly-one-pdfua-tag-per-checked-file
	 */
	public function testNoValidatorTagsNotChecked(): void {
		$this->config[VeraPdfService::CFG_BINARY_PATH] = '/nonexistent/verapdf';

		$this->runJob(fileId: 812);

		$this->assertSame([PdfUaVerdictTagger::NOT_CHECKED], $this->tagsOn(fileId: 812));
		$this->assertSame([], $this->storedReports(), 'No compliant report, no report at all.');

	}//end testNoValidatorTagsNotChecked()

	public function testOutputItCannotReadTagsNotChecked(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfa3b-rendered.json');

		$this->runJob(fileId: 812);

		$this->assertSame([PdfUaVerdictTagger::NOT_CHECKED], $this->tagsOn(fileId: 812));
		$this->assertSame([], $this->storedReports());

	}//end testOutputItCannotReadTagsNotChecked()

	/**
	 * The tags are exclusive.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfua-verapdf-matterhorn/spec.md#scenario-exactly-one-pdfua-tag-per-checked-file
	 */
	public function testTheTagsAreExclusive(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');
		$this->runJob(fileId: 812);
		putenv('FAKE_VERAPDF_REPORT=pdfua1-conformant.json');
		$this->runJob(fileId: 812);

		$this->assertSame([PdfUaVerdictTagger::CONFORM], $this->tagsOn(fileId: 812));
		$this->assertCount(1, $this->storedReports(), 'A rerun updates the one report.');

		$this->config[VeraPdfService::CFG_BINARY_PATH] = '/nonexistent/verapdf';
		$this->runJob(fileId: 812);

		$this->assertSame([PdfUaVerdictTagger::NOT_CHECKED], $this->tagsOn(fileId: 812));

	}//end testTheTagsAreExclusive()

	public function testAFileThatIsGoneIsLeftAlone(): void {
		$check = $this->createMock(AccessibilityConformanceService::class);
		$check->expects($this->never())->method('checkFile');
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn(null);

		$job = new PdfUaAttachCheckJob(
			clock: $this->createMock(originalClassName: ITimeFactory::class),
			conformance: new AttachedPdfUaCheck(conformance: $check, objects: $this->resolverWithSeam()),
			tagger: $this->tagger(),
			rootFolder: $root,
			logger: new NullLogger()
		);
		(new ReflectionMethod($job, 'run'))->invoke($job, ['fileId' => 812]);

		$this->assertSame([], $this->assigned);

	}//end testAFileThatIsGoneIsLeftAlone()

	/**
	 * An argument naming no file never reaches the file system, and a failing lookup tags nothing.
	 *
	 * @return void
	 */
	public function testNoFileIdOrAFailingLookupTagsNothing(): void {
		$check = $this->createMock(AccessibilityConformanceService::class);
		$check->expects($this->never())->method('checkFile');
		$job = function (IRootFolder $root) use ($check): PdfUaAttachCheckJob {
			return new PdfUaAttachCheckJob(
				clock: $this->createMock(originalClassName: ITimeFactory::class),
				conformance: new AttachedPdfUaCheck(conformance: $check, objects: $this->resolverWithSeam()),
				tagger: $this->tagger(),
				rootFolder: $root,
				logger: new NullLogger()
			);
		};

		$untouched = $this->createMock(IRootFolder::class);
		$untouched->expects($this->never())->method('getFirstNodeById');
		$silent = $job($untouched);
		(new ReflectionMethod($silent, 'run'))->invoke($silent, 'not-an-array');
		(new ReflectionMethod($silent, 'run'))->invoke($silent, ['fileId' => 0]);

		$failing = $this->createMock(IRootFolder::class);
		$failing->expects($this->once())->method('getFirstNodeById')->with(812)->willThrowException(new \RuntimeException('storage down'));
		$broken = $job($failing);
		(new ReflectionMethod($broken, 'run'))->invoke($broken, ['fileId' => 812]);

		$this->assertSame([], $this->assigned);

	}//end testNoFileIdOrAFailingLookupTagsNothing()

	/**
	 * From cron there is no user, so the check and its report write run through the system seam.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
	 */
	public function testTheCheckRunsThroughTheSystemSeam(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');

		$this->runJob(fileId: 812);

		$this->assertCount(expectedCount: 1, haystack: $this->systemReasons, message: 'One seam use per check.');
		$this->assertStringContainsString(needle: 'PDF/UA check of one attached file', haystack: $this->systemReasons[0]);
		$this->assertCount(expectedCount: 1, haystack: $this->storedReports(), message: 'The report is written inside the seam.');

	}//end testTheCheckRunsThroughTheSystemSeam()

	/**
	 * Without a validator nothing runs as the system.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
	 */
	public function testNoValidatorNeverUsesTheSeam(): void {
		$this->config[VeraPdfService::CFG_BINARY_PATH] = '/nonexistent/verapdf';

		$this->runJob(fileId: 812);

		$this->assertSame(expected: [], actual: $this->systemReasons);

	}//end testNoValidatorNeverUsesTheSeam()

	public function testAnUnknownVerdictIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);

		$this->tagger()->tag(fileId: 812, verdict: 'pdfua-ok');

	}//end testAnUnknownVerdictIsRefused()

	/**
	 * A tag another process creates between the lookup and the create is read back, not failed on.
	 *
	 * @return void
	 */
	public function testATagCreatedConcurrentlyIsReadBack(): void {
		$lookups = [];
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('getTag')->willReturnCallback(
			function (string $name) use (&$lookups): ISystemTag {
				$lookups[$name] = (($lookups[$name] ?? 0) + 1);
				if ($lookups[$name] === 1) {
					throw new TagNotFoundException($name);
				}

				$tag = $this->createMock(ISystemTag::class);
				$tag->method('getId')->willReturn('id-' . $name);
				return $tag;
			}
		);
		$manager->expects($this->exactly(3))->method('createTag')->willThrowException(new \OCP\SystemTag\TagAlreadyExistsException('made elsewhere'));
		$mapper = $this->createMock(ISystemTagObjectMapper::class);
		$mapper->expects($this->once())->method('unassignTags')
			->with('812', 'files', ['id-' . PdfUaVerdictTagger::NOT_CONFORM, 'id-' . PdfUaVerdictTagger::NOT_CHECKED]);
		$mapper->expects($this->once())->method('assignTags')->with('812', 'files', ['id-' . PdfUaVerdictTagger::CONFORM]);

		(new PdfUaVerdictTagger($manager, $mapper))->tag(fileId: 812, verdict: PdfUaVerdictTagger::CONFORM);

	}//end testATagCreatedConcurrentlyIsReadBack()

	public function testTheJobIsInTheQueue(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->once())->method('add')->with(PdfUaAttachCheckJob::class, ['fileId' => 812]);

		(new \OCA\Filinq\BackgroundJob\JobQueue($jobList))->add(job: \OCA\Filinq\Kernel\JobQueueInterface::PDFUA_ATTACH_CHECK, argument: ['fileId' => 812]);

	}//end testTheJobIsInTheQueue()
}//end class
