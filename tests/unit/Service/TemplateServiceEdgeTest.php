<?php

/**
 * Template service: entity answers, the head version, slugs and the publish lock.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/template-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use JsonSerializable;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateSlugResolver;
use OCA\Filinq\Service\TemplateVersionService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(TemplateService::class)]
#[UsesClass(OpenRegisterAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\RegisterOptions::class)]
class TemplateServiceEdgeTest extends TestCase {

	/**
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * @var TemplateVersionService&MockObject
	 */
	private TemplateVersionService&MockObject $versions;

	/**
	 * The service over OpenRegister doubles, as user anna.
	 *
	 * @param TemplateSlugResolver|null $slugs The slug resolver.
	 *
	 * @return TemplateService
	 */
	private function service(?TemplateSlugResolver $slugs = null): TemplateService {
		$this->objects  = $this->createMock(ObjectService::class);
		$this->versions = $this->createMock(TemplateVersionService::class);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$resolver = $this->createMock(OpenRegisterResolver::class);
		$resolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('30');

		return new TemplateService(
			new OpenRegisterAccess(apps: $apps, container: $container),
			$resolver,
			$this->versions,
			$session,
			$config,
			$slugs
		);
	}//end service()

	/**
	 * An entity serialising to these data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return JsonSerializable
	 */
	private function entity(array $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {
			/**
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * An entity answer is read through jsonSerialize() and carries the head version.
	 *
	 * @return void
	 */
	public function testAnEntityTemplateIsSerialisedWithItsVersion(): void {
		$service = $this->service();
		$this->objects->method('find')->willReturn($this->entity(data: ['id' => 't-1', 'name' => 'Brief', 'version' => 99]));
		$this->versions->method('getNextVersionNumber')->willReturn(3);

		$this->assertSame(['id' => 't-1', 'name' => 'Brief', 'version' => 3], $service->getTemplate(id: 't-1'));
	}//end testAnEntityTemplateIsSerialisedWithItsVersion()

	/**
	 * Asking for the head version answers the head without reading a snapshot.
	 *
	 * @return void
	 */
	public function testTheHeadVersionIsTheTemplate(): void {
		$service = $this->service();
		$this->objects->method('find')->willReturn(['id' => 't-1', 'name' => 'Brief']);
		$this->versions->method('getNextVersionNumber')->willReturn(3);
		$this->versions->expects($this->never())->method('getVersion');

		$this->assertSame(['id' => 't-1', 'name' => 'Brief', 'version' => 3], $service->getTemplateAtVersion(id: 't-1', version: 3));
	}//end testTheHeadVersionIsTheTemplate()

	/**
	 * A taken slug stops the create before anything is saved.
	 *
	 * @return void
	 */
	public function testATakenSlugStopsTheCreate(): void {
		$slugs = $this->createMock(TemplateSlugResolver::class);
		$slugs->expects($this->once())->method('assertAvailable')
			->with('dossiq', 'besluit', 'tenant-1')
			->willThrowException(new Exception('Slug taken', 409));
		$service = $this->service(slugs: $slugs);
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectExceptionCode(409);
		$service->createTemplate(data: ['namespace' => 'dossiq', 'name' => 'Besluit', 'content' => 'x', 'slug' => 'besluit', 'tenantId' => 'tenant-1']);
	}//end testATakenSlugStopsTheCreate()

	/**
	 * An update without a version answers an entity's data, without the version field stored.
	 *
	 * @return void
	 */
	public function testUpdateWithoutVersionSerialisesTheEntity(): void {
		$service = $this->service();
		$this->objects->method('find')->willReturn(['id' => 't-1', 'name' => 'Oud', 'namespace' => 'dossiq']);
		$this->versions->method('getNextVersionNumber')->willReturn(2);
		$this->objects->expects($this->once())->method('saveObject')
			->with(['id' => 't-1', 'name' => 'Nieuw', 'namespace' => 'dossiq'])
			->willReturn($this->entity(data: ['id' => 't-1', 'name' => 'Nieuw']));

		$this->assertSame(
			['id' => 't-1', 'name' => 'Nieuw'],
			$service->updateTemplateWithoutVersion(id: 't-1', data: ['name' => 'Nieuw', 'namespace' => 'other', 'version' => 7])
		);
	}//end testUpdateWithoutVersionSerialisesTheEntity()

	/**
	 * Publishing under another user's live lock is refused.
	 *
	 * @return void
	 */
	public function testPublishUnderAnotherUsersLockIsRefused(): void {
		$service = $this->service();
		$this->objects->method('find')->willReturn(['id' => 't-1', 'lockedBy' => 'bob', 'lockedAt' => (new \DateTime())->format('c')]);
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectExceptionCode(409);
		$this->expectExceptionMessage('Template is locked by another user');
		$service->publishTemplate(id: 't-1');
	}//end testPublishUnderAnotherUsersLockIsRefused()
}//end class
