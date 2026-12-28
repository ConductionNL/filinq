<?php

/**
 * EmlStructureReader: array fixtures and structures whose attachments or inline images are no list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\EmlStructureReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmlStructureReader::class)]
class EmlStructureReaderTest extends TestCase {

	/**
	 * An array is read by key, with the default for a missing one.
	 *
	 * @return void
	 */
	public function testAnArrayIsReadByKey(): void {
		$reader = new EmlStructureReader();

		$this->assertSame('Hallo', $reader->prop(['subject' => 'Hallo'], 'subject', ''));
		$this->assertSame('none', $reader->prop(['subject' => 'Hallo'], 'from', 'none'));

	}//end testAnArrayIsReadByKey()

	/**
	 * Attachments or inline images that are not a list read as none.
	 *
	 * @return void
	 */
	public function testNonListAttachmentsAndInlineImagesReadAsNone(): void {
		$reader = new EmlStructureReader();
		$structure = new class {
			/**
			 * Not a list.
			 *
			 * @var string
			 */
			public string $attachments = 'none';

			/**
			 * Not a map.
			 *
			 * @var string
			 */
			public string $inlineImages = 'none';
		};

		$this->assertSame([], $reader->attachments($structure));
		$this->assertSame([], $reader->inlineImages($structure));

	}//end testNonListAttachmentsAndInlineImagesReadAsNone()
}//end class
