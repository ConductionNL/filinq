<?php

/**
 * Filinq's licence is declared in every place the platform-properties spec names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/platform-properties/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Checks the licence claims of REQ-PLAT-02 against the repository files.
 *
 * @coversNothing
 */
class PlatformPropertiesTest extends TestCase {

	/**
	 * Repository root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}

	/**
	 * Every PHP file under lib/ names EUPL-1.2 in an SPDX header.
	 *
	 * @spec openspec/specs/platform-properties/spec.md#scenario-every-source-file-names-its-licence
	 *
	 * @return void
	 */
	public function testEveryLibFileNamesItsLicence(): void {
		$missing = [];
		$count   = 0;
		$files   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$count++;
			$head = (string) file_get_contents($file->getPathname(), false, null, 0, 2048);
			if (preg_match('/SPDX-License-Identifier:\s*EUPL-1\.2/', $head) !== 1) {
				$missing[] = substr($file->getPathname(), strlen($this->root()) + 1);
			}
		}

		$this->assertGreaterThan(0, $count);
		$this->assertSame([], $missing, 'Files without an EUPL-1.2 SPDX header');
	}

	/**
	 * The bundled LICENSE is the EUPL v1.2 text and the manifests declare EUPL-1.2.
	 *
	 * @spec openspec/specs/platform-properties/spec.md#scenario-anyone-can-read-the-source
	 *
	 * @return void
	 */
	public function testLicenceTextAndDeclarationsAreEupl(): void {
		$licence = (string) file_get_contents($this->root() . '/LICENSE');
		$this->assertStringStartsWith('EUROPEAN UNION PUBLIC LICENCE v. 1.2', $licence);

		$composer = json_decode((string) file_get_contents($this->root() . '/composer.json'), true);
		$this->assertSame('EUPL-1.2', $composer['license']);

		$publiccode = (string) file_get_contents($this->root() . '/publiccode.yml');
		$this->assertMatchesRegularExpression('/^\s*license:\s*EUPL-1\.2\s*$/m', $publiccode);
	}
}
