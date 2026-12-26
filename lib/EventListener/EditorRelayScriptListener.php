<?php

/**
 * Editor Relay Script Listener
 *
 * Loads filinq's editor relay on the pages that host an office editor. The
 * companion runs on those pages (Hermiq mounts it on every page) and
 * announces each tool answer as a window event; when filinq's editDocument
 * answers `delivery: "editor"`, the relay applies the replacements through
 * the open editor, so the editor stays the only writer.
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\EditorPageSupportInterface;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Adds the relay script to a signed-in page of an editor app or of Files.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
class EditorRelayScriptListener implements IEventListener {

	/**
	 * The relay script, a webpack entry of its own. Its name holds "l10n", so
	 * Util::addScript adds no filinq catalogue to the other app's page; the
	 * relay loads it when it reports an outcome (src/l10nOnDemand.js).
	 */
	public const SCRIPT = 'filinq-editor-relay-l10nOnDemand';

	/**
	 * The Files app: its viewer opens the editors in a frame of the Files page.
	 */
	private const FILES_APP = 'files';

	/**
	 * Constructor.
	 *
	 * @param EditorPageSupportInterface $editors Names the apps whose pages host a declared editor.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly EditorPageSupportInterface $editors,
	) {
	}//end __construct()

	/**
	 * Load the relay on a signed-in page of an app that hosts an editor.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) \OCP\Util::addScript() is Nextcloud's only API for
	 * adding a script to a page Filinq does not own.
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function handle(Event $event): void {
		if ($event instanceof BeforeTemplateRenderedEvent === false || $event->isLoggedIn() === false) {
			return;
		}

		if ($this->hostsAnEditor(app: $event->getResponse()->getApp()) === false) {
			return;
		}

		Util::addScript(AppIdentity::APP_ID, self::SCRIPT);

	}//end handle()

	/**
	 * Whether a page of this app can show an open office editor.
	 *
	 * @param string $app The app id of the rendered page.
	 *
	 * @return bool True for a declared editor app or Files.
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function hostsAnEditor(string $app): bool {
		$app = strtolower(trim($app));
		if ($app === '') {
			return false;
		}

		return $app === self::FILES_APP || in_array($app, $this->editors->hostApps(), true);

	}//end hostsAnEditor()
}//end class
