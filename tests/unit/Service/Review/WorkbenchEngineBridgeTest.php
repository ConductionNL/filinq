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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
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
use OCP\IUserManager;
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
	 * OpenRegister's redaction settings, when a test gives them.
	 *
	 * @var object|null
	 */
	private ?object $settings = null;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->relations = $this->getMockBuilder(className: EntityRelationMapper::class)
			->onlyMethods(['findByFileId', 'findDetectionsForReview', 'updateDecisionMetadata'])
			->getMock();
		$this->relations->method('findDetectionsForReview')->willReturn(self::DETECTIONS);

		$this->marks = $this->getMockBuilder(className: RedactionReviewMarkMapper::class)
			->onlyMethods(['insert'])
			->getMock();

		$this->records = $this->getMockBuilder(className: RedactionReviewMarkRepository::class)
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
		$locator = $this->getMockBuilder(className: OpenRegisterServiceLocator::class)
			->disableOriginalConstructor()
			->onlyMethods(['get'])
			->getMock();
		$locator->method('get')->willReturnCallback(
			fn (string $className): mixed => match ($className) {
				WorkbenchEngineBridge::RELATION_MAPPER => $this->relations,
				WorkbenchEngineBridge::MARK_MAPPER => $this->marks,
				WorkbenchEngineBridge::REDACTION_SETTINGS => ($this->settings ?? throw new RuntimeException('no settings')),
				default => throw new RuntimeException($className.' is not available.'),
			}
		);

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): IUser => $this->reviewer(uid: $uid));

		return new WorkbenchEngineBridge(locator: $locator, records: $this->records, users: $users);
	}//end bridge()

	/**
	 * A reviewer.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function reviewer(string $uid): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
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
			 * @param bool   $skipAnonymization The skip flag.
			 * @param string $redactionDecision The decision.
			 */
			public function __construct(protected bool $skipAnonymization, protected string $redactionDecision) {
			}

			/**
			 * Serve getX() for a declared property, as OpenRegister's Entity::__call does:
			 * EntityRelation declares neither getter.
			 *
			 * @param string            $name      The method.
			 * @param array<int, mixed> $arguments The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $arguments): mixed {
				$property = lcfirst(substr($name, 3));
				if (str_starts_with($name, 'get') === true && property_exists($this, $property) === true) {
					return $this->$property;
				}

				throw new \BadMethodCallException($name);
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
				callback: fn (array $record): bool => $record['document'] === '42'
					&& $record['checkedBy'] === 'ingrid'
					&& $record['detectionRun'] === RedactionRunFingerprint::of(detections: self::DETECTIONS)
					&& $record['entityCount'] === 2
					&& $record['note'] === 'all names checked'
			)
		)->willReturnArgument(0);

		$mark = $this->bridge()->markReviewed(fileId: 42, userId: 'ingrid', note: ' all names checked ');

		$this->assertInstanceOf(expected: RedactionReviewMark::class, actual: $inserted);
		$this->assertSame(expected: 42, actual: $inserted->getFileId());
		$this->assertSame(expected: 'ingrid', actual: $inserted->getCheckedBy());
		$this->assertSame(expected: RedactionRunFingerprint::of(detections: self::DETECTIONS), actual: $inserted->getRunFingerprint());
		$this->assertNotNull(actual: $inserted->getCheckedAt());
		$this->assertSame(expected: 'ingrid', actual: $mark['checkedBy']);
		$this->assertSame(expected: 2, actual: $mark['entityCount']);
	}//end testMarkReviewedPostsTheEngineMark()

	/**
	 * An include writes `redact` and a skip writes `release` through the
	 * confirmation that marking reviewed is (the toggle writes the same through
	 * RelationSkipDecisionService); a decision already taken is left alone.
	 *
	 * @return void
	 */
	public function testAnIncludeWritesRedactAndASkipWritesRelease(): void {
		$included = $this->relation(skip: false, decision: 'undecided');
		$skipped = $this->relation(skip: true, decision: 'undecided');
		$decided = $this->relation(skip: false, decision: 'release');
		$this->relations->method('findByFileId')->willReturn([$included, $skipped, $decided]);

		$written = [];
		$this->relations->expects($this->exactly(count: 2))->method('updateDecisionMetadata')->willReturnCallback(
			function (mixed $relation, array $fields) use (&$written, $included): mixed {
				$which = 'skipped';
				if ($relation === $included) {
					$which = 'included';
				}

				$written[$which] = $fields;
				return $relation;
			}
		);

		$this->bridge()->markReviewed(fileId: 42, userId: 'ingrid');

		$this->assertSame(expected: ['included' => ['decision' => 'redact'], 'skipped' => ['decision' => 'release']], actual: $written);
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

		$this->assertInstanceOf(expected: RedactionNotReviewedException::class, actual: $refusal);
		$this->assertSame(expected: 'four-eyes-same-person', actual: $refusal->getReason());
		$this->assertSame(expected: 'You checked the detections of this document yourself.', actual: $refusal->getMessage());
		$this->assertSame(expected: 'A colleague must anonymise this document', actual: $refusal->getInstruction());
		$this->assertSame(expected: '42', actual: $refusal->getDocument());

		$this->assertNull(actual: $this->bridge()->refusalOf(error: new RuntimeException('disk full'), fileId: 42));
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
			call: ['scope' => 'dossier', 'fileKey' => 'D-1', 'preserveStructure' => null, 'fourEyes' => true]
		);

		$this->assertInstanceOf(expected: DocumentAnonymization::class, actual: $asked);
		$this->assertTrue(condition: $asked->fourEyes);
		$this->assertSame(expected: 'dossier', actual: $asked->scope);
		$this->assertSame(expected: 'D-1', actual: $asked->fileKey);
		$this->assertSame(expected: $entities, actual: $asked->entities);

		$this->assertSame(
			expected: $entities,
			actual: $this->bridge()->anonymization(entities: $entities, call: ['scope' => 'document', 'fourEyes' => false])
		);
	}//end testFourEyesAreAskedOfTheEngineOnTheRun()

	/**
	 * The status column reads the workbench's record.
	 *
	 * @return void
	 */
	public function testMarksForReadsTheWorkbenchRecord(): void {
		$this->records->method('findFor')->willReturnMap(
			valueMap: [
				['42', ['checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00', 'entityCount' => 2]],
				['43', null],
			]
		);

		$this->assertSame(
			expected: [42 => ['checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00', 'entityCount' => 2]],
			actual: $this->bridge()->marksFor(fileIds: [42, 43])
		);
	}//end testMarksForReadsTheWorkbenchRecord()
	/**
	 * The review gate setting is OpenRegister's, unknown when it cannot be read.
	 *
	 * @return void
	 */
	public function testTheReviewGateIsReadFromTheEngine(): void {
		$this->assertNull(actual: $this->bridge()->requiresReview());

		$this->settings = new class {
			/**
			 * Whether review is required.
			 *
			 * @return bool
			 */
			public function requireReview(): bool {
				return true;
			}
		};
		$this->assertTrue(condition: $this->bridge()->requiresReview());

		$this->settings = new \stdClass();
		$this->assertNull(actual: $this->bridge()->requiresReview());
	}//end testTheReviewGateIsReadFromTheEngine()
}//end class
