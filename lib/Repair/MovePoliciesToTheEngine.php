<?php

/**
 * Moves filinq's term lists and its Woo profile into OpenRegister, the engine every path redacts through.
 *
 * 🔴 NOTHING IS DELETED FROM FILINQ. The engine's copy of each rule is keyed by
 * the filinq uuid (`source`), and a rule the engine cannot express stays in
 * filinq, where `PolicyMatchService` still applies it; the step names every
 * such rule in its output. A second run writes nothing new.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Repair
 * @package   OCA\Filinq\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Repair;

use OCA\Filinq\Service\Redaction\EngineTermSync;
use OCA\Filinq\Service\Redaction\EngineWooProfile;
use OCA\Filinq\Service\WooProfileService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Imports filinq's always and never lists into OpenRegister and creates the Woo profile there once.
 *
 * @category Repair
 * @package  OCA\Filinq\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class MovePoliciesToTheEngine implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param EngineTermSync    $terms        Imports the term lists into OpenRegister.
	 * @param EngineWooProfile  $engineWoo    The Woo profile in OpenRegister.
	 * @param WooProfileService $wooProfiles  The Woo profile filinq stores.
	 */
	public function __construct(
		private readonly EngineTermSync $terms,
		private readonly EngineWooProfile $engineWoo,
		private readonly WooProfileService $wooProfiles,
	) {

	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function getName(): string {
		return 'Move the term lists and the Woo profile to OpenRegister';

	}//end getName()

	/**
	 * Move the lists and the profile; a failure is reported, never thrown, so the upgrade goes on.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function run(IOutput $output): void {
		try {
			$this->moveTerms(output: $output);
		} catch (Throwable $e) {
			$output->warning('The term lists were not moved to OpenRegister: ' . $e->getMessage() . '. filinq keeps applying them.');
		}

		$this->moveWooProfile(output: $output);

	}//end run()

	/**
	 * Import the always and never lists, and name every rule that stays in filinq.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	private function moveTerms(IOutput $output): void {
		$result = $this->terms->import();
		if ($result === null) {
			$output->warning('This OpenRegister holds no term lists yet; filinq keeps applying its prohibitions and standing consents.');
			return;
		}

		if ($result['created'] + $result['updated'] > 0) {
			$output->info(
				sprintf(
					'%d rules moved to OpenRegister\'s always and never lists, %d updated there.',
					$result['created'],
					$result['updated']
				)
			);
		}

		foreach ($result['skipped'] as $uuid) {
			$output->warning(
				sprintf(
					'Rule %s has no match rule OpenRegister can hold; it stays in filinq and filinq keeps applying it.',
					$uuid
				)
			);
		}

	}//end moveTerms()

	/**
	 * Create the Woo profile in OpenRegister from the one filinq stores, once.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	private function moveWooProfile(IOutput $output): void {
		// Once created, the profile is OpenRegister's to keep: an administrator
		// who changes or switches it off there is not overruled by an upgrade.
		if ($this->engineWoo->uuid() !== '') {
			return;
		}

		if ($this->engineWoo->write(profile: $this->wooProfiles->storedProfile()) === false) {
			$output->warning('The Woo profile was not created in OpenRegister; filinq keeps applying its own.');
			return;
		}

		$output->info('The Woo profile is now the OpenRegister profile "' . EngineWooProfile::NAME . '".');

	}//end moveWooProfile()
}//end class
