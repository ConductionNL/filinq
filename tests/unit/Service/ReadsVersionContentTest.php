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
 * A stored version is read as a string, whether the version manager hands back a string or a stream.
 *
 * @covers \OCA\Filinq\Service\ReadsVersionContent
 */
class ReadsVersionContentTest extends TestCase {

	/**
	 * Read a version through the trait.
	 *
	 * @param mixed $answer What the version manager's read() returns.
	 *
	 * @return string The content the trait gives back.
	 */
	private function read(mixed $answer): string {
		$manager = new class($answer) {
			/**
			 * The versions read so far.
			 *
			 * @var array<int, mixed>
			 */
			public array $asked = [];

			/**
			 * Build the fake manager.
			 *
			 * @param mixed $answer The answer to every read.
			 */
			public function __construct(private readonly mixed $answer) {
			}//end __construct()

			/**
			 * Answer a read.
			 *
			 * @param mixed $version The version asked for.
			 *
			 * @return mixed The answer.
			 */
			public function read(mixed $version): mixed {
				$this->asked[] = $version;
				return $this->answer;
			}//end read()
		};

		$reader = new class {
			use ReadsVersionContent;

			/**
			 * Expose the trait's private method.
			 *
			 * @param mixed $manager The version manager.
			 * @param mixed $version The version.
			 *
			 * @return string The content.
			 */
			public function contentFor(mixed $manager, mixed $version): string {
				return $this->contentOf(versionManager: $manager, version: $version);
			}//end contentFor()
		};

		$content = $reader->contentFor(manager: $manager, version: 'v1');
		$this->assertSame(['v1'], $manager->asked);

		return $content;
	}//end read()

	/**
	 * A string answer is returned as it is.
	 *
	 * @return void
	 */
	public function testAStringIsReturnedAsItIs(): void {
		$this->assertSame('%PDF-1.7 body', $this->read(answer: '%PDF-1.7 body'));
	}//end testAStringIsReturnedAsItIs()

	/**
	 * A stream answer is read to its end.
	 *
	 * @return void
	 */
	public function testAStreamIsReadToItsEnd(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'streamed version bytes');
		rewind($stream);

		$this->assertSame('streamed version bytes', $this->read(answer: $stream));
	}//end testAStreamIsReadToItsEnd()

	/**
	 * An empty answer becomes an empty string.
	 *
	 * @return void
	 */
	public function testNothingBecomesAnEmptyString(): void {
		$this->assertSame('', $this->read(answer: null));
	}//end testNothingBecomesAnEmptyString()
}//end class
