<?php

/**
 * Reads the admin settings that are plain app-config values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use OCA\Filinq\Service\ConfidentialityLabelService;
use OCP\IAppConfig;

/**
 * The typed scalar toggles, the OCR settings and the two decoded group lists.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class FeatureToggleReader {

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
		SettingsSaveRules::FOUR_EYES_KEY             => [SettingsSaveRules::FOUR_EYES_DEFAULT, 'text'],
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config  App configuration.
	 * @param string     $appName The app the settings belong to.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly string $appName,
	) {

	}//end __construct()

	/**
	 * The settings this reader answers: scalar toggles, OCR settings and two group lists.
	 *
	 * @return array<string, mixed> The settings, in the order the settings screen binds them.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function read(): array {
		$toggles = [];
		foreach (self::TOGGLE_DEFAULTS as $key => $spec) {
			$toggles[$key] = $this->scalarToggle(key: $key, spec: $spec);
		}

		return [
			...$toggles,
			// OCR document scanning (ocr-document-scanning) and reading on
			// arrival (intake-ocr-on-arrival).
			...$this->ocrSettings(),
			// Reversible pseudonymisation: the groups that may restore names,
			// besides admins. A list that does not decode reads as [] here;
			// PseudonymRestoreGate reads the raw value and refuses everyone.
			'pseudonymisation_restore_allowed_groups' => $this->groupList(key: 'pseudonymisation_restore_allowed_groups'),
			// Legal holds: the groups that may place and release them, besides
			// admins. LegalHoldAuthority reads the raw value and refuses everyone
			// when it does not decode.
			'legal_hold_authority_groups' => $this->groupList(key: 'legal_hold_authority_groups'),
		];

	}//end read()

	/**
	 * A stored list of group ids; a list that does not decode reads as [].
	 *
	 * @param string $key The app config key.
	 *
	 * @return list<string> The group ids.
	 */
	private function groupList(string $key): array {
		return $this->decodeList(raw: $this->config->getValueString($this->appName, $key, '[]'));
	}//end groupList()

	/**
	 * The OCR settings: tenant-wide toggles read by OcrService, and whether
	 * an arriving intake scan is read in the background.
	 *
	 * @return array{ocr_enabled: bool, ocr_languages: string, ocr_dpi: int, ocr_on_arrival: bool, 'intake.brp_lookup_enabled': bool} The settings.
	 *
	 * @spec openspec/changes/archive/2026-09-29-intake-ocr-on-arrival/tasks.md#task-1.4
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-the-brp-is-asked-only-under-a-declared-purpose-req-ibr-002
	 */
	private function ocrSettings(): array {
		return [
			'ocr_enabled' => $this->config->getValueString($this->appName, 'ocr_enabled', '1') === '1',
			'ocr_languages' => $this->config->getValueString($this->appName, 'ocr_languages', 'nld+eng'),
			'ocr_dpi' => (int)$this->config->getValueString($this->appName, 'ocr_dpi', '300'),
			'ocr_on_arrival' => $this->config->getValueString($this->appName, 'ocr_on_arrival', '1') === '1',
			// Base registry lookups of an arriving document's BSN (intake-base-registry-enrichment D3): off unless an admin turns it on.
			'intake.brp_lookup_enabled' => $this->config->getValueString($this->appName, 'intake.brp_lookup_enabled', '0') === '1',
		];

	}//end ocrSettings()


	/**
	 * One scalar toggle, read with its default and typed by its kind.
	 *
	 * @param string                       $key  The app config key.
	 * @param array{0: string, 1: string} $spec The default and the kind.
	 *
	 * @return int|float|bool|string The typed value.
	 */
	private function scalarToggle(string $key, array $spec): int|float|bool|string {
		$raw = $this->config->getValueString($this->appName, $key, $spec[0]);

		return match ($spec[1]) {
			'int' => (int)$raw,
			'float' => (float)$raw,
			'on' => $raw === '1',
			'notOff' => $raw !== '0',
			default => $raw,
		};

	}//end scalarToggle()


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
	 * The confidentiality-label settings: the vocabulary and the analysis-priority flag.
	 *
	 * @return array<string, mixed> The two settings.
	 *
	 * @spec openspec/changes/archive/2026-07-23-files-confidential-labels/specs/files-confidential-labels/spec.md#requirement-read-a-files-confidentiality-label-availability-guarded-req-ddfcl-001
	 */
	public function confidentiality(): array {
		return [
			// Files-confidential-labels — read-only sensitivity signal
			// ingested from files_confidential (TSCP/BAILS system tags).
			// The vocabulary maps tag/label name to a normalised level;
			// decoded to an object so the settings UI can bind it directly
			// and falls back to the seeded TSCP/BAILS default names when
			// unset (design.md Open Questions).
			'filinq.confidentiality.label_vocabulary' => $this->confidentialityVocabulary(),
			// Off by default: purely a suggestion signal that reorders
			// batch/folder analysis, never gates/blocks/redacts (design.md D3).
			// Stored as a string by updateSettings(): a typed boolean read
			// threw and answered every settings read 500 after a save.
			'filinq.confidentiality.prioritise_analysis' => (new AppConfigFlag(config: $this->config))->isOn(
				app: $this->appName,
				key: 'filinq.confidentiality.prioritise_analysis'
			),
		];

	}//end confidentiality()

	/**
	 * Read the configured confidentiality-label vocabulary for the settings
	 * UI, falling back to ConfidentialityLabelService's default TSCP/BAILS
	 * names when unset or unreadable.
	 *
	 * @return array<string, int> Map of label/tag name to normalised level
	 *
	 * @spec openspec/changes/archive/2026-07-23-files-confidential-labels/specs/files-confidential-labels/spec.md#requirement-read-a-files-confidentiality-label-availability-guarded-req-ddfcl-001
	 */
	private function confidentialityVocabulary(): array {
		$raw = $this->config->getValueString($this->appName, ConfidentialityLabelService::VOCABULARY_KEY, '');
		if ($raw === '') {
			return ConfidentialityLabelService::DEFAULT_VOCABULARY;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false || empty($decoded) === true) {
			return ConfidentialityLabelService::DEFAULT_VOCABULARY;
		}

		return $decoded;

	}//end confidentialityVocabulary()
}//end class
