<?php

/**
 * Unit tests for MboxStreamReader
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

use OCA\Filinq\Service\MailArchive\MailArchiveRead;
use OCA\Filinq\Service\MailArchive\MailArchiveRefused;
use OCA\Filinq\Service\MailArchive\MailArchiveSplitter;
use OCA\Filinq\Service\MailArchive\MboxStreamReader;
use PHPUnit\Framework\TestCase;

/**
 * One MBOX file read in bounded units from a saved byte offset.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#2-1
 */
class MboxStreamReaderTest extends TestCase {

	/**
	 * The scratch file of this test.
	 *
	 * @var string
	 */
	private string $file = '';

	/**
	 * A fresh scratch path.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->file = sys_get_temp_dir() . '/mbox-reader-' . bin2hex(random_bytes(4)) . '.mbox';
	}//end setUp()

	/**
	 * Remove the scratch file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (is_file($this->file) === true) {
			unlink($this->file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A file with no messages is done at once, with the cursor at its end.
	 *
	 * @return void
	 */
	public function testAnEmptyFileIsDoneWithoutMessages(): void {
		file_put_contents($this->file, '');

		$unit = (new MboxStreamReader())->next($this->file, new MailArchiveRead('box', 10));

		$this->assertSame([], $unit['messages']);
		$this->assertTrue($unit['done']);
		$this->assertSame(['offset' => 0, 'ordinal' => 0], $unit['cursor']);
	}//end testAnEmptyFileIsDoneWithoutMessages()

	/**
	 * A CRLF mailbox loses its CRLF separator line and nothing else.
	 *
	 * @return void
	 */
	public function testACrlfSeparatorLineIsDroppedWholeWhenTheMessagesEndInCrlf(): void {
		file_put_contents($this->file, "From a@x Mon Jan  1 00:00:00 2026\r\nSubject: One\r\n\r\nBody one\r\n\r\nFrom b@x Mon Jan  1 00:00:00 2026\r\nSubject: Two\r\n\r\nBody two\r\n");

		$unit = (new MboxStreamReader())->next($this->file, new MailArchiveRead('box', 10));

		$this->assertSame(["Subject: One\r\n\r\nBody one\r\n", "Subject: Two\r\n\r\nBody two\r\n"], array_column($unit['messages'], 'raw'));
		$this->assertSame(['box-000001.eml', 'box-000002.eml'], array_column($unit['messages'], 'name'));
		$this->assertSame(2, $unit['cursor']['ordinal']);
	}//end testACrlfSeparatorLineIsDroppedWholeWhenTheMessagesEndInCrlf()

	/**
	 * A unit that stops at the limit points its cursor at the start of the next `From ` line.
	 *
	 * @return void
	 */
	public function testALimitedUnitStopsAtTheNextMessageStart(): void {
		$first = "From a@x Mon Jan  1 00:00:00 2026\nSubject: One\n\nBody one\n\n";
		file_put_contents($this->file, $first . "From b@x Mon Jan  1 00:00:00 2026\nSubject: Two\n\nBody two\n");

		$unit = (new MboxStreamReader())->next($this->file, new MailArchiveRead('box', 1));

		$this->assertFalse($unit['done']);
		$this->assertCount(1, $unit['messages']);
		$this->assertSame(strlen($first), $unit['cursor']['offset']);
		$this->assertSame(1, $unit['cursor']['ordinal']);
	}//end testALimitedUnitStopsAtTheNextMessageStart()

	/**
	 * A missing file is refused with the archive's own reason.
	 *
	 * @return void
	 */
	public function testAMissingFileIsRefused(): void {
		$this->expectException(MailArchiveRefused::class);
		$this->expectExceptionMessage(MailArchiveSplitter::UNREADABLE);

		(new MboxStreamReader())->next($this->file, new MailArchiveRead('box', 10));
	}//end testAMissingFileIsRefused()
}//end class
