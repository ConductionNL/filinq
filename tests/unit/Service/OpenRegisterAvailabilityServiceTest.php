<?php

/**
 * Unit tests for OpenRegisterAvailabilityService: the object service and the verification capability.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterAvailabilityService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * With OpenRegister installed its object service is served; an unresolvable file service verifies nothing.
 */
#[CoversClass(OpenRegisterAvailabilityService::class)]
class OpenRegisterAvailabilityServiceTest extends TestCase {

	/**
	 * The object service comes from the container; a file service that cannot be built answers false.
	 *
	 * @return void
	 */
	public function testInstalledOpenRegister(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['files', 'openregister']);
		$objects = $this->createMock(ObjectService::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects): object {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $objects;
				}

				throw new RuntimeException($id . ' cannot be built');
			}
		);
		$service = new OpenRegisterAvailabilityService(appManager: $apps, container: $container);

		$this->assertSame($objects, $service->getObjectService());
		$this->assertFalse($service->supportsVerification());
	}

	/**
	 * Not installed answers false; an installed release is compared against the manifest minimum.
	 *
	 * @return void
	 */
	public function testIsInstalledComparesTheReleaseWithTheManifestMinimum(): void {
		$absent = $this->createMock(IAppManager::class);
		$absent->method('isInstalled')->with('openregister')->willReturn(false);
		$absent->expects($this->never())->method('getAppVersion');
		$service = new OpenRegisterAvailabilityService(appManager: $absent, container: $this->createMock(ContainerInterface::class));
		$this->assertFalse($service->isInstalled());

		$old = $this->createMock(IAppManager::class);
		$old->method('isInstalled')->willReturn(true);
		$old->method('getAppVersion')->with('openregister')->willReturn('0.2.9');
		$service = new OpenRegisterAvailabilityService(appManager: $old, container: $this->createMock(ContainerInterface::class));
		$this->assertFalse($service->isInstalled());

		$new = $this->createMock(IAppManager::class);
		$new->method('isInstalled')->willReturn(true);
		$new->method('getAppVersion')->willReturn('9.0.0');
		$service = new OpenRegisterAvailabilityService(appManager: $new, container: $this->createMock(ContainerInterface::class));
		$this->assertTrue($service->isInstalled());
	}

	/**
	 * The minimum is read from openspec/manifest.yaml and memoised.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-the-manifest-pin-is-the-source-of-the-minimum-version
	 */
	public function testMinVersionComesFromTheManifest(): void {
		$manifest = (string) file_get_contents(dirname(__DIR__, 3) . '/openspec/manifest.yaml');
		preg_match('/openregister:\s*\n\s+minVersion:\s*"([^"]+)"/', $manifest, $m);
		$service = new OpenRegisterAvailabilityService(
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class)
		);

		$this->assertSame($m[1], $service->getMinVersion());
		$this->assertSame($m[1], $service->getMinVersion());
	}

	/**
	 * Without OpenRegister installed there is no object service and no transition engine.
	 *
	 * @return void
	 */
	public function testAbsentOpenRegisterServesNothing(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['files']);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$service = new OpenRegisterAvailabilityService(appManager: $apps, container: $container);

		$this->assertNull($service->getTransitionEngine());
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister service is not available.');
		$service->getObjectService();
	}

	/**
	 * The transition engine is served only when it resolves and exposes transitionAsSystem().
	 *
	 * @return void
	 */
	public function testTransitionEngineNeedsTransitionAsSystem(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('no engine'));
		$service = new OpenRegisterAvailabilityService(appManager: $apps, container: $failing);
		$this->assertNull($service->getTransitionEngine());

		$old = $this->createMock(ContainerInterface::class);
		$old->method('get')->with(OpenRegisterAvailabilityService::TRANSITION_ENGINE)->willReturn(new \stdClass());
		$service = new OpenRegisterAvailabilityService(appManager: $apps, container: $old);
		$this->assertNull($service->getTransitionEngine());

		$engine = new class {
			/**
			 * Stand-in transition.
			 *
			 * @return bool
			 */
			public function transitionAsSystem(): bool {
				return true;
			}
		};
		$current = $this->createMock(ContainerInterface::class);
		$current->method('get')->willReturn($engine);
		$service = new OpenRegisterAvailabilityService(appManager: $apps, container: $current);
		$this->assertSame($engine, $service->getTransitionEngine());
	}
}
