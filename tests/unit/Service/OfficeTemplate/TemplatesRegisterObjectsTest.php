<?php

/**
 * Templates Register Objects Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\OfficeTemplate
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\OfficeTemplate;

use Exception;
use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\OpenRegisterResolverInterface;
use OCA\Filinq\Service\OfficeTemplate\TemplatesRegisterObjects;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Reads templates-register objects: a failing find is a 404, an unavailable OpenRegister is not.
 */
#[CoversClass(TemplatesRegisterObjects::class)]
#[UsesClass(OpenRegisterAccess::class)]
class TemplatesRegisterObjectsTest extends TestCase {

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * Build the mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectService::class);
	}//end setUp()

	/**
	 * The reader over the mocked object service.
	 *
	 * @return TemplatesRegisterObjects
	 */
	private function reader(): TemplatesRegisterObjects {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$resolver = $this->createMock(OpenRegisterResolverInterface::class);
		$resolver->method('getRegisterAndSchema')->willReturn(['register' => 'templates', 'schema' => 'template']);

		return new TemplatesRegisterObjects(openRegister: new OpenRegisterAccess(apps: $apps, container: $container), resolver: $resolver);
	}//end reader()

	/**
	 * A find that fails for any other reason reads as not found.
	 *
	 * @return void
	 */
	public function testAFailingFindIsNotFound(): void {
		$this->objects->method('find')->willThrowException(new InvalidArgumentException('bad id'));

		try {
			$this->reader()->get(schema: 'template', id: 'x');
			self::fail('A failing find must read as not found.');
		} catch (RuntimeException $e) {
			self::fail('Only an unavailable OpenRegister is a RuntimeException.');
		} catch (Exception $e) {
			self::assertSame(404, $e->getCode());
			self::assertSame('Not found', $e->getMessage());
		}
	}//end testAFailingFindIsNotFound()

	/**
	 * A RuntimeException from the find is passed on unchanged.
	 *
	 * @return void
	 */
	public function testARuntimeFailureIsPassedOn(): void {
		$failure = new RuntimeException('database gone');
		$this->objects->method('find')->willThrowException($failure);

		try {
			$this->reader()->get(schema: 'template', id: 'x');
			self::fail('The failure must be passed on.');
		} catch (RuntimeException $e) {
			self::assertSame($failure, $e);
		}
	}//end testARuntimeFailureIsPassedOn()

	/**
	 * Search results that are entities are read through their serialisation.
	 *
	 * @return void
	 */
	public function testSearchedEntitiesAreSerialised(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 't-1', 'name' => 'Brief'];
			}
		};
		$this->objects->method('buildSearchQuery')->willReturn(['q' => 1]);
		$this->objects->method('searchObjectsPaginated')->willReturn(['results' => [$entity, 'junk']]);

		$page = $this->reader()->search(schema: 'template');

		self::assertSame(['results' => [['id' => 't-1', 'name' => 'Brief'], []], 'total' => 2], $page);
	}//end testSearchedEntitiesAreSerialised()
}//end class
