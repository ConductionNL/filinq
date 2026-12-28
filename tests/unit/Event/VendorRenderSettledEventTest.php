<?php

/**
 * Unit tests for VendorRenderSettledEvent: what a settled vendor render
 * hands its listeners, and what it answers for fields that are absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Event;

use OCA\Filinq\Event\VendorRenderSettledEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for VendorRenderSettledEvent.
 */
#[CoversClass(VendorRenderSettledEvent::class)]
class VendorRenderSettledEventTest extends TestCase {

	/**
	 * A complete entry is read back field by field, with the checksum.
	 *
	 * @return void
	 */
	public function testACompleteEntryIsReadBack(): void {
		$event = new VendorRenderSettledEvent(
			[
				'vendorJobId' => 'job-1',
				'status' => 'completed',
				'fileId' => '812',
				'filePath' => '/admin/files/out.pdf',
				'errorMessage' => '',
				'caseId' => 'case-9',
				'engine' => 'docgen',
			],
			'abc123'
		);

		$this->assertInstanceOf(Event::class, $event);
		$this->assertSame('job-1', $event->getJobId());
		$this->assertSame('completed', $event->getStatus());
		$this->assertSame(812, $event->getFileId());
		$this->assertSame('/admin/files/out.pdf', $event->getFilePath());
		$this->assertSame('', $event->getError());
		$this->assertSame('case-9', $event->getCaseId());
		$this->assertSame('docgen', $event->getEngine());
		$this->assertSame('abc123', $event->getChecksumSha256());

	}//end testACompleteEntryIsReadBack()

	/**
	 * Absent fields read as empty strings, and a missing or empty file id or
	 * path as null.
	 *
	 * @return void
	 */
	public function testAbsentFieldsReadAsEmpty(): void {
		$empty = new VendorRenderSettledEvent([]);
		$this->assertSame('', $empty->getJobId());
		$this->assertSame('', $empty->getStatus());
		$this->assertNull($empty->getFileId());
		$this->assertNull($empty->getFilePath());
		$this->assertSame('', $empty->getCaseId());
		$this->assertSame('', $empty->getEngine());
		$this->assertNull($empty->getChecksumSha256());

		$failed = new VendorRenderSettledEvent(['fileId' => '', 'filePath' => '', 'status' => 'failed', 'errorMessage' => 'template broken']);
		$this->assertNull($failed->getFileId());
		$this->assertNull($failed->getFilePath());
		$this->assertSame('template broken', $failed->getError());

	}//end testAbsentFieldsReadAsEmpty()
}//end class
