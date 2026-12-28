<?php

/**
 * The case archive writer's edges: a failed lookup on delete, a refused
 * temporary file, archive and store failures, the folder walk, file names
 * inside and outside the zip, and files that cannot be streamed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\CaseArchiveService;
use OCA\Filinq\Service\CaseArchiveWriter;
use OCA\Filinq\Service\ReadableFileResolver;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\ITempManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Tests for CaseArchiveWriter.
 */
#[CoversClass(CaseArchiveWriter::class)]
class CaseArchiveWriterTest extends TestCase {

	/**
	 * The readable files: id => [name, content|null]; null content means fopen returns false.
	 *
	 * @var array<int, array{0: string, 1: string|null|\Throwable}>
	 */
	private array $readable = [];

	/**
	 * The bytes of the stored archive, once written.
	 *
	 * @var string|null
	 */
	private ?string $stored = null;

	/**
	 * The name the archive was stored under.
	 *
	 * @var string|null
	 */
	private ?string $storedName = null;

	/**
	 * Temporary paths handed out, removed after each test.
	 *
	 * @var array<int, string>
	 */
	private array $temps = [];

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up a fresh logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->temps as $path) {
			if (is_file($path) === true) {
				@unlink($path);
			}
		}

	}//end tearDown()

	/**
	 * A temp manager handing out real temporary paths.
	 *
	 * @return ITempManager&MockObject
	 */
	private function temp(): ITempManager {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturnCallback(
			function (string $postFix = ''): string {
				$path          = (string) tempnam(sys_get_temp_dir(), 'fqcaw') . $postFix;
				$this->temps[] = $path;
				return $path;
			}
		);

		return $temp;

	}//end temp()

	/**
	 * The resolver over $this->readable.
	 *
	 * @return ReadableFileResolver&MockObject
	 */
	private function files(): ReadableFileResolver {
		$files = $this->createMock(ReadableFileResolver::class);
		$files->method('node')->willReturnCallback(
			function (int $fileId): ?File {
				if (isset($this->readable[$fileId]) === false) {
					return null;
				}

				[$name, $content] = $this->readable[$fileId];
				$file = $this->createMock(File::class);
				$file->method('getName')->willReturn($name);
				if ($content instanceof \Throwable) {
					$file->method('fopen')->willThrowException($content);
				} else {
					$file->method('fopen')->willReturnCallback(
						static function () use ($content) {
							if ($content === null) {
								return false;
							}

							$stream = fopen('php://memory', 'w+b');
							fwrite($stream, $content);
							rewind($stream);
							return $stream;
						}
					);
				}

				return $file;
			}
		);

		return $files;

	}//end files()

	/**
	 * A target folder that stores the archive in $this->stored.
	 *
	 * @param bool $refuse Whether newFile throws.
	 *
	 * @return Folder&MockObject
	 */
	private function target(bool $refuse=false): Folder {
		$target = $this->createMock(Folder::class);
		$target->method('getNonExistingName')->willReturnArgument(0);
		if ($refuse === true) {
			$target->method('newFile')->willThrowException(new RuntimeException('quota'));
			return $target;
		}

		$target->method('newFile')->willReturnCallback(
			function (string $name): File {
				$this->storedName = $name;
				$file = $this->createMock(File::class);
				$file->method('getPath')->willReturn('/clara/files/out/' . $name);
				$file->method('putContent')->willReturnCallback(
					function ($data): void {
						$this->stored = stream_get_contents($data);
					}
				);
				return $file;
			}
		);

		return $target;

	}//end target()

	/**
	 * A writer whose user folder is the given folder.
	 *
	 * @param Folder            $userFolder The user's Files root.
	 * @param ITempManager|null $temp       The temp manager, or the default.
	 *
	 * @return CaseArchiveWriter
	 */
	private function writer(Folder $userFolder, ?ITempManager $temp=null): CaseArchiveWriter {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($userFolder);

		return new CaseArchiveWriter(
			rootFolder: $root,
			tempManager: ($temp ?? $this->temp()),
			logger: $this->logger,
			files: $this->files()
		);

	}//end writer()

	/**
	 * The stored archive's entries, name => content.
	 *
	 * @return array<string, string>
	 */
	private function storedEntries(): array {
		$this->assertNotNull($this->stored);
		$path          = (string) tempnam(sys_get_temp_dir(), 'fqcawr');
		$this->temps[] = $path;
		file_put_contents($path, $this->stored);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$entries = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name           = (string) $zip->getNameIndex($i);
			$entries[$name] = (string) $zip->getFromIndex($i);
		}

		$zip->close();

		return $entries;

	}//end storedEntries()

	/**
	 * A lookup failure on delete is logged and answers false.
	 *
	 * @return void
	 */
	public function testDiscardByIdLogsALookupFailure(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('no such user'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[CaseArchiveWriter] could not look up an archive to delete',
			$this->callback(static fn (array $c): bool => $c['fileId'] === 7 && $c['error'] === 'no such user')
		);

		$writer = new CaseArchiveWriter($root, $this->temp(), $this->logger, $this->files());

		$this->assertFalse($writer->discardById('clara', 7));

	}//end testDiscardByIdLogsALookupFailure()

	/**
	 * A file found by id is deleted; a failing delete is logged, not thrown.
	 *
	 * @return void
	 */
	public function testDiscardByIdDeletesAndDiscardLogsAFailure(): void {
		$file = $this->createMock(File::class);
		$file->expects($this->once())->method('delete')->willThrowException(new RuntimeException('locked'));
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(5)->willReturn([$this->createMock(Folder::class), $file]);
		$this->logger->expects($this->once())->method('error')->with(
			'[CaseArchiveWriter] could not remove an unrecorded archive',
			$this->callback(static fn (array $c): bool => $c['error'] === 'locked')
		);

		$this->assertTrue($this->writer($folder)->discardById('clara', 5));

	}//end testDiscardByIdDeletesAndDiscardLogsAFailure()

	/**
	 * No temporary file means no archive.
	 *
	 * @return void
	 */
	public function testRefusedTemporaryFileIsA500(): void {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturn(false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not create a temporary file');
		$this->writer($this->createMock(Folder::class), $temp)->write('clara', ['schema' => 'case', 'id' => '1'], ['included' => []], 10);

	}//end testRefusedTemporaryFileIsA500()

	/**
	 * A temporary path that cannot be opened as a zip (a directory) is a 500.
	 *
	 * @return void
	 */
	public function testUnopenableArchiveIsA500(): void {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturn(sys_get_temp_dir());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not open the temporary archive');
		$this->writer($this->createMock(Folder::class), $temp)->write('clara', [], ['included' => []], 10);

	}//end testUnopenableArchiveIsA500()

	/**
	 * When the archive's directory vanishes before it is closed, writing fails with a 500.
	 *
	 * @return void
	 */
	public function testArchiveThatCannotBeClosedIsA500(): void {
		$dir = sys_get_temp_dir() . '/fqcaw-' . uniqid();
		mkdir($dir);
		$calls = 0;
		$temp  = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturnCallback(
			function () use ($dir, &$calls): string {
				$calls++;
				if ($calls === 1) {
					return $dir . '/archive.zip';
				}

				// The zip is only created on close(): take its directory away first.
				@rmdir($dir);
				$path          = (string) tempnam(sys_get_temp_dir(), 'fqcaw');
				$this->temps[] = $path;
				return $path;
			}
		);
		$this->readable = [1 => ['a.txt', 'A']];

		// ZipArchive::close() also raises a PHP warning for the missing directory; keep it out of the run.
		set_error_handler(static fn (int $no): bool => $no === E_WARNING);
		try {
			$this->writer($this->createMock(Folder::class), $temp)->writeTo('clara', [], ['included' => [['fileId' => 1, 'name' => 'a.txt']]], 10, 'out', 'x');
			$this->fail('Expected a RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not write the archive', $e->getMessage());
			$this->assertSame(500, $e->getCode());
		} finally {
			restore_error_handler();
			@rmdir($dir);
		}

	}//end testArchiveThatCannotBeClosedIsA500()

	/**
	 * A store failure is wrapped as a 500 carrying the cause.
	 *
	 * @return void
	 */
	public function testStoreFailureIsA500(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(false);
		$userFolder->method('newFolder')->willReturn($this->target(refuse: true));

		try {
			$this->writer($userFolder)->writeTo('clara', [], ['included' => []], 10, 'out', 'x');
			$this->fail('Expected a RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not store the archive', $e->getMessage());
			$this->assertSame('quota', $e->getPrevious()?->getMessage());
		}

	}//end testStoreFailureIsA500()

	/**
	 * A path segment taken by a file refuses the store.
	 *
	 * @return void
	 */
	public function testFolderPathTakenByAFileIsRefused(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('out')->willReturn(true);
		$userFolder->method('get')->with('out')->willReturn($this->createMock(File::class));

		try {
			$this->writer($userFolder)->writeTo('clara', [], ['included' => []], 10, 'out', 'x');
			$this->fail('Expected a RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not store the archive', $e->getMessage());
			$this->assertSame('The bundle folder path is taken by a file', $e->getPrevious()?->getMessage());
		}

	}//end testFolderPathTakenByAFileIsRefused()

	/**
	 * Existing folders are walked, dot and empty segments skipped, names made
	 * unique in the zip, unreadable files moved to excluded, and an empty
	 * archive name falls back to a dated bundle name.
	 *
	 * @return void
	 */
	public function testWriteToWalksExistingFoldersAndNamesFiles(): void {
		$target     = $this->target();
		$userFolder = $this->createMock(Folder::class);
		$userFolder->expects($this->once())->method('nodeExists')->with('out')->willReturn(true);
		$userFolder->expects($this->never())->method('newFolder');
		$userFolder->method('get')->with('out')->willReturn($target);
		$userFolder->method('getRelativePath')->willReturnCallback(static fn (string $p): string => substr($p, strlen('/clara/files')));

		$this->readable = [
			1 => ['a.txt', 'one'],
			2 => ['a.txt', 'two'],
			3 => ['a.txt', 'three'],
			4 => ['', 'nameless'],
			5 => ['dir/b', 'slashed'],
			6 => ['gone.txt', null],
			7 => ['broken.txt', new RuntimeException('io')],
		];
		$included = [];
		foreach ($this->readable as $id => [$name]) {
			$included[] = ['fileId' => $id, 'name' => $name, 'size' => 10, 'record' => 'r' . $id];
		}

		$included[] = ['fileId' => 99, 'name' => 'unknown.txt', 'size' => 10];

		$result = $this->writer($userFolder)->writeTo('clara', ['case' => 'c1'], ['included' => $included, 'bytes' => 80], 1000, './/out/', ' :*? .zip');

		$this->assertMatchesRegularExpression('/^bundle-\d{8}-\d{6}\.zip$/', (string) $this->storedName);
		$this->assertSame('/out/' . $this->storedName, $result['path']);
		$this->assertCount(5, $result['manifest']['included']);
		$this->assertSame([6, 7, 99], array_column($result['manifest']['excluded'], 'fileId'));
		$this->assertSame(CaseArchiveService::REASON_MISSING, $result['manifest']['excluded'][0]['reason']);
		$this->assertSame(50, $result['manifest']['bytes']);

		$entries = $this->storedEntries();
		$this->assertSame('one', $entries['a.txt']);
		$this->assertSame('two', $entries['a (2).txt']);
		$this->assertSame('three', $entries['a (3).txt']);
		$this->assertSame('nameless', $entries['file']);
		$this->assertSame('slashed', $entries['dir-b']);
		$manifest = json_decode($entries['manifest.json'], true);
		$this->assertSame(['case' => 'c1'], $manifest['subject']);
		$this->assertSame(1000, $manifest['ceilingBytes']);

	}//end testWriteToWalksExistingFoldersAndNamesFiles()
}//end class
