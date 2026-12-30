<?php

/**
 * Synchronous bulk generation output mode tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\GeneratedDocumentLogger;
use OCA\Filinq\Service\SyncBulkGeneration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a successful bulk item carries depends on the output mode the document
 * service reports: the bytes for `return`, the stored file for `files`, both for `both`.
 */
#[CoversClass(SyncBulkGeneration::class)]
class SyncBulkGenerationOutputModesTest extends TestCase {

	/**
	 * The one item a run over object 5 returns, when generation answers with this output.
	 *
	 * @param array<string, mixed> $output The output block of the generation result.
	 *
	 * @return array<string, mixed>
	 */
	private function itemFor(array $output): array {
		$documents = $this->createMock(originalClassName: DocumentService::class);
		$documents->method('generateDocument')->willReturn(
			value: ['warnings' => [], 'content' => 'BYTES', 'output' => $output]
		);
		$logger = $this->createMock(originalClassName: GeneratedDocumentLogger::class);
		$logger->expects($this->never())->method('logFailure');

		$run = new SyncBulkGeneration(documents: $documents, documentLogger: $logger);
		$out = $run->run(templateId: 't', objectIds: [5], options: []);

		$this->assertSame(expected: 1, actual: $out['completed']);
		$this->assertSame(expected: 0, actual: $out['errors']);

		return $out['results'][0];
	}

	/**
	 * A stored file's own fields.
	 *
	 * @return array<string, mixed>
	 */
	private function storedFile(): array {
		return ['fileId' => 42, 'path' => '/admin/files/out.pdf', 'name' => 'out.pdf', 'size' => 1024];
	}

	/**
	 * The `files` mode carries the stored file and not the bytes; other output keys are dropped.
	 *
	 * @return void
	 */
	public function testFilesModeCarriesTheStoredFileOnly(): void {
		$item = $this->itemFor(output: ['mode' => 'files', 'folder' => '/admin/files'] + $this->storedFile());

		$this->assertSame(
			expected: ['objectId' => 5, 'status' => 'success', 'warnings' => []] + $this->storedFile(),
			actual: $item
		);
	}

	/**
	 * The `both` mode carries the bytes and the stored file.
	 *
	 * @return void
	 */
	public function testBothModeCarriesBytesAndStoredFile(): void {
		$item = $this->itemFor(output: ['mode' => 'both'] + $this->storedFile());

		$this->assertSame(
			expected: ['objectId' => 5, 'status' => 'success', 'warnings' => [], 'content' => 'BYTES'] + $this->storedFile(),
			actual: $item
		);
	}

	/**
	 * Without a mode the item is treated as `return`: the bytes and no file fields.
	 *
	 * @return void
	 */
	public function testAMissingModeReturnsTheBytes(): void {
		$item = $this->itemFor(output: $this->storedFile());

		$this->assertSame(
			expected: ['objectId' => 5, 'status' => 'success', 'warnings' => [], 'content' => 'BYTES'],
			actual: $item
		);
	}

	/**
	 * A `files` result that lacks some file fields carries only the ones it has.
	 *
	 * @return void
	 */
	public function testFilesModeCarriesOnlyTheFieldsPresent(): void {
		$item = $this->itemFor(output: ['mode' => 'files', 'fileId' => 42]);

		$this->assertSame(
			expected: ['objectId' => 5, 'status' => 'success', 'warnings' => [], 'fileId' => 42],
			actual: $item
		);
	}

	/**
	 * An empty run reports zero of everything.
	 *
	 * @return void
	 */
	public function testAnEmptyRunCountsNothing(): void {
		$documents = $this->createMock(originalClassName: DocumentService::class);
		$documents->expects($this->never())->method('generateDocument');
		$run = new SyncBulkGeneration(
			documents: $documents,
			documentLogger: $this->createMock(originalClassName: GeneratedDocumentLogger::class)
		);

		$this->assertSame(
			expected: ['results' => [], 'total' => 0, 'completed' => 0, 'errors' => 0],
			actual: $run->run(templateId: 't', objectIds: [], options: [])
		);
	}
}
