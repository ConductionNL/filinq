<?php

/**
 * EditorRelayScriptListenerTest
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

require_once __DIR__ . '/../Dashboard/Stubs/RecordingOcpUtil.php';

use OCA\Filinq\EventListener\EditorRelayScriptListener;
use OCA\Filinq\Kernel\Contracts\EditorPageSupportInterface;
use OCA\Filinq\Service\Editing\EditorDeliveryRegistry;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\Event;
use OCP\Util;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The relay is loaded on the signed-in pages of the declared editor apps and of Files, nowhere else.
 *
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
#[CoversClass(EditorRelayScriptListener::class)]
#[UsesClass(EditorDeliveryRegistry::class)]
class EditorRelayScriptListenerTest extends TestCase {

	/**
	 * Start every test with nothing recorded.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (property_exists(Util::class, 'recordedScripts') === false) {
			$this->markTestSkipped(message: 'A real OCP\Util is loaded; the recording stub is not in use.');
		}

		Util::$recordedScripts = [];

	}//end setUp()

	/**
	 * Leave nothing recorded behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (property_exists(Util::class, 'recordedScripts') === true) {
			Util::$recordedScripts = [];
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * A listener over the shipped registry, or over these host apps.
	 *
	 * @param list<string> $apps The host apps; none means the shipped registry's.
	 *
	 * @return EditorRelayScriptListener
	 */
	private function listener(array $apps=[]): EditorRelayScriptListener {
		$editors = $this->createMock(originalClassName: EditorPageSupportInterface::class);
		if ($apps === []) {
			$apps = (new EditorDeliveryRegistry())->owners();
		}

		$editors->method('hostApps')->willReturn($apps);

		return new EditorRelayScriptListener(editors: $editors);

	}//end listener()

	/**
	 * A rendered page of this app.
	 *
	 * @param string $app      The app id.
	 * @param bool   $loggedIn Whether someone is signed in.
	 *
	 * @return BeforeTemplateRenderedEvent
	 */
	private function page(string $app, bool $loggedIn=true): BeforeTemplateRenderedEvent {
		$response = $this->createMock(originalClassName: TemplateResponse::class);
		$response->method('getApp')->willReturn($app);

		return new BeforeTemplateRenderedEvent($loggedIn, $response);

	}//end page()

	/**
	 * Every declared editor app and Files get the relay, once per page.
	 *
	 * @return void
	 */
	public function testEditorAppsAndFilesLoadTheRelay(): void {
		$apps = array_merge((new EditorDeliveryRegistry())->owners(), ['files']);
		self::assertContains(needle: 'richdocuments', haystack: $apps);
		self::assertNotContains(needle: 'onlyoffice', haystack: $apps, message: 'ONLYOFFICE offers no delivery (adapter null)');

		foreach ($apps as $app) {
			Util::$recordedScripts = [];
			$this->listener()->handle($this->page(app: strtoupper($app)));

			self::assertSame(expected: [['filinq', EditorRelayScriptListener::SCRIPT, 'core', false]], actual: Util::$recordedScripts, message: $app);
		}

	}//end testEditorAppsAndFilesLoadTheRelay()

	/**
	 * Another app's page, a guest page, an empty app id or another event load nothing.
	 *
	 * @return void
	 */
	public function testOtherPagesLoadNothing(): void {
		$listener = $this->listener();

		$listener->handle($this->page(app: 'dashboard'));
		$listener->handle($this->page(app: 'filinq'));
		$listener->handle($this->page(app: ' '));
		$listener->handle($this->page(app: 'onlyoffice', loggedIn: false));
		$listener->handle(new Event());

		self::assertSame(expected: [], actual: Util::$recordedScripts);

	}//end testOtherPagesLoadNothing()

	/**
	 * With no declared editor app only Files hosts an editor.
	 *
	 * @return void
	 */
	public function testWithoutARegistryOnlyFilesHostsAnEditor(): void {
		$listener = $this->listener(apps: ['   ']);

		self::assertTrue(condition: $listener->hostsAnEditor(app: ' Files '));
		self::assertFalse(condition: $listener->hostsAnEditor(app: 'onlyoffice'));

	}//end testWithoutARegistryOnlyFilesHostsAnEditor()
	/**
	 * The relay's file name keeps core from adding filinq's catalogue, and is the file webpack writes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-widgets-on-demand/specs/dashboard/spec.md
	 */
	public function testTheRelayIsAddedWithoutTheCatalogue(): void {
		self::assertStringContainsString(needle: 'l10n', haystack: EditorRelayScriptListener::SCRIPT);
		self::assertStringContainsString(
			needle: "filename: appId + '-editor-relay-l10nOnDemand.js'",
			haystack: (string)file_get_contents(dirname(__DIR__, 3).'/webpack.config.js')
		);
		self::assertSame(expected: 'filinq-editor-relay-l10nOnDemand', actual: EditorRelayScriptListener::SCRIPT);
	}//end testTheRelayIsAddedWithoutTheCatalogue()
}//end class
