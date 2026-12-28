<?php

/**
 * Unit tests for PrintJobRepository
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\PrintJobRepository;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for PrintJobRepository: the edges of save, find and findForUser.
 */
#[CoversClass(PrintJobRepository::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class PrintJobRepositoryTest extends TestCase {

	/** @var ObjectService&MockObject */
	private ObjectService&MockObject $objects;

	/**
	 * The repository over a mocked ObjectService.
	 *
	 * @return PrintJobRepository
	 */
	private function repository(): PrintJobRepository {
		$this->objects = $this->createMock(ObjectService::class);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objects);
		return new PrintJobRepository($resolver);

	}//end repository()

	/**
	 * An empty uuid creates; a store that answers without a uuid keeps the one asked for.
	 *
	 * @return void
	 */
	public function testSaveTreatsAnEmptyUuidAsNewAndKeepsTheAskedUuid(): void {
		$repository = $this->repository();
		$uuids = [];
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$uuids): array {
				$uuids[] = $options->uuid;
				return ['status' => 'queued'];
			}
		);

		$created = $repository->save(['status' => 'queued', 'uuid' => 'ignored'], '');
		$updated = $repository->save(['status' => 'queued'], 'job-1');

		$this->assertSame([null, 'job-1'], $uuids);
		$this->assertSame('', ($created['uuid'] ?? ''));
		$this->assertSame('job-1', $updated['uuid']);

	}//end testSaveTreatsAnEmptyUuidAsNewAndKeepsTheAskedUuid()

	/**
	 * A uuid the store answers with is kept, even when another was asked for.
	 *
	 * @return void
	 */
	public function testTheUuidTheStoreAnswersWithWins(): void {
		$repository = $this->repository();
		$this->objects->method('saveObject')->willReturn(['status' => 'queued', 'uuid' => 'stored-1']);

		$this->assertSame('stored-1', $repository->save(['status' => 'queued'], 'asked-1')['uuid']);

	}//end testTheUuidTheStoreAnswersWithWins()

	/**
	 * A failing write is reported with its cause.
	 *
	 * @return void
	 */
	public function testSaveFailureIsWrapped(): void {
		$repository = $this->repository();
		$this->objects->method('saveObject')->willThrowException(new \Exception('db down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not store the print job: db down');
		$repository->save(['status' => 'queued']);

	}//end testSaveFailureIsWrapped()

	/**
	 * The cause of a failing write stays attached to the error raised.
	 *
	 * @return void
	 */
	public function testSaveFailureKeepsItsCause(): void {
		$repository = $this->repository();
		$cause = new \Exception('db down');
		$this->objects->method('saveObject')->willThrowException($cause);

		try {
			$repository->save(['status' => 'queued']);
			$this->fail('The failed write was not raised.');
		} catch (RuntimeException $e) {
			$this->assertSame($cause, $e->getPrevious());
		}

	}//end testSaveFailureKeepsItsCause()

	/**
	 * A print job is written without an owner of its own, past the schema's cascade.
	 *
	 * @return void
	 */
	public function testSaveWritesTheJobUnowned(): void {
		$repository = $this->repository();
		$actor = null;
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$actor): array {
				$actor = $options->actor;
				return ['status' => 'queued'];
			}
		);

		$repository->save(['status' => 'queued']);

		$this->assertTrue($actor->unowned);

	}//end testSaveWritesTheJobUnowned()

	/**
	 * An empty uuid and a missing record find nothing.
	 *
	 * @return void
	 */
	public function testFindReturnsNullForEmptyUuidAndMissingRecord(): void {
		$repository = $this->repository();
		$this->objects->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull($repository->find(''));
		$this->assertNull($repository->find('job-9'));

	}//end testFindReturnsNullForEmptyUuidAndMissingRecord()

	/**
	 * A null read finds nothing; a found record is returned.
	 *
	 * @return void
	 */
	public function testFindReturnsNullForNullAndTheRowOtherwise(): void {
		$repository = $this->repository();
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, ['uuid' => 'job-1', 'status' => 'done']);

		$this->assertNull($repository->find('job-0'));
		$this->assertSame('done', $repository->find('job-1')['status']);

	}//end testFindReturnsNullForNullAndTheRowOtherwise()

	/**
	 * A failing read is a read failure, not "nothing found".
	 *
	 * @return void
	 */
	public function testFindFailureIsWrapped(): void {
		$repository = $this->repository();
		$this->objects->method('find')->willThrowException(new \Exception('timeout'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The print job could not be read: timeout');
		$repository->find('job-1');

	}//end testFindFailureIsWrapped()

	/**
	 * No user has no jobs, and nothing is searched.
	 *
	 * @return void
	 */
	public function testFindForUserWithoutUserIsEmpty(): void {
		$repository = $this->repository();
		$this->objects->expects($this->never())->method('searchObjectsBySlug');

		$this->assertSame([], $repository->findForUser(''));

	}//end testFindForUserWithoutUserIsEmpty()

	/**
	 * Only the user's own jobs are listed, newest first.
	 *
	 * @return void
	 */
	public function testFindForUserListsOwnJobsNewestFirst(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[
				['uuid' => 'a', 'requestedBy' => 'alice', 'requestedAt' => '2026-01-01'],
				['uuid' => 'b', 'requestedBy' => 'bob', 'requestedAt' => '2026-03-01'],
				['uuid' => 'c', 'requestedBy' => 'alice', 'requestedAt' => '2026-02-01'],
			]
		);

		$jobs = $repository->findForUser('alice');

		$this->assertSame(['c', 'a'], array_column($jobs, 'uuid'));

	}//end testFindForUserListsOwnJobsNewestFirst()

	/**
	 * A failing search is a read failure.
	 *
	 * @return void
	 */
	public function testFindForUserFailureIsWrapped(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willThrowException(new \Exception('index gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The print jobs could not be read: index gone');
		$repository->findForUser('alice');

	}//end testFindForUserFailureIsWrapped()
}//end class
