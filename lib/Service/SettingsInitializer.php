<?php

/**
 * Settings Initializer
 *
 * Service for initializing the Filinq app configuration from
 * the settings JSON file. Handles version checking and importing
 * configuration into OpenRegister. Extracted from SettingsService
 * to reduce class complexity.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/specs/admin-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use Generator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for initializing Filinq configuration from JSON settings
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class SettingsInitializer {

	/**
	 * The application name
	 *
	 * @var string
	 */
	private readonly string $appName;

	/**
	 * The unique identifier for the OpenRegister application
	 *
	 * @var string
	 */
	private const OPENREGISTER_APP_ID = 'openregister';

	/**
	 * The minimum version of the OpenRegister application required
	 *
	 * @var string
	 */
	private const MIN_OPENREGISTER_VERSION = '0.2.10';

	/**
	 * The app-config key recording the settings version whose object type
	 * bindings were provisioned.
	 *
	 * @var string
	 */
	private const BINDINGS_MARKER = 'object_type_bindings_version';

	/**
	 * Constructor for SettingsInitializer
	 *
	 * @param IAppConfig $config App configuration interface
	 * @param ContainerInterface $container Container for dependency injection
	 * @param IAppManager $appManager App manager interface
	 * @param LoggerInterface $logger Logger interface
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
		$this->appName = 'filinq';

	}//end __construct()

	/**
	 * Checks if OpenRegister is installed and meets version requirements
	 *
	 * @return bool True if OpenRegister is installed and meets version requirements
	 */
	private function isOpenRegisterInstalled(): bool {
		if ($this->appManager->isInstalled(self::OPENREGISTER_APP_ID) === false) {
			return false;
		}

		$currentVersion = $this->appManager->getAppVersion(self::OPENREGISTER_APP_ID);
		return version_compare($currentVersion, self::MIN_OPENREGISTER_VERSION, '>=') === true;
	}//end isOpenRegisterInstalled()

	/**
	 * Checks if OpenRegister is enabled
	 *
	 * @return bool True if OpenRegister is enabled
	 */
	private function isOpenRegisterEnabled(): bool {
		return $this->appManager->isEnabledForUser(self::OPENREGISTER_APP_ID);
	}//end isOpenRegisterEnabled()

	/**
	 * Attempts to retrieve the Configuration service from the container
	 *
	 * @return \OCA\OpenRegister\Service\ConfigurationService The Configuration service
	 *
	 * @throws \RuntimeException If the service is not available
	 */
	private function getConfigurationService(): \OCA\OpenRegister\Service\ConfigurationService {
		if (in_array(
			self::OPENREGISTER_APP_ID,
			$this->appManager->getInstalledApps(),
			true
		) === true
		) {
			return $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
		}

		throw new RuntimeException('Configuration service is not available.');
	}//end getConfigurationService()

	/**
	 * Load settings from the filinq_register.json file
	 *
	 * @return array<string, mixed> The loaded settings configuration
	 *
	 * @throws \RuntimeException If settings loading fails
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function loadSettings(): array {
		$settingsFilePath = __DIR__ . '/../Settings/filinq_register.json';

		try {
			if (file_exists($settingsFilePath) === false) {
				throw new RuntimeException('Settings file not found at: ' . $settingsFilePath);
			}

			$jsonContent = file_get_contents($settingsFilePath);
			if ($jsonContent === false) {
				throw new RuntimeException('Failed to read settings file');
			}

			$settings = json_decode($jsonContent, true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				throw new RuntimeException('Error decoding JSON: ' . json_last_error_msg());
			}

			if (isset($settings['info']['version']) === false) {
				throw new RuntimeException(
					'Settings file does not contain version information'
				);
			}

			return $settings;
		} catch (Exception $e) {
			throw new RuntimeException('Failed to load settings: ' . $e->getMessage());
		}//end try

	}//end loadSettings()

	/**
	 * Initializes the app with all required components
	 *
	 * @return array<string, mixed> The initialization results
	 *
	 * @throws \RuntimeException If initialization fails
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function initialize(): array {
		$results = [
			'configuration' => false,
			'errors' => [],
			'info' => [],
		];

		try {
			$outcome = $this->importSettings(configurationService: $this->requireConfigurationService());
			$results['configuration'] = $outcome['imported'];
			$results['info'][] = $outcome['message'];
		} catch (Exception $e) {
			$results['errors'][] = $e->getMessage();
			$this->logger->error(
				'Failed to initialize Filinq: ' . $e->getMessage(),
				['app' => $this->appName]
			);
		}//end try

		return $results;
	}//end initialize()

	/**
	 * OpenRegister's configuration service, once OpenRegister is installed,
	 * recent enough and enabled.
	 *
	 * @return \OCA\OpenRegister\Service\ConfigurationService The configuration service.
	 *
	 * @throws \RuntimeException When OpenRegister or its configuration service is not available.
	 */
	private function requireConfigurationService(): \OCA\OpenRegister\Service\ConfigurationService {
		if ($this->isOpenRegisterInstalled() === false) {
			throw new RuntimeException(
				'OpenRegister is not installed or version is too low'
			);
		}

		if ($this->isOpenRegisterEnabled() === false) {
			throw new RuntimeException('OpenRegister is not enabled');
		}

		try {
			return $this->getConfigurationService();
		} catch (Exception $e) {
			throw new RuntimeException(
				'OpenRegister configuration service is not available: ' . $e->getMessage()
			);
		}
	}//end requireConfigurationService()

	/**
	 * Persist the version we just imported. Nothing else writes this
	 * key — not this app, not OpenRegister — so without it
	 * `$currentVersion` in importSettings() stays at its '0.0.0' default forever, the
	 * version gate can never close, and this import runs on EVERY
	 * request. It is reached from Application::boot(), so that is every
	 * request to the whole instance, not just Filinq's own.
	 *
	 * Measured 2026-07-29 on the dev instance, an OpenRegister object
	 * create: 354ms median with the key absent, 255ms with it set —
	 * ~100ms per request, ~28%, plus 14 schema lookups.
	 *
	 * @param string $version The configuration version just imported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function rememberImportedVersion(string $version): void {
		$this->config->setValueString(
			$this->appName,
			'configuration_version',
			$version
		);

	}//end rememberImportedVersion()

	/**
	 * Import the shipped settings when they are newer than the imported ones.
	 *
	 * @param \OCA\OpenRegister\Service\ConfigurationService $configurationService OpenRegister's configuration service.
	 *
	 * @return array{imported: bool, message: string} Whether it imported, and what happened.
	 *
	 * @throws \RuntimeException When the settings file cannot be loaded.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function importSettings(\OCA\OpenRegister\Service\ConfigurationService $configurationService): array {
		$currentVersion = $this->config->getValueString(
			$this->appName,
			'configuration_version',
			'0.0.0'
		);
		$settings = $this->loadSettings();

		// Idempotently ensure the templateVersion register/schema config
		// keys exist. Run before the version gate so existing installs
		// (already at the current config version) get back-filled without
		// requiring a config-version bump.
		$this->provisionTemplateVersionConfig();

		$settingsVersion = $settings['info']['version'];
		if (version_compare($settingsVersion, $currentVersion, '<=') === true) {
			$this->provisionObjectTypeBindings(version: (string) $settingsVersion);
			return [
				'imported' => false,
				'message'  => 'Configuration version ' . $currentVersion . ' is up to date or newer than ' . $settingsVersion,
			];
		}

		(new OpenRegisterAppImport())->run(
			importer: $configurationService,
			import: ['appId' => $this->appName, 'data' => $settings, 'version' => $settingsVersion, 'force' => false]
		);

		$this->rememberImportedVersion(version: (string) $settingsVersion);

		$this->provisionObjectTypeBindings(version: (string) $settingsVersion);

		return ['imported' => true, 'message' => 'Configuration updated to version ' . $settingsVersion];
	}//end importSettings()

	/**
	 * Write the object type bindings an administrator has not set, once per
	 * settings version.
	 *
	 * A fresh install had no `<type>_register`/`<type>_schema` keys, so every
	 * feature that resolves its object type through them (template upload and
	 * import among them) refused until an administrator chose each register
	 * and schema. The provisioner fills the empty keys from the app's own
	 * register. The marker keeps this to one run per settings version, so an
	 * ordinary request costs one cached config read.
	 *
	 * @param string $version The settings version just checked or imported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-auto-initialization-on-boot-req-set-03
	 */
	private function provisionObjectTypeBindings(string $version): void {
		if ($this->config->getValueString($this->appName, self::BINDINGS_MARKER, '') === $version) {
			return;
		}

		try {
			$written = $this->container->get(ObjectTypeBindingProvisioner::class)->provision();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Object type bindings not provisioned: ' . $e->getMessage(),
				['app' => $this->appName]
			);
			return;
		}

		// Not found yet (the register is imported later, or OpenRegister could
		// not be read): no marker, so the next request tries again.
		if ($written === null) {
			return;
		}

		$this->config->setValueString($this->appName, self::BINDINGS_MARKER, $version);

	}//end provisionObjectTypeBindings()

	/**
	 * Provision the templateVersion register/schema app-config keys
	 *
	 * Template editing writes a version-history snapshot before saving, which
	 * needs the `templateVersion_register` and `templateVersion_schema` app
	 * config keys. Unlike `template_*`, these were never provisioned, so every
	 * template update threw RegisterNotConfiguredException and surfaced a 500.
	 *
	 * The `templateVersion` schema lives in the same register(s) as
	 * `template`. This method resolves the schema ID from OpenRegister by slug
	 * and prefers to co-locate version objects in the same register the
	 * templates themselves use (`template_register`), falling back to whichever
	 * register holds the `templateVersion` schema. It is idempotent: keys that
	 * are already populated are left untouched, and any resolution failure is
	 * logged without aborting initialization.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	private function provisionTemplateVersionConfig(): void {
		$existingRegister = $this->config->getValueString($this->appName, 'templateVersion_register', '');
		$existingSchema = $this->config->getValueString($this->appName, 'templateVersion_schema', '');

		if (empty($existingRegister) === false && empty($existingSchema) === false) {
			// Already provisioned — nothing to do.
			return;
		}

		try {
			if ($this->writeLocatedTemplateVersion() === true) {
				return;
			}

			$this->logger->warning(
				'templateVersion schema not found in any register; '
				. 'template version history will be unavailable'
			);
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to provision templateVersion config: ' . $e->getMessage(),
				['app' => $this->appName]
			);
		}//end try

	}//end provisionTemplateVersionConfig()

	/**
	 * Write the templateVersion config keys when OpenRegister knows where the
	 * schema lives.
	 *
	 * @return bool Whether a location was found and written.
	 *
	 * @throws Exception When OpenRegister cannot be asked.
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	private function writeLocatedTemplateVersion(): bool {
		$location = $this->locateTemplateVersion();
		if ($location === null) {
			return false;
		}

		$this->writeTemplateVersionConfig(registerId: $location['registerId'], schemaId: $location['schemaId']);

		return true;

	}//end writeLocatedTemplateVersion()

	/**
	 * Ask OpenRegister which register and schema hold templateVersion objects.
	 *
	 * @return array{registerId: string, schemaId: string}|null The location, or null when none holds the schema.
	 *
	 * @throws Exception When OpenRegister cannot be asked.
	 */
	private function locateTemplateVersion(): ?array {
		$registerService = $this->container->get('OCA\OpenRegister\Service\RegisterService');
		$schemaMapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');

		$registers = $registerService->findAll(
			limit: null,
			offset: null,
			filters: [],
			searchConditions: [],
			searchParams: []
		);

		return $this->resolveTemplateVersionLocation(
			registers: $registers,
			schemaMapper: $schemaMapper
		);

	}//end locateTemplateVersion()

	/**
	 * Locate the register + schema IDs that should hold templateVersion objects
	 *
	 * Scans every register's schema list for the `templateVersion` slug. An
	 * exact match with the templates' own register wins immediately; otherwise
	 * the first register carrying the schema is used as a fallback. A schema
	 * that cannot be loaded is skipped rather than aborting the scan.
	 *
	 * The templates' own register is read from the `template_register` app
	 * config, so version snapshots are co-located with the templates.
	 *
	 * @param iterable<mixed> $registers    Registers returned by OpenRegister's RegisterService.
	 * @param mixed           $schemaMapper OpenRegister's SchemaMapper, used to resolve schema IDs.
	 *
	 * @return array{registerId: string, schemaId: string}|null The resolved location, or null when absent.
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	private function resolveTemplateVersionLocation(iterable $registers, mixed $schemaMapper): ?array {
		$templateRegister   = $this->config->getValueString($this->appName, 'template_register', '');
		$fallbackRegisterId = '';
		$schemaId           = '';

		foreach ($this->templateVersionSchemas(registers: $registers, schemaMapper: $schemaMapper) as [$registerId, $found]) {
			$schemaId = $found;

			if ($registerId === $templateRegister) {
				// Exact co-location with the templates register.
				return $this->versionLocation(registerId: $registerId, schemaId: $schemaId);
			}

			if ($fallbackRegisterId === '') {
				$fallbackRegisterId = $registerId;
			}
		}

		if ($fallbackRegisterId !== '' && $schemaId !== '') {
			return $this->versionLocation(registerId: $fallbackRegisterId, schemaId: $schemaId);
		}

		return null;
	}//end resolveTemplateVersionLocation()

	/**
	 * Yield [registerId, schemaId] for every register schema with the templateVersion slug
	 *
	 * Lazy, so the scan stops loading schemas once the caller returns. A schema
	 * that cannot be loaded is skipped.
	 *
	 * @param iterable<mixed> $registers    Registers returned by OpenRegister's RegisterService.
	 * @param mixed           $schemaMapper OpenRegister's SchemaMapper.
	 *
	 * @return Generator<int, array{0: string, 1: string}>
	 */
	private function templateVersionSchemas(iterable $registers, mixed $schemaMapper): Generator {
		foreach ($registers as $register) {
			$registerArr = $register->jsonSerialize();

			foreach (($registerArr['schemas'] ?? []) as $candidateSchemaId) {
				try {
					$schemaArr = $schemaMapper->find(id: $candidateSchemaId)->jsonSerialize();
				} catch (Exception $schemaError) {
					continue;
				}

				if (($schemaArr['slug'] ?? '') === 'templateVersion') {
					yield [(string)($registerArr['id'] ?? ''), (string)($schemaArr['id'] ?? '')];
				}
			}
		}
	}//end templateVersionSchemas()

	/**
	 * Build the register/schema location pair
	 *
	 * @param string $registerId The register ID.
	 * @param string $schemaId   The schema ID.
	 *
	 * @return array{registerId: string, schemaId: string} The location.
	 */
	private function versionLocation(string $registerId, string $schemaId): array {
		return [
			'registerId' => $registerId,
			'schemaId'   => $schemaId,
		];
	}//end versionLocation()

	/**
	 * Write the resolved templateVersion register/schema config keys
	 *
	 * @param string $registerId The OpenRegister register ID to store.
	 * @param string $schemaId The templateVersion schema ID to store.
	 *
	 * @return void
	 */
	private function writeTemplateVersionConfig(string $registerId, string $schemaId): void {
		$this->config->setValueString($this->appName, 'templateVersion_register', $registerId);
		$this->config->setValueString($this->appName, 'templateVersion_schema', $schemaId);
		$this->config->setValueString($this->appName, 'templateVersion_source', 'openregister');

		$this->logger->info(
			'Provisioned templateVersion register/schema config',
			[
				'register' => $registerId,
				'schema' => $schemaId,
			]
		);

	}//end writeTemplateVersionConfig()
}//end class
