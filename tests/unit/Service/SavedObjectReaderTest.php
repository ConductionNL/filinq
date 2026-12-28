<?php

/**
 * Saved Object Reader Test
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

use OCA\Filinq\Service\SavedObjectReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reads the id of a saved object in every shape saveObject() answers.
 */
#[CoversClass(SavedObjectReader::class)]
class SavedObjectReaderTest extends TestCase {

	/**
	 * An object without accessors is read through its jsonSerialize() `@self` id.
	 *
	 * @return void
	 */
	public function testAJsonSerializableObjectIsReadThroughItsSelfId(): void {
		$saved = new class implements \JsonSerializable {
			/**
			 * The serialised shape.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'self-id'], 'id' => 'own'];
			}
		};

		self::assertSame(expected: 'self-id', actual: (new SavedObjectReader())->savedId(saved: $saved));
	}//end testAJsonSerializableObjectIsReadThroughItsSelfId()

	/**
	 * Empty accessors fall through to the serialised array, then to null.
	 *
	 * @return void
	 */
	public function testEmptyAccessorsFallThroughToNull(): void {
		$saved = new class {
			/**
			 * An empty uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return '';
			}
		};

		self::assertNull((new SavedObjectReader())->savedId(saved: $saved));
	}//end testEmptyAccessorsFallThroughToNull()

	/**
	 * The uuid accessor answers first; getId is used when getUuid is absent.
	 *
	 * @return void
	 */
	public function testAccessorsAnswerTheId(): void {
		$withId = new class {
			/**
			 * The id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 42;
			}
		};

		self::assertSame(expected: '42', actual: (new SavedObjectReader())->savedId(saved: $withId));
	}//end testAccessorsAnswerTheId()

	/**
	 * A non-array scalar and an array without an id read as null; a bare id is read.
	 *
	 * @return void
	 */
	public function testScalarsAndIdlessArraysReadAsNull(): void {
		$reader = new SavedObjectReader();

		self::assertNull($reader->savedId(saved: 'x'));
		self::assertNull($reader->savedId(saved: ['name' => 'n']));
		self::assertSame(expected: 'u', actual: $reader->savedId(saved: ['@self' => ['uuid' => 'u']]));
	}//end testScalarsAndIdlessArraysReadAsNull()
}//end class
