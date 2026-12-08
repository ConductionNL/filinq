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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * With OpenRegister installed its object service is served; an unresolvable file service verifies nothing.
 *
 * @covers \OCA\Filinq\Service\OpenRegisterAvailabilityService
 */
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
}
