<?php

/**
 * Carry Checked Gate To The Engine
 *
 * The checked gate of filinq is retired: OpenRegister's `anonymisation.requireReview`
 * is the only gate. This step carries filinq's choice over once, so a document
 * that was held before the upgrade is still held after it.
 *
 * @category  Repair
 * @package   OCA\Filinq\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Repair;

use OCA\Filinq\AppInfo\Application;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Switches OpenRegister's review on where filinq enforced its own and nobody chose in OpenRegister.
 *
 * @category Repair
 * @package  OCA\Filinq\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class CarryCheckedGateToTheEngine implements IRepairStep {

	/**
	 * The checked gate of filinq, enforced unless an administrator chose `advisory`.
	 */
	private const GATE_KEY = 'filinq.review.checked_gate';

	/**
	 * The one filinq gate value that did not hold output back.
	 */
	private const ADVISORY = 'advisory';

	/**
	 * OpenRegister's app config key holding the file settings, and the setting in it.
	 */
	private const ENGINE_KEY = 'fileManagement';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config of filinq and OpenRegister.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {

	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function getName(): string {
		return 'Carry the review requirement over to OpenRegister';

	}//end getName()

	/**
	 * Carry filinq's checked gate over to OpenRegister, once; a second run changes nothing.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function run(IOutput $output): void {
		if ($this->carryOver() === true) {
			$output->info('OpenRegister now holds anonymised output until a person has checked it, as filinq did.');
		}

	}//end run()

	/**
	 * Switch OpenRegister's review on where filinq enforced its gate and nobody chose in OpenRegister.
	 *
	 * Before this change filinq's gate was `enforced` unless an administrator
	 * chose `advisory`; OpenRegister's review is off unless switched on. So no
	 * document that was held before is let through by the move. A choice already
	 * made in OpenRegister stays.
	 *
	 * @return bool True when OpenRegister's setting was written.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function carryOver(): bool {
		if ($this->appConfig->getValueString(Application::APP_ID, self::GATE_KEY, '') === self::ADVISORY) {
			return false;
		}

		$settings = json_decode($this->appConfig->getValueString('openregister', self::ENGINE_KEY, ''), true);
		if (is_array($settings) === false) {
			$settings = [];
		}

		$section = ($settings['anonymisation'] ?? []);
		if (is_array($section) === false || array_key_exists('requireReview', $section) === true) {
			return false;
		}

		$section['requireReview'] = true;
		$settings['anonymisation'] = $section;
		$this->appConfig->setValueString('openregister', self::ENGINE_KEY, (string)json_encode($settings));

		return true;

	}//end carryOver()
}//end class
