<?php

/**
 * Unit tests for RenditionFileChecks.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\Review\RenditionFileChecks;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests when a stored rendition is reused and when a conversion would overwrite a file.
 */
#[CoversClass(RenditionFileChecks::class)]
class RenditionFileChecksTest extends TestCase {

	/**
	 * A file mock with a modification time and content.
	 *
	 * @param int    $mtime   Its modification time.
	 * @param string $content Its content.
	 *
	 * @return File The mock.
	 */
	private function file(int $mtime, string $content): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getContent')->willReturn($content);
		return $file;

	}//end file()

	/**
	 * A stored rendition is reused when it is not older than the source and keeps its hash.
	 *
	 * @return void
	 */
	public function testAFreshRenditionWithTheStoredHashIsReused(): void {
		$rendition = $this->file(mtime: 200, content: 'pdf');
		$stored    = ['source' => $this->file(mtime: 100, content: 'doc'), 'previous' => ['sha256' => hash('sha256', 'pdf')]];

		$this->assertSame(expected: $rendition, actual: (new RenditionFileChecks())->reusable(file: $rendition, stored: $stored));

	}//end testAFreshRenditionWithTheStoredHashIsReused()

	/**
	 * A missing file, an older rendition or a changed hash all mean the rendition is made again.
	 *
	 * @return void
	 */
	public function testAMissingOlderOrChangedRenditionIsNotReused(): void {
		$checks = new RenditionFileChecks();
		$source = $this->file(mtime: 100, content: 'doc');
		$hash   = hash('sha256', 'pdf');
		$current = ['source' => $source, 'previous' => ['sha256' => $hash]];

		$this->assertNull(actual: $checks->reusable(file: null, stored: $current));
		$this->assertNull(actual: $checks->reusable(file: $this->file(mtime: 50, content: 'pdf'), stored: $current));
		$this->assertNull(actual: $checks->reusable(file: $this->file(mtime: 200, content: 'changed'), stored: $current));

	}//end testAMissingOlderOrChangedRenditionIsNotReused()

	/**
	 * A source file with a mime type and a parent folder.
	 *
	 * @param string $mime   The mime type.
	 * @param Folder $parent The parent folder.
	 *
	 * @return File The mock.
	 */
	private function source(string $mime, Folder $parent): File {
		$source = $this->createMock(originalClassName: File::class);
		$source->method('getMimeType')->willReturn($mime);
		$source->method('getName')->willReturn('report.docx');
		$source->method('getParent')->willReturn($parent);
		return $source;

	}//end source()

	/**
	 * A PDF or an image is never converted, so nothing can be overwritten.
	 *
	 * @return void
	 */
	public function testAPdfOrImageSourceNeverOverwrites(): void {
		$parent = $this->createMock(originalClassName: Folder::class);
		$parent->expects($this->never())->method('nodeExists');
		$checks = new RenditionFileChecks();

		$this->assertFalse(condition: $checks->wouldOverwrite(source: $this->source(mime: 'application/pdf', parent: $parent), previous: null));
		$this->assertFalse(condition: $checks->wouldOverwrite(source: $this->source(mime: 'image/png', parent: $parent), previous: null));

	}//end testAPdfOrImageSourceNeverOverwrites()

	/**
	 * Converting overwrites only a same-named PDF that is not the stored rendition.
	 *
	 * @return void
	 */
	public function testAConversionOverwritesOnlyAnotherFilesPdf(): void {
		$checks = new RenditionFileChecks();

		$empty = $this->createMock(originalClassName: Folder::class);
		$empty->method('nodeExists')->with(value: 'report.pdf')->willReturn(value: false);
		$this->assertFalse(condition: $checks->wouldOverwrite(source: $this->source(mime: 'application/msword', parent: $empty), previous: null));

		$node = $this->createMock(originalClassName: File::class);
		$node->method('getId')->willReturn(7);
		$taken = $this->createMock(originalClassName: Folder::class);
		$taken->method('nodeExists')->with(value: 'report.pdf')->willReturn(value: true);
		$taken->method('get')->with(value: 'report.pdf')->willReturn($node);

		$msword = $this->source(mime: 'application/msword', parent: $taken);
		$this->assertTrue(condition: $checks->wouldOverwrite(source: $msword, previous: ['fileId' => 9]));
		$this->assertTrue(condition: $checks->wouldOverwrite(source: $msword, previous: null));
		$this->assertFalse(condition: $checks->wouldOverwrite(source: $msword, previous: ['fileId' => 7]));

	}//end testAConversionOverwritesOnlyAnotherFilesPdf()
}//end class
