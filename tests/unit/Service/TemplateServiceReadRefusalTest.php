<?php

/**
 * Unit tests for how TemplateService answers a template the caller may not read
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/consumer-schema-authorization-audit/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateVersionService;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A template that OpenRegister's rights refuse reads exactly like an unknown id.
 */
#[CoversClass(TemplateService::class)]
#[UsesClass(OpenRegisterResolver::class)]
#[UsesClass(OpenRegisterAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\RegisterOptions::class)]
class TemplateServiceReadRefusalTest extends TestCase {

	/**
	 * The fake OpenRegister object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * Set up the object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);

	}//end setUp()

	/**
	 * The service over an object service whose find() raises the given error.
	 *
	 * @param \Throwable $raised What find() throws.
	 *
	 * @return TemplateService
	 */
	private function service(\Throwable $raised): TemplateService {
		$this->objectService->method('find')->willThrowException($raised);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objectService);

		return new TemplateService(
			new OpenRegisterAccess($apps, $container),
			new OpenRegisterResolver($this->settings()),
			$this->createMock(TemplateVersionService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IAppConfig::class)
		);

	}//end service()

	/**
	 * Settings naming the template register and schema.
	 *
	 * @return SettingsService
	 */
	private function settings(): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getAllSettings')->willReturn(
			['configuration' => ['template_register' => 'reg-t', 'template_schema' => 'sch-t']]
		);

		return $settings;

	}//end settings()

	/**
	 * What reading a template fails with: its message and code.
	 *
	 * @param \Throwable $raised What find() throws.
	 *
	 * @return array{0: string, 1: int}
	 */
	private function failureOf(\Throwable $raised): array {
		try {
			$this->service($raised)->getTemplate('tpl-1');
		} catch (Exception $e) {
			return [$e->getMessage(), (int) $e->getCode()];
		}

		$this->fail('Reading the template was expected to fail.');

	}//end failureOf()

	/**
	 * Another user's template is refused as not found.
	 *
	 * @return void
	 */
	public function testATemplateTheCallerMayNotReadIsNotFound(): void {
		[$message, $code] = $this->failureOf(new NotAuthorizedException());

		$this->assertSame('Template not found', $message);
		$this->assertSame(404, $code);

	}//end testATemplateTheCallerMayNotReadIsNotFound()

	/**
	 * The refusal does not reveal whether the id exists.
	 *
	 * @return void
	 */
	public function testARefusalAnswersLikeAnUnknownId(): void {
		$this->assertSame(
			$this->failureOf(new DoesNotExistException('nope')),
			$this->failureOf(new NotAuthorizedException('You may not read this template'))
		);

	}//end testARefusalAnswersLikeAnUnknownId()

	/**
	 * The template read asks for OpenRegister's rights: it never opts out of them.
	 *
	 * @return void
	 */
	public function testTheTemplateReadDoesNotOptOutOfRights(): void {
		$source = (string) file_get_contents(__DIR__ . '/../../../lib/Service/TemplateService.php');

		$this->assertStringNotContainsString('_rbac', $source);
		$this->assertStringNotContainsString('rbac: false', $source);

	}//end testTheTemplateReadDoesNotOptOutOfRights()
}//end class
