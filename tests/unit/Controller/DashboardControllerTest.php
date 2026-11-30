<?php

/**
 * Wire-contract tests for DashboardController
 *
 * Covers `GET /` (dashboard#page) and the Vue history-mode catch-all
 * `GET /{path}` (dashboard#catchAll). Both must answer HTTP 200 with a
 * TemplateResponse that renders the `index` template of the `filinq` app —
 * the SPA host that info.xml navigation and every dashboard widget link to.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\DashboardController;
use OCA\Filinq\Controller\SettingsController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for the SPA host endpoints.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class DashboardControllerTest extends TestCase {

	/**
	 * Controller under test.
	 *
	 * @var DashboardController
	 */
	private DashboardController $controller;

	/**
	 * Initial state service.
	 *
	 * @var IInitialState&MockObject
	 */
	private IInitialState&MockObject $initialState;

	/**
	 * Container the settings controller is resolved from.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Set up the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->initialState = $this->createMock(originalClassName: IInitialState::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $this->initialState,
			container: $this->container
		);

	}//end setUp()

	/**
	 * Render the page and return the lazy `settings` initial state's value.
	 *
	 * @return mixed What the lazy closure answers.
	 */
	private function renderedSettingsState(): mixed {
		$closure = null;
		$this->initialState->expects($this->once())
			->method('provideLazyInitialState')
			->with('settings', $this->isInstanceOf(className: \Closure::class))
			->willReturnCallback(function (string $key, \Closure $fn) use (&$closure): void {
				$closure = $fn;
			});

		$this->controller->page();

		return $closure();

	}//end renderedSettingsState()

	/**
	 * The page hands the SPA the api/settings payload, so the store skips the request.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
	 *
	 * @return void
	 */
	public function testPageProvidesTheSettingsPayloadAsInitialState(): void {
		$payload = ['enable_contract_term_extraction' => true, 'isAdmin' => false, 'openRegisters' => true];
		$settings = $this->createMock(originalClassName: SettingsController::class);
		$settings->method('index')->willReturn(new JSONResponse($payload));
		$this->container->method('get')->with(SettingsController::class)->willReturn($settings);

		$this->assertSame(expected: $payload, actual: $this->renderedSettingsState());

	}//end testPageProvidesTheSettingsPayloadAsInitialState()

	/**
	 * A failed settings read leaves the state null, so the page falls back to the request.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
	 *
	 * @return void
	 */
	public function testFailedSettingsReadGivesNullState(): void {
		$settings = $this->createMock(originalClassName: SettingsController::class);
		$settings->method('index')->willReturn(new JSONResponse(['error' => 'x'], Http::STATUS_INTERNAL_SERVER_ERROR));
		$this->container->method('get')->willReturn($settings);

		$this->assertNull(actual: $this->renderedSettingsState());

	}//end testFailedSettingsReadGivesNullState()

	/**
	 * A settings controller that cannot be built (OpenRegister missing) never breaks the page.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
	 *
	 * @return void
	 */
	public function testUnresolvableSettingsControllerGivesNullState(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('no openregister'));

		$this->assertNull(actual: $this->renderedSettingsState());

	}//end testUnresolvableSettingsControllerGivesNullState()

	/**
	 * `dashboard#page` renders the filinq `index` template with HTTP 200.
	 *
	 * @return void
	 */
	public function testPageRendersIndexTemplate(): void {
		$response = $this->controller->page();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame('filinq', $response->getApp());

	}//end testPageRendersIndexTemplate()

	/**
	 * `dashboard#catchAll` serves the same SPA host, so a deep link such as
	 * `/apps/filinq/templates/abc` boots the Vue router instead of 404ing.
	 *
	 * @return void
	 */
	public function testCatchAllServesTheSameSpaHost(): void {
		$response = $this->controller->catchAll();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame('filinq', $response->getApp());

	}//end testCatchAllServesTheSameSpaHost()

	/**
	 * The catch-all is defined as a delegate of `page()`, so the two responses
	 * must be interchangeable — a divergence here means a deep link renders a
	 * different document than the app root.
	 *
	 * @return void
	 */
	public function testCatchAllMatchesPageResponse(): void {
		$page = $this->controller->page();
		$catchAll = $this->controller->catchAll();

		$this->assertSame($page->getTemplateName(), $catchAll->getTemplateName());
		$this->assertSame($page->getApp(), $catchAll->getApp());
		$this->assertSame($page->getStatus(), $catchAll->getStatus());
		$this->assertSame($page->getRenderAs(), $catchAll->getRenderAs());

	}//end testCatchAllMatchesPageResponse()

}//end class
