<?php

/**
 * Magic Slug Getters Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-grondslagen-read-from-dossiq/specs/refusal-grounds-source/spec.md#requirement-existing-references-are-re-pointed-to-dossiqs-codes-without-guessing-req-grd-003
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\BaseRefusalGroundGuard;
use OCA\Filinq\EventListener\DossierCheckedOnListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * OpenRegister's Register, Schema and ObjectEntity serve getSlug() through
 * Entity::__call; the listeners must read it the way the entity answers it.
 */
#[CoversClass(DossierCheckedOnListener::class)]
#[CoversClass(BaseRefusalGroundGuard::class)]
class MagicSlugGettersTest extends TestCase {

	/**
	 * A Schema entity with the dossier slug is the dossier schema.
	 *
	 * @return void
	 */
	public function testASchemaEntityMatchesByItsMagicSlug(): void {
		$listener = (new ReflectionClass(objectOrClass: DossierCheckedOnListener::class))->newInstanceWithoutConstructor();
		$matches  = new ReflectionMethod(objectOrMethod: DossierCheckedOnListener::class, method: 'matchesSlug');
		$matches->setAccessible(accessible: true);

		self::assertTrue(condition: $matches->invoke($listener, $this->magicSlug(slug: 'dossier'), 'dossier'));
		self::assertFalse(condition: $matches->invoke($listener, $this->magicSlug(slug: 'besluit'), 'dossier'));
		self::assertFalse(condition: $matches->invoke($listener, new \stdClass(), 'dossier'));
	}//end testASchemaEntityMatchesByItsMagicSlug()

	/**
	 * An object without a slug in its payload is read by its magic getSlug().
	 *
	 * @return void
	 */
	public function testARefusalGroundSlugFallsBackToTheMagicGetter(): void {
		$slugOf = new ReflectionMethod(objectOrMethod: BaseRefusalGroundGuard::class, method: 'slugOf');
		$slugOf->setAccessible(accessible: true);

		self::assertSame(expected: 'art-5-1-a', actual: $slugOf->invoke(null, $this->magicSlug(slug: ' art-5-1-a ')));
	}//end testARefusalGroundSlugFallsBackToTheMagicGetter()

	/**
	 * An entity whose getSlug() is served by __call only.
	 *
	 * @param string $slug The slug.
	 *
	 * @return object The entity.
	 */
	private function magicSlug(string $slug): object {
		return new class($slug) {
			/**
			 * @param string $slug The slug.
			 */
			public function __construct(protected string $slug) {
			}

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
	}//end magicSlug()
}//end class
