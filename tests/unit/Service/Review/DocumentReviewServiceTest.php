<?php

/**
 * Unit tests for DocumentReviewService.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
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
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Exception\DocumentReviewRefusedException;
use OCA\Filinq\Kernel\Contracts\WorkbenchEngineBridgeInterface;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Review\CertaintyThresholds;
use OCA\Filinq\Service\Review\DocumentReviewRepository;
use OCA\Filinq\Service\Review\DocumentReviewService;
use OCA\Filinq\Service\Review\ReviewRenditionRepository;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The checked mark: fingerprint, invalidation, check/uncheck and the gate verdict.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(DocumentReviewService::class)]
#[UsesClass(DocumentReviewRefusedException::class)]
#[UsesClass(CertaintyThresholds::class)]
class DocumentReviewServiceTest extends TestCase {

	/**
	 * The current review rendition, per source file id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $renditions = [];

	/**
	 * The stored certain-from; 0 makes no finding uncertain.
	 *
	 * @var string
	 */
	private string $certainFrom = '0';

	/**
	 * OpenRegister's detection floor.
	 *
	 * @var float
	 */
	public float $floor = 0.5;

	/**
	 * The relations the mapper returns, per file id.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private array $relations = [];

	/**
	 * The stored marks, per file id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $marks = [];

	/**
	 * Marks the repository was asked to save, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Uuids the repository was asked to delete, in order.
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/**
	 * Uuids the repository was asked to delete as the calling user, in order.
	 *
	 * @var list<string>
	 */
	private array $deletedAsCaller = [];

	/**
	 * Whether the repository refuses a save, as OpenRegister does for a caller without create rights.
	 *
	 * @var bool
	 */
	private bool $refuseSave = false;

	/**
	 * Whether reading relations fails.
	 *
	 * @var bool
	 */
	private bool $mapperFails = false;

	/**
	 * The logger the service gets; a fresh mock when unset.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $logger = null;

	/**
	 * The review marks written into OpenRegister, as [fileId, userId, note].
	 *
	 * @var list<array{0: int, 1: string, 2: string}>
	 */
	private array $engineMarks = [];

	/**
	 * An engine bridge whose review gate is on, off or unknown, and that records review marks.
	 *
	 * @param bool|null $required What OpenRegister's review gate says.
	 *
	 * @return WorkbenchEngineBridgeInterface&MockObject
	 */
	private function engineWith(?bool $required): WorkbenchEngineBridgeInterface&MockObject {
		$engine = $this->createMock(originalClassName: WorkbenchEngineBridgeInterface::class);
		$engine->method('requiresReview')->willReturn(value: $required);
		$engine->method('markReviewed')->willReturnCallback(
			function (int $fileId, string $userId, string $note = ''): array {
				$this->engineMarks[] = [$fileId, $userId, $note];
				return ['checkedBy' => $userId, 'checkedAt' => '2026-11-30T08:00:00+00:00', 'entityCount' => 0];
			}
		);

		return $engine;
	}//end engineWith()

	/**
	 * Build the service over in-memory doubles.
	 *
	 * @param WorkbenchEngineBridgeInterface|null $engine OpenRegister's review gate, when given; else one that is on.
	 *
	 * @return DocumentReviewService The service.
	 */
	private function service(?WorkbenchEngineBridgeInterface $engine = null): DocumentReviewService {
		$test = $this;
		$mapper = new class ($test) {
			/**
			 * Constructor.
			 *
			 * @param DocumentReviewServiceTest $test The test holding the relations.
			 */
			public function __construct(private DocumentReviewServiceTest $test) {
			}

			/**
			 * The relations of a file.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array<int, mixed> The relations.
			 */
			public function findByFileId(int $fileId): array {
				return $this->test->relationsFor(fileId: $fileId);
			}
		};

		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturnCallback(
			function (string $className) use ($mapper): object {
				$this->assertSame('OCA\OpenRegister\Db\EntityRelationMapper', $className);
				if ($this->mapperFails === true) {
					throw new RuntimeException('OpenRegister is not available.');
				}

				return $mapper;
			}
		);

		/** @var DocumentReviewRepository&MockObject $repository */
		$repository = $this->createMock(DocumentReviewRepository::class);
		$repository->method('findFor')->willReturnCallback(fn (int $fileId): ?array => ($this->marks[$fileId] ?? null));
		$repository->method('save')->willReturnCallback(
			function (array $mark): array {
				if ($this->refuseSave === true) {
					throw new \RuntimeException('refused');
				}

				$this->saved[] = $mark;
				$this->marks[(int)$mark['fileId']] = $mark + ['uuid' => 'm-'.count($this->saved)];
				return $this->marks[(int)$mark['fileId']];
			}
		);
		$repository->method('delete')->willReturnCallback(
			function (string $uuid): void {
				$this->deleted[] = $uuid;
				foreach ($this->marks as $fileId => $mark) {
					if ($mark['uuid'] === $uuid) {
						unset($this->marks[$fileId]);
					}
				}
			}
		);
		$repository->method('deleteAsCaller')->willReturnCallback(
			function (string $uuid): void {
				$this->deletedAsCaller[] = $uuid;
				foreach ($this->marks as $fileId => $mark) {
					if ($mark['uuid'] === $uuid) {
						unset($this->marks[$fileId]);
					}
				}
			}
		);

		$renditions = $this->createMock(ReviewRenditionRepository::class);
		$renditions->method('findFor')->willReturnCallback(fn (int $sourceFileId): ?array => ($this->renditions[$sourceFileId] ?? null));

		return new DocumentReviewService(
			repository: $repository,
			locator: $locator,
			engine: ($engine ?? $this->engineWith(required: null)),
			logger: ($this->logger ?? $this->createMock(LoggerInterface::class)),
			l10n: $this->l10n(),
			renditions: $renditions,
			thresholds: $this->thresholds()
		);
	}//end service()

	/**
	 * The real thresholds over a stored certain-from and OpenRegister's floor.
	 *
	 * @return CertaintyThresholds The thresholds.
	 */
	private function thresholds(): CertaintyThresholds {
		$test = $this;
		$handler = new class ($test) {
			/**
			 * Constructor.
			 *
			 * @param DocumentReviewServiceTest $test The test holding the floor.
			 */
			public function __construct(private DocumentReviewServiceTest $test) {
			}

			/**
			 * The floor.
			 *
			 * @return float The floor.
			 */
			public function confidenceThreshold(): float {
				return $this->test->floor;
			}
		};
		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		$locator->method('get')->with('OCA\OpenRegister\Service\Settings\FileSettingsHandler')->willReturn($handler);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('filinq', 'filinq.review.certain_from')->willReturnCallback(fn (): string => $this->certainFrom);

		return new CertaintyThresholds(appConfig: $config, locator: $locator, logger: $this->createMock(LoggerInterface::class));
	}//end thresholds()

	/**
	 * A translator that returns the source string.
	 *
	 * @return IL10N The translator.
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return $l10n;
	}//end l10n()

	/**
	 * The relations of a file, for the mapper double.
	 *
	 * @param int $fileId The file.
	 *
	 * @return array<int, mixed> The relations.
	 */
	public function relationsFor(int $fileId): array {
		return ($this->relations[$fileId] ?? []);
	}//end relationsFor()

	/**
	 * Two detected relations and one manual one for file 10.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->relations[10] = [
			['id' => 2, 'entityId' => 20, 'skipAnonymization' => false, 'bases' => ['b', 'a'], 'detectionMethod' => 'presidio'],
			['id' => 1, 'entityId' => 21, 'skipAnonymization' => true, 'bases' => null, 'detectionMethod' => 'regex'],
			['id' => 3, 'entityId' => 22, 'skipAnonymization' => false, 'bases' => [], 'detectionMethod' => 'manual'],
		];
	}//end setUp()

	/**
	 * Checking stores the session's reviewer, the counts and a fingerprint, and the mark holds.
	 *
	 * @return void
	 */
	public function testCheckRecordsTheMarkAndItHolds(): void {
		$status = $this->service()->check(fileId: 10, userId: 'w.devries', note: 'p. 4');

		$this->assertCount(1, $this->saved);
		$mark = $this->saved[0];
		$this->assertSame(10, $mark['fileId']);
		$this->assertSame('w.devries', $mark['checkedBy']);
		$this->assertSame(3, $mark['entityCountAtCheck']);
		$this->assertSame(1, $mark['manualEntityCount']);
		$this->assertSame('p. 4', $mark['note']);
		$this->assertSame(64, strlen($mark['decisionFingerprint']));
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $mark['checkedOn']));

		$this->assertTrue($status['checked']);
		$this->assertFalse($status['stale']);
		$this->assertTrue($status['extracted']);
		$this->assertSame(3, $status['entityCount']);
		$this->assertSame(1, $status['manualEntityCount']);
		$this->assertSame([], $this->deleted);
	}//end testCheckRecordsTheMarkAndItHolds()

	/**
	 * An empty note is not stored.
	 *
	 * @return void
	 */
	public function testAnEmptyNoteIsLeftOut(): void {
		$this->service()->check(fileId: 10, userId: 'u');

		$this->assertArrayNotHasKey('note', $this->saved[0]);
	}//end testAnEmptyNoteIsLeftOut()

	/**
	 * The fingerprint ignores relation order and bases order.
	 *
	 * @return void
	 */
	public function testTheFingerprintIgnoresOrder(): void {
		$service = $this->service();
		$service->check(fileId: 10, userId: 'u');
		$this->relations[10] = array_reverse($this->relations[10]);
		$this->relations[10][2]['bases'] = ['a', 'b'];

		$this->assertTrue($service->status(fileId: 10)['checked']);
	}//end testTheFingerprintIgnoresOrder()

	/**
	 * A toggle, a bases change or a manual entity after the check voids the mark.
	 *
	 * @return void
	 */
	public function testAnyDecisionChangeAfterTheCheckVoidsIt(): void {
		$service = $this->service();
		$original = $this->relations[10];

		$changes = [
			'toggle' => static function (array $r): array {
				$r[0]['skipAnonymization'] = true;
				return $r;
			},
			'bases' => static function (array $r): array {
				$r[0]['bases'] = ['a'];
				return $r;
			},
			'manual' => static function (array $r): array {
				$r[] = ['id' => 9, 'entityId' => 23, 'skipAnonymization' => false, 'detectionMethod' => 'manual'];
				return $r;
			},
		];
		foreach ($changes as $name => $change) {
			$this->relations[10] = $original;
			$service->check(fileId: 10, userId: 'u');
			$this->relations[10] = $change($original);

			$status = $service->status(fileId: 10);
			$this->assertFalse($status['checked'], $name);
			$this->assertTrue($status['stale'], $name);
		}
	}//end testAnyDecisionChangeAfterTheCheckVoidsIt()

	/**
	 * A file without findings cannot be checked, and nothing is written.
	 *
	 * @return void
	 */
	public function testAFileWithoutFindingsIsRefused(): void {
		try {
			$this->service()->check(fileId: 99, userId: 'u');
			$this->fail('expected a refusal');
		} catch (DocumentReviewRefusedException $e) {
			$this->assertSame('not_extracted', $e->getReason());
		}

		$this->assertSame([], $this->saved);
	}//end testAFileWithoutFindingsIsRefused()

	/**
	 * Unreadable relations refuse the check and read as unchecked.
	 *
	 * @return void
	 */
	public function testUnreadableRelationsFailClosed(): void {
		$this->marks[10] = ['uuid' => 'm-0', 'fileId' => 10, 'decisionFingerprint' => 'x'];
		$this->mapperFails = true;
		$service = $this->service();

		$status = $service->status(fileId: 10);
		$this->assertFalse($status['checked']);
		$this->assertFalse($status['extracted']);
		$this->assertSame(0, $status['entityCount']);

		$this->expectException(DocumentReviewRefusedException::class);
		$service->check(fileId: 10, userId: 'u');
	}//end testUnreadableRelationsFailClosed()

	/**
	 * Unreadable relations are logged with the file and the reason.
	 *
	 * @return void
	 */
	public function testUnreadableRelationsAreLoggedWithTheFileAndTheReason(): void {
		$this->mapperFails = true;
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->expects($this->once())->method('warning')->with(
			'[DocumentReviewService] could not read the entity decisions; the document counts as unchecked',
			['fileId' => 10, 'error' => 'OpenRegister is not available.']
		);

		$this->service()->status(fileId: 10);
	}//end testUnreadableRelationsAreLoggedWithTheFileAndTheReason()

	/**
	 * The undecided uncertain findings come in relation order, whatever order they were stored in.
	 *
	 * @return void
	 */
	public function testUndecidedUncertainFindingsComeInRelationOrder(): void {
		$this->floor = 0.6;
		$this->certainFrom = '0.9';
		$this->relations[40] = [
			['id' => 9, 'entityId' => 72, 'confidence' => 0.7, 'detectionMethod' => 'presidio'],
			['id' => 6, 'entityId' => 69, 'confidence' => 0.75, 'detectionMethod' => 'presidio'],
			['id' => 8, 'entityId' => 71, 'confidence' => 0.8, 'detectionMethod' => 'presidio'],
		];

		$status = $this->service()->status(fileId: 40);

		$this->assertSame([6, 8, 9], array_column($status['undecidedUncertain'], 'relationId'));
	}//end testUndecidedUncertainFindingsComeInRelationOrder()

	/**
	 * A re-check creates the new mark, then removes the earlier one.
	 *
	 * @return void
	 */
	public function testARecheckReplacesTheEarlierMark(): void {
		$service = $this->service();
		$service->check(fileId: 10, userId: 'first');
		$service->check(fileId: 10, userId: 'second');

		$this->assertSame(['m-1'], $this->deleted);
		$this->assertCount(2, $this->saved);
		$this->assertSame('second', $this->marks[10]['checkedBy']);
	}//end testARecheckReplacesTheEarlierMark()

	/**
	 * A check the caller may not make (the save is refused) leaves the earlier mark in place.
	 *
	 * @return void
	 */
	public function testARefusedRecheckRemovesNothing(): void {
		$service = $this->service();
		$service->check(fileId: 10, userId: 'officer');
		$this->refuseSave = true;

		try {
			$service->check(fileId: 10, userId: 'someone');
			$this->fail('a refused save must throw');
		} catch (\RuntimeException $e) {
			$this->assertSame('refused', $e->getMessage());
		}

		$this->assertSame([], $this->deleted);
		$this->assertSame('officer', $this->marks[10]['checkedBy']);
	}//end testARefusedRecheckRemovesNothing()

	/**
	 * Unchecking removes an existing mark and reports whether there was one.
	 *
	 * @return void
	 */
	public function testUncheck(): void {
		$service = $this->service();
		$this->assertFalse($service->uncheck(fileId: 10));
		$service->check(fileId: 10, userId: 'u');

		$this->assertTrue($service->uncheck(fileId: 10));
		$this->assertSame(['m-1'], $this->deletedAsCaller, 'an uncheck deletes under the caller\'s rights');
		$this->assertSame([], $this->deleted);
		$status = $service->status(fileId: 10);
		$this->assertFalse($status['checked']);
		$this->assertFalse($status['stale']);
		$this->assertNull($status['review']);
	}//end testUncheck()

	/**
	 * The mode is OpenRegister's review gate; when OpenRegister cannot say it reads as enforced (REQ-RWB-02).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testTheModeIsTheEnginesReviewGate(): void {
		foreach ([[true, 'enforced'], [false, 'advisory'], [null, 'enforced']] as [$required, $mode]) {
			$this->assertSame(expected: $mode, actual: $this->service(engine: $this->engineWith(required: $required))->gateMode());
		}
	}//end testTheModeIsTheEnginesReviewGate()

	/**
	 * Marking reviewed in the workbench also writes OpenRegister's review mark,
	 * the one the engine's gate reads; a refused check writes none (REQ-RWB-02).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testMarkingReviewedReachesTheEngine(): void {
		$service = $this->service();
		$service->check(fileId: 10, userId: 'w.devries', note: 'p. 4');

		$this->relations[11] = [];
		try {
			$service->check(fileId: 11, userId: 'w.devries');
		} catch (\OCA\Filinq\Exception\DocumentReviewRefusedException $refused) {
			$this->assertSame(expected: 'not_extracted', actual: $refused->getReason());
		}

		$this->assertSame(expected: [[10, 'w.devries', 'p. 4']], actual: $this->engineMarks);
	}//end testMarkingReviewedReachesTheEngine()

	/**
	 * Relations given as serialisable objects and in snake_case are read the same way.
	 *
	 * @return void
	 */
	public function testRelationShapes(): void {
		$this->relations[10] = [
			new class implements \JsonSerializable {
				/**
				 * The relation's fields.
				 *
				 * @return array<string, mixed> The fields.
				 */
				public function jsonSerialize(): array {
					return ['id' => 1, 'entityId' => 2, 'skipAnonymization' => false, 'detectionMethod' => 'manual'];
				}
			},
			['relation_id' => 4, 'entity_id' => 5, 'skip_anonymization' => true],
			'not a relation',
		];

		$status = $this->service()->check(fileId: 10, userId: 'u');

		$this->assertSame(2, $status['entityCount']);
		$this->assertSame(1, $status['manualEntityCount']);
	}//end testRelationShapes()

	/**
	 * A check stores the rendition's sha256 and holds only while that rendition is current.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
	 */
	public function testACheckHoldsOnlyForTheRenditionItWasMadeOn(): void {
		$this->renditions[10] = ['sourceFileId' => 10, 'fileId' => 11, 'sha256' => 'a1', 'kind' => 'converted', 'textLayer' => 'native'];
		$service = $this->service();

		$status = $service->check(fileId: 10, userId: 'u');
		$this->assertSame('a1', $this->saved[0]['renditionSha256']);
		$this->assertArrayNotHasKey('readByEye', $this->saved[0]);
		$this->assertTrue($status['checked']);
		$this->assertSame('a1', $status['rendition']['sha256']);

		$this->renditions[10]['sha256'] = 'b2';
		$status = $service->status(fileId: 10);
		$this->assertFalse($status['checked']);
		$this->assertTrue($status['stale']);
	}//end testACheckHoldsOnlyForTheRenditionItWasMadeOn()

	/**
	 * A mark made before any rendition existed stops holding once one is prepared.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
	 */
	public function testARenditionPreparedAfterTheCheckVoidsIt(): void {
		$service = $this->service();
		$this->assertTrue($service->check(fileId: 10, userId: 'u')['checked']);
		$this->assertArrayNotHasKey('renditionSha256', $this->saved[0]);

		$this->renditions[10] = ['sourceFileId' => 10, 'fileId' => 10, 'sha256' => 'c3', 'kind' => 'native-pdf', 'textLayer' => 'native'];
		$this->assertFalse($service->status(fileId: 10)['checked']);
	}//end testARenditionPreparedAfterTheCheckVoidsIt()

	/**
	 * Without a text layer the check needs the by-eye confirmation, and then needs no findings.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
	 */
	public function testNoTextLayerNeedsTheByEyeConfirmation(): void {
		$this->renditions[30] = ['sourceFileId' => 30, 'fileId' => 30, 'sha256' => 'd4', 'kind' => 'ocr-text-layer', 'textLayer' => 'none'];
		$service = $this->service();

		try {
			$service->check(fileId: 30, userId: 'u');
			$this->fail('expected a refusal');
		} catch (DocumentReviewRefusedException $e) {
			$this->assertSame('no_text_layer', $e->getReason());
		}

		$this->assertSame([], $this->saved);

		$status = $service->check(fileId: 30, userId: 'u', byEye: true);
		$this->assertTrue($this->saved[0]['readByEye']);
		$this->assertSame('d4', $this->saved[0]['renditionSha256']);
		$this->assertSame(0, $this->saved[0]['entityCountAtCheck']);
		$this->assertTrue($status['checked']);
	}//end testNoTextLayerNeedsTheByEyeConfirmation()

	/**
	 * The by-eye confirmation does not stand in for findings on a readable rendition.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.2
	 */
	public function testByEyeDoesNotExcuseAReadableDocumentWithoutFindings(): void {
		$this->renditions[99] = ['sourceFileId' => 99, 'fileId' => 99, 'sha256' => 'e5', 'kind' => 'native-pdf', 'textLayer' => 'native'];

		try {
			$this->service()->check(fileId: 99, userId: 'u', byEye: true);
			$this->fail('expected a refusal');
		} catch (DocumentReviewRefusedException $e) {
			$this->assertSame('not_extracted', $e->getReason());
		}
	}//end testByEyeDoesNotExcuseAReadableDocumentWithoutFindings()

	/**
	 * An undecided uncertain finding blocks the check, naming it; deciding it lets the check through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
	 *
	 * @spec openspec/specs/anonymization-review-workbench/spec.md#scenario-an-uncertain-finding-blocks-the-check-until-decided
	 */
	public function testAnUndecidedUncertainFindingBlocksTheCheck(): void {
		$this->certainFrom = '0.9';
		$this->relations[40] = [
			['id' => 7, 'entityId' => 70, 'skipAnonymization' => false, 'confidence' => 0.95, 'detectionMethod' => 'presidio'],
			['id' => 8, 'entityId' => 71, 'skipAnonymization' => false, 'confidence' => 0.65, 'detectionMethod' => 'presidio', 'decision' => null],
			['id' => 9, 'entityId' => 72, 'skipAnonymization' => false, 'confidence' => 0.1, 'detectionMethod' => 'manual'],
		];
		$service = $this->service();

		try {
			$service->check(fileId: 40, userId: 'u');
			$this->fail('expected a refusal');
		} catch (DocumentReviewRefusedException $e) {
			$this->assertSame('uncertain_undecided', $e->getReason());
			$this->assertSame(
				['undecidedFindings' => [['relationId' => 8, 'entityId' => 71, 'confidence' => 0.65]]],
				$e->getDetails()
			);
		}

		$this->assertSame([], $this->saved);

		// Naming another finding as decided does not cover this one.
		try {
			$service->check(fileId: 40, userId: 'u', decided: [7, 9]);
			$this->fail('expected a refusal');
		} catch (DocumentReviewRefusedException $e) {
			$this->assertSame('uncertain_undecided', $e->getReason());
		}

		// Decided in the workbench: the check holds.
		$this->assertTrue($service->check(fileId: 40, userId: 'u', decided: ['8'])['checked']);

		// Decided in OpenRegister: the check holds without the workbench naming it.
		$this->relations[40][1]['decision'] = 'decision-uuid-1';
		$this->assertTrue($service->check(fileId: 40, userId: 'u')['checked']);
	}//end testAnUndecidedUncertainFindingBlocksTheCheck()

	/**
	 * The status shows both numbers, the uncertain count and the undecided findings.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
	 */
	public function testTheStatusShowsBothThresholdsAndTheUncertainFindings(): void {
		$this->floor = 0.6;
		$this->certainFrom = '0.9';
		$this->relations[40] = [
			['id' => 7, 'entityId' => 70, 'confidence' => 0.95, 'detectionMethod' => 'presidio'],
			['id' => 8, 'entityId' => 71, 'confidence' => 0.65, 'detectionMethod' => 'presidio', 'decision' => 'd-1'],
			['id' => 6, 'entityId' => 69, 'confidence' => 0.7, 'detectionMethod' => 'presidio'],
		];

		$status = $this->service()->status(fileId: 40);

		$this->assertSame(
			['floor' => 0.6, 'floorSource' => 'openregister', 'floorConfigurable' => true, 'certainFrom' => 0.9, 'certainFromSource' => 'filinq'],
			$status['thresholds']
		);
		$this->assertSame(2, $status['uncertainCount']);
		$this->assertSame([['relationId' => 6, 'entityId' => 69, 'confidence' => 0.7]], $status['undecidedUncertain']);
		$this->assertNull($status['rendition']);
	}//end testTheStatusShowsBothThresholdsAndTheUncertainFindings()
}//end class
