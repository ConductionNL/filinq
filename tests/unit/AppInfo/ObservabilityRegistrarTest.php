<?php

/**
 * Unit tests for the registration of the AppHost metrics engine.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\AppInfo
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use Closure;
use OCA\Filinq\AppInfo\MetricsEngineFactory;
use OCA\Filinq\AppInfo\ObservabilityRegistrar;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\ICacheFactory;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../../stubs/OpenRegisterObservabilityStubs.php';

/**
 * The engine is registered under its own name, built only when asked for.
 */
#[CoversClass(ObservabilityRegistrar::class)]
#[UsesClass(MetricsEngineFactory::class)]
class ObservabilityRegistrarTest extends TestCase {

	/**
	 * The factory is registered lazily and builds the engine from the container on get().
	 *
	 * @return void
	 */
	public function testTheEngineIsBuiltOnlyWhenAskedFor(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerService')->willReturnCallback(
			static function (string $name, Closure $factory) use (&$registered): void {
				$registered[$name] = $factory;
			}
		);

		$asked = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked): object {
				$asked[] = $id;
				return match ($id) {
					ICacheFactory::class => $this->createMock(ICacheFactory::class),
					IConfig::class => $this->createMock(IConfig::class),
					LoggerInterface::class => $this->createMock(LoggerInterface::class),
					default => new \stdClass(),
				};
			}
		);

		(new ObservabilityRegistrar())->register(context: $context);

		$name = 'OCA\\OpenRegister\\AppHost\\Observability\\MetricsEngine';
		$this->assertSame([$name], array_keys($registered));
		$this->assertSame([], $asked);

		$engine = $registered[$name]($container);

		$this->assertInstanceOf(MetricsEngine::class, $engine);
		$this->assertContains(LoggerInterface::class, $asked);
	}//end testTheEngineIsBuiltOnlyWhenAskedFor()
}//end class
