<?php

/**
 * Print Job File Store Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\PrintJobFileStore;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The print job file store creates its folder on first use and reads a missing file as null.
 */
#[CoversClass(PrintJobFileStore::class)]
class PrintJobFileStoreTest extends TestCase {

	/**
	 * A missing folder is created; a missing file reads as null.
	 *
	 * @return void
	 */
	public function testAMissingFolderIsCreatedAndAMissingFileIsNull(): void {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getFile')->willThrowException(new NotFoundException('no file'));

		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willThrowException(new NotFoundException('no folder'));
		$appData->expects(self::once())->method('newFolder')->with(PrintJobFileStore::FOLDER)->willReturn($folder);

		self::assertNull((new PrintJobFileStore($appData))->get(name: 'job-1-0.pdf'));
	}//end testAMissingFolderIsCreatedAndAMissingFileIsNull()
}//end class
