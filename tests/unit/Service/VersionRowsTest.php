<?php

/**
 * Unit tests for VersionRows.
 *
 * Covers the rows of the version list: size labels, the permission check,
 * the row facts and the current entry.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\VersionRows;
use OCP\Constants;
use OCP\Files\File;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the rows of the version list.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
 */
class VersionRowsTest extends TestCase {

	/**
	 * The rows under test.
	 *
	 * @var VersionRows
	 */
	private VersionRows $rows;

	/**
	 * Set up the rows with a mocked logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->rows = new VersionRows(logger: $this->createMock(LoggerInterface::class));

	}//end setUp()

	/**
	 * Sizes read in bytes, KB or MB with one decimal.
	 *
	 * @return void
	 */
	public function testSizeLabelUsesBytesKilobytesAndMegabytes(): void {
		$this->assertSame('0 B', $this->rows->sizeLabel(bytes: 0));
		$this->assertSame('1023 B', $this->rows->sizeLabel(bytes: 1023));
		$this->assertSame('1.0 KB', $this->rows->sizeLabel(bytes: 1024));
		$this->assertSame('1024.0 KB', $this->rows->sizeLabel(bytes: 1048575));
		$this->assertSame('1.0 MB', $this->rows->sizeLabel(bytes: 1048576));
		$this->assertSame('2.5 MB', $this->rows->sizeLabel(bytes: 2621440));

	}//end testSizeLabelUsesBytesKilobytesAndMegabytes()

	/**
	 * Reading needs the read bit, writing the update bit.
	 *
	 * @return void
	 */
	public function testGrantsChecksTheNeededPermissionBit(): void {
		$readOnly = $this->createMock(File::class);
		$readOnly->method('getPermissions')->willReturn(Constants::PERMISSION_READ);
		$writable = $this->createMock(File::class);
		$writable->method('getPermissions')->willReturn(Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE);

		$this->assertTrue($this->rows->grants(file: $readOnly, requireWrite: false));
		$this->assertFalse($this->rows->grants(file: $readOnly, requireWrite: true));
		$this->assertTrue($this->rows->grants(file: $writable, requireWrite: true));

	}//end testGrantsChecksTheNeededPermissionBit()

	/**
	 * An earlier version is restorable only when restore is allowed; the
	 * current content never is, and downloads as version 0.
	 *
	 * @return void
	 */
	public function testWithRowFactsOffersRestoreOnlyWhenAllowed(): void {
		$prior   = ['timestamp' => 1500, 'size' => 20, 'isCurrent' => false];
		$current = ['timestamp' => 2000, 'size' => 20, 'isCurrent' => true];

		$allowed = $this->rows->withRowFacts(entry: $prior, fileId: 7, restoreAllowed: true);
		$refused = $this->rows->withRowFacts(entry: $prior, fileId: 7, restoreAllowed: false);
		$now     = $this->rows->withRowFacts(entry: $current, fileId: 7, restoreAllowed: true);

		$this->assertTrue($allowed['restorable']);
		$this->assertSame(1500, $allowed['downloadTimestamp']);
		$this->assertFalse($refused['restorable']);
		$this->assertTrue($refused['comparable']);
		$this->assertFalse($now['restorable']);
		$this->assertSame(0, $now['downloadTimestamp']);
		$this->assertSame(7, $now['fileId']);

	}//end testWithRowFactsOffersRestoreOnlyWhenAllowed()

	/**
	 * The current content's author is the owner, or empty when the lookup fails.
	 *
	 * @return void
	 */
	public function testCurrentEntryNamesTheOwnerOrNobody(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$owned = $this->createMock(File::class);
		$owned->method('getOwner')->willReturn($owner);
		$owned->method('getMTime')->willReturn(2000);
		$owned->method('getSize')->willReturn(5);
		$broken = $this->createMock(File::class);
		$broken->method('getOwner')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(
			['timestamp' => 2000, 'author' => 'alice', 'size' => 5, 'label' => '', 'isCurrent' => true],
			$this->rows->currentEntry(file: $owned)
		);
		$this->assertSame('', $this->rows->currentEntry(file: $broken)['author']);

	}//end testCurrentEntryNamesTheOwnerOrNobody()
}//end class
