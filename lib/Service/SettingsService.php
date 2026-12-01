<?php

/**
 * Settings Service
 *
 * Service for handling settings-related operations in Filinq.
 * Provides functionality for retrieving and saving settings.
 * Delegates initialization to SettingsInitializer and register
 * discovery to RegisterDiscoveryService.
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
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/changes/ocr-document-scanning/tasks.md#task-4.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Support\AppConfigFlag;
use Exception;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Service\Review\ReviewSettingsRules;
use OCA\Filinq\Service\Extraction\UnattendedThresholdSetting;
use OCA\Filinq\Service\Support\RegisterSetup;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for handling settings-related operations in Filinq
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/ocr-document-scanning/tasks.md#task-4.1
 * @spec openspec/changes/files-confidential-labels/specs/files-confidential-labels/spec.md#requirement-optionally-suggest-batchfolder-analysis-priority-req-ddfcl-003
 */
class SettingsService implements SettingsServiceInterface {

	/**
	 * The scalar feature toggles, in the order the settings list them:
	 * key => [default, kind]. Kinds: `int` casts to an integer, `on` is true
	 * only for '1', `notOff` is true for anything but '0', `text` is the
	 * stored string.
	 *
	 * The guardian consent age (signer-identity-rails REQ-DDSIR-008) defaults
	 * to 16, the Dutch age of consent. The anonymise output format is the
	 * tenant-wide default for the anonymise endpoint's `outputFormat`:
	 * 'pdf-only' converts via the cascade and deletes the native anonymised
	 * intermediate, 'pdf' converts but keeps it, 'preserve' returns the
	 * native input format.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const TOGGLE_DEFAULTS = [
		'publication_objection_period_days'          => ['28', 'int'],
		'enable_language_detection'                  => ['1', 'on'],
		'enable_keyword_extraction'                  => ['1', 'on'],
		'enable_topic_classification'                => ['1', 'on'],
		'enable_contract_term_extraction'            => ['1', 'on'],
		'enable_inbound_classification'              => ['1', 'notOff'],
		'signing_enabled'                            => ['0', 'on'],
		'signing_provider'                           => ['native', 'text'],
		'signing_default_level'                      => ['SES', 'text'],
		'libresign_qualified'                        => ['0', 'on'],
		'signing_request_expiry_days'                => ['30', 'int'],
		'signing_guardian_consent_age'               => ['16', 'text'],
		'filinq.anonymisation.default_output_format' => ['pdf-only', 'text'],
		'filinq.review.checked_gate'                 => ['enforced', 'text'],
		'filinq.review.certain_from'                 => ['0.85', 'float'],
		'extraction_unattended_threshold'            => ['0.9', 'text'],
		self::FOUR_EYES_KEY                          => [self::FOUR_EYES_DEFAULT, 'text'],
	];

	/**
	 * The application name for identification and configuration purposes
	 *
	 * @var string The name of the app
	 */
	private readonly string $appName;

	/**
	 * SettingsService constructor
	 *
	 * @param IAppConfig $config App configuration interface
	 * @param LoggerInterface $logger Logger interface
	 * @param RegisterSetup $registers Register discovery and the settings initializer.
	 * @param OcrService $ocrService OCR service for Tesseract status
	 * @param LegalBasisProposalService $legalBasisProposal Grondslag-per-entity-type proposal service
	 * @param OpenRegisterAvailabilityService $openRegister OpenRegister availability resolver
	 * @param ReviewSettingsRules|null $reviewRules The review workbench's save rules (gate mode, certain-from).
	 * @param QpdfDecryptor|null $qpdf The qpdf probe for the admin status line; nullable
	 *                                 so no construction site shifts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ocr-document-scanning/tasks.md#task-4.2
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
		private readonly RegisterSetup $registers,
		private readonly OcrService $ocrService,
		private readonly LegalBasisProposalService $legalBasisProposal,
		private readonly OpenRegisterAvailabilityService $openRegister,
		private readonly ?ReviewSettingsRules $reviewRules = null,
		private readonly ?QpdfDecryptor $qpdf = null,
	) {
		$this->appName = 'filinq';

	}//end __construct()

	/**
	 * Checks if OpenRegister is installed and meets version requirements
	 *
	 * @return bool True if OpenRegister is installed and meets version requirements
	 */
	private function isOpenRegisterInstalled(): bool {
		return $this->openRegister->isInstalled();
	}//end isOpenRegisterInstalled()

	/**
	 * OpenRegister's lifecycle transition engine, or null when this OpenRegister has none.
	 *
	 * @return object|null The engine, exposing `transitionAsSystem()`.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md#requirement-a-cancelled-request-must-be-visibly-cancelled-and-must-not-be-re-signable
	 */
	public function getTransitionEngine(): ?object {
		return $this->openRegister->getTransitionEngine();
	}//end getTransitionEngine()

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
		return $this->openRegister->getObjectService();
	}//end getObjectService()

	/**
	 * A slug search on OpenRegister's ObjectService, in the form the installed OpenRegister declares.
	 *
	 * @return SlugSearch The search.
	 *
	 * Final, so a test double of this service still runs it over its own getObjectService().
	 *
	 * @throws RuntimeException If the ObjectService is not available
	 *
	 * @spec openspec/specs/openregister-bridge/spec.md
	 */
	final public function slugSearch(): SlugSearch {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException(message: 'OpenRegister ObjectService is not available.');
		}

		return new SlugSearch(objects: $objectService);
	}//end slugSearch()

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
		return $this->registers->initializer->initialize();
	}//end initialize()

	/**
	 * The feature toggles alone, without the rest of the settings payload.
	 *
	 * {@see getAllSettings()} assembles what the ADMIN SETTINGS PAGE needs:
	 * every available register with its schemas, the object-type
	 * configuration, OCR status and the grondslag selector data. That is
	 * correct for a settings screen and catastrophic on a write path — the
	 * register/schema discovery alone issued 1,471 `SchemaMapper::find()`
	 * calls (one per schema on the instance) when it was reached from
	 * {@see \OCA\Filinq\EventListener\EnrichmentRunner}, which runs inside
	 * an unrelated app's object save. Measured 2026-07-29: 96% of ALL schema
	 * reads during an OpenRegister object create originated there, and the
	 * create took 9-17s.
	 *
	 * Anything that only needs a toggle MUST call this instead. These are
	 * plain IAppConfig reads and touch no register or schema.
	 *
	 * @return array<string, mixed> Feature toggle settings.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getFeatureToggles(): array {
		return $this->loadFeatureToggles();
	}//end getFeatureToggles()

	/**
	 * The OCR settings: tenant-wide toggles read by OcrService, and whether
	 * an arriving intake scan is read in the background.
	 *
	 * @return array{ocr_enabled: bool, ocr_languages: string, ocr_dpi: int, ocr_on_arrival: bool, 'intake.brp_lookup_enabled': bool} The settings.
	 *
	 * @spec openspec/changes/archive/2026-09-29-intake-ocr-on-arrival/tasks.md#task-1.4
	 * @spec openspec/changes/intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-the-brp-is-asked-only-under-a-declared-purpose-req-ibr-002
	 */
	private function loadOcrSettings(): array {
		return [
			'ocr_enabled' => $this->config->getValueString($this->appName, 'ocr_enabled', '1') === '1',
			'ocr_languages' => $this->config->getValueString($this->appName, 'ocr_languages', 'nld+eng'),
			'ocr_dpi' => (int)$this->config->getValueString($this->appName, 'ocr_dpi', '300'),
			'ocr_on_arrival' => $this->config->getValueString($this->appName, 'ocr_on_arrival', '1') === '1',
			// Base registry lookups of an arriving document's BSN (intake-base-registry-enrichment D3): off unless an admin turns it on.
			'intake.brp_lookup_enabled' => $this->config->getValueString($this->appName, 'intake.brp_lookup_enabled', '0') === '1',
		];

	}//end loadOcrSettings()

	/**
	 * Load feature toggle settings from app config
	 *
	 * @return array<string, mixed> Feature toggle settings
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/archive/2026-09-29-intake-ocr-on-arrival/tasks.md#task-1.4
	 */
	private function loadFeatureToggles(): array {
		$toggles = [];
		foreach (self::TOGGLE_DEFAULTS as $key => $spec) {
			$toggles[$key] = $this->toggleValue(key: $key, spec: $spec);
		}

		return [
			...$toggles,
			// OCR document scanning (ocr-document-scanning) and reading on
			// arrival (intake-ocr-on-arrival).
			...$this->loadOcrSettings(),
			// Reversible pseudonymisation: the groups that may restore names,
			// besides admins. A list that does not decode reads as [] here;
			// PseudonymRestoreGate reads the raw value and refuses everyone.
			'pseudonymisation_restore_allowed_groups' => $this->decodeList(
				raw: $this->config->getValueString($this->appName, 'pseudonymisation_restore_allowed_groups', '[]')
			),
			// Legal holds: the groups that may place and release them, besides
			// admins. LegalHoldAuthority reads the raw value and refuses everyone
			// when it does not decode.
			'legal_hold_authority_groups' => $this->decodeList(
				raw: $this->config->getValueString($this->appName, 'legal_hold_authority_groups', '[]')
			),
			// Propose-grondslag-per-entity-type — instance-global map of
			// entity type → base slug(s), used to pre-fill a proposed
			// grondslag onto freshly-detected entities. Decoded to an
			// object so the settings UI can bind it directly.
			'filinq.grondslagen.entity_type_bases' => $this->legalBasisProposal->getMapping(),
			// Entity types left enabled for automatic detection. Returned as an
			// explicit list (all curated types when unset) so the settings UI
			// renders the selector all-on by default; an empty/complete
			// selection is treated as "all types" at detection time.
			'filinq.anonymisation.enabled_entity_types' => $this->legalBasisProposal->getEnabledEntityTypes(),
			// Files-confidential-labels — read-only sensitivity signal
			// ingested from files_confidential (TSCP/BAILS system tags).
			// The vocabulary maps tag/label name to a normalised level;
			// decoded to an object so the settings UI can bind it directly
			// and falls back to the seeded TSCP/BAILS default names when
			// unset (design.md Open Questions).
			'filinq.confidentiality.label_vocabulary' => $this->getConfidentialityVocabulary(),
			// Off by default: purely a suggestion signal that reorders
			// batch/folder analysis, never gates/blocks/redacts (design.md D3).
			// Stored as a string by updateSettings(): a typed boolean read
			// threw and answered every settings read 500 after a save.
			'filinq.confidentiality.prioritise_analysis' => (new AppConfigFlag(config: $this->config))->isOn(
				app: $this->appName,
				key: 'filinq.confidentiality.prioritise_analysis'
			),
		];

	}//end loadFeatureToggles()

	/**
	 * One scalar toggle, read with its default and typed by its kind.
	 *
	 * @param string                       $key  The app config key.
	 * @param array{0: string, 1: string} $spec The default and the kind.
	 *
	 * @return int|float|bool|string The typed value.
	 */
	private function toggleValue(string $key, array $spec): int|float|bool|string {
		$raw = $this->config->getValueString($this->appName, $key, $spec[0]);

		return match ($spec[1]) {
			'int' => (int)$raw,
			'float' => (float)$raw,
			'on' => $raw === '1',
			'notOff' => $raw !== '0',
			default => $raw,
		};

	}//end toggleValue()

	/**
	 * Read the configured confidentiality-label vocabulary for the settings
	 * UI, falling back to ConfidentialityLabelService's default TSCP/BAILS
	 * names when unset or unreadable.
	 *
	 * @return array<string, int> Map of label/tag name to normalised level
	 *
	 * @spec openspec/changes/files-confidential-labels/specs/files-confidential-labels/spec.md#requirement-read-a-files-confidentiality-label-availability-guarded-req-ddfcl-001
	 */
	private function getConfidentialityVocabulary(): array {
		$raw = $this->config->getValueString(
			$this->appName,
			ConfidentialityLabelService::VOCABULARY_KEY,
			''
		);
		if ($raw === '') {
			return ConfidentialityLabelService::DEFAULT_VOCABULARY;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false || empty($decoded) === true) {
			return ConfidentialityLabelService::DEFAULT_VOCABULARY;
		}

		return $decoded;
	}//end getConfidentialityVocabulary()

	/**
	 * Get Tesseract OCR availability status
	 *
	 * @return array{tesseractAvailable: bool, tesseractVersion: string|null} OCR status
	 *
	 * @spec openspec/changes/ocr-document-scanning/tasks.md#task-4.2
	 */
	public function getOcrStatus(): array {
		return [
			'tesseractAvailable' => $this->ocrService->isTesseractAvailable(),
			'tesseractVersion' => $this->ocrService->getTesseractVersion(),
		];

	}//end getOcrStatus()

	/**
	 * Whether qpdf is installed, for the line beside Tesseract's (REQ-PPR-003).
	 *
	 * Without it a password-protected PDF cannot be unlocked, and the page says
	 * so before a clerk tries.
	 *
	 * @return array{available: bool, version: string|null} The qpdf status.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#2-screens
	 */
	public function getQpdfStatus(): array {
		$version = $this->qpdf?->version();

		return ['available' => ($version !== null), 'version' => $version];
	}//end getQpdfStatus()

	/**
	 * Retrieve all settings
	 *
	 * `availableRegisters` stays empty here: every register with all its
	 * schemas is ~300 KB on a fleet instance and only the admin settings page
	 * lists them ({@see getAvailableRegisters()}); every other caller (each
	 * app page, the resolvers) paid for the discovery and the payload on
	 * every request.
	 *
	 * @return array<string, mixed> The current settings configuration
	 *
	 * @throws RuntimeException If settings retrieval fails
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/ocr-document-scanning/tasks.md#task-4.3
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-3.2
	 */
	public function getAllSettings(): array {
		$data = [
			'objectTypes' => ['publicationConsent', 'template', 'templateVersion'],
			'openRegisters' => $this->isOpenRegisterInstalled(),
			'availableRegisters' => [],
		];

		try {
			$data['configuration'] = $this->registers->discovery->loadObjectTypeConfiguration(
				$data['objectTypes']
			);
			$data = array_merge($data, $this->loadFeatureToggles());
			// The checked gate is OpenRegister's `anonymisation.requireReview`
			// (REQ-RWB-02): shown here, changed in OpenRegister's settings.
			$data = array_merge($data, $this->checkedGateFromTheEngine());
			$data['ocrStatus'] = $this->getOcrStatus();
			$data['qpdfStatus'] = $this->getQpdfStatus();
			// Where batch and folder anonymisation put redacted copies.
			$data[self::SUBFOLDER_KEY] = $this->config->getValueString($this->appName, self::SUBFOLDER_KEY, 'anonymised');
			// The publisher a new Woo publication starts with (woo-metadata-worklist D3).
			$data[self::DEFAULT_PUBLISHER_KEY] = $this->config->getValueString($this->appName, self::DEFAULT_PUBLISHER_KEY, '');

			// Data for the grondslag-per-entity-type selector: the curated
			// entity types and the available `base` records (slug + name).
			$data['grondslagEntityTypes'] = $this->legalBasisProposal->getSelectableEntityTypes();
			$data['grondslagBases'] = $this->legalBasisProposal->getAvailableBases();

			// Data for the grondslag-per-entity-type selector: the curated
			// entity types and the available `base` records (slug + name).
			// Both degrade to safe defaults when OpenRegister is absent.
			$data['grondslagEntityTypes'] = $this->legalBasisProposal->getSelectableEntityTypes();
			$data['grondslagBases'] = $this->legalBasisProposal->getAvailableBases();

			return $data;
		} catch (Exception $e) {
			throw new RuntimeException('Failed to retrieve settings: ' . $e->getMessage());
		}//end try

	}//end getAllSettings()

	/**
	 * The checked gate as OpenRegister has it, and where to change it.
	 *
	 * `enforced` when the engine requires a review, `advisory` when it does not;
	 * when OpenRegister cannot say, the stored filinq value is left as it reads.
	 *
	 * @return array<string, mixed> `filinq.review.checked_gate` and its source.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function checkedGateFromTheEngine(): array {
		$required = $this->openRegister->requiresReview();
		if ($required === null) {
			return [];
		}

		$mode = 'advisory';
		if ($required === true) {
			$mode = 'enforced';
		}

		return [
			'filinq.review.checked_gate' => $mode,
			'filinq.review.checked_gate_source' => [
				'app' => 'openregister',
				'setting' => 'anonymisation.requireReview',
				'url' => '/settings/admin/openregister',
			],
		];

	}//end checkedGateFromTheEngine()

	/**
	 * Every available register with its schemas, for the admin settings page.
	 *
	 * @return array<int, mixed> The registers, or [] when OpenRegister is absent or cannot be read.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getAvailableRegisters(): array {
		try {
			if ($this->isOpenRegisterInstalled() === true) {
				return $this->registers->discovery->fetchAvailableRegisters();
			}
		} catch (\RuntimeException $e) {
			$this->logger->info(
				'OpenRegister service not available',
				['exception' => $e->getMessage()]
			);
		}

		return [];

	}//end getAvailableRegisters()

	/**
	 * A stored JSON list of strings, or [] when it is not one.
	 *
	 * @param string $raw The stored value.
	 *
	 * @return array<int, string> The strings in it.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-3.2
	 */
	private function decodeList(string $raw): array {
		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, 'is_string'));

	}//end decodeList()

	/**
	 * Convert a setting value to string for storage
	 *
	 * @param mixed $value The value to convert
	 *
	 * @return string The string representation
	 */
	private function convertValueToString(mixed $value): string {
		if (is_array($value) === true || is_object($value) === true) {
			return (string)json_encode($value);
		}

		return (string)$value;
	}//end convertValueToString()

	/**
	 * Config key of the output subfolder name; equals
	 * OutputLayoutResolver::SUBFOLDER_CONFIG_KEY (pinned by SettingsServiceTest),
	 * spelled out so this class does not couple to the resolver.
	 */
	private const SUBFOLDER_KEY = 'anonymisation.output_subfolder_name';

	/**
	 * Config key of the four-eyes rule for anonymising (REQ-SET-12): whether the
	 * person who checked a document's findings may also anonymise it.
	 *
	 * @var string
	 */
	public const FOUR_EYES_KEY = 'redaction_four_eyes';

	/**
	 * The four-eyes choices: only in Woo runs, in every run, or never.
	 *
	 * @var array<int, string>
	 */
	public const FOUR_EYES_MODES = ['woo', 'always', 'off'];

	/**
	 * The four-eyes choice of an install that never set one.
	 *
	 * @var string
	 */
	public const FOUR_EYES_DEFAULT = 'woo';

	/**
	 * The TOOI identifier a new publication's publisher is prefilled with.
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md
	 */
	private const DEFAULT_PUBLISHER_KEY = 'woo.default_publisher';

	/**
	 * Keys that are permitted to be written via the settings endpoint.
	 *
	 * This allowlist prevents any authenticated user (wave-3 C1) from
	 * overwriting security-sensitive keys such as signing_verification_secret
	 * through the open settings POST endpoint.  Secret keys (signing_* tokens
	 * etc.) must be managed through dedicated, separately-secured endpoints.
	 *
	 * @var array<int, string>
	 */
	private const WRITABLE_KEYS = [
		'publicationConsent_register',
		'publicationConsent_schema',
		'publicationConsent_source',
		'template_register',
		'template_schema',
		'template_source',
		'publication_objection_period_days',
		'enable_language_detection',
		'enable_keyword_extraction',
		'enable_topic_classification',
		'enable_contract_term_extraction',
		'enable_inbound_classification',
		'signing_enabled',
		'signing_provider',
		'signing_default_level',
		'libresign_qualified',
		'signing_request_expiry_days',
		'signing_guardian_consent_age',
		'extraction_unattended_threshold',
		'ocr_enabled',
		'ocr_languages',
		'ocr_dpi',
		'ocr_on_arrival',
		'intake.brp_lookup_enabled',
		'pseudonymisation_restore_allowed_groups',
		'legal_hold_authority_groups',
		'filinq.confidentiality.label_vocabulary',
		'filinq.confidentiality.prioritise_analysis',
		self::SUBFOLDER_KEY,
		// The review workbench's checked gate is not written here: it is
		// OpenRegister's `anonymisation.requireReview` (REQ-RWB-02).
		// Review workbench certain-from: a detected finding below it is uncertain.
		'filinq.review.certain_from',
		self::FOUR_EYES_KEY,
		self::DEFAULT_PUBLISHER_KEY,
		// The admin page's anonymisation section: the entity-type to grondslag
		// mapping, the entity types offered to detection and the default output
		// format. Left off this list they answered 200 and were never stored.
		'filinq.grondslagen.entity_type_bases',
		'filinq.anonymisation.enabled_entity_types',
		'filinq.anonymisation.default_output_format',
	];

	/**
	 * Update the settings configuration
	 *
	 * Only keys present in WRITABLE_KEYS may be written; all other keys are
	 * silently skipped.  This prevents escalation via security-sensitive keys
	 * such as signing_verification_secret (wave-3 C1).
	 *
	 * @param array<string, mixed> $data The settings data to update
	 *
	 * @return array<string, mixed> The updated settings configuration
	 *
	 * @throws \RuntimeException If settings update fails
	 * @throws RuntimeException With code 400 when a value is refused; nothing is written then.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/archive/2026-11-25-anonymisation-batch-output-folder-layout/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/tasks.md#task-1
	 * @spec openspec/changes/propose-grondslag-per-entity-type/specs/grondslag-proposal/spec.md#requirement-grondslag-selector-in-admin-settings
	 * @spec openspec/changes/propose-grondslag-per-entity-type/specs/grondslag-proposal/spec.md#requirement-selectable-entity-types-from-a-curated-list
	 */
	public function updateSettings(array $data): array {
		$this->assertValidSubfolderName(data: $data);
		($this->reviewRules ?? new ReviewSettingsRules())->assertValid(data: $data);
		(new UnattendedThresholdSetting())->assertValid(data: $data);
		$this->assertValidFourEyesMode(data: $data);

		try {
			foreach ($data as $key => $value) {
				if (empty($key) === true) {
					$this->logger->warning(
						'Skipping empty key in updateSettings',
						['value' => $value]
					);
					continue;
				}

				if (in_array($key, self::WRITABLE_KEYS, true) === false) {
					$this->logger->warning(
						'Skipping non-allowlisted key in updateSettings',
						['key' => $key]
					);
					unset($data[$key]);
					continue;
				}

				$stringValue = $this->convertValueToString(value: $value);
				$this->config->setValueString($this->appName, $key, $stringValue);
				$data[$key] = $this->config->getValueString($this->appName, $key);
			}//end foreach

			$this->logger->info(
				'Settings updated successfully',
				['updatedKeys' => array_keys($data)]
			);

			return $data;
		} catch (Exception $e) {
			throw new RuntimeException('Failed to update settings: ' . $e->getMessage());
		}//end try

	}//end updateSettings()

	/**
	 * Refuse an output subfolder name that is not one safe path segment.
	 *
	 * Checked before anything is written, so a refused save changes nothing.
	 * The message names each disallowed character.
	 *
	 * @param array<string, mixed> $data The settings data to update.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With code 400 when the name is empty or holds a disallowed character.
	 *
	 * @spec openspec/changes/archive/2026-11-25-anonymisation-batch-output-folder-layout/tasks.md#task-2
	 */
	private function assertValidSubfolderName(array $data): void {
		if (array_key_exists(self::SUBFOLDER_KEY, $data) === false) {
			return;
		}

		$name = (string)$data[self::SUBFOLDER_KEY];
		if (preg_match('/^[a-z0-9_-]+$/', $name) === 1) {
			return;
		}

		if ($name === '') {
			throw new RuntimeException('The output subfolder name cannot be empty.', 400);
		}

		$bad = array_values(
			array_unique(
				array_filter(
					mb_str_split($name),
					static fn (string $char): bool => preg_match('/^[a-z0-9_-]$/', $char) !== 1
				)
			)
		);
		$quoted = array_map(static fn (string $char): string => '"' . $char . '"', $bad);
		throw new RuntimeException(
			'The output subfolder name may only hold lowercase letters, digits, hyphens and underscores; it contains '
			. implode(', ', $quoted) . '.',
			400
		);

	}//end assertValidSubfolderName()

	/**
	 * Refuse a four-eyes choice that is not one of the three offered.
	 *
	 * Checked before anything is written, so a refused save changes nothing.
	 *
	 * @param array<string, mixed> $data The settings data to update.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With code 400 when the value is not woo, always or off.
	 *
	 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/tasks.md#task-1
	 */
	private function assertValidFourEyesMode(array $data): void {
		if (array_key_exists(self::FOUR_EYES_KEY, $data) === false) {
			return;
		}

		$value = $data[self::FOUR_EYES_KEY];
		if (is_string($value) === true && in_array($value, self::FOUR_EYES_MODES, true) === true) {
			return;
		}

		throw new RuntimeException(
			self::FOUR_EYES_KEY . ' must be one of ' . implode(', ', self::FOUR_EYES_MODES) . '.',
			400
		);

	}//end assertValidFourEyesMode()

	/**
	 * When the person who checked a document may not also anonymise it.
	 *
	 * `woo` (the default when unset): in Woo runs only; `always`: in every run;
	 * `off`: never. A stored value that is none of these reads as the default,
	 * since the settings API refuses to store one.
	 *
	 * @return string One of woo, always or off.
	 *
	 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/tasks.md#task-1
	 */
	public function getFourEyesMode(): string {
		$mode = trim($this->config->getValueString($this->appName, self::FOUR_EYES_KEY, self::FOUR_EYES_DEFAULT));
		if (in_array($mode, self::FOUR_EYES_MODES, true) === false) {
			return self::FOUR_EYES_DEFAULT;
		}

		return $mode;

	}//end getFourEyesMode()

	/**
	 * Resolve the signingRequest register/schema binding, or null when unset.
	 *
	 * These bindings live here, next to the settings surface that writes them,
	 * rather than in each consumer: every call site used to read them inline
	 * with an empty-string default and pass the result straight into
	 * saveObject()/find(). Unconfigured, that wrote signing requests — the
	 * audit trail behind an eIDAS-level signature — into register '' and schema
	 * '', silently. Mirrors OpenRegisterResolver::getRegisterAndSchema(), which
	 * already does exactly this for templates.
	 *
	 * @return array{register: string, schema: string}|null The binding, or null when unset.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function resolveSigningRequestBinding(): ?array {
		$register = $this->config->getValueString('filinq', 'signingRequest_register', '');
		$schema = $this->config->getValueString('filinq', 'signingRequest_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end resolveSigningRequestBinding()

	/**
	 * Resolve the signerRecord register/schema binding, or null when unset.
	 *
	 * A signer record carries the identity a signature is attributed to, so an
	 * unconfigured binding loses exactly the evidence a signature exists to
	 * provide.
	 *
	 * @return array{register: string, schema: string}|null The binding, or null when unset.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function resolveSignerRecordBinding(): ?array {
		$register = $this->config->getValueString('filinq', 'signerRecord_register', '');
		$schema = $this->config->getValueString('filinq', 'signerRecord_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end resolveSignerRecordBinding()

	/**
	 * Resolve the financialExtraction register/schema binding, or null when unset.
	 *
	 * @return array{register: string, schema: string}|null The binding, or null when unset.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	public function resolveFinancialExtractionBinding(): ?array {
		$register = $this->config->getValueString('filinq', 'financialExtraction_register', '');
		$schema = $this->config->getValueString('filinq', 'financialExtraction_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end resolveFinancialExtractionBinding()

	/**
	 * Resolve the glAccountBooking register/schema binding, or null when unset.
	 *
	 * @return array{register: string, schema: string}|null The binding, or null when unset.
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
	 */
	public function resolveGlAccountBookingBinding(): ?array {
		$register = $this->config->getValueString('filinq', 'glAccountBooking_register', '');
		$schema = $this->config->getValueString('filinq', 'glAccountBooking_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end resolveGlAccountBookingBinding()

	/**
	 * Resolve the glAccountMappingRule register/schema binding, or null when unset.
	 *
	 * @return array{register: string, schema: string}|null The binding, or null when unset.
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
	 */
	public function resolveGlAccountMappingRuleBinding(): ?array {
		$register = $this->config->getValueString('filinq', 'glAccountMappingRule_register', '');
		$schema = $this->config->getValueString('filinq', 'glAccountMappingRule_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end resolveGlAccountMappingRuleBinding()
}//end class
