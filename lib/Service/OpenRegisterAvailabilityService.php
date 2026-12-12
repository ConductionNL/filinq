<?php

/**
 * Open Register Availability Service
 *
 * Owns the "is OpenRegister present and new enough, and how do I get its
 * ObjectService" concern. Extracted from SettingsService so that settings
 * handling is not also responsible for app-manager probing, manifest parsing
 * and DI-container resolution.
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

use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Resolves OpenRegister availability, minimum version and ObjectService
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class OpenRegisterAvailabilityService {

	/**
	 * The unique identifier for the OpenRegister application
	 *
	 * @var string The ID of the OpenRegister app
	 */
	public const OPENREGISTER_APP_ID = 'openregister';

	/**
	 * OpenRegister's lifecycle transition engine, by class name.
	 */
	public const TRANSITION_ENGINE = 'OCA\\OpenRegister\\Service\\Lifecycle\\TransitionEngine';

	/**
	 * OpenRegister's file service, which writes and verifies a redacted copy.
	 */
	public const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * OpenRegister's anonymisation settings, which hold `requireReview`.
	 *
	 * @var string
	 */
	private const REDACTION_SETTINGS = 'OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface';

	/**
	 * The first OpenRegister release whose anonymise result carries `verification` (REQ-RRS-001).
	 */
	public const VERIFICATION_RELEASE = '2.2.0';

	/**
	 * Fallback minimum OpenRegister version if the manifest cannot be read.
	 *
	 * The canonical source of truth is `openspec/manifest.yaml`
	 * (`dependencies.openregister.minVersion`) per
	 * docudesk-adopt-or-abstractions task 1. This constant is only used when
	 * the manifest is missing/unreadable so the runtime still has a defensive
	 * floor; the manifest validator enforces parity.
	 *
	 * @var string Fallback minimum required version of OpenRegister.
	 */
	public const FALLBACK_MIN_OPENREGISTER_VERSION = '0.2.10';

	/**
	 * Cached minimum OpenRegister version resolved from the manifest.
	 *
	 * @var string|null
	 */
	private ?string $cachedMinVersion = null;

	/**
	 * OpenRegisterAvailabilityService constructor
	 *
	 * @param IAppManager $appManager App manager interface
	 * @param ContainerInterface $container Container for DI
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Checks if OpenRegister is installed and meets version requirements
	 *
	 * @return bool True if OpenRegister is installed and meets version requirements
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function isInstalled(): bool {
		if ($this->appManager->isInstalled(self::OPENREGISTER_APP_ID) === false) {
			return false;
		}

		$currentVersion = $this->appManager->getAppVersion(self::OPENREGISTER_APP_ID);
		return version_compare($currentVersion, $this->getMinVersion(), '>=') === true;
	}//end isInstalled()

	/**
	 * Resolve the minimum supported OpenRegister version.
	 *
	 * Reads `dependencies.openregister.minVersion` from the project's
	 * `openspec/manifest.yaml`. Falls back to FALLBACK_MIN_OPENREGISTER_VERSION
	 * when the manifest is missing, unreadable, or shaped unexpectedly so the
	 * boot path stays defensive. The result is memoised per-instance.
	 *
	 * @return string Semantic version of the minimum supported OpenRegister.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getMinVersion(): string {
		if ($this->cachedMinVersion !== null) {
			return $this->cachedMinVersion;
		}

		$manifestPath = dirname(__DIR__, 2) . '/openspec/manifest.yaml';
		$minVersion = self::FALLBACK_MIN_OPENREGISTER_VERSION;
		if (is_file($manifestPath) === true && is_readable($manifestPath) === true) {
			$contents = file_get_contents($manifestPath);
			if (is_string($contents) === true && preg_match(
				'/dependencies:\s*\n(?:\s+#[^\n]*\n)*\s+openregister:\s*\n(?:\s+#[^\n]*\n)*\s+minVersion:\s*["\']?([0-9][0-9A-Za-z\.\-+]*)["\']?/m',
				$contents,
				$matches
			) === 1
			) {
				$minVersion = $matches[1];
			}
		}

		$this->cachedMinVersion = $minVersion;
		return $minVersion;
	}//end getMinVersion()

	/**
	 * Attempts to retrieve the OpenRegister service from the container
	 *
	 * @return \OCA\OpenRegister\Service\ObjectService|null The OpenRegister service
	 *
	 * @throws \RuntimeException If the service is not available
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getObjectService(): ?\OCA\OpenRegister\Service\ObjectService {
		if (in_array(
			self::OPENREGISTER_APP_ID,
			$this->appManager->getInstalledApps(),
			true
		) === true
		) {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * OpenRegister's lifecycle transition engine, or null when this OpenRegister has none.
	 *
	 * A schema that declares `x-openregister-lifecycle` moves through its named
	 * transitions (ADR-031). Null when OpenRegister is not installed, or is too
	 * old to run a transition on an app's behalf, so a caller can fall back to
	 * the write it made before.
	 *
	 * @return object|null The engine, exposing `transitionAsSystem()`.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md#requirement-a-cancelled-request-must-be-visibly-cancelled-and-must-not-be-re-signable
	 */
	public function getTransitionEngine(): ?object {
		if (in_array(self::OPENREGISTER_APP_ID, $this->appManager->getInstalledApps(), true) === false) {
			return null;
		}

		try {
			$engine = $this->container->get(self::TRANSITION_ENGINE);
		} catch (\Throwable $e) {
			return null;
		}

		if (is_object($engine) === false || method_exists($engine, 'transitionAsSystem') === false) {
			return null;
		}

		return $engine;
	}//end getTransitionEngine()
	/**
	 * Whether the installed OpenRegister verifies the redacted copies it writes.
	 *
	 * The capability is OpenRegister's `FileService::getLastVerification()`
	 * (openregister redaction-release-safeguards, REQ-RRS-001). Not installed,
	 * not resolvable or without the method all answer false.
	 *
	 * @return bool True when OpenRegister returns `verification`.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
	 */
	public function supportsVerification(): bool {
		if (in_array(self::OPENREGISTER_APP_ID, $this->appManager->getInstalledApps(), true) === false) {
			return false;
		}

		try {
			$fileService = $this->container->get(self::FILE_SERVICE);
		} catch (\Throwable $e) {
			return false;
		}

		return is_object($fileService) === true && method_exists($fileService, 'getLastVerification') === true;
	}//end supportsVerification()

	/**
	 * Whether OpenRegister's review gate is on (`anonymisation.requireReview`).
	 *
	 * The gate is the engine's (REQ-RWB-02), so filinq's checked gate setting
	 * shows this value rather than a value of its own. Null when OpenRegister is
	 * absent or keeps no such setting.
	 *
	 * @return bool|null True when the engine requires a review, null when unknown.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function requiresReview(): ?bool {
		if (in_array(self::OPENREGISTER_APP_ID, $this->appManager->getInstalledApps(), true) === false) {
			return null;
		}

		try {
			$settings = $this->container->get(self::REDACTION_SETTINGS);
		} catch (\Throwable $e) {
			return null;
		}

		if (is_object($settings) === false || method_exists($settings, 'requireReview') === false) {
			return null;
		}

		return ($settings->requireReview() === true);
	}//end requiresReview()

	/**
	 * Refuse a redacted copy when OpenRegister cannot verify it.
	 *
	 * @return void
	 *
	 * @throws EngineVerificationMissingException When the installed OpenRegister returns no `verification`.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
	 */
	public function assertEngineVerifies(): void {
		if ($this->supportsVerification() === false) {
			throw new EngineVerificationMissingException(release: self::VERIFICATION_RELEASE);
		}
	}//end assertEngineVerifies()
	/**
	 * The refusal a caller answers with when OpenRegister cannot verify, or null when it can.
	 *
	 * @param IL10N $l10n Translator for the message.
	 *
	 * @return array{refusal: array{body: array<string, string>, status: int}}|null The refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
	 */
	public function refusal(IL10N $l10n): ?array {
		if ($this->supportsVerification() === true) {
			return null;
		}

		return [
			'refusal' => [
				'body' => [
					'error' => $l10n->t(
						'Anonymisation refused: filinq needs OpenRegister %s or later, which verifies every redacted copy. No file was written.',
						[self::VERIFICATION_RELEASE]
					),
					'engineRelease' => self::VERIFICATION_RELEASE,
				],
				'status' => Http::STATUS_SERVICE_UNAVAILABLE,
			],
		];
	}//end refusal()
}//end class
