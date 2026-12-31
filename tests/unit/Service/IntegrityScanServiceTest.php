<?php

/**
 * Unit tests for IntegrityScanService: missing, changed and orphaned files
 * across the collection, a clean run, and a scan that writes nothing else.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-1-the-scan-service-finds-the-three-kinds
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\FinalDocumentService;
use OCA\Filinq\Service\IntegrityScanService;
use OCA\Filinq\Service\ReadsStoredObjectRows;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(IntegrityScanService::class)]
#[UsesTrait(ReadsStoredObjectRows::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class IntegrityScanServiceTest extends TestCase {

	/** @var array<int, array<string, mixed>> */
	private array $saved = [];

	/** @var FinalDocumentService&MockObject */
	private FinalDocumentService&MockObject $final;

	/**
	 * A scan over these rows per schema, with these file ids on storage.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows     Rows by schema.
	 * @param array<int, int>                                 $existing The file ids that resolve.
	 * @param array<int, int>                                 $changed  The final files whose checksum no longer matches.
	 *
	 * @return IntegrityScanService
	 */
	private function scan(array $rows, array $existing, array $changed = []): IntegrityScanService {
		$objects = $this->getMockBuilder(ObjectService::class)->disableOriginalConstructor()
			->onlyMethods(['searchObjectsBySlug', 'saveObject'])->getMock();
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static fn (string $registerSlug, string $schemaSlug): array => ($rows[$schemaSlug] ?? [])
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac = true) {
				$this->saved[] = ['register' => $options->target->register, 'schema' => $options->target->schema, 'rbac' => $_rbac, 'object' => $object];
				return $object;
			}
		);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			fn (int $id) => (in_array($id, $existing, true) === true ? $this->fileWithId(id: $id) : null)
		);

		$this->final = $this->createMock(FinalDocumentService::class);
		$this->final->method('isFinal')->willReturnCallback(static fn (array $record): bool => ($record['status'] ?? '') === 'final');
		// The scan reads storage itself: the session-bound verifyChecksum()
		// finds nothing without a user, as in the nightly job and occ.
		$this->final->expects($this->never())->method('verifyChecksum');
		$this->final->method('checksumOf')->willReturnCallback(
			static fn (File $file): string => (in_array($file->getId(), $changed, true) === true ? 'altered' : 'sum-' . $file->getId())
		);

		return new IntegrityScanService($resolver, $root, $this->final, $this->createMock(LoggerInterface::class));
	}

	/**
	 * A file on storage with this id.
	 *
	 * @param int $id The file id.
	 *
	 * @return File&MockObject
	 */
	private function fileWithId(int $id): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		return $file;
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-a-file-of-a-final-document-was-changed-on-storage
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-a-dossier-member-was-deleted
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-an-anonymised-copy-lost-its-source
	 */
	public function testEachKindIsFoundAndNamesItsRecord(): void {
		$run = $this->scan(
			[
				'dossier' => [['uuid' => 'd-1', 'name' => 'Lindelaan 12', 'documents' => ['11', '12', '']]],
				'documentVersion' => [
					['uuid' => 'v-1', 'status' => 'final', 'fileId' => 21, 'fileChecksum' => 'sum-21', 'documentName' => 'besluit.pdf'],
					['uuid' => 'v-2', 'status' => 'draft', 'fileId' => 99],
				],
				'anonymizationLink' => [
					['uuid' => 'a-1', 'sourceFileId' => 31, 'anonymizedFileId' => 32, 'anonymizedFileName' => 'brief (geanonimiseerd).pdf'],
					['uuid' => 'a-2', 'sourceFileId' => 41, 'anonymizedFileId' => 42],
				],
			],
			existing: [11, 21, 32, 41],
			changed: [21]
		)->run('command');

		$this->assertSame(
			[
				['kind' => 'missing', 'schema' => 'dossier', 'record' => 'd-1', 'name' => 'Lindelaan 12', 'fileId' => 12],
				['kind' => 'changed', 'schema' => 'documentVersion', 'record' => 'v-1', 'name' => 'besluit.pdf', 'fileId' => 21],
				['kind' => 'orphaned', 'schema' => 'anonymizationLink', 'record' => 'a-1', 'name' => 'brief (geanonimiseerd).pdf', 'fileId' => 32],
				['kind' => 'missing', 'schema' => 'anonymizationLink', 'record' => 'a-2', 'name' => '', 'fileId' => 42],
			],
			$run['findings']
		);
		$this->assertSame([2, 1, 1, 4], [$run['missing'], $run['changed'], $run['orphaned'], $run['checked']], 'a draft version is not checked');
		$this->assertSame('command', $run['trigger']);
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-a-clean-collection
	 */
	public function testACleanCollectionIsStoredWithZeroCounts(): void {
		$run = $this->scan(
			['dossier' => [['uuid' => 'd-1', 'documents' => [11]]], 'documentVersion' => [['uuid' => 'v-1', 'status' => 'final', 'fileId' => 21, 'fileChecksum' => 'sum-21']]],
			existing: [11, 21]
		)->run('nightly');

		$this->assertSame([0, 0, 0, 2, []], [$run['missing'], $run['changed'], $run['orphaned'], $run['checked'], $run['findings']]);
		$this->assertCount(1, $this->saved);
		$this->assertSame(['filinq', 'integrityScan', false], [$this->saved[0]['register'], $this->saved[0]['schema'], $this->saved[0]['rbac']]);
		$this->assertSame($run, $this->saved[0]['object']);
		$this->assertNotSame('', $run['startedAt']);
	}

	public function testLastAnswersTheMostRecentRunAndWritesNothing(): void {
		$last = $this->scan(
			[
				'integrityScan' => [
					['uuid' => 'r-1', 'startedAt' => '2026-11-10T02:00:00+00:00', 'missing' => 0],
					['uuid' => 'r-3', 'startedAt' => '2026-11-12T09:15:00+00:00', 'missing' => 0, 'changed' => 1],
					['uuid' => 'r-2', 'startedAt' => '2026-11-11T02:00:00+00:00', 'missing' => 2],
				],
			],
			existing: []
		)->last();

		$this->assertSame('r-3', $last['uuid'] ?? null);
		$this->assertSame(1, $last['changed']);
		$this->assertSame([], $this->saved);
	}

	public function testLastIsNullBeforeTheFirstRun(): void {
		$this->assertNull($this->scan([], existing: [])->last());
	}

	public function testTheScanWritesNothingButItsRun(): void {
		$this->scan(
			['documentVersion' => [['uuid' => 'v-1', 'status' => 'final', 'fileId' => 21]], 'anonymizationLink' => [['uuid' => 'a-1', 'sourceFileId' => 1, 'anonymizedFileId' => 2]]],
			existing: [21, 2],
			changed: [21]
		)->run('admin');

		$this->assertSame(['integrityScan'], array_column($this->saved, 'schema'));
	}

	public function testAChecksumThatCannotBeComparedCountsAsChanged(): void {
		$objects = $this->getMockBuilder(ObjectService::class)->disableOriginalConstructor()
			->onlyMethods(['searchObjectsBySlug', 'saveObject'])->getMock();
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static fn (string $registerSlug, string $schemaSlug): array => ($schemaSlug === 'documentVersion' ? [['uuid' => 'v-1', 'status' => 'final', 'fileId' => 21]] : [])
		);
		$objects->method('saveObject')->willReturnArgument(0);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn($this->createMock(File::class));
		$broken = $this->createMock(FinalDocumentService::class);
		$broken->method('isFinal')->willReturn(true);
		$broken->method('checksumOf')->willThrowException(new RuntimeException('storage offline'));

		$run = (new IntegrityScanService($resolver, $root, $broken, $this->createMock(LoggerInterface::class)))->run('nightly');

		$this->assertSame(1, $run['changed']);
	}

	public function testAnEarlierVersionIsNotComparedWithTheFileItsSuccessorNowHolds(): void {
		$run = $this->scan(
			[
				'documentVersion' => [
					['uuid' => 'v-1', 'status' => 'final', 'fileId' => 21, 'fileChecksum' => 'sum-old', 'versionLabel' => '1.0'],
					['uuid' => 'v-2', 'status' => 'final', 'fileId' => 21, 'fileChecksum' => 'sum-21'],
				],
			],
			existing: [21]
		)->run('nightly');

		$this->assertSame([0, 0, 2], [$run['missing'], $run['changed'], $run['checked']]);
	}

	public function testAFinalRecordWithoutAChecksumCannotBeVouchedFor(): void {
		$run = $this->scan(
			['documentVersion' => [['uuid' => 'v-1', 'status' => 'final', 'fileId' => 21]]],
			existing: [21]
		)->run('nightly');

		$this->assertSame([['kind' => 'changed', 'schema' => 'documentVersion', 'record' => 'v-1', 'name' => '', 'fileId' => 21]], $run['findings']);
	}
	/**
	 * The scan's own failure paths: a schema that cannot be read is skipped and
	 * logged, a final document whose file is gone, a folder or unreadable is
	 * reported, a file id that throws on lookup is missing, and a search that
	 * answers a count instead of rows gives no last run.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasAndFilesAreReportedNotFatal(): void {
		$objects = $this->getMockBuilder(ObjectService::class)->disableOriginalConstructor()
			->onlyMethods(['searchObjectsBySlug', 'saveObject'])->getMock();
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (string $registerSlug, string $schemaSlug): array|int {
				return match ($schemaSlug) {
					'dossier' => throw new RuntimeException('dossier schema missing'),
					'documentVersion' => [
						['uuid' => 'v-gone', 'status' => 'final', 'fileId' => 50, 'fileChecksum' => 'x'],
						['uuid' => 'v-folder', 'status' => 'final', 'fileId' => 60, 'fileChecksum' => 'x'],
						['uuid' => 'v-unreadable', 'status' => 'final', 'fileId' => 70, 'fileChecksum' => 'x'],
						['uuid' => 'v-none', 'status' => 'final', 'fileId' => 0],
					],
					'anonymizationLink' => [['uuid' => 'a-1', 'sourceFileId' => 70, 'anonymizedFileId' => 80]],
					default => 3,
				};
			}
		);
		$objects->method('saveObject')->willReturnArgument(0);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			function (int $id) {
				return match ($id) {
					60 => $this->createMock(\OCP\Files\Folder::class),
					70 => $this->fileWithId(id: 70),
					80 => throw new RuntimeException('storage offline'),
					default => null,
				};
			}
		);
		$final = $this->createMock(FinalDocumentService::class);
		$final->method('isFinal')->willReturn(true);
		$final->method('checksumOf')->willThrowException(new RuntimeException('read error'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			function (string $message, array $context): void {
				$this->assertContains(
					[$message, $context],
					[
						['[IntegrityScan] a schema could not be read', ['schema' => 'dossier', 'error' => 'dossier schema missing']],
						['[IntegrityScan] the checksum could not be compared', ['fileId' => 70, 'error' => 'read error']],
					]
				);
			}
		);

		$service = new IntegrityScanService($resolver, $root, $final, $logger);
		$run     = $service->run('nightly');

		$this->assertSame(
			[
				['missing', 'v-gone', 50],
				['changed', 'v-folder', 60],
				['changed', 'v-unreadable', 70],
				['missing', 'v-none', 0],
				['missing', 'a-1', 80],
			],
			array_map(static fn (array $f): array => [$f['kind'], $f['record'], $f['fileId']], $run['findings'])
		);
		$this->assertSame(5, $run['checked']);
		$this->assertNull($service->last());

	}//end testUnreadableSchemasAndFilesAreReportedNotFatal()
}
