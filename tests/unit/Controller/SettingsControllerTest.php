<?php

/**
 * Unit tests for SettingsController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\BackgroundJob\IntegrityScanJob;
use OCA\Filinq\Controller\SettingsController;
use OCA\Filinq\Controller\Support\AppConfiguration;
use OCA\Filinq\Controller\Support\SettingsBackends;
use OCA\Filinq\Service\IntegrityScanService;
use OCA\Filinq\Service\AnonymiserBackendStateClient;
use OCA\Filinq\Tests\Unit\Service\DetectionStates;
use OCA\Filinq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Unit tests for SettingsController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class SettingsControllerTest extends TestCase {

	/**
	 * Test source file exists
	 *
	 * @return void
	 */
	public function testSourceFileExists(): void {
		$this->assertFileExists(
			__DIR__ . '/../../../lib/Controller/SettingsController.php'
		);

	}//end testSourceFileExists()

	/**
	 * Test file contains class declaration
	 *
	 * @return void
	 */
	public function testFileContainsClassDeclaration(): void {
		$content = file_get_contents(__DIR__ . '/../../../lib/Controller/SettingsController.php');
		$this->assertStringContainsString('class SettingsController', $content);

	}//end testFileContainsClassDeclaration()

	/**
	 * Test file contains index method
	 *
	 * @return void
	 */
	public function testFileContainsIndexMethod(): void {
		$content = file_get_contents(__DIR__ . '/../../../lib/Controller/SettingsController.php');
		$this->assertStringContainsString('function index()', $content);

	}//end testFileContainsIndexMethod()

	/**
	 * Test file contains create method
	 *
	 * @return void
	 */
	public function testFileContainsCreateMethod(): void {
		$content = file_get_contents(__DIR__ . '/../../../lib/Controller/SettingsController.php');
		$this->assertStringContainsString('function create()', $content);

	}//end testFileContainsCreateMethod()

	/**
	 * `settings#update` (PUT /api/settings) is part of the canonical AppHost
	 * route table that `Routes::standard()` ships for EVERY app. This class had
	 * no `update()`, so the route resolved here and blew up on dispatch. It is
	 * the same admin-guarded write path as `create()`.
	 *
	 * @return void
	 */
	public function testUpdateWritesSettingsForAnAdmin(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->expects($this->once())
			->method('updateSettings')
			->willReturn(['grondslag' => 'AVG-6.1.c']);

		$response = $this->controller(settingsService: $settingsService)->update();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['grondslag' => 'AVG-6.1.c'], $response->getData());

	}//end testUpdateWritesSettingsForAnAdmin()

	/**
	 * `settings#load` (POST /api/settings/load) — likewise routed for every app
	 * and likewise missing here. Re-runs register/schema initialisation.
	 *
	 * @return void
	 */
	public function testLoadReinitialisesTheRegisterForAnAdmin(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->expects($this->once())
			->method('initialize')
			->willReturn(['success' => true]);

		$response = $this->controller(settingsService: $settingsService)->load();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());

	}//end testLoadReinitialisesTheRegisterForAnAdmin()

	/**
	 * A non-admin gets 403 and NOTHING is initialised — the body gate, not just
	 * the attribute, has to hold.
	 *
	 * @return void
	 */
	public function testLoadIsRefusedForANonAdmin(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->expects($this->never())->method('initialize');

		$response = $this->controller(settingsService: $settingsService, isAdmin: false)->load();

		$this->assertSame(403, $response->getStatus());

	}//end testLoadIsRefusedForANonAdmin()

	/**
	 * With no session at all the answer is 401, and nothing is initialised.
	 *
	 * @return void
	 */
	public function testLoadIsRefusedWithoutASession(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->expects($this->never())->method('initialize');

		$response = $this->controller(settingsService: $settingsService, user: null)->load();

		$this->assertSame(401, $response->getStatus());

	}//end testLoadIsRefusedWithoutASession()

	/**
	 * A non-admin gets the same 403 from create(), and nothing is written.
	 *
	 * @return void
	 */
	public function testCreateIsRefusedForANonAdmin(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->expects($this->never())->method('updateSettings');

		$response = $this->controller(settingsService: $settingsService, isAdmin: false)->create();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Admin privileges required'], $response->getData());

	}//end testCreateIsRefusedForANonAdmin()

	/**
	 * Without a session create() answers 401 and asks no admin question.
	 *
	 * @return void
	 */
	public function testCreateIsRefusedWithoutASession(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->expects($this->never())->method('updateSettings');

		$response = $this->controller(settingsService: $settingsService, user: null)->create();

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());

	}//end testCreateIsRefusedWithoutASession()

	/**
	 * The 403 body of load() names what is missing.
	 *
	 * @return void
	 */
	public function testLoadRefusalNamesTheMissingPrivilege(): void {
		$response = $this->controller(settingsService: $this->createMock(SettingsService::class), isAdmin: false)->load();

		$this->assertSame(['error' => 'Admin privileges required'], $response->getData());

	}//end testLoadRefusalNamesTheMissingPrivilege()

	/**
	 * The provider picker learns whether LibreSign can sign.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-2.2
	 */
	public function testIndexSaysWhetherLibreSignIsAvailable(): void {
		foreach ([true, false] as $enabled) {
			$appManager = $this->createMock(IAppManager::class);
			$appManager->method('getInstalledApps')->willReturn([]);
			$appManager->method('isEnabledForAnyone')->willReturnCallback(
				static fn (string $appId): bool => $appId === 'libresign' && $enabled
			);
			$settingsService = $this->createMock(SettingsService::class);
			$settingsService->method('getAllSettings')->willReturn([]);

			$data = $this->controller(settingsService: $settingsService, appManager: $appManager)->index()->getData();

			$this->assertSame($enabled, $data['libresignAvailable']);
		}

	}//end testIndexSaysWhetherLibreSignIsAvailable()

	/**
	 * 🔴 ONLY `?include=registers` LISTS THE REGISTERS. The admin settings page
	 * asks for them; every other page reads the settings without, so the
	 * ~300 KB register list is not built or sent on each app page load.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function testIndexListsTheRegistersOnlyWhenIncluded(): void {
		foreach (['registers' => true, 'registers, other' => true, '' => false, 'other' => false] as $include => $expected) {
			$request = $this->createMock(originalClassName: IRequest::class);
			$request->method('getParam')->willReturnMap([['include', '', (string) $include]]);
			$settingsService = $this->createMock(originalClassName: SettingsService::class);
			$settingsService->method('getAllSettings')->willReturn(['availableRegisters' => []]);
			$calls = $this->never();
			$want = [];
			if ($expected === true) {
				$calls = $this->once();
				$want = [['id' => 7]];
			}

			$settingsService->expects($calls)->method('getAvailableRegisters')->willReturn([['id' => 7]]);

			$data = $this->controller(settingsService: $settingsService, request: $request)->index()->getData();

			$this->assertSame(expected: $want, actual: $data['availableRegisters'], message: (string) $include);
		}

	}//end testIndexListsTheRegistersOnlyWhenIncluded()

	/**
	 * The settings surface names the backend OpenRegister reports, and warns
	 * only when it is weaker than a real detector, or missing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-4
	 */
	public function testTheAdminWarningSaysWhatIsActuallyConfigured(): void {
		$cases = [
			'openanonymiser' => [
				DetectionStates::orState(
					enabled: true,
					active: 'openanonymiser',
					effective: 'openanonymiser',
					available: ['openanonymiser' => true]
				),
				null,
				false,
			],
			'regex' => [DetectionStates::orState(enabled: true, active: 'regex', effective: 'regex'), 'regex', true],
			'unknown' => [null, 'unknown', true],
			'disabled' => [DetectionStates::orState(enabled: false, active: 'regex', effective: 'regex'), 'disabled', true],
		];

		foreach ($cases as $name => [$state, $warning, $shown]) {
			$settingsService = $this->createMock(SettingsService::class);
			$settingsService->method('getAllSettings')->willReturn([]);
			$appManager = $this->createMock(IAppManager::class);
			$appManager->method('getInstalledApps')->willReturn([]);

			$backend = $this->controller(
				settingsService: $settingsService,
				appManager: $appManager,
				backendClient: DetectionStates::clientOver($state)
			)->index()->getData()['anonymiserBackend'];

			$this->assertSame($warning, $backend['warning'], $name);
			$this->assertSame($shown, $backend['showWarning'], $name);
			$this->assertArrayNotHasKey('method', $backend, $name);
			if ($state !== null) {
				$this->assertSame($state->effectiveMethod, $backend['effectiveMethod'], $name);
			}
		}

	}//end testTheAdminWarningSaysWhatIsActuallyConfigured()

	/**
	 * Build a SettingsController over doubles.
	 *
	 * @param SettingsService $settingsService The settings service double.
	 * @param bool $isAdmin Whether the acting user is an admin.
	 * @param string|null $user UID of the acting user, or null for no session.
	 *
	 * @return SettingsController The controller under test.
	 */
	private function controller(
		SettingsService $settingsService,
		bool $isAdmin = true,
		?string $user = 'alice',
		?IAppManager $appManager = null,
		?AnonymiserBackendStateClient $backendClient = null,
		?IRequest $request = null,
	): SettingsController {
		$userSession = $this->createMock(IUserSession::class);
		if ($user === null) {
			$userSession->method('getUser')->willReturn(null);
		} else {
			$actingUser = $this->createMock(IUser::class);
			$actingUser->method('getUID')->willReturn($user);
			$userSession->method('getUser')->willReturn($actingUser);
		}

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);

		if ($request === null) {
			$request = $this->createMock(originalClassName: IRequest::class);
			$request->method('getParams')->willReturn(['grondslag' => 'AVG-6.1.c']);
		}

		return new SettingsController(
			$request,
			new AppConfiguration(apps: ($appManager ?? $this->createMock(IAppManager::class)), config: $this->createMock(IConfig::class)),
			new \OCA\Filinq\Service\CurrentCaller($userSession, $groupManager),
			new NullLogger(),
			new SettingsBackends(settings: $settingsService, anonymiser: ($backendClient ?? $this->createMock(AnonymiserBackendStateClient::class)), integrityScan: $this->createMock(IntegrityScanService::class), integrityNotices: $this->createMock(IntegrityScanJob::class))
		);

	}//end controller()

}//end class
