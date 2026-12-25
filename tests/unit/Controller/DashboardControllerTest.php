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
use OCA\Filinq\Controller\PreferencesController;
use OCA\Filinq\Controller\SettingsController;
use OCA\Filinq\Controller\SetupController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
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
		return $this->renderedState(key: 'settings');

	}//end renderedSettingsState()

	/**
	 * Render the page and evaluate the lazy initial state it provides under one key.
	 *
	 * @param string $key The initial-state key.
	 *
	 * @return mixed The value the page hands the SPA under that key.
	 */
	private function renderedState(string $key): mixed {
		$closures = [];
		$this->initialState->method('provideLazyInitialState')
			->willReturnCallback(function (string $name, \Closure $fn) use (&$closures): void {
				$closures[$name] = $fn;
			});

		$this->controller->page();

		$this->assertSame(expected: ['settings', 'setup_status', 'walkthrough_preferences', 'user_preferences'], actual: array_keys($closures));

		return $closures[$key]();

	}//end renderedState()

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
	 * A successful settings read whose body is not a key/value payload leaves the state null.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
	 *
	 * @return void
	 */
	public function testANonArraySettingsBodyGivesNullState(): void {
		$settings = $this->createMock(originalClassName: SettingsController::class);
		$settings->method('index')->willReturn(new JSONResponse('ok'));
		$this->container->method('get')->willReturn($settings);

		$this->assertNull(actual: $this->renderedSettingsState());

	}//end testANonArraySettingsBodyGivesNullState()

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
	 * Wire the container to answer an administrator (or not) and the setup controller's status.
	 *
	 * @param bool                $isAdmin Whether the signed-in user is an administrator.
	 * @param JSONResponse|null   $status  What the setup controller's status() answers.
	 * @param bool                $noUser  True for a render without a signed-in user.
	 *
	 * @return void
	 */
	private function wireSetup(bool $isAdmin, ?JSONResponse $status, bool $noUser=false): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$signedIn = $user;
		if ($noUser === true) {
			$signedIn = null;
		}

		$session->method('getUser')->willReturn($signedIn);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->with('sanne')->willReturn($isAdmin);
		$setup = $this->createMock(originalClassName: SetupController::class);
		if ($status !== null) {
			$setup->method('status')->willReturn($status);
		}

		$this->container->method('get')->willReturnMap(
			[
				[IUserSession::class, $session],
				[IGroupManager::class, $groups],
				[SetupController::class, $setup],
			]
		);

	}//end wireSetup()

	/**
	 * An administrator's page carries the setup status document, so the shell skips GET /api/setup/status.
	 *
	 * @return void
	 */
	public function testAnAdministratorsPageCarriesTheSetupStatus(): void {
		$document = ['version' => 1, 'completed' => true, 'steps' => ['welcome' => ['done' => true]]];
		$this->wireSetup(isAdmin: true, status: new JSONResponse($document));

		$this->assertSame(expected: $document, actual: $this->renderedState(key: 'setup_status'));

	}//end testAnAdministratorsPageCarriesTheSetupStatus()

	/**
	 * Anyone else is left to ask the endpoint: no document in their page.
	 *
	 * @return void
	 */
	public function testAnOrdinaryUsersPageCarriesNoSetupStatus(): void {
		$this->wireSetup(isAdmin: false, status: new JSONResponse(['version' => 1]));

		$this->assertNull(actual: $this->renderedState(key: 'setup_status'));

	}//end testAnOrdinaryUsersPageCarriesNoSetupStatus()

	/**
	 * Nobody signed in carries nothing.
	 *
	 * @return void
	 */
	public function testNobodySignedInCarriesNoSetupStatus(): void {
		$this->wireSetup(isAdmin: true, status: new JSONResponse(['version' => 1]), noUser: true);

		$this->assertNull(actual: $this->renderedState(key: 'setup_status'));

	}//end testNobodySignedInCarriesNoSetupStatus()

	/**
	 * A failing or non-OK status read never fails the page: the shell asks the endpoint.
	 *
	 * @return void
	 */
	public function testAFailedSetupStatusReadCarriesNothing(): void {
		$this->wireSetup(isAdmin: true, status: new JSONResponse(['message' => 'no'], 500));
		$this->assertNull(actual: $this->renderedState(key: 'setup_status'));

	}//end testAFailedSetupStatusReadCarriesNothing()

	/**
	 * The page carries the two walkthrough preferences the shell reads, read
	 * through the preferences endpoint under the manifest's completion key.
	 *
	 * @return void
	 */
	public function testPageProvidesTheWalkthroughPreferencesAsInitialState(): void {
		$asked = [];
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->method('getPreference')->willReturnCallback(
			function (string $key) use (&$asked): JSONResponse {
				$asked[] = $key;
				$stored  = ['walkthrough_completed_version' => '0.2.40'];

				return new JSONResponse(['value' => ($stored[$key] ?? null)]);
			}
		);
		$this->container->method('get')->with(PreferencesController::class)->willReturn($preferences);

		$this->assertSame(expected: ['seen' => '0.2.40', 'progress' => null], actual: $this->renderedState(key: 'walkthrough_preferences'));
		$this->assertSame(expected: ['walkthrough_completed_version', 'walkthrough_completed_version-progress'], actual: $asked);

	}//end testPageProvidesTheWalkthroughPreferencesAsInitialState()

	/**
	 * The page carries every stored preference as user_preferences, an object even when empty; a failure or nobody carries null.
	 *
	 * @return void
	 */
	public function testPageProvidesTheStoredPreferencesAsInitialState(): void {
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->method('storedPreferences')->willReturn(['cnsavedviewmenu' => '{"views":[]}']);
		$this->container->method('get')->with(PreferencesController::class)->willReturn($preferences);

		$this->assertEquals(expected: ['values' => (object)['cnsavedviewmenu' => '{"views":[]}']], actual: $this->renderedState(key: 'user_preferences'));

	}//end testPageProvidesTheStoredPreferencesAsInitialState()

	/**
	 * Nobody signed in, or an unresolvable controller, carries no user preferences.
	 *
	 * @return void
	 */
	public function testNoStoredPreferencesCarriesNothing(): void {
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->method('storedPreferences')->willReturn(null);
		$this->container->method('get')->willReturn($preferences);

		$this->assertNull(actual: $this->renderedState(key: 'user_preferences'));

	}//end testNoStoredPreferencesCarriesNothing()

	/**
	 * A failed preference read carries nothing, so the shell asks the endpoint as before.
	 *
	 * @return void
	 */
	public function testAFailedPreferenceReadCarriesNoWalkthroughState(): void {
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->method('getPreference')->willReturn(new JSONResponse(['message' => 'Not logged in'], Http::STATUS_UNAUTHORIZED));
		$this->container->method('get')->willReturn($preferences);

		$this->assertNull(actual: $this->renderedState(key: 'walkthrough_preferences'));

	}//end testAFailedPreferenceReadCarriesNoWalkthroughState()

	/**
	 * An unresolvable preferences controller carries nothing.
	 *
	 * @return void
	 */
	public function testUnresolvablePreferencesControllerCarriesNoWalkthroughState(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('no container'));

		$this->assertNull(actual: $this->renderedState(key: 'walkthrough_preferences'));

	}//end testUnresolvablePreferencesControllerCarriesNoWalkthroughState()

	/**
	 * The key the page reads is the walkthrough's completion key in the manifest.
	 *
	 * @return void
	 */
	public function testTheWalkthroughKeyIsTheManifestsCompletionKey(): void {
		$manifest = json_decode((string) file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);

		$this->assertSame(expected: DashboardController::WALKTHROUGH_KEY, actual: $manifest['walkthrough']['completionConfigKey'] ?? null);

	}//end testTheWalkthroughKeyIsTheManifestsCompletionKey()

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
