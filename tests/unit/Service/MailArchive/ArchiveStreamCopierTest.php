<?php

/**
 * Unit tests for ArchiveStreamCopier
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\MailArchive
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\MailArchive;

use OCA\Filinq\Service\MailArchive\ArchiveStreamCopier;
use OCA\Filinq\Service\MailArchive\MailArchiveRefused;
use OCA\Filinq\Service\MailArchive\MailArchiveSplitter;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An archive stream is read in place when it is a local file, and copied into the workspace otherwise.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
 */
class ArchiveStreamCopierTest extends TestCase {

	/**
	 * The scratch directory of this test.
	 *
	 * @var string
	 */
	private string $dir = '';

	/**
	 * A fresh scratch directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/archive-copier-' . bin2hex(random_bytes(4));
		mkdir($this->dir);
	}//end setUp()

	/**
	 * Remove the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ((array) glob($this->dir . '/*') as $file) {
			unlink((string) $file);
		}

		rmdir($this->dir);
		parent::tearDown();
	}//end tearDown()

	/**
	 * An archive whose stream opens as the given resource.
	 *
	 * @param mixed $stream What `fopen('r')` answers.
	 *
	 * @return File
	 */
	private function archive(mixed $stream): File {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn($stream);
		return $file;
	}//end archive()

	/**
	 * A plain local file is read where it lies and its stream is closed.
	 *
	 * @return void
	 */
	public function testAPlainFileIsReadInPlace(): void {
		$path = $this->dir . '/own.mbox';
		file_put_contents($path, 'data');
		$copier = new ArchiveStreamCopier();

		$source = $copier->open($this->archive(fopen($path, 'rb')));
		$uri = $copier->plainFileUri($source);

		$this->assertSame($path, $uri);
		$this->assertFalse(is_resource($source));
	}//end testAPlainFileIsReadInPlace()

	/**
	 * A stream that is not a local file has no path and stays open.
	 *
	 * @return void
	 */
	public function testAnotherStreamHasNoPathAndStaysOpen(): void {
		$stream = fopen('php://memory', 'r+b');
		$copier = new ArchiveStreamCopier();

		$this->assertNull($copier->plainFileUri($stream));
		$this->assertTrue(is_resource($stream));
		fclose($stream);
	}//end testAnotherStreamHasNoPathAndStaysOpen()

	/**
	 * A copy lands in the given directory with the file id in its name, holds the same bytes, and the source is closed.
	 *
	 * @return void
	 */
	public function testACopyHoldsTheSameBytesInTheGivenDirectory(): void {
		$stream = fopen('php://memory', 'r+b');
		fwrite($stream, "From a@x\nSubject: One\n");
		rewind($stream);

		$copy = (new ArchiveStreamCopier())->copy($stream, 42, $this->dir);

		$this->assertStringStartsWith($this->dir . '/filinq-mail-archive-copy-42-', $copy);
		$this->assertSame("From a@x\nSubject: One\n", file_get_contents($copy));
		$this->assertFalse(is_resource($stream));
	}//end testACopyHoldsTheSameBytesInTheGivenDirectory()

	/**
	 * A copy that cannot be opened for writing is refused as unreadable.
	 *
	 * @return void
	 */
	public function testACopyIntoAMissingDirectoryIsRefused(): void {
		$stream = fopen('php://memory', 'r+b');

		$this->expectException(MailArchiveRefused::class);
		$this->expectExceptionMessage(MailArchiveSplitter::UNREADABLE);

		// The failed fopen() raises a PHP warning before the refusal; it is the expected path.
		set_error_handler(static fn (): bool => true);
		try {
			(new ArchiveStreamCopier())->copy($stream, 1, $this->dir . '/missing');
		} finally {
			restore_error_handler();
		}
	}//end testACopyIntoAMissingDirectoryIsRefused()

	/**
	 * A storage that throws on open, or answers no stream, is refused as unreadable.
	 *
	 * @return void
	 */
	public function testAnArchiveThatCannotBeOpenedIsRefused(): void {
		$throwing = $this->createMock(File::class);
		$throwing->method('fopen')->willThrowException(new RuntimeException('storage down'));
		$copier = new ArchiveStreamCopier();

		foreach ([$throwing, $this->archive(false)] as $archive) {
			try {
				$copier->open($archive);
				$this->fail('The archive should have been refused.');
			} catch (MailArchiveRefused $refusal) {
				$this->assertSame(MailArchiveSplitter::UNREADABLE, $refusal->getMessage());
			}
		}
	}//end testAnArchiveThatCannotBeOpenedIsRefused()
}//end class
