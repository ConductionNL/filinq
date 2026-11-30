<?php

/**
 * Carry Checked Gate To The Engine
 *
 * filinq's own checked gate is retired: OpenRegister's `anonymisation.requireReview`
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
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Repair;

use OCA\Filinq\Service\Review\EngineReviewSetting;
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
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class CarryCheckedGateToTheEngine implements IRepairStep {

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
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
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
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function run(IOutput $output): void {
		if (EngineReviewSetting::carryOver(config: $this->appConfig) === true) {
			$output->info('OpenRegister now holds anonymised output until a person has checked it, as filinq did.');
		}

	}//end run()
}//end class
