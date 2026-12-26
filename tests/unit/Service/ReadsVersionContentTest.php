<?php

/**
 * Unit tests for the ReadsVersionContent trait.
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

use OCA\Filinq\Service\ReadsVersionContent;
use PHPUnit\Framework\TestCase;

/**
 * A version's content is always a string, whether the version manager hands back bytes or a stream.
 *
 * @covers \OCA\Filinq\Service\ReadsVersionContent
 */
class ReadsVersionContentTest extends TestCase {

	/**
	 * A reader that exposes the trait's private method.
	 *
	 * @return object
	 */
	private function reader(): object {
		return new class {
			use ReadsVersionContent;

			/**
			 * Read the version through the trait.
			 *
			 * @param mixed $manager The version manager
			 * @param mixed $version The version
			 *
			 * @return string
			 */
			public function read(mixed $manager, mixed $version): string {
				return $this->contentOf(versionManager: $manager, version: $version);
			}
		};
	}//end reader()

	/**
	 * A string passes through, and the manager is asked for the given version.
	 *
	 * @return void
	 */
	public function testStringContentPassesThrough(): void {
		$manager = new class {
			public mixed $asked = null;

			/**
			 * Read a version.
			 *
			 * @param mixed $version The version
			 *
			 * @return string
			 */
			public function read(mixed $version): string {
				$this->asked = $version;
				return 'hello';
			}
		};

		$this->assertSame('hello', $this->reader()->read($manager, 'v7'));
		$this->assertSame('v7', $manager->asked);
	}//end testStringContentPassesThrough()

	/**
	 * A stream is read to its end.
	 *
	 * @return void
	 */
	public function testStreamContentIsReadToTheEnd(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'streamed bytes');
		rewind($stream);
		$manager = new class($stream) {
			/**
			 * Hold the stream.
			 *
			 * @param mixed $stream The stream
			 */
			public function __construct(private mixed $stream) {
			}

			/**
			 * Read a version.
			 *
			 * @param mixed $version The version
			 *
			 * @return mixed
			 */
			public function read(mixed $version): mixed {
				return $this->stream;
			}
		};

		$this->assertSame('streamed bytes', $this->reader()->read($manager, 'v1'));
	}//end testStreamContentIsReadToTheEnd()

	/**
	 * Nothing readable becomes the empty string.
	 *
	 * @return void
	 */
	public function testNullContentBecomesEmpty(): void {
		$manager = new class {
			/**
			 * Read a version.
			 *
			 * @param mixed $version The version
			 *
			 * @return null
			 */
			public function read(mixed $version): mixed {
				return null;
			}
		};

		$this->assertSame('', $this->reader()->read($manager, 'v1'));
	}//end testNullContentBecomesEmpty()
}//end class
