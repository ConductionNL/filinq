<?php

/**
 * InitializationGate: answers "the boot-time settings import is done" from the
 * stored markers and the shipped version, which it decodes once per file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use OCA\Filinq\AppInfo\InitializationGate;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
 */
class InitializationGateTest extends TestCase {

	/**
	 * The shipped register file this test writes.
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * The stored app config markers.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * What the local cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $cached = [];

	/**
	 * How often the local cache was read.
	 *
	 * @var integer
	 */
	private int $cacheReads = 0;

	/**
	 * A shipped file at 8.117.0 and markers that say it was imported.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->file = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'fq-gate');
		file_put_contents(filename: $this->file, data: json_encode(value: ['info' => ['version' => '8.117.0'], 'components' => []]));
		$this->stored     = [
			'configuration_version'        => '8.117.0',
			'templateVersion_register'     => '34',
			'templateVersion_schema'       => '403',
			'object_type_bindings_version' => '8.117.0',
		];
		$this->cached     = [];
		$this->cacheReads = 0;

	}//end setUp()

	/**
	 * Remove the shipped file again.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (is_file(filename: $this->file) === true) {
			unlink(filename: $this->file);
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * The gate over the stored markers, the array cache and the test's file.
	 *
	 * @return InitializationGate
	 */
	private function gate(): InitializationGate {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default=''): string {
				if ($app !== 'filinq') {
					return $default;
				}

				return ($this->stored[$key] ?? $default);
			}
		);
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(
			function (string $key): mixed {
				$this->cacheReads++;
				return ($this->cached[$key] ?? null);
			}
		);
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->cached[$key] = $value;
				return true;
			}
		);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createLocal')->willReturn($cache);

		return new InitializationGate(config: $config, cacheFactory: $factory, settingsFile: $this->file);

	}//end gate()

	/**
	 * An instance that imported and provisioned the shipped version is up to date.
	 *
	 * @return void
	 */
	public function testAnInstanceThatImportedAndProvisionedTheShippedVersionIsUpToDate(): void {
		$this->assertTrue(condition: $this->gate()->upToDate());

	}//end testAnInstanceThatImportedAndProvisionedTheShippedVersionIsUpToDate()

	/**
	 * A newer shipped version is not up to date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-new-version-is-shipped
	 */
	public function testANewerShippedVersionIsNotUpToDate(): void {
		$this->stored['configuration_version'] = '8.116.9';
		$this->assertFalse(condition: $this->gate()->upToDate());

	}//end testANewerShippedVersionIsNotUpToDate()

	/**
	 * A newer stored version still needs the bindings of the shipped one.
	 *
	 * @return void
	 */
	public function testANewerStoredVersionStillNeedsTheBindingsOfTheShippedOne(): void {
		$this->stored['configuration_version'] = '9.0.0';
		$this->assertTrue(condition: $this->gate()->upToDate());
		$this->stored['object_type_bindings_version'] = '8.116.0';
		$this->assertFalse(condition: $this->gate()->upToDate());

	}//end testANewerStoredVersionStillNeedsTheBindingsOfTheShippedOne()

	/**
	 * Missing templateVersion keys are not up to date.
	 *
	 * @return void
	 */
	public function testMissingTemplateVersionKeysAreNotUpToDate(): void {
		$this->stored['templateVersion_schema'] = '';
		$this->assertFalse(condition: $this->gate()->upToDate());
		$this->stored['templateVersion_schema'] = '403';
		unset($this->stored['templateVersion_register']);
		$this->assertFalse(condition: $this->gate()->upToDate());

	}//end testMissingTemplateVersionKeysAreNotUpToDate()

	/**
	 * An unreadable or versionless file is not up to date.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrVersionlessFileIsNotUpToDate(): void {
		file_put_contents(filename: $this->file, data: '{"info": {}}');
		$this->assertFalse(condition: $this->gate()->upToDate());
		file_put_contents(filename: $this->file, data: 'not json');
		$this->assertFalse(condition: $this->gate()->upToDate());
		unlink(filename: $this->file);
		$this->assertFalse(condition: $this->gate()->upToDate());

	}//end testAnUnreadableOrVersionlessFileIsNotUpToDate()

	/**
	 * The shipped version is decoded once per file version.
	 *
	 * @return void
	 */
	public function testTheShippedVersionIsDecodedOncePerFileVersion(): void {
		$gate = $this->gate();
		$this->assertSame(expected: '8.117.0', actual: $gate->shippedVersion());
		$this->assertCount(expectedCount: 1, haystack: $this->cached);
		// From the cache now, even if the file were unreadable JSON.
		$key = array_key_first(array: $this->cached);
		$this->cached[$key] = '8.117.0';
		$this->assertSame(expected: '8.117.0', actual: $gate->shippedVersion());

		// A new file version (another size) is decoded again.
		file_put_contents(
			filename: $this->file,
			data: json_encode(value: ['info' => ['version' => '8.118.0'], 'components' => [], 'pad' => 'x'])
		);
		clearstatcache();
		$this->assertSame(expected: '8.118.0', actual: $gate->shippedVersion());
		$this->assertCount(expectedCount: 2, haystack: $this->cached);

	}//end testTheShippedVersionIsDecodedOncePerFileVersion()

	/**
	 * An up-to-date instance answers from the cache: a file that is no longer valid JSON is not decoded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-request-to-an-up-to-date-instance
	 */
	public function testAnUpToDateRequestIsAnsweredFromTheCacheWithoutDecodingTheFile(): void {
		$gate = $this->gate();
		$this->assertTrue(condition: $gate->upToDate());
		$this->assertCount(expectedCount: 1, haystack: $this->cached);

		// Same size and mtime, but not JSON any more: only a decode would notice.
		$size  = filesize(filename: $this->file);
		$mtime = filemtime(filename: $this->file);
		file_put_contents(filename: $this->file, data: str_repeat(string: 'x', times: $size));
		touch(filename: $this->file, mtime: $mtime);
		clearstatcache();

		$this->assertTrue(condition: $this->gate()->upToDate());
		$this->assertCount(expectedCount: 1, haystack: $this->cached);

	}//end testAnUpToDateRequestIsAnsweredFromTheCacheWithoutDecodingTheFile()

	/**
	 * The shipped file is the register the initializer imports.
	 *
	 * @return void
	 */
	public function testTheShippedFileIsTheRegisterTheInitializerImports(): void {
		$this->assertFileExists(filename: InitializationGate::SETTINGS_FILE);
		$this->assertStringEndsWith(suffix: '/Settings/filinq_register.json', string: InitializationGate::SETTINGS_FILE);

	}//end testTheShippedFileIsTheRegisterTheInitializerImports()

	/**
	 * Without a local cache the version is still decoded from the file.
	 *
	 * @return void
	 */
	public function testAFailingCacheStillDecodesTheFile(): void {
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createLocal')->willThrowException(new \RuntimeException('no cache backend'));
		$gate = new InitializationGate(config: $this->createMock(originalClassName: IAppConfig::class), cacheFactory: $factory, settingsFile: $this->file);

		$this->assertSame(expected: '8.117.0', actual: $gate->shippedVersion());

	}//end testAFailingCacheStillDecodesTheFile()

	/**
	 * An empty cached version is not an answer; the file is decoded again.
	 *
	 * @return void
	 */
	public function testAnEmptyCachedVersionIsDecodedAgain(): void {
		$gate = $this->gate();
		$gate->shippedVersion();
		foreach (array_keys($this->cached) as $key) {
			$this->cached[$key] = '';
		}

		$this->assertSame(expected: '8.117.0', actual: $gate->shippedVersion());

	}//end testAnEmptyCachedVersionIsDecodedAgain()

	/**
	 * A cache that fails on read is treated as empty; the file is decoded.
	 *
	 * @return void
	 */
	public function testACacheThatFailsOnReadStillDecodesTheFile(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willThrowException(new \RuntimeException('cache read failed'));
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createLocal')->willReturn($cache);
		$gate = new InitializationGate(config: $this->createMock(originalClassName: IAppConfig::class), cacheFactory: $factory, settingsFile: $this->file);

		$this->assertSame(expected: '8.117.0', actual: $gate->shippedVersion());

	}//end testACacheThatFailsOnReadStillDecodesTheFile()
}//end class
