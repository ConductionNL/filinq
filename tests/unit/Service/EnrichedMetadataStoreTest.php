<?php

/**
 * Unit tests for the Service enriched metadata store
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\EnrichedMetadataStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the enriched metadata store
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(EnrichedMetadataStore::class)]
class EnrichedMetadataStoreTest extends TestCase {

	/**
	 * The entity the double's save returns.
	 *
	 * @var ObjectEntityInterface|null
	 */
	private ?ObjectEntityInterface $result = null;

	/**
	 * Build a store whose schema declares the given properties, or whose schema lookup fails.
	 *
	 * @param mixed $properties The schema properties, or null to make the lookup throw.
	 *
	 * @return EnrichedMetadataStore
	 */
	private function store(mixed $properties): EnrichedMetadataStore {
		$schema = new class($properties) {
			public function __construct(private mixed $properties) {
			}

			public function getProperties(): mixed {
				return $this->properties;
			}
		};
		$mapper = new class($schema, $properties === null) {
			public function __construct(private object $schema, private bool $fails) {
			}

			public function find(string $id): object {
				if ($this->fails === true) {
					throw new \RuntimeException('no schema');
				}

				return $this->schema;
			}
		};
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('schemaMapper')->willReturn($mapper);
		return new EnrichedMetadataStore($resolver);
	}//end store()

	/**
	 * An object service holding one stored object.
	 *
	 * @param array|null $stored The stored object data, or null when it does not exist.
	 * @param array|null $saved  Receives the data handed to saveObject.
	 *
	 * @return ObjectServiceInterface
	 */
	private function service(?array $stored, ?array &$saved): ObjectServiceInterface {
		$service = $this->createMock(ObjectServiceInterface::class);
		$entity  = null;
		if ($stored !== null) {
			$entity = $this->createMock(ObjectEntityInterface::class);
			$entity->method('getObject')->willReturn($stored);
		}

		$service->method('find')->willReturn($entity);
		$result = $this->createMock(ObjectEntityInterface::class);
		$service->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved, $result): ObjectEntityInterface {
				$saved = $object;
				return $result;
			}
		);
		$this->result = $result;
		return $service;
	}//end service()

	/**
	 * Read-only and computed fields are dropped from the stored data and the metadata is merged on top.
	 *
	 * @return void
	 */
	public function testPersistDropsReadOnlyAndComputedFields(): void {
		$store = $this->store(
			[
				'title'    => ['type' => 'string'],
				'created'  => ['type' => 'string', 'readOnly' => true],
				'total'    => ['type' => 'int', 'computed' => ['x']],
				'flag'     => ['type' => 'bool', 'readOnly' => false],
				'weird'    => 'not an array',
			]
		);
		$saved  = null;
		$result = $store->persist(
			$this->service(['title' => 'old', 'created' => 'c', 'total' => 3, 'flag' => true, 'weird' => 'w', 'keep' => 1], $saved),
			['objectId' => 'o1', 'register' => 'r', 'schema' => 's', 'metadata' => ['title' => 'new', 'language' => 'nl']]
		);

		$this->assertSame($this->result, $result);
		$this->assertSame(['title' => 'new', 'flag' => true, 'weird' => 'w', 'keep' => 1, 'language' => 'nl'], $saved);
	}//end testPersistDropsReadOnlyAndComputedFields()

	/**
	 * When the schema cannot be read nothing is dropped.
	 *
	 * @return void
	 */
	public function testPersistKeepsEverythingWhenSchemaUnreadable(): void {
		$saved = null;
		$this->store(null)->persist(
			$this->service(['a' => 1, 'created' => 'c'], $saved),
			['objectId' => 'o', 'register' => 'r', 'schema' => 's', 'metadata' => ['b' => 2]]
		);
		$this->assertSame(['a' => 1, 'created' => 'c', 'b' => 2], $saved);

		$saved = null;
		$this->store('not a list')->persist(
			$this->service(['a' => 1], $saved),
			['objectId' => 'o', 'register' => 'r', 'schema' => 's', 'metadata' => []]
		);
		$this->assertSame(['a' => 1], $saved);
	}//end testPersistKeepsEverythingWhenSchemaUnreadable()

	/**
	 * A missing object is reported by id.
	 *
	 * @return void
	 */
	public function testPersistRefusesAMissingObject(): void {
		$saved = null;
		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('Object not found: gone');
		$this->store([])->persist(
			$this->service(null, $saved),
			['objectId' => 'gone', 'register' => 'r', 'schema' => 's', 'metadata' => []]
		);
	}//end testPersistRefusesAMissingObject()
}//end class
