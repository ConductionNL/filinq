<?php

/**
 * Unit tests for MdtoRecordReader's edges: unreadable records, schema lookups and search rows.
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

use OCA\Filinq\Service\MdtoRecordReader;
use OCA\Filinq\Service\MdtoRestrictionSources;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * How the reader treats what OpenRegister answers.
 */
#[CoversClass(MdtoRecordReader::class)]
#[UsesClass(MdtoRestrictionSources::class)]
class MdtoRecordReaderTest extends TestCase {

	/**
	 * A reader over a locator that hands out the given services by class name.
	 *
	 * @param array<string, object> $services Service per class name.
	 *
	 * @return MdtoRecordReader The reader.
	 */
	private function reader(array $services): MdtoRecordReader {
		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturnCallback(
			static function (string $className) use ($services): object {
				if (isset($services[$className]) === false) {
					throw new RuntimeException($className . ' is not available.');
				}

				return $services[$className];
			}
		);

		return new MdtoRecordReader(locator: $locator, appConfig: $this->createMock(IAppConfig::class));
	}//end reader()

	/**
	 * An entity with the given schema.
	 *
	 * @param string|null $schema The schema, or null for an entity without getSchema.
	 *
	 * @return object The entity.
	 */
	private function entityWithSchema(?string $schema): object {
		if ($schema === null) {
			return new class {
			};
		}

		return new class($schema) {
			/**
			 * @param string $schema The schema.
			 */
			public function __construct(private string $schema) {
			}

			/**
			 * @return string The schema.
			 */
			public function getSchema(): string {
				return $this->schema;
			}
		};
	}//end entityWithSchema()

	/**
	 * A lookup that throws is a 404 naming the record, keeping the cause.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordIsA404(): void {
		$cause = new \Exception('db');
		$objects = new class($cause) {
			/**
			 * @param \Exception $cause What find throws.
			 */
			public function __construct(private \Exception $cause) {
			}

			/**
			 * @param string $id The id.
			 *
			 * @return object Never.
			 */
			public function find(string $id): object {
				throw $this->cause;
			}
		};

		try {
			$this->reader(services: ['OCA\OpenRegister\Service\ObjectService' => $objects])->entity(uuid: 'u-1');
			$this->fail('No refusal.');
		} catch (RuntimeException $e) {
			$this->assertSame('Record u-1 cannot be read.', $e->getMessage());
			$this->assertSame(404, $e->getCode());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAnUnreadableRecordIsA404()

	/**
	 * Whether an entity is a dossier: by slug, by an empty schema, by the schema mapper, or not at all.
	 *
	 * @return void
	 */
	public function testIsDossier(): void {
		$mapper = new class {
			/**
			 * @param string $id The schema id.
			 *
			 * @return object The schema.
			 */
			public function find(string $id): object {
				if ($id === '404') {
					throw new RuntimeException('no schema');
				}

				return new class($id) {
					/**
					 * @param string $id The schema id.
					 */
					public function __construct(private string $id) {
					}

					/**
					 * @return string The slug.
					 */
					public function getSlug(): string {
						return ($this->id === '7') ? 'dossier' : 'document';
					}
				};
			}
		};
		$reader = $this->reader(services: ['OCA\OpenRegister\Db\SchemaMapper' => $mapper]);

		$this->assertFalse($reader->isDossier(entity: $this->entityWithSchema(schema: null)));
		$this->assertTrue($reader->isDossier(entity: $this->entityWithSchema(schema: ' dossier ')));
		$this->assertFalse($reader->isDossier(entity: $this->entityWithSchema(schema: '  ')));
		$this->assertTrue($reader->isDossier(entity: $this->entityWithSchema(schema: '7')));
		$this->assertFalse($reader->isDossier(entity: $this->entityWithSchema(schema: '8')));
		$this->assertFalse($reader->isDossier(entity: $this->entityWithSchema(schema: '404')));
	}//end testIsDossier()

	/**
	 * Search rows that are entities are read as their object, with the uuid as id where none is set.
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadAsObjectsWithTheirUuid(): void {
		$row = static fn (array $object, ?string $uuid): object => ($uuid === null)
			? new class($object) {
				/**
				 * @param array<string, mixed> $object The object.
				 */
				public function __construct(private array $object) {
				}

				/**
				 * @return array<string, mixed> The object.
				 */
				public function getObject(): array {
					return $this->object;
				}
			}
			: new class($object, $uuid) {
				/**
				 * @param array<string, mixed> $object The object.
				 * @param string               $uuid   The uuid.
				 */
				public function __construct(private array $object, private string $uuid) {
				}

				/**
				 * @return array<string, mixed> The object.
				 */
				public function getObject(): array {
					return $this->object;
				}

				/**
				 * @return string The uuid.
				 */
				public function getUuid(): string {
					return $this->uuid;
				}
			};
		$objects = new class([$row(['objectRef' => 'r'], 'sup-1'), $row(['id' => 'own', 'x' => 1], 'ignored'), $row(['y' => 2], null)]) {
			/**
			 * @param array<int, object> $rows The rows.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, object> The rows.
			 */
			public function searchObjects(array $query): array {
				return $this->rows;
			}
		};

		$reader = $this->reader(services: ['OCA\OpenRegister\Service\ObjectService' => $objects]);

		$this->assertSame(['objectRef' => 'r', 'id' => 'sup-1'], $reader->supplement(uuid: 'r'));
		$sources = $reader->restrictionSources(uuid: 'r', files: []);
		$this->assertSame(
			[['objectRef' => 'r', 'id' => 'sup-1'], ['id' => 'own', 'x' => 1], ['y' => 2]],
			$sources->consents
		);
	}//end testEntityRowsAreReadAsObjectsWithTheirUuid()

	/**
	 * A consent whose policy match cannot be read names no prohibition.
	 *
	 * @return void
	 */
	public function testAnUnreadablePolicyMatchIsNoProhibition(): void {
		$objects = new class {
			/**
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				return (($query['@self']['schema'] ?? '') === 'publicationConsent') ? [['policyMatch' => 'gone']] : [];
			}

			/**
			 * @param string $id The id.
			 *
			 * @return object Never.
			 */
			public function find(string $id): object {
				throw new RuntimeException('not found');
			}
		};

		$sources = $this->reader(services: ['OCA\OpenRegister\Service\ObjectService' => $objects])->restrictionSources(uuid: 'r', files: []);

		$this->assertSame([['policyMatch' => 'gone']], $sources->consents);
		$this->assertSame([], $sources->prohibitions);
	}//end testAnUnreadablePolicyMatchIsNoProhibition()
}//end class
