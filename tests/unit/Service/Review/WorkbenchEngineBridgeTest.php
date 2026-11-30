<?php

/**
 * The workbench writes into OpenRegister, which holds the review (REQ-RWB-02).
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for WorkbenchEngineBridge.
 *
 * The doubles take OpenRegister's real shapes, read on its main (5a4bdd32):
 * `RedactionReviewMarkController::create(int $fileId)` answers a JSONResponse
 * with the stored mark (201), `EntityRelationMapper::updateDecisionMetadata()`
 * takes `decision` beside `skipAnonymization` and `bases`, and the review gate
 * throws `ReviewRequiredException` with `toRefusal()`.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class WorkbenchEngineBridgeTest extends TestCase {

	/**
	 * The OpenRegister services the container hands out, by class name.
	 *
	 * @var array<string, object>
	 */
	private array $engine = [];

	/**
	 * The groups the signed-in person is in.
	 *
	 * @var array<int, string>
	 */
	private array $groups = ['filinq-woo-officers'];

	/**
	 * Marking a document reviewed posts OpenRegister's review mark for that file.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testMarkReviewedPostsTheEngineMark(): void {
		$posted = [];
		$this->engine['OCA\OpenRegister\Controller\RedactionReviewMarkController'] = new class($posted) {
			/**
			 * Constructor.
			 *
			 * @param array<int, int> $posted The file ids posted, by reference.
			 */
			public function __construct(private array &$posted) {
			}

			/**
			 * The endpoint.
			 *
			 * @param int $fileId The file.
			 *
			 * @return JSONResponse The stored mark.
			 */
			public function create(int $fileId): JSONResponse {
				$this->posted[] = $fileId;
				return new JSONResponse(['id' => 3, 'fileId' => $fileId, 'runFingerprint' => 'f1', 'checkedBy' => 'noor', 'checkedAt' => '2026-11-30T08:00:00+00:00'], 201);
			}
		};

		$answer = $this->bridge()->markReviewed(fileId: 42);

		$this->assertSame([42], $posted);
		$this->assertSame(201, $answer['status']);
		$this->assertSame('noor', $answer['body']['checkedBy']);

	}//end testMarkReviewedPostsTheEngineMark()

	/**
	 * Someone outside the reviewer groups is refused before OpenRegister is asked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testOnlyAReviewerMayMark(): void {
		$this->groups = [];

		$answer = $this->bridge()->markReviewed(fileId: 42);

		$this->assertSame(403, $answer['status']);
		$this->assertSame('not_a_reviewer', $answer['body']['reason']);

	}//end testOnlyAReviewerMayMark()

	/**
	 * An OpenRegister that cannot be reached is a 503, not a mark.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAnUnreachableEngineIsNotAMark(): void {
		$answer = $this->bridge()->markReviewed(fileId: 42);

		$this->assertSame(503, $answer['status']);

	}//end testAnUnreachableEngineIsNotAMark()

	/**
	 * An include writes `redact` and a skip writes `release`, with the flag and the grounds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAnIncludeWritesRedactAndASkipWritesRelease(): void {
		$written = [];
		$relation = new \stdClass();
		$mapper = new class($written) {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $written The fields written, by reference.
			 */
			public function __construct(private array &$written) {
			}

			/**
			 * OpenRegister's decision write.
			 *
			 * @param object      $relation The relation.
			 * @param array       $fields   The fields.
			 * @param object|null $actor    The person deciding.
			 *
			 * @return object The relation.
			 */
			public function updateDecisionMetadata(object $relation, array $fields, ?object $actor=null): object {
				$this->written[] = $fields;
				return $relation;
			}
		};
		$this->engine['OCA\OpenRegister\Db\EntityRelationMapper'] = $mapper;

		$bridge = $this->bridge();
		$bridge->decide(relation: $relation, skip: false);
		$bridge->decide(relation: $relation, skip: true, bases: ['art-5-1-2-e']);

		$this->assertSame(
			[
				['skipAnonymization' => false, 'decision' => 'redact'],
				['skipAnonymization' => true, 'decision' => 'release', 'bases' => ['art-5-1-2-e']],
			],
			$written
		);

	}//end testAnIncludeWritesRedactAndASkipWritesRelease()

	/**
	 * The marks are OpenRegister's latest per file; a file nobody checked is absent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testTheMarksAreOpenRegisters(): void {
		$mark = new class {
			/**
			 * The stored mark.
			 *
			 * @return array<string, mixed> The mark.
			 */
			public function jsonSerialize(): array {
				return ['id' => 1, 'fileId' => 7, 'runFingerprint' => 'f', 'checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00'];
			}
		};
		$mapper = $this->getMockBuilder(\stdClass::class)->addMethods(['findLatestForFile'])->getMock();
		$mapper->method('findLatestForFile')->willReturnCallback(static fn (int $fileId): ?object => $fileId === 7 ? $mark : null);
		$this->engine['OCA\OpenRegister\Db\RedactionReviewMarkMapper'] = $mapper;

		$this->assertSame(
			[7 => ['checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00']],
			$this->bridge()->marksFor(fileIds: [7, 8])
		);
		$this->assertSame([], $this->bridge()->marksFor(fileIds: []));

	}//end testTheMarksAreOpenRegisters()

	/**
	 * The review requirement is OpenRegister's setting, and off when it cannot be read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testTheRequirementIsOpenRegistersSetting(): void {
		$this->assertFalse($this->bridge()->reviewRequired());

		$settings = $this->getMockBuilder(\stdClass::class)->addMethods(['requireReview'])->getMock();
		$settings->method('requireReview')->willReturn(true);
		$this->engine['OCA\OpenRegister\Service\Settings\FileSettingsHandler'] = $settings;

		$this->assertTrue($this->bridge()->reviewRequired());

	}//end testTheRequirementIsOpenRegistersSetting()

	/**
	 * OpenRegister's refusal becomes filinq's, also when it arrives wrapped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testTheEngineRefusalBecomesFilinqs(): void {
		$engine = new ReviewRequiredException(reason: 'four-eyes-same-person', undecided: 0, message: 'A colleague must anonymise it.');

		$direct = WorkbenchEngineBridge::refusalOf(error: $engine, fileId: 42);
		$wrapped = WorkbenchEngineBridge::refusalOf(error: new \Exception('Failed to anonymize document', 0, $engine), fileId: 42);

		$this->assertSame('four-eyes-same-person', $direct?->getReason());
		$this->assertSame('42', $direct?->getDocument());
		$this->assertSame('A colleague must anonymise it.', $direct?->getInstruction());
		$this->assertSame('four-eyes-same-person', $wrapped?->getReason());
		$this->assertNull(WorkbenchEngineBridge::refusalOf(error: new RuntimeException('disk full'), fileId: 42));

	}//end testTheEngineRefusalBecomesFilinqs()

	/**
	 * A path OpenRegister's write does not gate asks its gate directly, with four eyes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAnUngatedPathAsksTheEngineGate(): void {
		$gate = $this->getMockBuilder(\stdClass::class)->addMethods(['assertMayAnonymise'])->getMock();
		$gate->expects($this->once())
			->method('assertMayAnonymise')
			->with(42, true)
			->willThrowException(new ReviewRequiredException(reason: 'no-mark', undecided: 0, message: 'Mark it as checked.'));
		$this->engine[WorkbenchEngineBridge::ENGINE_GATE] = $gate;

		try {
			WorkbenchEngineBridge::assertEngineReview(locator: $this->locator(), fileId: 42, fourEyes: true);
			$this->fail('an unchecked EML copy was let through');
		} catch (RedactionNotReviewedException $refusal) {
			$this->assertSame('no-mark', $refusal->getReason());
		}

	}//end testAnUngatedPathAsksTheEngineGate()

	/**
	 * The bridge over the doubles.
	 *
	 * @return WorkbenchEngineBridge The bridge.
	 */
	private function bridge(): WorkbenchEngineBridge {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('noor');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(fn (string $uid, string $group): bool => in_array($group, $this->groups, true));

		return new WorkbenchEngineBridge(locator: $this->locator(), logger: new NullLogger(), userSession: $session, groups: $groups);

	}//end bridge()

	/**
	 * A locator over an installed OpenRegister whose container holds the doubles.
	 *
	 * @return OpenRegisterServiceLocator The locator.
	 */
	private function locator(): OpenRegisterServiceLocator {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $className): object {
				if (isset($this->engine[$className]) === false) {
					throw new RuntimeException($className . ' is not registered');
				}

				return $this->engine[$className];
			}
		);

		return new OpenRegisterServiceLocator($apps, $container);

	}//end locator()
}//end class
