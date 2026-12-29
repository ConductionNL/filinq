<?php

/**
 * A stored rendition is reused only while it is newer than its source and unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization-review-workbench/spec.md#requirement-review-runs-on-one-pdf-rendition-with-a-text-layer-and-the-link-records-it-req-ddarw-012
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\Review\StoredRenditionCheck;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredRenditionCheck::class)]
class StoredRenditionCheckTest extends TestCase {

	/**
	 * A file with a modification time and content.
	 *
	 * @param int    $mtime   The modification time.
	 * @param string $content The content.
	 *
	 * @return File
	 */
	private function file(int $mtime, string $content=''): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getContent')->willReturn($content);

		return $file;
	}//end file()

	/**
	 * A rendition that is not older than its source and has the stored hash is reused.
	 *
	 * @return void
	 */
	public function testAnUnchangedNewerRenditionIsReused(): void {
		$rendition = $this->file(mtime: 200, content: 'pdf');
		$stored    = ['source' => $this->file(mtime: 100), 'previous' => ['sha256' => hash('sha256', 'pdf')]];

		$this->assertSame(expected: $rendition, actual: (new StoredRenditionCheck())->reusable(file: $rendition, stored: $stored));
	}//end testAnUnchangedNewerRenditionIsReused()

	/**
	 * A rendition older than its source is made again.
	 *
	 * @return void
	 */
	public function testARenditionOlderThanItsSourceIsNotReused(): void {
		$stored = ['source' => $this->file(mtime: 300), 'previous' => ['sha256' => hash('sha256', 'pdf')]];

		$this->assertNull(actual: (new StoredRenditionCheck())->reusable(file: $this->file(mtime: 200, content: 'pdf'), stored: $stored));
	}//end testARenditionOlderThanItsSourceIsNotReused()

	/**
	 * A rendition whose content no longer has the stored hash is made again.
	 *
	 * @return void
	 */
	public function testAChangedRenditionIsNotReused(): void {
		$stored = ['source' => $this->file(mtime: 100), 'previous' => ['sha256' => hash('sha256', 'pdf')]];

		$this->assertNull(actual: (new StoredRenditionCheck())->reusable(file: $this->file(mtime: 200, content: 'edited'), stored: $stored));
	}//end testAChangedRenditionIsNotReused()

	/**
	 * Something that is not a file is never reused.
	 *
	 * @return void
	 */
	public function testAMissingFileIsNotReused(): void {
		$stored = ['source' => $this->file(mtime: 100), 'previous' => ['sha256' => 'x']];

		$this->assertNull(actual: (new StoredRenditionCheck())->reusable(file: null, stored: $stored));
	}//end testAMissingFileIsNotReused()
}//end class
