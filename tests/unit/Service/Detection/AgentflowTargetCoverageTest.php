<?php

/**
 * Unit tests for the AgentflowTarget value object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Detection
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Detection;

use OCA\Filinq\Service\Detection\AgentflowTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The target carries the endpoint, the agentflow and the timeout it was given.
 */
#[CoversClass(AgentflowTarget::class)]
class AgentflowTargetCoverageTest extends TestCase {

	/**
	 * Every value given to the constructor is readable as is.
	 *
	 * @return void
	 */
	public function testTheTargetKeepsItsValues(): void {
		$target = new AgentflowTarget(endpoint: 'https://hermiq.local/run', agentflow: 'detect-entities', timeout: 42);

		self::assertSame('https://hermiq.local/run', $target->endpoint);
		self::assertSame('detect-entities', $target->agentflow);
		self::assertSame(42, $target->timeout);
	}//end testTheTargetKeepsItsValues()
}//end class
