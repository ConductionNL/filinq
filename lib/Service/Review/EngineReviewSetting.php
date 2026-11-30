<?php

/**
 * Engine Review Setting
 *
 * OpenRegister's `anonymisation.requireReview`, read for filinq's settings page
 * and carried over once from filinq's own checked gate.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCP\IAppConfig;

/**
 * Reads and carries over OpenRegister's review requirement.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
final class EngineReviewSetting {

	/**
	 * Where the setting lives, shown beside it on filinq's settings page.
	 */
	public const SOURCE = 'openregister:anonymisation.requireReview';

	/**
	 * OpenRegister's app id.
	 */
	private const ENGINE_APP = 'openregister';

	/**
	 * OpenRegister's app config key holding the file settings.
	 */
	private const ENGINE_KEY = 'fileManagement';

	/**
	 * The section of OpenRegister's file settings with the anonymisation settings.
	 */
	private const SECTION = 'anonymisation';

	/**
	 * The setting itself.
	 */
	private const REQUIRE_REVIEW = 'requireReview';

	/**
	 * OpenRegister's review requirement as filinq's gate mode.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return string `enforced` when OpenRegister requires review, else `advisory`.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public static function gateMode(IAppConfig $config): string {
		if ((self::section(config: $config)[self::REQUIRE_REVIEW] ?? false) === true) {
			return DocumentReviewService::MODE_ENFORCED;
		}

		return DocumentReviewService::MODE_ADVISORY;

	}//end gateMode()

	/**
	 * Carry filinq's own checked gate over to OpenRegister, once.
	 *
	 * Before this change filinq's gate was `enforced` unless an administrator
	 * chose `advisory`; OpenRegister's review is off unless switched on. So an
	 * instance where nobody chose in OpenRegister and filinq enforced gets
	 * OpenRegister's review switched on: no document that was held before is
	 * let through by the move. A choice already made in OpenRegister stays.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return bool True when OpenRegister's setting was written.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public static function carryOver(IAppConfig $config): bool {
		$filinqMode = $config->getValueString('filinq', DocumentReviewService::GATE_KEY, DocumentReviewService::MODE_ENFORCED);
		if ($filinqMode === DocumentReviewService::MODE_ADVISORY) {
			return false;
		}

		$settings = json_decode($config->getValueString(self::ENGINE_APP, self::ENGINE_KEY, ''), true);
		if (is_array($settings) === false) {
			$settings = [];
		}

		$section = $settings[self::SECTION] ?? [];
		if (is_array($section) === false || array_key_exists(self::REQUIRE_REVIEW, $section) === true) {
			return false;
		}

		$section[self::REQUIRE_REVIEW] = true;
		$settings[self::SECTION] = $section;
		$config->setValueString(self::ENGINE_APP, self::ENGINE_KEY, (string)json_encode($settings));

		return true;

	}//end carryOver()

	/**
	 * OpenRegister's stored anonymisation settings.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return array<string, mixed> The section, [] when none is stored.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private static function section(IAppConfig $config): array {
		$settings = json_decode($config->getValueString(self::ENGINE_APP, self::ENGINE_KEY, ''), true);
		if (is_array($settings) === false || is_array($settings[self::SECTION] ?? null) === false) {
			return [];
		}

		return $settings[self::SECTION];

	}//end section()
}//end class
