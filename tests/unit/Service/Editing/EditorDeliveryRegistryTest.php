<?php

/**
 * Unit tests for EditorDeliveryRegistry
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Editing;

use OCA\Filinq\Service\Editing\EditorDeliveryRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The declared editors are read from configuration, and a broken file declares none.
 *
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/specs/edit-through-the-open-editor/spec.md#requirement-suite-specific-code-must-be-confined-to-delivery
 */
#[CoversClass(EditorDeliveryRegistry::class)]
class EditorDeliveryRegistryTest extends TestCase {

	/**
	 * Temporary files to remove.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A registry file with this content.
	 *
	 * @param string $content The content.
	 *
	 * @return string The path.
	 */
	private function file(string $content): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'editors');
		file_put_contents($path, $content);
		$this->files[] = $path;

		return $path;
	}//end file()

	/**
	 * Every editor the shipped file declares names a suite and one of the two delivery adapters.
	 *
	 * @return void
	 */
	public function testTheShippedRegistryDeclaresAnAdapterPerEditor(): void {
		$declared = json_decode((string)file_get_contents(EditorDeliveryRegistry::DEFAULT_PATH), true)['editors'];
		$registry = new EditorDeliveryRegistry();

		self::assertNotEmpty($declared);
		foreach ($declared as $owner => $entry) {
			$found = $registry->forLockOwner(owner: strtoupper($owner));
			self::assertSame(['suite' => $entry['suite'], 'adapter' => $entry['adapter']], $found);
			self::assertContains(needle: $found['adapter'], haystack: ['connector', 'postMessage', null]);
		}
	}//end testTheShippedRegistryDeclaresAnAdapterPerEditor()

	/**
	 * The community ONLYOFFICE and Euro-Office servers offer no connector, so they are named without a delivery.
	 *
	 * Measured live on 6 Dec 2026: neither api.js (ONLYOFFICE Docs 10.0.0, Euro-Office 9.3.8) defines createConnector.
	 *
	 * @return void
	 */
	public function testConnectorlessSuitesAreNamedWithoutADelivery(): void {
		$registry = new EditorDeliveryRegistry();

		self::assertSame(expected: ['suite' => 'Euro-Office', 'adapter' => null], actual: $registry->forLockOwner(owner: 'eurooffice'));
		self::assertSame(expected: ['suite' => 'ONLYOFFICE', 'adapter' => null], actual: $registry->forLockOwner(owner: 'onlyoffice'));
		self::assertSame(expected: ['suite' => 'Collabora Online', 'adapter' => 'postMessage'], actual: $registry->forLockOwner(owner: 'richdocuments'));
		self::assertSame(expected: ['richdocuments'], actual: $registry->owners());
	}//end testConnectorlessSuitesAreNamedWithoutADelivery()

	/**
	 * Lookup is by trimmed, case-insensitive owner; incomplete entries and blank owners are not declared.
	 *
	 * @return void
	 */
	public function testLookupAndIncompleteEntries(): void {
		$registry = new EditorDeliveryRegistry(
			path: $this->file(
				(string)json_encode(
					[
						'editors' => [
							'MyEditor' => ['suite' => ' My Editor ', 'adapter' => 'connector'],
							'nosuite' => ['adapter' => 'connector'],
							'noadapter' => ['suite' => 'X', 'adapter' => ' '],
							'missingadapter' => ['suite' => 'X'],
							'nulladapter' => ['suite' => ' Named ', 'adapter' => null],
							'scalar' => 'connector',
						],
					]
				)
			)
		);

		self::assertSame(['suite' => 'My Editor', 'adapter' => 'connector'], $registry->forLockOwner(owner: ' myeditor '));
		self::assertNull($registry->forLockOwner(owner: 'nosuite'));
		self::assertNull($registry->forLockOwner(owner: 'noadapter'));
		self::assertNull(actual: $registry->forLockOwner(owner: 'missingadapter'));
		self::assertSame(expected: ['suite' => 'Named', 'adapter' => null], actual: $registry->forLockOwner(owner: 'nulladapter'));
		self::assertNull($registry->forLockOwner(owner: 'scalar'));
		self::assertNull($registry->forLockOwner(owner: 'unknown'));
		self::assertNull($registry->forLockOwner(owner: '  '));
	}//end testLookupAndIncompleteEntries()

	/**
	 * A missing or malformed file declares nothing, so every editor is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegistryDeclaresNothing(): void {
		self::assertNull((new EditorDeliveryRegistry(path: '/nonexistent/editor-delivery.json'))->forLockOwner(owner: 'anything'));
		self::assertNull((new EditorDeliveryRegistry(path: $this->file('{not json')))->forLockOwner(owner: 'anything'));
		self::assertNull((new EditorDeliveryRegistry(path: $this->file('{"editors": 5}')))->forLockOwner(owner: 'anything'));
	}//end testAnUnreadableRegistryDeclaresNothing()

	/**
	 * The owners are the declared entries with a delivery, lowercase; a broken file has none.
	 *
	 * @return void
	 */
	public function testOwnersAreTheDeclaredEditors(): void {
		$registry = new EditorDeliveryRegistry(
			path: $this->file(
				content: (string)json_encode(
					[
						'editors' => [
							'MyEditor' => ['suite' => 'My Editor', 'adapter' => 'connector'],
							'other' => ['suite' => 'Other', 'adapter' => 'postMessage'],
							'nosuite' => ['adapter' => 'connector'],
							'named' => ['suite' => 'Named', 'adapter' => null],
						],
					]
				)
			)
		);

		self::assertSame(expected: ['myeditor', 'other'], actual: $registry->owners());
		self::assertSame(expected: [], actual: (new EditorDeliveryRegistry(path: '/nonexistent/editor-delivery.json'))->owners());
		$shipped = json_decode(json: (string)file_get_contents(filename: EditorDeliveryRegistry::DEFAULT_PATH), associative: true);
		self::assertSame(
			expected: array_map(
				callback: 'strtolower',
				array: array_keys(array: array_filter(array: $shipped['editors'], callback: static fn (array $entry): bool => $entry['adapter'] !== null))
			),
			actual: (new EditorDeliveryRegistry())->owners()
		);
	}//end testOwnersAreTheDeclaredEditors()
}//end class
