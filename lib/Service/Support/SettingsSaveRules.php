<?php

/**
 * The save rules of the admin settings that carry their own validation.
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

use OCA\Filinq\Service\Extraction\UnattendedThresholdSetting;
use OCA\Filinq\Service\Review\ReviewSettingsRules;
use RuntimeException;

/**
 * Refuses a settings save with a disallowed output subfolder name, four-eyes mode,
 * review setting or unattended threshold, before anything is written.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class SettingsSaveRules {

	/**
	 * The start of the refusal for a subfolder name with a disallowed character.
	 *
	 * @var string
	 */
	private const SUBFOLDER_RULE = 'The output subfolder name may only hold lowercase letters, digits, hyphens and underscores; it contains ';

	/**
	 * Config key of the output subfolder name.
	 *
	 * @var string
	 */
	public const SUBFOLDER_KEY = 'anonymisation.output_subfolder_name';

	/**
	 * Config key of the four-eyes rule for anonymising.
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
	 * Config key of the signing provider's source reference, kept as JSON.
	 *
	 * @var string
	 */
	public const SIGNING_PROVIDER_CONFIG_KEY = 'signing_provider_config';

	/**
	 * Constructor.
	 *
	 * @param ReviewSettingsRules|null $review The review workbench's save rules; null uses the defaults.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?ReviewSettingsRules $review = null,
	) {

	}//end __construct()

	/**
	 * Refuse the save when any rule-bound setting in it is not allowed.
	 *
	 * @param array<string, mixed> $data The settings data to update.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With code 400 naming what is wrong.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function assertValid(array $data): void {
		$this->assertValidSubfolderName(data: $data);
		($this->review ?? new ReviewSettingsRules())->assertValid(data: $data);
		(new UnattendedThresholdSetting())->assertValid(data: $data);
		$this->assertValidFourEyesMode(data: $data);
		$this->assertValidSigningProviderConfig(data: $data);

	}//end assertValid()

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

		$disallowed = implode(', ', $this->disallowedCharacters(name: $name));
		throw new RuntimeException(self::SUBFOLDER_RULE.$disallowed.'.', 400);

	}//end assertValidSubfolderName()

	/**
	 * Each character of a name that a subfolder may not hold, once, quoted.
	 *
	 * @param string $name The subfolder name.
	 *
	 * @return list<string> The quoted characters, in order of first use.
	 */
	private function disallowedCharacters(string $name): array {
		$bad = array_unique(
			array_filter(mb_str_split($name), static fn (string $char): bool => preg_match('/^[a-z0-9_-]$/', $char) !== 1)
		);

		return array_values(array_map(static fn (string $char): string => '"' . $char . '"', $bad));
	}//end disallowedCharacters()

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
	 * Refuse a signing provider configuration that is not valid JSON.
	 *
	 * An array or object arrives already decoded and is stored as JSON; a string
	 * must decode. Checked before anything is written, so a refused save changes nothing.
	 *
	 * @param array<string, mixed> $data The settings data to update.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With code 400 when the value is a string that is not valid JSON.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function assertValidSigningProviderConfig(array $data): void {
		if (array_key_exists(self::SIGNING_PROVIDER_CONFIG_KEY, $data) === false) {
			return;
		}

		if ($this->isJsonValue(value: $data[self::SIGNING_PROVIDER_CONFIG_KEY]) === true) {
			return;
		}

		throw new RuntimeException(self::SIGNING_PROVIDER_CONFIG_KEY . ' must be valid JSON.', 400);

	}//end assertValidSigningProviderConfig()

	/**
	 * Whether a value is already structured, or a string that decodes as JSON.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return bool True when it can be stored as JSON.
	 */
	private function isJsonValue(mixed $value): bool {
		if (is_array($value) === true || is_object($value) === true) {
			return true;
		}

		return is_string($value) === true && $this->isJson(value: $value) === true;
	}//end isJsonValue()

	/**
	 * Whether a string decodes as JSON.
	 *
	 * @param string $value The string to decode.
	 *
	 * @return bool True when it is valid JSON.
	 */
	private function isJson(string $value): bool {
		try {
			$decoded = json_decode($value, associative: true, flags: JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			unset($e);
			return false;
		}

		return $decoded === null || is_scalar($decoded) || is_array($decoded);
	}//end isJson()
}//end class
