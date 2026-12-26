<?php

/**
 * Unit tests for ReadsVersionContent
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec exclude version-read helper — carries no product behaviour of its own
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ReadsVersionContent;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the ReadsVersionContent trait.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ReadsVersionContentTest extends TestCase {

	/**
	 * A user of the trait that exposes the private reader.
	 *
	 * @return object The reader.
	 */
	private function reader(): object {
		return new class {
			use ReadsVersionContent;

			/**
			 * Call the private reader.
			 *
			 * @param mixed $versionManager The version manager.
			 * @param mixed $version        The version.
			 *
			 * @return string The content.
			 */
			public function read(mixed $versionManager, mixed $version): string {
				return $this->contentOf($versionManager, $version);
			}
		};
	}//end reader()

	/**
	 * A manager that hands back a string gives that string.
	 *
	 * @return void
	 */
	public function testStringContentIsReturnedAsIs(): void {
		$manager = new class {
			public function read(mixed $version): string {
				return 'version ' . $version;
			}
		};

		$this->assertSame('version 3', $this->reader()->read($manager, 3));

	}//end testStringContentIsReturnedAsIs()

	/**
	 * A manager that hands back a stream gives the whole stream's bytes.
	 *
	 * @return void
	 */
	public function testStreamContentIsReadToTheEnd(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'streamed bytes');
		rewind($stream);
		$manager = new class ($stream) {
			public function __construct(private $stream) {
			}

			public function read(mixed $version): mixed {
				return $this->stream;
			}
		};

		$this->assertSame('streamed bytes', $this->reader()->read($manager, 1));

	}//end testStreamContentIsReadToTheEnd()

	/**
	 * A manager that answers nothing gives an empty string, not null.
	 *
	 * @return void
	 */
	public function testNothingReadGivesEmptyString(): void {
		$manager = new class {
			public function read(mixed $version): mixed {
				return null;
			}
		};

		$this->assertSame('', $this->reader()->read($manager, 1));

	}//end testNothingReadGivesEmptyString()
}//end class
