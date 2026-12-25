<?php

/**
 * Filinq Dashboard Controller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SPA host: renders the SPA from `templates/index.php` and serves the Vue
 * history-mode catch-all. Behaviourally identical to the OpenRegister AppHost
 * `GenericDashboardController` it used to subclass, but implemented locally and
 * depending on nothing outside Filinq and OCP. The conventional
 * `dashboard#page` route resolves to this concrete
 * `OCA\Filinq\Controller\DashboardController`, making the route name
 * `filinq.dashboard.page` that the navigation (info.xml) and dashboard widgets
 * link to resolvable.
 *
 * ⚠️ DO NOT "simplify" this back into a subclass of the AppHost generic.
 * Nextcloud's router `ReflectionClass()`es every file in `lib/Controller/` while
 * MATCHING a route, so an unresolvable parent makes EVERY route in Filinq
 * return HTTP 500 — including routes with no OpenRegister involvement at all.
 * Filinq does not declare `<app>openregister</app>`, so an admin can create
 * exactly that configuration. `extends` is resolved by the AUTOLOADER, not the
 * DI container, so no amount of lazy registration can rescue it, and the few
 * lines below are cheaper than a whole-app outage. See decidesk#377 / #388.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://filinq.conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Controller for the main Filinq SPA page.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The page host reads the settings, setup status and preferences
 * it hands the page from their own controllers, so the page needs no request for them.
 */
class DashboardController extends Controller {
	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';

	/**
	 * Constructor.
	 *
	 * Supplies the filinq app id so Nextcloud's DI can auto-wire this
	 * controller.
	 *
	 * @param IRequest           $request      HTTP request.
	 * @param IInitialState      $initialState Hands the page the settings it would otherwise fetch.
	 * @param ContainerInterface $container    Resolves the settings controller only when the page renders.
	 */
	public function __construct(
		IRequest $request,
		private readonly IInitialState $initialState,
		private readonly ContainerInterface $container,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Render the main SPA page from `templates/index.php`.
	 *
	 * `#[NoAdminRequired]` / `#[NoCSRFRequired]` were previously INHERITED from
	 * the AppHost generic; they are declared explicitly here so the auth posture
	 * is byte-for-byte unchanged by dropping the inheritance.
	 *
	 * @return TemplateResponse The rendered Filinq index template.
	 *
	 * @spec openspec/specs/adopt-apphost/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function page(): TemplateResponse {
		return $this->renderIndex();
	}//end page()

	/**
	 * Serve the SPA for deep links (Vue history mode). Delegates to {@see page()}.
	 *
	 * @return TemplateResponse The rendered Filinq index template.
	 *
	 * @spec openspec/specs/adopt-apphost/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function catchAll(): TemplateResponse {
		return $this->page();
	}//end catchAll()

	/**
	 * Build the `index` TemplateResponse.
	 *
	 * The page gets the `GET /api/settings` payload as lazy initial state, so
	 * the store starts without that request (ADR-124 speed budget). The state
	 * is only computed when the template renders. The two walkthrough
	 * preferences the shell reads on every page come the same way.
	 *
	 * @return TemplateResponse The rendered Filinq index template.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	protected function renderIndex(): TemplateResponse {
		$this->initialState->provideLazyInitialState('settings', fn (): ?array => $this->settingsPayload());
		// Speed: an administrator's page carries the setup status, so the shell skips GET /api/setup/status.
		$this->initialState->provideLazyInitialState('setup_status', fn (): ?array => $this->setupStatusPayload());
		$this->initialState->provideLazyInitialState('walkthrough_preferences', fn (): ?array => $this->walkthroughPreferences());
		$this->initialState->provideLazyInitialState('user_preferences', fn (): ?array => $this->userPreferences());

		return new TemplateResponse($this->appName, 'index');
	}//end renderIndex()

	/**
	 * The payload `GET /api/settings` answers this user, or null when it fails.
	 *
	 * Resolved through the container at render time: the settings controller
	 * needs services this SPA host must not depend on to construct (see the
	 * class doc). Null means the page falls back to the request.
	 *
	 * @return array<string, mixed>|null The settings payload, or null.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
	 */
	private function settingsPayload(): ?array {
		try {
			$response = $this->container->get(SettingsController::class)->index();
		} catch (Throwable) {
			return null;
		}

		return $this->okArrayData(response: $response);
	}//end settingsPayload()

	/**
	 * The document `GET /api/setup/status` answers an administrator, or null for anyone else or on failure.
	 *
	 * The shell (nextcloud-vue useSetupStatus) reads `setup_status` before it asks the endpoint. Only a full
	 * administrator gets it: anyone else, a delegated admin included, is left to ask the endpoint, which decides.
	 * Resolved through the container at render time, like the settings payload. Null means the shell asks.
	 *
	 * @return array<string, mixed>|null The status document, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function setupStatusPayload(): ?array {
		try {
			if ($this->currentUserIsAdmin() === false) {
				return null;
			}

			$response = $this->container->get(SetupController::class)->status();
		} catch (Throwable) {
			return null;
		}

		return $this->okArrayData(response: $response);
	}//end setupStatusPayload()

	/**
	 * Whether the signed-in user is a full administrator.
	 *
	 * Resolved through the container at render time. A delegated admin is not a full administrator.
	 *
	 * @return bool True for a signed-in member of the admin group.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function currentUserIsAdmin(): bool {
		$user = $this->container->get(IUserSession::class)->getUser();
		if ($user === null) {
			return false;
		}

		return $this->container->get(IGroupManager::class)->isAdmin($user->getUID()) === true;
	}//end currentUserIsAdmin()

	/**
	 * The data of a 200 response when it is an array, or null otherwise.
	 *
	 * @param JSONResponse $response The response an endpoint answered.
	 *
	 * @return array<string, mixed>|null The response data, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function okArrayData(JSONResponse $response): ?array {
		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end okArrayData()

	/**
	 * The two walkthrough preferences the shell reads on every page, or null when either read fails.
	 *
	 * The CnAppRoot of nextcloud-vue reads `walkthrough_preferences` (`{seen,
	 * progress}`, each the stored value or null) before it asks `GET
	 * /api/preferences/{key}` for them; carried here, those two requests leave
	 * the page's boot burst. Read through the preferences controller, so the
	 * key sanitising and the signed-in user are the endpoint's own. Null means
	 * the shell asks the endpoint as before.
	 *
	 * @return array{seen: string|null, progress: string|null}|null The preferences, or null.
	 *
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	private function walkthroughPreferences(): ?array {
		try {
			$preferences = $this->container->get(PreferencesController::class);
			$seen        = $this->preferenceValue(response: $preferences->getPreference(key: self::WALKTHROUGH_KEY));
			$progress    = $this->preferenceValue(response: $preferences->getPreference(key: self::WALKTHROUGH_KEY . '-progress'));
		} catch (Throwable) {
			return null;
		}

		if ($seen === false || $progress === false) {
			return null;
		}

		return ['seen' => $seen, 'progress' => $progress];
	}//end walkthroughPreferences()

	/**
	 * Every stored preference in the shape nextcloud-vue reads from the page, or null.
	 *
	 * `{values: {<stored key>: <value>}}`, always a JSON object, so the library
	 * answers the saved-view menu and each list's columns from it. Null means
	 * the shell asks the endpoint as before.
	 *
	 * @return array{values: object}|null The carried preferences, or null.
	 *
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	private function userPreferences(): ?array {
		try {
			$values = $this->container->get(PreferencesController::class)->storedPreferences();
		} catch (Throwable) {
			return null;
		}

		if ($values === null) {
			return null;
		}

		return ['values' => (object)$values];
	}//end userPreferences()

	/**
	 * The stored value a `GET /api/preferences/{key}` answer carries, or false when it is not a plain answer.
	 *
	 * @param JSONResponse $response The preferences endpoint's answer.
	 *
	 * @return string|null|false The value (null when unset), or false on a failed read.
	 *
	 * @spec openspec/specs/preferences-api/spec.md
	 */
	private function preferenceValue(JSONResponse $response): string|null|false {
		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false || array_key_exists('value', $data) === false) {
			return false;
		}

		if (is_string($data['value']) === false) {
			return null;
		}

		return $data['value'];
	}//end preferenceValue()
}//end class
