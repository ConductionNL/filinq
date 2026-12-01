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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Repair;

use OCA\Filinq\Service\Redaction\EnginePolicyMove;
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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class MovePoliciesToTheEngine implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param EnginePolicyMove $move Moves the lists and the profile.
	 */
	public function __construct(
		private readonly EnginePolicyMove $move,
	) {

	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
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
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function run(IOutput $output): void {
		try {
			$this->reportTerms(output: $output, result: $this->move->moveTerms());
		} catch (Throwable $e) {
			$output->warning('The term lists were not moved to OpenRegister: ' . $e->getMessage() . '. filinq keeps applying them.');
		}

		$profile = $this->move->moveProfile();
		if ($profile === EnginePolicyMove::PROFILE_CREATED) {
			$output->info('The Woo profile is now the OpenRegister profile "Woo (filinq)".');
		} else if ($profile === EnginePolicyMove::PROFILE_FAILED) {
			$output->warning('The Woo profile was not created in OpenRegister; filinq keeps applying its own.');
		}

	}//end run()

	/**
	 * Say what moved, and name every rule that stays in filinq.
	 *
	 * @param IOutput                                                                             $output The repair output.
	 * @param array{created: int, updated: int, unchanged: int, skipped: array<int, string>}|null $result The import's result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	private function reportTerms(IOutput $output, ?array $result): void {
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

	}//end reportTerms()
}//end class
