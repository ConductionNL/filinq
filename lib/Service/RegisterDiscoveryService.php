<?php

/**
 * Register Discovery Service
 *
 * Service for discovering available registers and their schemas from
 * OpenRegister. Also handles loading object type configuration defaults.
 * Extracted from SettingsService to reduce class complexity.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\RegisterService;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service for discovering available registers and loading object type config
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class RegisterDiscoveryService {

	/**
	 * The application name
	 *
	 * @var string
	 */
	private readonly string $appName;

	/**
	 * Constructor for RegisterDiscoveryService
	 *
	 * @param IAppConfig $config App configuration interface
	 * @param LoggerInterface $logger Logger interface
	 * @param RegisterService $registerService Register service for getting registers
	 * @param SchemaMapper $schemaMapper Schema mapper for expanding schema IDs
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
		private readonly RegisterService $registerService,
		private readonly SchemaMapper $schemaMapper,
	) {
		$this->appName = 'filinq';

	}//end __construct()

	/**
	 * Fetch available registers from OpenRegister with schemas
	 *
	 * Calls `RegisterService::findAll`, serializes each register via
	 * `jsonSerialize`, then expands schema IDs to full schema objects
	 * (with `properties` stripped). On orphan schema IDs, the bare ID is
	 * retained in place (heterogeneous array of objects + ints) —
	 * `filterSchemaProperties()` passes those through unchanged.
	 *
	 * Mirrors the expansion logic in OpenRegister's
	 * `RegistersController::index` for `_extend: ['schemas']`, but performed
	 * inline so filinq doesn't depend on a non-existent serialized helper.
	 * Catches `Throwable` (the only common ancestor of `Exception` and
	 * `Error` in PHP 7+) so any failure — including a missing method on an
	 * older OR sidecar — falls back to an empty registers list rather than
	 * bubbling a 500 to the controller.
	 *
	 * @return array<int, array<string, mixed>> List of register arrays with filtered schemas
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function fetchAvailableRegisters(): array {
		try {
			$registers = $this->registerService->findAll(
				limit: null,
				offset: null,
				filters: [],
				searchConditions: [],
				searchParams: []
			);

			$rawRegisters = array_map(
				fn ($register) => $this->expandSchemas(registerArr: $register->jsonSerialize()),
				$registers
			);

			return array_map([$this, 'filterSchemas'], $rawRegisters);
		} catch (Throwable $e) {
			// Catches both Exception (runtime failures from OpenRegister) and
			// Error (e.g. "Call to undefined method" when the deployed OR is
			// older than #1428 — see openregister#1428). Either way the
			// graceful fallback is an empty list; the controller still
			// returns a 200 with whatever non-register settings it can
			// assemble.
			$this->logRegisterListFailure(failure: $e);
			return [];
		}//end try

	}//end fetchAvailableRegisters()

	/**
	 * Log that the register list could not be read and an empty list is used.
	 *
	 * @param Throwable $failure What went wrong.
	 *
	 * @return void
	 */
	private function logRegisterListFailure(Throwable $failure): void {
		$this->logger->warning(
			'OpenRegister register list failed - using empty registers list',
			[
				'exception' => $failure->getMessage(),
				'class' => get_class($failure),
				'file' => $failure->getFile(),
				'line' => $failure->getLine(),
			]
		);

	}//end logRegisterListFailure()

	/**
	 * Expand a serialized register's schema IDs to full schema objects.
	 *
	 * An orphan schema ID (one the mapper cannot find) is kept as the bare ID.
	 *
	 * @param array<string, mixed> $registerArr Serialized register.
	 *
	 * @return array<string, mixed> The register with its schemas expanded.
	 */
	private function expandSchemas(array $registerArr): array {
		if (isset($registerArr['schemas']) === false || is_array($registerArr['schemas']) === false) {
			return $registerArr;
		}

		$expanded = [];
		foreach ($registerArr['schemas'] as $schemaId) {
			try {
				$expanded[] = $this->schemaMapper->find(id: $schemaId)->jsonSerialize();
			} catch (\Exception $schemaError) {
				// Orphan schema — retain bare ID for transparency.
				$expanded[] = $schemaId;
			}
		}

		$registerArr['schemas'] = $expanded;

		return $registerArr;
	}//end expandSchemas()

	/**
	 * Strip the `properties` field from each schema in a serialized register
	 *
	 * Input is the already-serialized register array — each entry in `schemas`
	 * is either a full schema array (when expansion succeeded) or a bare ID
	 * (orphan schema). `filterSchemaProperties()` handles both transparently.
	 *
	 * @param array<string, mixed> $registerArray Serialized register
	 *
	 * @return array<string, mixed> Serialized register with filtered schemas
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called as the callable array
	 * `[$this, 'filterSchemas']` from array_map() at line 129. PHPMD resolves
	 * only direct `$this->method()` calls, so a callable-array reference reads
	 * to it as no caller at all — a false positive, verified by grep.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function filterSchemas(array $registerArray): array {
		if (isset($registerArray['schemas']) === true && is_array($registerArray['schemas']) === true) {
			$registerArray['schemas'] = array_map(
				[$this, 'filterSchemaProperties'],
				$registerArray['schemas']
			);
		}

		return $registerArray;
	}//end filterSchemas()

	/**
	 * Filter out the properties field from a schema array
	 *
	 * @param mixed $schema The schema data
	 *
	 * @return mixed The filtered schema
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called as the callable array
	 * `[$this, 'filterSchemaProperties']` from array_map() at line 168. PHPMD
	 * resolves only direct `$this->method()` calls, so a callable-array
	 * reference reads to it as no caller at all — a false positive, verified
	 * by grep.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function filterSchemaProperties(mixed $schema): mixed {
		if (is_array($schema) === false) {
			return $schema;
		}

		unset($schema['properties']);

		return $schema;
	}//end filterSchemaProperties()

	/**
	 * Load object type configuration defaults from app config
	 *
	 * @param array<string> $objectTypes The object types to load config for
	 *
	 * @return array<string, string> Configuration key-value pairs
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function loadObjectTypeConfiguration(array $objectTypes): array {
		$configuration = [];
		foreach ($objectTypes as $type) {
			$sourceKey = "{$type}_source";
			$schemaKey = "{$type}_schema";
			$registerKey = "{$type}_register";

			$configuration[$sourceKey] = $this->config->getValueString(
				$this->appName,
				$sourceKey,
				'openregister'
			);
			$configuration[$schemaKey] = $this->config->getValueString(
				$this->appName,
				$schemaKey,
				''
			);
			$configuration[$registerKey] = $this->config->getValueString(
				$this->appName,
				$registerKey,
				''
			);
		}//end foreach

		return $configuration;
	}//end loadObjectTypeConfiguration()
}//end class
