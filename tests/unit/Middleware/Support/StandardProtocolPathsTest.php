<?php

/**
 * Unit tests for the paths that speak a protocol defined outside the app.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Middleware\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Middleware\Support;

use OCA\Filinq\Middleware\Support\StandardProtocolPaths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request path is matched on its part after the app root; an app-relative path as it is.
 */
#[CoversClass(StandardProtocolPaths::class)]
class StandardProtocolPathsTest extends TestCase {

	/**
	 * A request path under the app root is cut to its app-relative part.
	 *
	 * @return void
	 */
	public function testARequestPathIsCutToItsAppRelativePart(): void {
		$this->assertSame('/api/health', StandardProtocolPaths::appRelative(path: '/index.php/apps/filinq/api/health'));
		$this->assertTrue(StandardProtocolPaths::matches(path: '/index.php/apps/filinq/api/metrics'));
	}//end testARequestPathIsCutToItsAppRelativePart()

	/**
	 * An app-relative path keeps its own form, with one leading slash.
	 *
	 * @return void
	 */
	public function testAnAppRelativePathIsKept(): void {
		$this->assertSame('/api/health', StandardProtocolPaths::appRelative(path: 'api/health'));
		$this->assertFalse(StandardProtocolPaths::matches(path: '/index.php/apps/filinq/api/things'));
	}//end testAnAppRelativePathIsKept()
}//end class
