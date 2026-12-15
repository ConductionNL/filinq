<?php

/**
 * Application Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\AppInfo
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use OCA\Filinq\AppInfo\Application;
use OCA\Filinq\AppInfo\InitializationGate;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The application delegates registration and boot to the registration bootstrap.
 *
 * @covers \OCA\Filinq\AppInfo\Application
 * @uses \OCA\Filinq\AppInfo\ObservabilityRegistrar
 * @uses \OCA\Filinq\AppInfo\OpenRegisterAutoloader
 * @uses \OCA\Filinq\AppInfo\RegistrationBootstrap
 * @uses \OCA\Filinq\Dashboard\DashboardRegistrar
 * @uses \OCA\Filinq\EventListener\DocumentGenerationRegistrar
 * @uses \OCA\Filinq\EventListener\IntegrationLeafRegistrar
 * @uses \OCA\Filinq\EventListener\ListenerRegistrar
 * @uses \OCA\Filinq\EventListener\ObjectEventRegistrar
 * @uses \OCA\Filinq\EventListener\PdfUaEventRegistrar
 * @uses \OCA\Filinq\EventListener\SigningEventRegistrar
 * @uses \OCA\Filinq\Middleware\MiddlewareRegistrar
 * @uses \OCA\Filinq\Service\ContractBindings
 * @uses \OCA\Filinq\Service\Conversion\PdfConversionRegistrar
 * @uses \OCA\Filinq\Service\ServiceRegistrar
 */
class ApplicationTest extends TestCase {

	/**
	 * register() hands the context to the bootstrap, which registers services and listeners on it.
	 *
	 * @return void
	 */
	public function testRegisterRegistersOnTheContext(): void {
		$context = new class implements IRegistrationContext {
			/**
			 * Registration calls by member name.
			 *
			 * @var array<string, int>
			 */
			public array $calls = [];

			public function registerService(string $name, callable $factory, bool $shared = true): void {
				$this->calls['registerService'] = (($this->calls['registerService'] ?? 0) + 1);
			}

			public function registerAlias(string $alias, string $target): void {
				$this->calls['registerAlias'] = (($this->calls['registerAlias'] ?? 0) + 1);
			}

			public function registerServiceAlias(string $alias, string $target): void {
				$this->calls['registerServiceAlias'] = (($this->calls['registerServiceAlias'] ?? 0) + 1);
			}

			public function registerParameter(string $name, mixed $value): void {
				$this->calls['registerParameter'] = (($this->calls['registerParameter'] ?? 0) + 1);
			}

			public function registerEventListener(string $event, string $listener, int $priority = 0): void {
				$this->calls['registerEventListener'] = (($this->calls['registerEventListener'] ?? 0) + 1);
			}

			/**
			 * Every other registration member, counted.
			 *
			 * @param string            $name      The member.
			 * @param array<int, mixed> $arguments Its arguments.
			 *
			 * @return void
			 */
			public function __call(string $name, array $arguments): void {
				unset($arguments);
				$this->calls[$name] = (($this->calls[$name] ?? 0) + 1);
			}
		};

		(new Application())->register(context: $context);

		self::assertGreaterThan(0, ($context->calls['registerService'] ?? 0));
		self::assertGreaterThan(0, ($context->calls['registerEventListener'] ?? 0));
	}//end testRegisterRegistersOnTheContext()

	/**
	 * boot() initialises the settings when the initialization gate cannot answer.
	 *
	 * @return void
	 */
	public function testBootInitialisesTheSettings(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->expects(self::once())->method('initialize');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($settings): mixed {
				return match ($id) {
					IEventDispatcher::class => $this->createMock(IEventDispatcher::class),
					LoggerInterface::class => $this->createMock(LoggerInterface::class),
					SettingsServiceInterface::class => $settings,
					InitializationGate::class => throw new RuntimeException('no gate'),
					default => throw new RuntimeException('unexpected ' . $id),
				};
			}
		);
		$context = $this->createMock(IBootContext::class);
		$context->method('getServerContainer')->willReturn($container);

		(new Application())->boot(context: $context);
	}//end testBootInitialisesTheSettings()
}//end class
