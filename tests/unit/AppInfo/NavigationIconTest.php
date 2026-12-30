<?php

/**
 * The navigation entry in info.xml uses the app.svg icon.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * Reads appinfo/info.xml the way Nextcloud does and checks the top-bar icon.
 */
class NavigationIconTest extends TestCase {

	/**
	 * The navigation entry names app.svg, and that file exists in img/.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-navigation-icon
	 */
	public function testTheNavigationEntryUsesAppSvg(): void {
		$root = dirname(__DIR__, 3);
		$info = simplexml_load_file($root . '/appinfo/info.xml');

		$this->assertNotFalse($info);
		$navigations = $info->navigations->navigation;
		$this->assertCount(1, $navigations);
		$this->assertSame('app.svg', (string)$navigations[0]->icon);
		$this->assertFileExists($root . '/img/app.svg');

	}//end testTheNavigationEntryUsesAppSvg()
}//end class
