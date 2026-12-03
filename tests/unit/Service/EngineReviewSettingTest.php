<?php

/**
 * filinq's checked gate setting shows OpenRegister's `anonymisation.requireReview` (REQ-RWB-02).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterAvailabilityService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * Tests for OpenRegisterAvailabilityService::requiresReview().
 */
class EngineReviewSettingTest extends TestCase {

	/**
	 * The availability service over an OpenRegister whose redaction settings are this object.
	 *
	 * @param bool        $installed Whether OpenRegister is installed.
	 * @param object|null $settings  The settings, null when they cannot be resolved.
	 *
	 * @return OpenRegisterAvailabilityService
	 */
	private function engine(bool $installed, ?object $settings): OpenRegisterAvailabilityService {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(value: array_filter(array: ['openregister'], callback: fn (): bool => $installed));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($settings): object {
				if ($id !== 'OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface' || $settings === null) {
					throw new RuntimeException('not found: '.$id);
				}

				return $settings;
			}
		);

		return new OpenRegisterAvailabilityService(appManager: $apps, container: $container);
	}//end engine()

	/**
	 * OpenRegister's redaction settings with review on or off.
	 *
	 * @param bool $on Whether review is required.
	 *
	 * @return object
	 */
	private static function settings(bool $on): object {
		return new class ($on) {
			/**
			 * Constructor.
			 *
			 * @param bool $on Whether review is required.
			 */
			public function __construct(private bool $on) {
			}

			/**
			 * Whether review is required.
			 *
			 * @return bool
			 */
			public function requireReview(): bool {
				return $this->on;
			}
		};
	}//end settings()

	/**
	 * On, off, and unknown when OpenRegister is absent, unresolvable or without the setting.
	 *
	 * @return void
	 */
	public function testTheGateIsReadFromTheEngine(): void {
		$this->assertTrue(condition: $this->engine(installed: true, settings: self::settings(on: true))->requiresReview());
		$this->assertFalse(condition: $this->engine(installed: true, settings: self::settings(on: false))->requiresReview());
		$this->assertNull(actual: $this->engine(installed: false, settings: self::settings(on: true))->requiresReview());
		$this->assertNull(actual: $this->engine(installed: true, settings: null)->requiresReview());
		$this->assertNull(actual: $this->engine(installed: true, settings: new stdClass())->requiresReview());
	}//end testTheGateIsReadFromTheEngine()
}//end class
