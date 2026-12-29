<?php

/**
 * Final document repository: failed reads, non-list answers and failed writes.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\DomainReference;
use OCA\Filinq\Service\EffectiveSettings;
use OCA\Filinq\Service\FinalDocumentRepository;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\StoredRecordFields;
use OCA\Filinq\Service\Support\LanguageMapText;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Locks how the repository answers when OpenRegister fails or answers oddly.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(FinalDocumentRepository::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(DomainReference::class)]
#[UsesClass(EffectiveSettings::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(StoredRecordFields::class)]
#[UsesClass(LanguageMapText::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\FinalDocumentRows::class)]
class FinalDocumentRepositoryEdgeTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * A repository over the object service double.
	 *
	 * @return FinalDocumentRepository The repository under test.
	 */
	private function repository(): FinalDocumentRepository {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$resolver      = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objects);

		return new FinalDocumentRepository(objectResolver: $resolver, logger: $this->logger);
	}//end repository()

	/**
	 * Every finder asks the register for its own schema, with its own filter.
	 *
	 * @return void
	 */
	public function testEachFinderAsksForItsSchemaAndFilter(): void {
		$repository = $this->repository();
		$calls      = [];
		$this->objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (mixed ...$arguments) use (&$calls): array {
				$first    = ($arguments[0] ?? null);
				$calls[]  = [
					'register' => (is_object($first) === true ? $first->register : $first),
					'schema' => (is_object($first) === true ? $first->schema : ($arguments[1] ?? null)),
					'filters' => (is_object($first) === true ? ($arguments[1] ?? null) : ($arguments[2] ?? null)),
				];
				return [];
			}
		);

		$repository->findForFile(fileId: 5);
		$repository->findByCreator(userId: 'pieter');
		$repository->findByDomain(domain: ['register' => 'r', 'schema' => 's', 'id' => 'x']);
		$repository->dossierIndex();

		$this->assertSame(expected: ['filinq', 'documentVersion', ['fileId' => 5]], actual: [$calls[0]['register'], $calls[0]['schema'], $calls[0]['filters']]);
		$this->assertSame(expected: ['filinq', 'documentVersion', ['createdByUser' => 'pieter']], actual: [$calls[1]['register'], $calls[1]['schema'], $calls[1]['filters']]);
		$this->assertSame(expected: ['filinq', 'documentVersion', []], actual: [$calls[2]['register'], $calls[2]['schema'], $calls[2]['filters']]);
		$this->assertSame(expected: 'filinq', actual: $calls[3]['register']);
		$this->assertNotSame(expected: 'documentVersion', actual: $calls[3]['schema']);
		$this->assertSame(expected: [], actual: $calls[3]['filters']);
	}//end testEachFinderAsksForItsSchemaAndFilter()

	/**
	 * A count instead of a list reads as no records, for every finder.
	 *
	 * @return void
	 */
	public function testANonListAnswerIsNoRecords(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willReturn(3);

		$this->assertSame(expected: [], actual: $repository->findForFile(fileId: 5));
		$this->assertSame(expected: [], actual: $repository->findByCreator(userId: 'pieter'));
		$this->assertSame(
			expected: [],
			actual: $repository->findByDomain(domain: ['register' => 'r', 'schema' => 's', 'id' => 'x'])
		);
	}//end testANonListAnswerIsNoRecords()

	/**
	 * An empty user id never reads the register.
	 *
	 * @return void
	 */
	public function testNoCreatorNoRead(): void {
		$repository = $this->repository();
		$this->objects->expects($this->never())->method('searchObjectsBySlug');

		$this->assertSame(expected: [], actual: $repository->findByCreator(userId: ''));
	}//end testNoCreatorNoRead()

	/**
	 * A failed creator read is logged and answers no records.
	 *
	 * @return void
	 */
	public function testAFailedCreatorReadIsLoggedAndEmpty(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException(message: 'down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('one person'),
			$this->callback(static fn (array $context): bool => $context['userId'] === 'pieter' && $context['error'] === 'down')
		);

		$this->assertSame(expected: [], actual: $repository->findByCreator(userId: 'pieter'));
	}//end testAFailedCreatorReadIsLoggedAndEmpty()

	/**
	 * The creator's records are normalised.
	 *
	 * @return void
	 */
	public function testCreatorRecordsAreNormalised(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willReturn([['uuid' => 'v-1', 'finalReason' => ['nl' => 'Klaar']]]);

		$records = $repository->findByCreator(userId: 'pieter');

		$this->assertSame(expected: 'v-1', actual: $records[0]['uuid']);
		$this->assertSame(expected: 'Klaar', actual: $records[0]['finalReason']);
	}//end testCreatorRecordsAreNormalised()

	/**
	 * findCurrent fails loudly when the register cannot be read.
	 *
	 * @return void
	 */
	public function testFindCurrentThrowsOnAFailedRead(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException(message: 'down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not read the finalisation record of this document.');
		$repository->findCurrent(fileId: 5);
	}//end testFindCurrentThrowsOnAFailedRead()

	/**
	 * findCurrent picks the unlabelled record, and none when all are labelled.
	 *
	 * @return void
	 */
	public function testFindCurrentPicksTheUnlabelledRecord(): void {
		$repository = $this->repository();
		$this->objects->method('searchObjectsBySlug')->willReturnOnConsecutiveCalls(
			[['uuid' => 'old', 'versionLabel' => '1.0'], ['uuid' => 'now', 'versionLabel' => '']],
			[['uuid' => 'old', 'versionLabel' => '1.0']]
		);

		$this->assertSame(expected: 'now', actual: $repository->findCurrent(fileId: 5)['uuid']);
		$this->assertNull($repository->findCurrent(fileId: 5));
	}//end testFindCurrentPicksTheUnlabelledRecord()

	/**
	 * findByUuid: empty uuid, failing read, no row, and a row.
	 *
	 * @return void
	 */
	public function testFindByUuid(): void {
		$repository = $this->repository();
		$this->objects->method('find')->willReturnCallback(
			static function (string $id): mixed {
				if ($id === 'boom') {
					throw new RuntimeException(message: 'down');
				}

				return $id === 'gone' ? null : ['uuid' => $id, 'documentName' => ['en' => 'Letter']];
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('one finalisation record'),
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'boom')
		);

		$this->assertNull($repository->findByUuid(uuid: ''));
		$this->assertNull($repository->findByUuid(uuid: 'boom'));
		$this->assertNull($repository->findByUuid(uuid: 'gone'));
		$this->assertSame(expected: ['uuid' => 'v-1', 'documentName' => 'Letter'], actual: $repository->findByUuid(uuid: 'v-1'));
	}//end testFindByUuid()

	/**
	 * A failed write is logged and rethrown with the cause chained.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedAndRethrown(): void {
		$repository = $this->repository();
		$cause      = new RuntimeException(message: 'refused');
		$this->objects->method('saveObject')->willThrowException($cause);
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('could not store'),
			$this->callback(static fn (array $context): bool => $context['fileId'] === 7)
		);

		try {
			$repository->save(record: ['fileId' => 7, 'status' => 'draft']);
			$this->fail('A failed write must throw.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'Could not store the finalisation record: refused', actual: $e->getMessage());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}
	}//end testAFailedWriteIsLoggedAndRethrown()

	/**
	 * A draft created without a uuid stops the final write.
	 *
	 * @return void
	 */
	public function testADraftWithoutUuidStopsTheFinalWrite(): void {
		$repository = $this->repository();
		$this->objects->expects($this->once())->method('saveObject')->willReturn(['status' => 'draft']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the draft has no uuid');
		$repository->save(record: ['fileId' => 7, 'status' => 'final']);
	}//end testADraftWithoutUuidStopsTheFinalWrite()

	/**
	 * A stored row without a uuid keeps the uuid it was written under.
	 *
	 * @return void
	 */
	public function testAStoredRowWithoutUuidKeepsTheWrittenUuid(): void {
		$repository = $this->repository();
		$this->objects->method('saveObject')->willReturn(['status' => 'final']);

		$stored = $repository->save(record: ['uuid' => 'ignored', 'status' => 'final'], uuid: 'v-9');

		$this->assertSame(expected: 'v-9', actual: $stored['uuid']);
		$this->assertSame(expected: 'final', actual: $stored['status']);
	}//end testAStoredRowWithoutUuidKeepsTheWrittenUuid()
}//end class
