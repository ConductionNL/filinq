<?php

/**
 * Filinq InitializationGate.
 *
 * Whether the configuration Application::boot() initializes on EVERY request
 * is already in place, answered without OpenRegister and without reading the
 * shipped register file.
 *
 * WHY THIS EXISTS. SettingsInitializer::initialize() runs from boot(), so on
 * every request to the whole instance. Even when nothing is to be done it
 * built SettingsService (and with it OpenRegister's configuration service
 * graph, ~3 ms) and read and json_decode()d lib/Settings/filinq_register.json
 * (2.7 MB, ~9-12 ms) only to compare its info.version with the stored one:
 * ~15 ms of every Nextcloud request with filinq enabled. The gate answers the
 * same question from the stored markers and the shipped version, which it
 * remembers per file (path, mtime, size) in the local cache.
 *
 * @category  AppInfo
 * @package   OCA\Filinq\AppInfo
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\AppInfo;

use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * Answers "is the boot-time settings import already done?" cheaply.
 *
 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
 */
final class InitializationGate {

	/**
	 * The app whose markers are read.
	 */
	private const APP = 'filinq';

	/**
	 * The shipped register file whose info.version the import compares.
	 */
	public const SETTINGS_FILE = __DIR__.'/../Settings/filinq_register.json';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $config       The stored markers.
	 * @param ICacheFactory $cacheFactory The local cache for the shipped version.
	 * @param string        $settingsFile The shipped register file (tests pass their own).
	 *
	 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly ICacheFactory $cacheFactory,
		private readonly string $settingsFile=self::SETTINGS_FILE,
	) {
	}//end __construct()

	/**
	 * Whether everything SettingsInitializer::initialize() would do is done:
	 * the stored configuration version is at least the shipped one, the
	 * templateVersion register and schema are set, and the object type
	 * bindings were provisioned for the shipped version. Any doubt answers
	 * false, so initialize() runs as before.
	 *
	 * @return bool True when initialize() would change nothing.
	 *
	 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
	 */
	public function upToDate(): bool {
		$shipped = $this->shippedVersion();
		if ($shipped === null) {
			return false;
		}

		$stored = $this->config->getValueString(self::APP, 'configuration_version', '0.0.0');
		if (version_compare($shipped, $stored, '>') === true) {
			return false;
		}

		if ($this->templateVersionSet() === false) {
			return false;
		}

		return $this->config->getValueString(self::APP, 'object_type_bindings_version', '') === $shipped;
	}//end upToDate()

	/**
	 * Whether the templateVersion register and schema are both set.
	 *
	 * @return bool True when both are set.
	 */
	private function templateVersionSet(): bool {
		return $this->config->getValueString(self::APP, 'templateVersion_register', '') !== ''
			&& $this->config->getValueString(self::APP, 'templateVersion_schema', '') !== '';

	}//end templateVersionSet()

	/**
	 * The info.version of the shipped register file, decoded once per file
	 * version (path, mtime, size) and kept in the local cache.
	 *
	 * @return string|null The version, or null when the file cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
	 */
	public function shippedVersion(): ?string {
		$key = $this->versionCacheKey();
		if ($key === null) {
			return null;
		}

		return $this->cachedVersion(cache: $this->localCache(), key: $key) ?? $this->decodeAndCache(key: $key);

	}//end shippedVersion()

	/**
	 * Decode the shipped version and remember it under the given key.
	 *
	 * @param string $key The cache key of the current file state.
	 *
	 * @return string|null The version, or null when the file cannot be read.
	 */
	private function decodeAndCache(string $key): ?string {
		$version = $this->decodeShippedVersion();
		if ($version === null) {
			return null;
		}

		$this->localCache()?->set($key, $version, 86400);
		return $version;

	}//end decodeAndCache()

	/**
	 * The cache key of the register file in its current state; null when it cannot be read.
	 *
	 * @return string|null The key (path, mtime and size).
	 */
	private function versionCacheKey(): ?string {
		if (is_file($this->settingsFile) === false || is_readable($this->settingsFile) === false) {
			return null;
		}

		$stat = stat($this->settingsFile);
		if ($stat === false) {
			return null;
		}

		return 'shipped-version-'.md5($this->settingsFile.'|'.$stat['mtime'].'|'.$stat['size']);
	}//end versionCacheKey()

	/**
	 * The local settings cache, or null when the cache factory cannot make one.
	 *
	 * @return ICache|null The cache.
	 */
	private function localCache(): ?ICache {
		try {
			return $this->cacheFactory->createLocal('filinq-settings');
		} catch (Throwable) {
			return null;
		}

	}//end localCache()

	/**
	 * The version cached under a key, or null when none is held or the cache fails.
	 *
	 * @param ICache|null $cache The cache.
	 * @param string            $key   The cache key.
	 *
	 * @return string|null The cached version.
	 */
	private function cachedVersion(?ICache $cache, string $key): ?string {
		try {
			$known = $cache?->get($key);
		} catch (Throwable) {
			return null;
		}

		if (is_string($known) === true && $known !== '') {
			return $known;
		}

		return null;

	}//end cachedVersion()

	/**
	 * Read and decode the shipped register file for its info.version.
	 *
	 * @return string|null The version, or null when the file holds none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-boot-skips-an-up-to-date-settings-import/specs/admin-settings/spec.md
	 */
	private function decodeShippedVersion(): ?string {
		$content = file_get_contents($this->settingsFile);
		if ($content === false) {
			return null;
		}

		$decoded = json_decode($content, true);
		$version = $decoded['info']['version'] ?? null;
		if (is_string($version) === false || $version === '') {
			return null;
		}

		return $version;
	}//end decodeShippedVersion()
}//end class
