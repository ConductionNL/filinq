<?php

/**
 * Unit tests for RegistrationBootstrap: the boot-time settings import and the OpenRegister bindings that may fail.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\AppInfo
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use Exception;
use OCA\Filinq\AppInfo\InitializationGate;
use OCA\Filinq\AppInfo\OpenRegisterAutoloader;
use OCA\Filinq\AppInfo\RegistrationBootstrap;
use OCA\Filinq\EventListener\ListenerRegistrar;
use OCA\Filinq\EventListener\ObjectEventRegistrar;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\AppHost\Bootstrap;
use OCA\OpenRegister\AppHost\LeafRegistration;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Boot imports the settings only when the gate does not say they are current.
 */
#[CoversClass(RegistrationBootstrap::class)]
#[UsesClass(InitializationGate::class)]
#[UsesClass(ListenerRegistrar::class)]
#[UsesClass(ObjectEventRegistrar::class)]
#[UsesClass(OpenRegisterAutoloader::class)]
class RegistrationBootstrapTest extends TestCase {

	/**
	 * The settings file the gate reads, when a test writes one.
	 *
	 * @var string|null
	 */
	private ?string $settingsFile = null;

	/**
	 * Load the recording stubs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (class_exists(Bootstrap::class) === false) {
			require_once __DIR__ . '/../../stubs/openregister-apphost-bootstrap.stub.php';
		}

		if (class_exists(LeafRegistration::class) === false) {
			require_once __DIR__ . '/../../stubs/openregister-apphost-leafregistration.stub.php';
		}
	}//end setUp()

	/**
	 * Clear the stub switches and the settings file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (property_exists(Bootstrap::class, 'failWith') === true) {
			Bootstrap::$failWith = null;
			Bootstrap::$aliased = [];
		}

		if (property_exists(LeafRegistration::class, 'failWith') === true) {
			LeafRegistration::$failWith = null;
			LeafRegistration::$deepLinkListeners = [];
		}

		if ($this->settingsFile !== null) {
			@unlink($this->settingsFile);
			$this->settingsFile = null;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A container answering the given gate and settings service, plus what the listener registrar needs.
	 *
	 * @param mixed                      $gate     The gate, or a Throwable to throw for it.
	 * @param SettingsServiceInterface   $settings The settings service.
	 *
	 * @return ContainerInterface&MockObject The container.
	 */
	private function container(mixed $gate, SettingsServiceInterface $settings): ContainerInterface&MockObject {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$logger = $this->createMock(LoggerInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($gate, $settings, $dispatcher, $logger): mixed {
				if ($id === InitializationGate::class) {
					if ($gate instanceof \Throwable) {
						throw $gate;
					}

					return $gate;
				}

				return match ($id) {
					SettingsServiceInterface::class => $settings,
					IEventDispatcher::class => $dispatcher,
					LoggerInterface::class => $logger,
					default => throw new RuntimeException('unexpected ' . $id),
				};
			}
		);

		return $container;
	}//end container()

	/**
	 * A gate over a settings file at the given version, with the stored config answering current.
	 *
	 * @param string $stored The stored configuration version.
	 *
	 * @return InitializationGate The gate.
	 */
	private function gate(string $stored): InitializationGate {
		$this->settingsFile = sys_get_temp_dir() . '/filinq-register-' . uniqid() . '.json';
		file_put_contents($this->settingsFile, '{"info":{"version":"1.2.3"}}');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'configuration_version', 'object_type_bindings_version' => $stored,
				default => 'set',
			}
		);
		$cache = $this->createMock(ICacheFactory::class);
		$cache->method('createLocal')->willThrowException(new RuntimeException('no cache'));

		return new InitializationGate(config: $config, cacheFactory: $cache, settingsFile: $this->settingsFile);
	}//end gate()

	/**
	 * Current settings are not imported again.
	 *
	 * @return void
	 */
	public function testCurrentSettingsAreNotImportedAgain(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->expects($this->never())->method('initialize');

		(new RegistrationBootstrap())->boot(container: $this->container(gate: $this->gate(stored: '1.2.3'), settings: $settings), appName: 'filinq');
	}//end testCurrentSettingsAreNotImportedAgain()

	/**
	 * Outdated settings are imported.
	 *
	 * @return void
	 */
	public function testOutdatedSettingsAreImported(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->expects($this->once())->method('initialize')->willReturn([]);

		(new RegistrationBootstrap())->boot(container: $this->container(gate: $this->gate(stored: '1.0.0'), settings: $settings), appName: 'filinq');
	}//end testOutdatedSettingsAreImported()

	/**
	 * A gate that cannot answer imports as before, and an import failure does not break boot.
	 *
	 * @return void
	 */
	public function testAGateWithoutAnswerImportsAndAFailedImportIsSwallowed(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->expects($this->once())->method('initialize')->willThrowException(new Exception('register file broken'));

		(new RegistrationBootstrap())->boot(container: $this->container(gate: new RuntimeException('no gate'), settings: $settings), appName: 'filinq');
	}//end testAGateWithoutAnswerImportsAndAFailedImportIsSwallowed()

	/**
	 * An OpenRegister that refuses the store alias or the deep-link listener does not stop registration.
	 *
	 * @return void
	 */
	public function testAFailingOpenRegisterBindingIsSwallowed(): void {
		if (property_exists(Bootstrap::class, 'failWith') === false || property_exists(LeafRegistration::class, 'failWith') === false) {
			$this->markTestSkipped('A real OpenRegister is loaded; the failing stubs are not.');
		}

		// Earlier tests in the same process record their registrations in these statics.
		Bootstrap::$aliased = [];
		LeafRegistration::$deepLinkListeners = [];
		Bootstrap::$failWith = new \Error('older OpenRegister');
		LeafRegistration::$failWith = new \Error('no helper');
		$bootstrap = new RegistrationBootstrap();
		$context = $this->createMock(IRegistrationContext::class);

		(new ReflectionMethod(RegistrationBootstrap::class, 'bindStoreController'))->invoke($bootstrap, $context);
		(new ReflectionMethod(RegistrationBootstrap::class, 'bindDeepLinks'))->invoke($bootstrap, $context);

		$this->assertSame([], Bootstrap::$aliased);
		$this->assertSame([], LeafRegistration::$deepLinkListeners);
	}//end testAFailingOpenRegisterBindingIsSwallowed()
}//end class
