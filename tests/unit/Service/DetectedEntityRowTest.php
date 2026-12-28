<?php

/**
 * Detected Entity Row Test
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
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DetectedEntityRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reads a detected entity in the shapes OpenRegister answers.
 */
#[CoversClass(DetectedEntityRow::class)]
class DetectedEntityRowTest extends TestCase {

	/**
	 * A findEntitiesForFile() row is read by its columns, the type upper-cased.
	 *
	 * @return void
	 */
	public function testARowIsReadByItsColumns(): void {
		$row = ['relation_id' => 3, 'entity_type' => 'kvk', 'entity_value' => '12345678', 'category' => null];

		self::assertSame(expected: 'KVK', actual: (new DetectedEntityRow())->type(row: $row));
		self::assertSame(expected: '12345678', actual: (new DetectedEntityRow())->value(row: $row));
	}//end testARowIsReadByItsColumns()

	/**
	 * An entity is read through its getters, also when they are magic.
	 *
	 * @return void
	 */
	public function testAnEntityIsReadThroughMagicGetters(): void {
		$entity = new class {
			/**
			 * @var string The type.
			 */
			protected string $type = 'bsn';

			/**
			 * @var string The value.
			 */
			protected string $value = '111222333';

			/**
			 * Serve getX() for a declared property, like Entity::__call.
			 *
			 * @param string            $name      The method.
			 * @param array<int, mixed> $arguments The arguments.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $arguments): mixed {
				$property = lcfirst(substr($name, 3));
				if (str_starts_with($name, 'get') === true && property_exists($this, $property) === true) {
					return $this->$property;
				}

				throw new \BadMethodCallException($name);
			}
		};

		self::assertSame(expected: 'BSN', actual: (new DetectedEntityRow())->type(row: $entity));
		self::assertSame(expected: '111222333', actual: (new DetectedEntityRow())->value(row: $entity));
	}//end testAnEntityIsReadThroughMagicGetters()

	/**
	 * Anything else, or a row without the columns, reads as empty.
	 *
	 * @return void
	 */
	public function testAnythingElseReadsAsEmpty(): void {
		foreach ([null, 'KVK', 42, [], ['entity_type' => ['x']], new \stdClass()] as $row) {
			self::assertSame(expected: '', actual: (new DetectedEntityRow())->type(row: $row));
			self::assertSame(expected: '', actual: (new DetectedEntityRow())->value(row: $row));
		}
	}//end testAnythingElseReadsAsEmpty()
	/**
	 * An entity whose getter throws reads as empty.
	 *
	 * @return void
	 */
	public function testAThrowingGetterReadsAsEmpty(): void {
		$entity = new class {
			/**
			 * Every getter fails.
			 *
			 * @return string
			 */
			public function getType(): string {
				throw new \RuntimeException('detached');
			}
		};

		self::assertSame(expected: '', actual: (new DetectedEntityRow())->type(row: $entity));
	}//end testAThrowingGetterReadsAsEmpty()
}//end class
