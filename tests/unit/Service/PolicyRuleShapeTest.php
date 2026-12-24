<?php

/**
 * Tests for the PolicyRuleShape trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Filinq\Service\PolicyRuleShape;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A rule's bases are a clean list of slugs, and a found object must belong to the schema it was looked up under.
 */
class PolicyRuleShapeTest extends TestCase {

	/**
	 * Bases are trimmed, blanks dropped and repeats removed, in their order.
	 *
	 * @return void
	 */
	public function testBasesBecomeACleanListOfSlugs(): void {
		$data = PolicyRuleShapeHost::withBases(data: ['name' => 'r', 'bases' => [' art-5-1-e ', '', 'art-5-2', 'art-5-1-e', '  ']]);

		$this->assertSame(expected: ['name' => 'r', 'bases' => ['art-5-1-e', 'art-5-2']], actual: $data);
	}//end testBasesBecomeACleanListOfSlugs()

	/**
	 * A payload without bases is left as it is.
	 *
	 * @return void
	 */
	public function testAPayloadWithoutBasesIsUnchanged(): void {
		$this->assertSame(expected: ['name' => 'r'], actual: PolicyRuleShapeHost::withBases(data: ['name' => 'r']));
	}//end testAPayloadWithoutBasesIsUnchanged()

	/**
	 * Bases that are not a list, or hold a non-string, are refused.
	 *
	 * @return void
	 */
	public function testBasesThatAreNotAListOfStringsAreRefused(): void {
		foreach ([['bases' => 'art-5'], ['bases' => ['a' => 'art-5']], ['bases' => ['art-5', 7]]] as $data) {
			try {
				PolicyRuleShapeHost::withBases(data: $data);
				$this->fail(message: 'Expected a refusal for '.json_encode($data));
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: 'bases must be a list of grondslag slugs', actual: $e->getMessage());
			}
		}
	}//end testBasesThatAreNotAListOfStringsAreRefused()

	/**
	 * Without a known schema on the object, or with the same slug, the object belongs.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAnotherSchemaBelongs(): void {
		$host = new PolicyRuleShapeHost(container: null);

		$this->assertTrue($host->belongs(object: ['schema' => 'x'], schema: 'prohibition'));
		$this->assertTrue($host->belongs(object: self::found(schema: ''), schema: 'prohibition'));
		$this->assertTrue($host->belongs(object: self::found(schema: 'prohibition'), schema: 'prohibition'));
		$this->assertTrue($host->belongs(object: self::found(schema: '12'), schema: 'prohibition'));
	}//end testAnObjectWithoutAnotherSchemaBelongs()

	/**
	 * A schema reference is matched against the wanted schema's id, uuid and slug.
	 *
	 * @return void
	 */
	public function testTheWantedSchemasIdUuidOrSlugMatches(): void {
		$host = new PolicyRuleShapeHost(container: $this->containerWith(mapper: self::mapper(schema: self::schema())));

		$this->assertTrue($host->belongs(object: self::found(schema: '12'), schema: 'prohibition'));
		$this->assertTrue($host->belongs(object: self::found(schema: 'uuid-12'), schema: 'prohibition'));
		$this->assertFalse($host->belongs(object: self::found(schema: '13'), schema: 'prohibition'));
	}//end testTheWantedSchemasIdUuidOrSlugMatches()

	/**
	 * When the wanted schema cannot be read, the object is not refused.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaDoesNotRefuse(): void {
		$mapper = new class {

			/**
			 * Fail like a missing schema.
			 *
			 * @param string $id The schema.
			 *
			 * @return never
			 */
			public function find(string $id): never {
				throw new RuntimeException(message: 'no schema '.$id);
			}
		};
		$host   = new PolicyRuleShapeHost(container: $this->containerWith(mapper: $mapper));

		$this->assertTrue($host->belongs(object: self::found(schema: '13'), schema: 'prohibition'));
	}//end testAnUnreadableSchemaDoesNotRefuse()

	/**
	 * A found object carrying a schema reference.
	 *
	 * @param string $schema The schema reference.
	 *
	 * @return object
	 */
	private static function found(string $schema): object {
		return new class ($schema) {

			/**
			 * Hold the reference.
			 *
			 * @param string $schema The schema reference.
			 */
			public function __construct(private string $schema) {
			}

			/**
			 * The schema reference.
			 *
			 * @return string
			 */
			public function getSchema(): string {
				return $this->schema;
			}
		};
	}//end found()

	/**
	 * The wanted schema: id 12, uuid uuid-12, slug prohibition.
	 *
	 * @return object
	 */
	private static function schema(): object {
		return new class {

			/**
			 * The id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 12;
			}

			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'uuid-12';
			}

			/**
			 * The slug.
			 *
			 * @return string
			 */
			public function getSlug(): string {
				return 'prohibition';
			}
		};
	}//end schema()

	/**
	 * A schema mapper that finds the given schema.
	 *
	 * @param object $schema The schema it answers.
	 *
	 * @return object
	 */
	private static function mapper(object $schema): object {
		return new class ($schema) {

			/**
			 * Hold the schema.
			 *
			 * @param object $schema The schema.
			 */
			public function __construct(private object $schema) {
			}

			/**
			 * Find the schema.
			 *
			 * @param string $id The schema.
			 *
			 * @return object
			 */
			public function find(string $id): object {
				return $this->schema;
			}
		};
	}//end mapper()

	/**
	 * A container that resolves OpenRegister's SchemaMapper to the given mapper.
	 *
	 * @param object $mapper The mapper.
	 *
	 * @return ContainerInterface
	 */
	private function containerWith(object $mapper): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Db\SchemaMapper')->willReturn($mapper);

		return $container;
	}//end containerWith()
}//end class

/**
 * A host for the trait: a nullable container, and the schema check made callable.
 */
class PolicyRuleShapeHost {
	use PolicyRuleShape;

	/**
	 * Hold the container the trait reads.
	 *
	 * @param ContainerInterface|null $container Resolves OpenRegister's SchemaMapper.
	 */
	public function __construct(private ?ContainerInterface $container = null) {
	}

	/**
	 * Whether the object belongs to the schema.
	 *
	 * @param mixed  $object The found object.
	 * @param string $schema The schema slug.
	 *
	 * @return bool
	 */
	public function belongs(mixed $object, string $schema): bool {
		return $this->isOfSchema(object: $object, schema: $schema);
	}
}//end class
