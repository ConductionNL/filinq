<?php

/**
 * The shared dashboard widget base: loading a widget asks only for the
 * dashboard registrar, under a file name that keeps core's catalogue out.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Dashboard
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Dashboard;

use OCA\Filinq\Dashboard\AnonymizationWidget;
use OCA\Filinq\Dashboard\FileEntitiesWidget;
use OCA\Filinq\Dashboard\FilinqDashboardWidget;
use OCP\IURLGenerator;
use OCP\Util;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

foreach (['IWidget', 'IIconWidget'] as $ocpDashboardInterface) {
	if (interface_exists('OCP\\Dashboard\\' . $ocpDashboardInterface) === false) {
		require_once __DIR__ . '/../../../vendor/nextcloud/ocp/OCP/Dashboard/' . $ocpDashboardInterface . '.php';
	}
}

require_once __DIR__ . '/Stubs/RecordingOcpUtil.php';

#[CoversClass(FilinqDashboardWidget::class)]
#[UsesClass(AnonymizationWidget::class)]
#[UsesClass(FileEntitiesWidget::class)]
class FilinqDashboardWidgetTest extends TestCase {

	/**
	 * Start every test with nothing recorded.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (property_exists(Util::class, 'recordedScripts') === false) {
			$this->markTestSkipped('A real OCP\Util is loaded; the recording stub is not in use.');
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

	}//end tearDown()

	/**
	 * Loading a widget asks only for the registrar, for this app and after
	 * core: the shared chunks load when the Dashboard draws a filinq widget.
	 * Its file name holds "l10n", so Util::addScript adds no catalogue.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-widgets-on-demand/specs/dashboard/spec.md
	 */
	public function testLoadAsksOnlyForTheRegistrar(): void {
		(new AnonymizationWidget($this->createMock(IURLGenerator::class)))->load();

		$this->assertSame(
			[
				['filinq', 'filinq-dashboard-l10nOnDemand', 'core', false],
			],
			Util::$recordedScripts
		);
		$this->assertStringContainsString(needle: 'l10n', haystack: Util::$recordedScripts[0][1]);
		$this->assertStringContainsString(
			needle: "filename: appId + '-dashboard-l10nOnDemand.js'",
			haystack: (string)file_get_contents(dirname(__DIR__, 3) . '/webpack.config.js')
		);

	}//end testLoadAsksOnlyForTheRegistrar()

	/**
	 * Every filinq widget loads the same bundle, so two widgets on one
	 * dashboard ask for it twice and the page deduplicates.
	 *
	 * @return void
	 */
	public function testEveryWidgetLoadsTheSameBundle(): void {
		$urls = $this->createMock(IURLGenerator::class);
		(new AnonymizationWidget($urls))->load();
		$first = Util::$recordedScripts;
		Util::$recordedScripts = [];
		(new FileEntitiesWidget($urls))->load();

		$this->assertSame($first, Util::$recordedScripts);
		$this->assertCount(expectedCount: 1, haystack: $first);

	}//end testEveryWidgetLoadsTheSameBundle()

	/**
	 * Loading registers scripts only; it builds no URL.
	 *
	 * @return void
	 */
	public function testLoadBuildsNoUrl(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->never())->method($this->anything());

		(new FileEntitiesWidget($urls))->load();

		$this->assertCount(expectedCount: 1, haystack: Util::$recordedScripts);

	}//end testLoadBuildsNoUrl()

	/**
	 * Each widget shows the dark app icon, as an absolute URL.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-dashboard-widget-icon
	 */
	public function testEveryWidgetUsesTheDarkAppIcon(): void {
		foreach ([AnonymizationWidget::class, FileEntitiesWidget::class] as $widgetClass) {
			$urls = $this->createMock(IURLGenerator::class);
			$urls->expects($this->once())->method('imagePath')
				->with('filinq', 'app-dark.svg')
				->willReturn('/apps/filinq/img/app-dark.svg');
			$urls->expects($this->once())->method('getAbsoluteURL')
				->with('/apps/filinq/img/app-dark.svg')
				->willReturn('https://cloud.example/apps/filinq/img/app-dark.svg');

			$this->assertSame(
				expected: 'https://cloud.example/apps/filinq/img/app-dark.svg',
				actual: (new $widgetClass($urls))->getIconUrl(),
				message: $widgetClass
			);
		}

	}//end testEveryWidgetUsesTheDarkAppIcon()
}//end class
