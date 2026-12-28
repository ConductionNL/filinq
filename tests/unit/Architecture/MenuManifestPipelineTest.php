<?php

/**
 * The frontend entry builds the menu through the library's buildManifest and holds no pipeline of its own.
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
 * @spec openspec/specs/menu-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Source-level assertions on src/: the menu pipeline lives in the library, and the orphaned navigation components are gone.
 */
#[CoversNothing]
class MenuManifestPipelineTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string The path.
	 */
	private function root(): string {
		return dirname(__DIR__, 3);

	}//end root()

	/**
	 * Entry file defines none of the pipeline functions and imports buildManifest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/menu-architecture/spec.md#scenario-mainjs-contains-no-re-implemented-pipeline-functions
	 */
	public function testMainJsHoldsNoPipelineFunctions(): void {
		$main = (string) file_get_contents($this->root() . '/src/main.js');

		$this->assertNotSame('', $main);
		foreach (['mergeMenuItems', 'applyMenuRelocations', 'applyMenuRemovals', 'applySettingsSection'] as $name) {
			$this->assertStringNotContainsString('function ' . $name, $main, $name);
		}

		$this->assertMatchesRegularExpression('/import\s*\{[^}]*\bbuildManifest\b[^}]*\}\s*from\s*[\'"]@conduction\/nextcloud-vue[\'"]/s', $main);

	}//end testMainJsHoldsNoPipelineFunctions()

	/**
	 * The two pre-manifest navigation components are deleted and nothing imports them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/menu-architecture/spec.md#scenario-orphaned-pre-manifest-nav-components-are-removed
	 */
	public function testOrphanedNavComponentsAreGoneAndUnimported(): void {
		$src = $this->root() . '/src';
		$this->assertFileDoesNotExist($src . '/navigation/MainMenu.vue');
		$this->assertFileDoesNotExist($src . '/navigation/FolderFilesNavigation.vue');

		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (in_array($file->getExtension(), ['vue', 'js', 'ts'], true) === false) {
				continue;
			}

			$code = (string) file_get_contents($file->getPathname());
			$this->assertDoesNotMatchRegularExpression('/navigation\/(MainMenu|FolderFilesNavigation)/', $code, $file->getPathname());
		}

	}//end testOrphanedNavComponentsAreGoneAndUnimported()

	/**
	 * The manifest content is split into fragment files that the entry file loads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/menu-architecture/spec.md#scenario-fragments-replace-the-monolithic-manifestjson
	 */
	public function testTheManifestIsSplitIntoFragments(): void {
		$fragments = glob($this->root() . '/src/manifest.d/*.json');

		$this->assertIsArray($fragments);
		$this->assertGreaterThan(1, count($fragments));
		foreach ($fragments as $fragment) {
			$this->assertIsArray(json_decode((string) file_get_contents($fragment), true), $fragment);
		}

		$this->assertStringContainsString('manifest.d', (string) file_get_contents($this->root() . '/src/manifestFragments.js'));

	}//end testTheManifestIsSplitIntoFragments()
}//end class
