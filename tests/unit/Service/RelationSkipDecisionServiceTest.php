<?php

/**
 * Unit tests for RelationSkipDecisionService's access and lookup refusals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ProhibitionOverrideAuthority;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCA\Filinq\Service\RelationSkipDecisionService;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A relation that cannot be found or reached is "not found"; an include carries its bases.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(RelationSkipDecisionService::class)]
class RelationSkipDecisionServiceTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Root folder mock.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder $rootFolder;

	/**
	 * Build the service over a relation mapper.
	 *
	 * @param object $mapper The EntityRelationMapper stand-in.
	 *
	 * @return RelationSkipDecisionService The service.
	 */
	private function service(object $mapper): RelationSkipDecisionService {
		$this->logger ??= $this->createMock(LoggerInterface::class);
		$this->rootFolder ??= $this->createMock(IRootFolder::class);
		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturn($mapper);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new RelationSkipDecisionService(
			$this->logger,
			$this->createMock(ContainerInterface::class),
			$locator,
			$session,
			$this->rootFolder,
			$this->createMock(ProhibitionOverrideAuthority::class),
			$this->createMock(ProhibitionOverrideCommitter::class)
		);
	}//end service()

	/**
	 * A relation stub on a file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return object The relation.
	 */
	private function relation(int $fileId): object {
		return new class ($fileId) {
			/**
			 * Constructor.
			 *
			 * @param int $fileId The file id.
			 */
			public function __construct(private int $fileId) {
			}

			/**
			 * The file id.
			 *
			 * @return int The id.
			 */
			public function getFileId(): int {
				return $this->fileId;
			}
		};
	}//end relation()

	/**
	 * A mapper stand-in answering one relation (or throwing) and recording writes.
	 *
	 * @param object|null $relation The relation, null to throw on find.
	 *
	 * @return object The mapper.
	 */
	private function mapper(?object $relation): object {
		return new class ($relation) {
			/**
			 * The decision fields written.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $written = [];

			/**
			 * Constructor.
			 *
			 * @param object|null $relation The relation.
			 */
			public function __construct(private ?object $relation) {
			}

			/**
			 * Find a relation.
			 *
			 * @param int $id The id.
			 *
			 * @return object The relation.
			 */
			public function find(int $id): object {
				if ($this->relation === null) {
					throw new Exception('no row ' . $id);
				}

				return $this->relation;
			}

			/**
			 * Record a decision.
			 *
			 * @param object $relation The relation.
			 * @param array  $fields   The fields.
			 * @param mixed  $user     The user.
			 *
			 * @return void
			 */
			public function updateDecisionMetadata(object $relation, array $fields, mixed $user): void {
				$this->written[] = $fields;
			}
		};
	}//end mapper()

	/**
	 * A missing relation and a relation without a file are both "not found", and nothing is written.
	 *
	 * @return void
	 */
	public function testMissingOrUnattributableRelationIsNotFound(): void {
		$missing = $this->mapper(null);
		$this->assertSame(
			['status' => 404, 'body' => ['error' => 'Entity relation not found']],
			$this->service($missing)->apply(relationId: 3, skip: false, bases: null, force: false)
		);

		$noFile = $this->mapper($this->relation(0));
		$this->assertSame(404, $this->service($noFile)->apply(relationId: 3, skip: false, bases: null, force: false)['status']);
		$this->assertSame([], $missing->written);
		$this->assertSame([], $noFile->written);
	}//end testMissingOrUnattributableRelationIsNotFound()

	/**
	 * A user file tree that cannot be resolved denies the decision and warns.
	 *
	 * @return void
	 */
	public function testAnUnresolvableFileTreeDenies(): void {
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->rootFolder->method('getUserFolder')->willThrowException(new Exception('no home'));
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('could not resolve the acting user file tree'), ['relationFileId' => 12, 'exception' => 'no home']);
		$mapper = $this->mapper($this->relation(12));

		$this->assertSame(404, $this->service($mapper)->apply(relationId: 3, skip: false, bases: null, force: false)['status']);
		$this->assertSame([], $mapper->written);
	}//end testAnUnresolvableFileTreeDenies()

	/**
	 * An include on a reachable relation writes the redact decision with its bases.
	 *
	 * @return void
	 */
	public function testAnIncludeWritesTheBases(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(12)->willReturn(['node']);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->rootFolder->method('getUserFolder')->with('anna')->willReturn($folder);
		$mapper = $this->mapper($this->relation(12));

		$result = $this->service($mapper)->apply(relationId: 3, skip: false, bases: ['5.1.2e'], force: false);

		$this->assertSame(['status' => 200, 'body' => ['status' => 'ok', 'skipAnonymization' => false]], $result);
		$this->assertSame(
			[['skipAnonymization' => false, 'decision' => WorkbenchEngineBridge::DECISION_REDACT, 'bases' => ['5.1.2e']]],
			$mapper->written
		);
	}//end testAnIncludeWritesTheBases()
}//end class
