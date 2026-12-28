<?php

/**
 * Unit tests for DossierEntityCollector's folder walk and mapper failures.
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
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\BaseLabelResolver;
use OCA\Filinq\Service\DossierEntityCollector;
use OCA\Filinq\Service\DossierObjectRepository;
use OCA\Filinq\Service\DossierPlaceholderRanker;
use OCA\Filinq\Service\EntityGroupingRun;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Walks a dossier folder tree and degrades when the mapper is unavailable.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(DossierEntityCollector::class)]
#[UsesClass(DossierPlaceholderRanker::class)]
#[UsesClass(EntityGroupingRun::class)]
class DossierEntityCollectorTest extends TestCase {

	/**
	 * Build the collector over a repository answering the given mapper.
	 *
	 * @param object|null     $mapper The EntityRelationMapper stand-in.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return DossierEntityCollector The collector.
	 */
	private function collector(?object $mapper, LoggerInterface $logger): DossierEntityCollector {
		$repository = $this->createMock(DossierObjectRepository::class);
		$repository->method('entityRelationMapper')->willReturn($mapper);
		$labels = $this->createMock(BaseLabelResolver::class);
		$labels->method('resolve')->willReturn([]);
		return new DossierEntityCollector($repository, $labels, new DossierPlaceholderRanker($repository, $logger), $logger);
	}//end collector()

	/**
	 * A file node with an id and name.
	 *
	 * @param int    $id   The id.
	 * @param string $name The name.
	 *
	 * @return File The file mock.
	 */
	private function file(int $id, string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);
		return $file;
	}//end file()

	/**
	 * A folder node listing the given children.
	 *
	 * @param string            $name     The name.
	 * @param array<int, mixed> $children The listing.
	 *
	 * @return Folder The folder mock.
	 */
	private function folder(string $name, array $children): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getDirectoryListing')->willReturn($children);
		return $folder;
	}//end folder()

	/**
	 * The walk recurses into subfolders, skips output folders, non-file nodes
	 * and files without anonymised entities.
	 *
	 * @return void
	 */
	public function testWalkRecursesAndSkipsOutputFoldersAndEmptyFiles(): void {
		$mapper = new class {
			/**
			 * The file ids asked for.
			 *
			 * @var array<int, int>
			 */
			public array $asked = [];

			/**
			 * Rows only for file 10 and 30.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array<int, array<string, mixed>> Rows.
			 */
			public function findAnonymisedEntitiesWithBasesForFile(int $fileId): array {
				$this->asked[] = $fileId;
				if ($fileId === 20) {
					return [];
				}

				return [['entity_id' => 1, 'entity_type' => 'PERSON', 'entity_value' => 'Jan', 'anonymized_value' => '[PERSOON: 1]', 'bases' => []]];
			}
		};
		$collector = $this->collector($mapper, $this->createMock(LoggerInterface::class));

		$root = $this->folder(
			'dossier',
			[
				$this->file(10, 'a.pdf'),
				$this->file(20, 'empty.pdf'),
				$this->folder('anonymised', [$this->file(99, 'out.pdf')]),
				$this->folder('Redacted', [$this->file(30, 'case-sensitive.pdf')]),
				$this->createMock(Node::class),
			]
		);

		$rows = $collector->walkDossierFiles($root);

		$this->assertSame([10, 30], array_column($rows, 'fileId'));
		$this->assertSame(['a.pdf', 'case-sensitive.pdf'], array_column($rows, 'filename'));
		$this->assertSame('[PERSOON: 1]', $rows[0]['entities'][0]['placeholder']);
		$this->assertSame([10, 20, 30], $mapper->asked);
	}//end testWalkRecursesAndSkipsOutputFoldersAndEmptyFiles()

	/**
	 * Without a mapper the result is empty and a warning is logged.
	 *
	 * @return void
	 */
	public function testMissingMapperYieldsEmptyAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('EntityRelationMapper unavailable'), ['fileId' => 5]);

		$this->assertSame([], $this->collector(null, $logger)->loadAnonymisedEntitiesForFile(5));
	}//end testMissingMapperYieldsEmptyAndWarns()

	/**
	 * A failing mapper query yields an empty set and logs an error.
	 *
	 * @return void
	 */
	public function testFailingMapperYieldsEmptyAndLogsError(): void {
		$mapper = new class {
			/**
			 * Always fails.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array<int, mixed> Never.
			 */
			public function findAnonymisedEntitiesWithBasesForFile(int $fileId): array {
				throw new RuntimeException('db down');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with($this->stringContains('failed'), ['fileId' => 6, 'error' => 'db down']);

		$this->assertSame([], $this->collector($mapper, $logger)->loadAnonymisedEntitiesForFile(6));
	}//end testFailingMapperYieldsEmptyAndLogsError()
}//end class
