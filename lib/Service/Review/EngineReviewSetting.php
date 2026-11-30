<?php

/**
 * Engine Review Setting
 *
 * OpenRegister's `anonymisation.requireReview`, read for filinq's settings page.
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
 * Reads OpenRegister's review requirement.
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
	 * Constructor.
	 *
	 * @param IAppConfig $config The app config of filinq and OpenRegister.
	 */
	public function __construct(
		private readonly IAppConfig $config,
	) {

	}//end __construct()

	/**
	 * OpenRegister's review requirement as filinq's gate mode.
	 *
	 * @return string `enforced` when OpenRegister requires review, else `advisory`.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function gateMode(): string {
		if (($this->section()[self::REQUIRE_REVIEW] ?? false) === true) {
			return DocumentReviewService::MODE_ENFORCED;
		}

		return DocumentReviewService::MODE_ADVISORY;

	}//end gateMode()

	/**
	 * OpenRegister's stored anonymisation settings.
	 *
	 * @return array<string, mixed> The section, [] when none is stored.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function section(): array {
		$settings = json_decode($this->config->getValueString(self::ENGINE_APP, self::ENGINE_KEY, ''), true);
		if (is_array($settings) === false || is_array($settings[self::SECTION] ?? null) === false) {
			return [];
		}

		return $settings[self::SECTION];

	}//end section()
}//end class
