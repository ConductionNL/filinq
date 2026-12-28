<?php

/**
 * Unit tests for ReadpstCommand, against a fake readpst on PATH.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\MailArchive
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\MailArchive;

use OCA\Filinq\Service\MailArchive\ReadpstCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the readpst command line is asked, and how its exit code is read.
 */
#[CoversClass(ReadpstCommand::class)]
class ReadpstCommandTest extends TestCase {

	/**
	 * The PATH before the fake readpst was put in front of it.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * The directory holding the fake readpst and its argument log.
	 *
	 * @var string
	 */
	private string $binDir = '';

	/**
	 * Restore PATH and remove the fake.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->binDir !== '') {
			putenv('PATH=' . $this->path);
			foreach ((array) glob($this->binDir . '/*') as $file) {
				@unlink((string) $file);
			}

			@rmdir($this->binDir);
			$this->binDir = '';
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Put a fake readpst first on PATH that logs its arguments and exits with the given code.
	 *
	 * @param int $exit The exit code.
	 *
	 * @return void
	 */
	private function fakeReadpst(int $exit): void {
		$this->binDir = sys_get_temp_dir() . '/fake-readpst-' . uniqid();
		mkdir($this->binDir);
		file_put_contents(
			$this->binDir . '/readpst',
			"#!/bin/sh\n" . 'for a in "$@"; do echo "$a" >> ' . escapeshellarg($this->binDir . '/args') . "; done\nexit " . $exit . "\n"
		);
		chmod($this->binDir . '/readpst', 0755);
		$this->path = (string) getenv('PATH');
		putenv('PATH=' . $this->binDir . ':' . $this->path);
	}//end fakeReadpst()

	/**
	 * The arguments the fake was called with, one per line.
	 *
	 * @return array<int, string> The arguments.
	 */
	private function arguments(): array {
		return file($this->binDir . '/args', FILE_IGNORE_NEW_LINES) ?: [];
	}//end arguments()

	/**
	 * A readpst answering -V is available; the conversion passes the output dir and the file.
	 *
	 * @return void
	 */
	public function testAWorkingReadpstIsAvailableAndConverts(): void {
		$this->fakeReadpst(exit: 0);
		$command = new ReadpstCommand();

		$this->assertTrue($command->isAvailable());
		$this->assertTrue($command->convert(pstPath: '/data/in box.pst', outputDir: '/tmp/out dir'));
		$this->assertSame(['-V', '-e', '-q', '-o', '/tmp/out dir', '/data/in box.pst'], $this->arguments());
	}//end testAWorkingReadpstIsAvailableAndConverts()

	/**
	 * A readpst that exits non-zero is not available and does not convert.
	 *
	 * @return void
	 */
	public function testAFailingReadpstIsUnavailableAndDoesNotConvert(): void {
		$this->fakeReadpst(exit: 2);
		$command = new ReadpstCommand();

		$this->assertFalse($command->isAvailable());
		$this->assertFalse($command->convert(pstPath: '/data/a.pst', outputDir: '/tmp/out'));
	}//end testAFailingReadpstIsUnavailableAndDoesNotConvert()
}//end class
