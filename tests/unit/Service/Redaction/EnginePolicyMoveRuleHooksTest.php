<?php

/**
 * Unit tests for EnginePolicyMove's rule hooks.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Redaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\Redaction\EnginePolicyMove;
use OCA\Filinq\Service\Redaction\EngineRedactionProfile;
use OCA\Filinq\Service\Redaction\EngineTermSync;
use OCA\Filinq\Service\WooProfileService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A written rule re-syncs the terms; a deleted one is retired in the engine.
 */
#[CoversClass(EnginePolicyMove::class)]
class EnginePolicyMoveRuleHooksTest extends TestCase {

	/**
	 * Both hooks hand over to the term sync.
	 *
	 * @return void
	 */
	public function testRuleHooksDelegateToTheTermSync(): void {
		$terms = $this->createMock(EngineTermSync::class);
		$terms->expects($this->once())->method('afterSave');
		$terms->expects($this->once())->method('retire')->with('rule-7');
		$move = new EnginePolicyMove(
			terms: $terms,
			profile: $this->createMock(EngineRedactionProfile::class),
			wooProfiles: $this->createMock(WooProfileService::class)
		);

		$move->ruleWritten();
		$move->ruleDeleted(uuid: 'rule-7');
	}
}
