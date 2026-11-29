<?php

/**
 * Unit tests for the flowOperationRun lifecycle in the Filinq register
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-operations/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A run may be created in every state FlowOperationTrigger creates it in.
 *
 * OpenRegister refuses a create outside the lifecycle's initial state unless
 * the schema lists it in `createStates`. The trigger records a file a Filinq
 * operation wrote straight as skipped, reason own_output (REQ-DDFLO-003).
 */
class FlowOperationRunLifecycleTest extends TestCase {

	/**
	 * Every status the trigger creates a run in is allowed on create.
	 *
	 * @return void
	 */
	public function testARunMayBeCreatedQueuedOrSkipped(): void {
		$register = json_decode(json: (string) file_get_contents(filename: __DIR__ . '/../../../lib/Settings/filinq_register.json'), associative: true);
		$lifecycle = $register['components']['schemas']['flowOperationRun']['x-openregister-lifecycle'];
		$allowed = [$lifecycle['initial'], ...($lifecycle['createStates'] ?? [])];

		$source = (string) file_get_contents(filename: __DIR__ . '/../../../lib/Flow/FlowOperationTrigger.php');
		preg_match_all(pattern: "/'status' => FlowRunStatus::([A-Z]+)/", subject: $source, matches: $created);
		$this->assertNotEmpty(actual: $created[1]);
		foreach (array_unique(array: $created[1]) as $constant) {
			$status = constant(name: 'OCA\\Filinq\\Flow\\FlowRunStatus::' . $constant);
			$this->assertContains(
				needle: $status,
				haystack: $allowed,
				message: "FlowOperationTrigger creates a run in $status"
			);
		}
	}//end testARunMayBeCreatedQueuedOrSkipped()
}//end class
