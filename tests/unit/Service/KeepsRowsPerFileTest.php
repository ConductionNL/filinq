<?php

/**
 * Tests for the KeepsRowsPerFile trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\IntakeRepository;
use OCA\Filinq\Service\KeepsRowsPerFile;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A per-file repository reads only its file's rows and saves a row over the existing one.
 */
class KeepsRowsPerFileTest extends TestCase {

	/**
	 * Only rows of the asked file come back, searched by slug under the intake register.
	 *
	 * @return void
	 */
	public function testOnlyTheFilesRowsComeBack(): void {
		$resolver = new KeepsRowsPerFileResolver(rows: [['fileId' => 7, 'a' => 1], ['fileId' => 8], ['fileId' => '7', 'a' => 2]]);

		$rows = (new KeepsRowsPerFileHost(objectResolver: $resolver))->rows(schema: 'ocrResult', fileId: 7, failure: 'x: ');

		$this->assertSame(expected: [['fileId' => 7, 'a' => 1], ['fileId' => '7', 'a' => 2]], actual: $rows);
		$this->assertSame(expected: [IntakeRepository::REGISTER, 'ocrResult', ['fileId' => 7]], actual: $resolver->searched);
	}//end testOnlyTheFilesRowsComeBack()

	/**
	 * A failed search is refused under the caller's failure prefix, keeping the cause.
	 *
	 * @return void
	 */
	public function testAFailedSearchIsRefusedWithThePrefix(): void {
		$resolver = new KeepsRowsPerFileResolver(fail: true);

		try {
			(new KeepsRowsPerFileHost(objectResolver: $resolver))->rows(schema: 'ocrResult', fileId: 7, failure: 'Could not read: ');
			$this->fail(message: 'Expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'Could not read: store down', actual: $e->getMessage());
			$this->assertSame(expected: 'store down', actual: $e->getPrevious()?->getMessage());
		}
	}//end testAFailedSearchIsRefusedWithThePrefix()

	/**
	 * A row saves over the existing row's uuid, never its own, and comes back as stored.
	 *
	 * @return void
	 */
	public function testARowSavesOverTheExistingOne(): void {
		$resolver = new KeepsRowsPerFileResolver();
		$host     = new KeepsRowsPerFileHost(objectResolver: $resolver);

		$stored = $host->save(schema: 'ocrResult', row: ['uuid' => 'forged', 'fileId' => 7], existing: ['uuid' => 'u-1'], failure: 'x: ');

		$this->assertSame(expected: ['fileId' => 7, 'stored' => true], actual: $stored);
		$this->assertSame(expected: ['fileId' => 7], actual: $resolver->saved['object']);
		$this->assertSame(expected: 'u-1', actual: $resolver->saved['options']->uuid);
		$this->assertSame(expected: 'ocrResult', actual: $resolver->saved['options']->target->schema);

		$host->save(schema: 'ocrResult', row: ['fileId' => 8], existing: null, failure: 'x: ');
		$this->assertNull($resolver->saved['options']->uuid);
		$host->save(schema: 'ocrResult', row: ['fileId' => 9], existing: ['uuid' => ''], failure: 'x: ');
		$this->assertNull($resolver->saved['options']->uuid);
	}//end testARowSavesOverTheExistingOne()

	/**
	 * A failed save is refused under the caller's failure prefix.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsRefusedWithThePrefix(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not save: store down');

		(new KeepsRowsPerFileHost(objectResolver: new KeepsRowsPerFileResolver(fail: true)))->save(schema: 's', row: [], existing: null, failure: 'Could not save: ');
	}//end testAFailedSaveIsRefusedWithThePrefix()
}//end class

/**
 * A host for the trait: the resolver it reads and the stored-fields view it calls.
 */
class KeepsRowsPerFileHost {
	use KeepsRowsPerFile;

	/**
	 * Hold the resolver.
	 *
	 * @param object $objectResolver Answers slugSearch() and resolve().
	 */
	public function __construct(private object $objectResolver) {
	}

	/**
	 * The rows of a file.
	 *
	 * @param string $schema  The schema.
	 * @param int    $fileId  The file.
	 * @param string $failure The failure prefix.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rows(string $schema, int $fileId, string $failure): array {
		return $this->rowsForFile(schema: $schema, fileId: $fileId, failure: $failure);
	}

	/**
	 * Save a row.
	 *
	 * @param string                    $schema   The schema.
	 * @param array<string, mixed>      $row      The row.
	 * @param array<string, mixed>|null $existing The existing row.
	 * @param string                    $failure  The failure prefix.
	 *
	 * @return array<string, mixed>
	 */
	public function save(string $schema, array $row, ?array $existing, string $failure): array {
		return $this->saveRowForFile(schema: $schema, row: $row, existing: $existing, failure: $failure);
	}

	/**
	 * A stored row's fields.
	 *
	 * @param mixed $row The stored row.
	 *
	 * @return array<string, mixed>
	 */
	private function storedFields(mixed $row): array {
		return (array) $row;
	}
}//end class

/**
 * A resolver that records the slug search and the save, or fails both.
 */
class KeepsRowsPerFileResolver {

	/**
	 * The last search's register, schema and filters.
	 *
	 * @var array<int, mixed>
	 */
	public array $searched = [];

	/**
	 * The last save's object and options.
	 *
	 * @var array<string, mixed>
	 */
	public array $saved = [];

	/**
	 * Hold what to answer.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows a search answers.
	 * @param bool                             $fail Whether every call fails.
	 */
	public function __construct(private array $rows=[], private bool $fail=false) {
	}

	/**
	 * The slug search: this resolver itself.
	 *
	 * @return self
	 */
	public function slugSearch(): self {
		return $this;
	}

	/**
	 * The object service: this resolver itself.
	 *
	 * @return self
	 */
	public function resolve(): self {
		return $this;
	}

	/**
	 * Search by slug.
	 *
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $filters  The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function search(string $register, string $schema, array $filters): array {
		if ($this->fail === true) {
			throw new RuntimeException(message: 'store down');
		}

		$this->searched = [$register, $schema, $filters];
		return $this->rows;
	}

	/**
	 * Save an object.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param ObjectSaveOptions    $options The options.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options): array {
		if ($this->fail === true) {
			throw new RuntimeException(message: 'store down');
		}

		$this->saved = ['object' => $object, 'options' => $options];
		return $object + ['stored' => true];
	}
}//end class
