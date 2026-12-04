<?php

/**
 * InitializationGate: answers "the boot-time settings import is done" from the
 * stored markers and the shipped version, which it decodes once per file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\InitializationGate;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
 */
class InitializationGateTest extends TestCase {

	private string $file;

	/** @var array<string, string> */
	private array $stored = [];

	/** @var array<string, mixed> */
	private array $cached = [];

	private int $cacheReads = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->file = tempnam(sys_get_temp_dir(), 'fq-gate');
		file_put_contents($this->file, json_encode(['info' => ['version' => '8.117.0'], 'components' => []]));
		$this->stored = [
			'configuration_version' => '8.117.0',
			'templateVersion_register' => '34',
			'templateVersion_schema' => '403',
			'object_type_bindings_version' => '8.117.0',
		];
		$this->cached = [];
		$this->cacheReads = 0;
	}//end setUp()

	protected function tearDown(): void {
		@unlink($this->file);
		parent::tearDown();
	}//end tearDown()

	private function gate(): InitializationGate {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $app === 'filinq' ? ($this->stored[$key] ?? $default) : $default
		);
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(function (string $key): mixed {
			$this->cacheReads++;
			return $this->cached[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->cached[$key] = $value;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->willReturn($cache);

		return new InitializationGate(config: $config, cacheFactory: $factory, settingsFile: $this->file);
	}//end gate()

	public function testAnInstanceThatImportedAndProvisionedTheShippedVersionIsUpToDate(): void {
		$this->assertTrue($this->gate()->upToDate());
	}//end testAnInstanceThatImportedAndProvisionedTheShippedVersionIsUpToDate()

	public function testANewerShippedVersionIsNotUpToDate(): void {
		$this->stored['configuration_version'] = '8.116.9';
		$this->assertFalse($this->gate()->upToDate());
	}//end testANewerShippedVersionIsNotUpToDate()

	public function testANewerStoredVersionStillNeedsTheBindingsOfTheShippedOne(): void {
		$this->stored['configuration_version'] = '9.0.0';
		$this->assertTrue($this->gate()->upToDate());
		$this->stored['object_type_bindings_version'] = '8.116.0';
		$this->assertFalse($this->gate()->upToDate());
	}//end testANewerStoredVersionStillNeedsTheBindingsOfTheShippedOne()

	public function testMissingTemplateVersionKeysAreNotUpToDate(): void {
		$this->stored['templateVersion_schema'] = '';
		$this->assertFalse($this->gate()->upToDate());
		$this->stored['templateVersion_schema'] = '403';
		unset($this->stored['templateVersion_register']);
		$this->assertFalse($this->gate()->upToDate());
	}//end testMissingTemplateVersionKeysAreNotUpToDate()

	public function testAnUnreadableOrVersionlessFileIsNotUpToDate(): void {
		file_put_contents($this->file, '{"info": {}}');
		$this->assertFalse($this->gate()->upToDate());
		file_put_contents($this->file, 'not json');
		$this->assertFalse($this->gate()->upToDate());
		unlink($this->file);
		$this->assertFalse($this->gate()->upToDate());
	}//end testAnUnreadableOrVersionlessFileIsNotUpToDate()

	public function testTheShippedVersionIsDecodedOncePerFileVersion(): void {
		$gate = $this->gate();
		$this->assertSame('8.117.0', $gate->shippedVersion());
		$this->assertCount(1, $this->cached);
		// From the cache now, even if the file were unreadable JSON.
		$key = array_key_first($this->cached);
		$this->cached[$key] = '8.117.0';
		$this->assertSame('8.117.0', $gate->shippedVersion());

		// A new file version (another size) is decoded again.
		file_put_contents($this->file, json_encode(['info' => ['version' => '8.118.0'], 'components' => [], 'pad' => 'x']));
		clearstatcache();
		$this->assertSame('8.118.0', $gate->shippedVersion());
		$this->assertCount(2, $this->cached);
	}//end testTheShippedVersionIsDecodedOncePerFileVersion()

	public function testTheShippedFileIsTheRegisterTheInitializerImports(): void {
		$this->assertFileExists(InitializationGate::SETTINGS_FILE);
		$this->assertStringEndsWith('/Settings/filinq_register.json', InitializationGate::SETTINGS_FILE);
	}//end testTheShippedFileIsTheRegisterTheInitializerImports()
}//end class
