<?php

/**
 * The workbench writes to the engine; the engine enforces (REQ-RWB-02).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\RedactionReviewMarkRepository;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\RedactionReviewMark;
use OCA\OpenRegister\Db\RedactionReviewMarkMapper;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\OpenRegister\Service\Anonymisation\RedactionRunFingerprint;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for WorkbenchEngineBridge.
 */
class WorkbenchEngineBridgeTest extends TestCase {

	/**
	 * The detections OpenRegister holds for file 42.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const DETECTIONS = [
		['entity_type' => 'PERSON', 'entity_value' => 'Jan de Wit', 'position_start' => 10, 'redaction_decision' => 'undecided'],
		['entity_type' => 'BSN', 'entity_value' => '123456782', 'position_start' => 40, 'redaction_decision' => 'release'],
	];

	/**
	 * The relation mapper double.
	 *
	 * @var EntityRelationMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $relations;

	/**
	 * The review mark mapper double.
	 *
	 * @var RedactionReviewMarkMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $marks;

	/**
	 * The workbench's record store double.
	 *
	 * @var RedactionReviewMarkRepository&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $records;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->relations = $this->getMockBuilder(EntityRelationMapper::class)
			->onlyMethods(['findByFileId', 'findDetectionsForReview', 'updateDecisionMetadata'])
			->getMock();
		$this->relations->method('findDetectionsForReview')->willReturn(self::DETECTIONS);

		$this->marks = $this->getMockBuilder(RedactionReviewMarkMapper::class)
			->onlyMethods(['insert'])
			->getMock();

		$this->records = $this->getMockBuilder(RedactionReviewMarkRepository::class)
			->disableOriginalConstructor()
			->onlyMethods(['findFor', 'save'])
			->getMock();
		$this->records->method('save')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The bridge over the doubles.
	 *
	 * @return WorkbenchEngineBridge
	 */
	private function bridge(): WorkbenchEngineBridge {
		$locator = $this->getMockBuilder(OpenRegisterServiceLocator::class)
			->disableOriginalConstructor()
			->onlyMethods(['get'])
			->getMock();
		$locator->method('get')->willReturnCallback(
			fn (string $className): mixed => match ($className) {
				WorkbenchEngineBridge::RELATION_MAPPER => $this->relations,
				WorkbenchEngineBridge::MARK_MAPPER => $this->marks,
				default => throw new RuntimeException($className.' is not available.'),
			}
		);

		return new WorkbenchEngineBridge(locator: $locator, records: $this->records);
	}//end bridge()

	/**
	 * A reviewer.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function reviewer(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end reviewer()

	/**
	 * A relation as OpenRegister's mapper returns it.
	 *
	 * @param bool   $skip     Its skip flag.
	 * @param string $decision Its decision.
	 *
	 * @return object
	 */
	private function relation(bool $skip, string $decision): object {
		return new class ($skip, $decision) {
			/**
			 * Constructor.
			 *
			 * @param bool   $skip     The skip flag.
			 * @param string $decision The decision.
			 */
			public function __construct(private bool $skip, private string $decision) {
			}

			/**
			 * The skip flag.
			 *
			 * @return bool
			 */
			public function getSkipAnonymization(): bool {
				return $this->skip;
			}

			/**
			 * The decision.
			 *
			 * @return string
			 */
			public function getRedactionDecision(): string {
				return $this->decision;
			}
		};
	}//end relation()

	/**
	 * Marking reviewed writes OpenRegister's review mark, naming the reviewer
	 * for the current detection run, and the workbench's record of it.
	 *
	 * @return void
	 */
	public function testMarkReviewedPostsTheEngineMark(): void {
		$this->relations->method('findByFileId')->willReturn([]);

		$inserted = null;
		$this->marks->expects($this->once())->method('insert')->willReturnCallback(
			function (mixed $mark) use (&$inserted): mixed {
				$inserted = $mark;
				return $mark;
			}
		);
		$this->records->expects($this->once())->method('save')->with(
			$this->callback(
				fn (array $record): bool => $record['document'] === '42'
					&& $record['checkedBy'] === 'ingrid'
					&& $record['detectionRun'] === RedactionRunFingerprint::of(detections: self::DETECTIONS)
					&& $record['entityCount'] === 2
					&& $record['note'] === 'all names checked'
			)
		)->willReturnArgument(0);

		$mark = $this->bridge()->markReviewed(fileId: 42, user: $this->reviewer(uid: 'ingrid'), note: ' all names checked ');

		$this->assertInstanceOf(RedactionReviewMark::class, $inserted);
		$this->assertSame(42, $inserted->getFileId());
		$this->assertSame('ingrid', $inserted->getCheckedBy());
		$this->assertSame(RedactionRunFingerprint::of(detections: self::DETECTIONS), $inserted->getRunFingerprint());
		$this->assertNotNull($inserted->getCheckedAt());
		$this->assertSame('ingrid', $mark['checkedBy']);
		$this->assertSame(2, $mark['entityCount']);
	}//end testMarkReviewedPostsTheEngineMark()

	/**
	 * An include writes `redact` and a skip writes `release`, both through the
	 * toggle and through the confirmation that marking reviewed is; a decision
	 * already taken is left alone.
	 *
	 * @return void
	 */
	public function testAnIncludeWritesRedactAndASkipWritesRelease(): void {
		$this->assertSame(
			['skipAnonymization' => false, 'decision' => 'redact'],
			WorkbenchEngineBridge::decisionFields(skip: false)
		);
		$this->assertSame(
			['skipAnonymization' => true, 'decision' => 'release', 'bases' => ['5.1.2e']],
			WorkbenchEngineBridge::decisionFields(skip: true, bases: ['5.1.2e'])
		);

		$included = $this->relation(skip: false, decision: 'undecided');
		$skipped = $this->relation(skip: true, decision: 'undecided');
		$decided = $this->relation(skip: false, decision: 'release');
		$this->relations->method('findByFileId')->willReturn([$included, $skipped, $decided]);

		$written = [];
		$this->relations->expects($this->exactly(2))->method('updateDecisionMetadata')->willReturnCallback(
			function (mixed $relation, array $fields) use (&$written, $included): mixed {
				$written[($relation === $included) ? 'included' : 'skipped'] = $fields;
				return $relation;
			}
		);

		$this->bridge()->markReviewed(fileId: 42, user: $this->reviewer(uid: 'ingrid'));

		$this->assertSame(['included' => ['decision' => 'redact'], 'skipped' => ['decision' => 'release']], $written);
	}//end testAnIncludeWritesRedactAndASkipWritesRelease()

	/**
	 * The engine's refusal becomes filinq's, with the engine's message and the
	 * screen's instruction; any other error is not a refusal.
	 *
	 * @return void
	 */
	public function testTheEngineRefusalBecomesFilinqs(): void {
		$refusal = $this->bridge()->refusalOf(
			error: new ReviewRequiredException(
				reason: ReviewRequiredException::SAME_PERSON,
				undecided: 0,
				message: 'You checked the detections of this document yourself.'
			),
			fileId: 42
		);

		$this->assertInstanceOf(RedactionNotReviewedException::class, $refusal);
		$this->assertSame('four-eyes-same-person', $refusal->getReason());
		$this->assertSame('You checked the detections of this document yourself.', $refusal->getMessage());
		$this->assertSame('A colleague must anonymise this document', $refusal->getInstruction());
		$this->assertSame('42', $refusal->getDocument());

		$this->assertNull($this->bridge()->refusalOf(error: new RuntimeException('disk full'), fileId: 42));
	}//end testTheEngineRefusalBecomesFilinqs()

	/**
	 * A run under four eyes asks the engine for them; any other run sends the
	 * entity list as before.
	 *
	 * @return void
	 */
	public function testFourEyesAreAskedOfTheEngineOnTheRun(): void {
		$entities = [['type' => 'PERSON', 'value' => 'Jan de Wit']];

		$asked = $this->bridge()->anonymization(
			entities: $entities,
			scope: 'dossier',
			fileKey: 'D-1',
			preserveStructure: null,
			fourEyes: true
		);

		$this->assertInstanceOf(DocumentAnonymization::class, $asked);
		$this->assertTrue($asked->fourEyes);
		$this->assertSame('dossier', $asked->scope);
		$this->assertSame('D-1', $asked->fileKey);
		$this->assertSame($entities, $asked->entities);

		$this->assertSame(
			$entities,
			$this->bridge()->anonymization(entities: $entities, scope: 'document', fileKey: null, preserveStructure: null, fourEyes: false)
		);
	}//end testFourEyesAreAskedOfTheEngineOnTheRun()

	/**
	 * The status column reads the workbench's record.
	 *
	 * @return void
	 */
	public function testMarksForReadsTheWorkbenchRecord(): void {
		$this->records->method('findFor')->willReturnCallback(
			fn (string $document): ?array => ($document === '42')
				? ['checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00', 'entityCount' => 2]
				: null
		);

		$this->assertSame(
			[42 => ['checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00', 'entityCount' => 2]],
			$this->bridge()->marksFor(fileIds: [42, 43])
		);
	}//end testMarksForReadsTheWorkbenchRecord()
}//end class
