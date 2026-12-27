<?php

/**
 * Unit tests for ProhibitionOverrideCommitter
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ProhibitionOverrideCommitter;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Overrides commit one at a time, audit first, and the run stops at the first failure.
 */
#[CoversClass(ProhibitionOverrideCommitter::class)]
class ProhibitionOverrideCommitterSequenceTest extends TestCase {

	/**
	 * The ordered record of what the commit did.
	 *
	 * @var array<int, string>
	 */
	private array $events = [];

	/**
	 * The subject.
	 *
	 * @var ProhibitionOverrideCommitter
	 */
	private ProhibitionOverrideCommitter $committer;

	/**
	 * Build the subject over doubles that record every audit write and patch.
	 *
	 * @param int|null $failPatchOn Relation id whose patch raises, or null for none.
	 *
	 * @return void
	 */
	private function build(?int $failPatchOn = null): void {
		$this->events = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(function (...$args) {
			$args = LegacyObjectArgs::positional(method: 'saveObject', args: $args);
			$this->events[] = 'audit:' . $args[0]['entityRelationId'];
			return [];
		});
		$relations = $this->createMock(EntityRelationMapper::class);
		$relations->method('updateDecisionMetadata')->willReturnCallback(function (int $id, array $meta) use ($failPatchOn) {
			if ($id === $failPatchOn) {
				throw new \RuntimeException('relation gone');
			}

			$this->assertSame(['skipAnonymization' => true], $meta);
			$this->events[] = 'patch:' . $id;
		});
		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturnMap([
			['OCA\OpenRegister\Service\ObjectService', $objects],
			['OCA\OpenRegister\Db\EntityRelationMapper', $relations],
		]);
		$this->committer = new ProhibitionOverrideCommitter(logger: $this->createMock(LoggerInterface::class), locator: $locator);
	}//end build()

	/**
	 * The three overrides of the scenarios, in submission order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function released(): array {
		return [
			['match' => ['ruleId' => 'R-X', 'entityRelationId' => 7], 'reason' => 'a'],
			['match' => ['ruleId' => 'R-X', 'entityRelationId' => 8], 'reason' => 'b'],
			['match' => ['ruleId' => 'R-X', 'entityRelationId' => 9], 'reason' => 'c'],
		];
	}//end released()

	/**
	 * Two overrides commit in submission order, each audited before its patch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-multiple-overrides-commit-sequentially-happy-path
	 */
	public function testTwoOverridesCommitSequentiallyAuditFirst(): void {
		$this->build();
		$this->committer->commit(released: array_slice($this->released(), 0, 2), fileId: 5, userId: 'anna');

		$this->assertSame(['audit:7', 'patch:7', 'audit:8', 'patch:8'], $this->events);
	}//end testTwoOverridesCommitSequentiallyAuditFirst()

	/**
	 * A failing patch for the second override leaves the first committed, the second audited, the third untouched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-or-patch-fails-during-override-processing
	 */
	public function testAFailingSecondPatchLeavesTheThirdUntouched(): void {
		$this->build(failPatchOn: 8);

		try {
			$this->committer->commit(released: $this->released(), fileId: 5, userId: 'anna');
			$this->fail('The failed patch must surface.');
		} catch (\RuntimeException $e) {
			$this->assertSame(500, $e->getCode());
		}

		$this->assertSame(['audit:7', 'patch:7', 'audit:8'], $this->events);
	}//end testAFailingSecondPatchLeavesTheThirdUntouched()

	/**
	 * A retry of the same overrides writes a fresh audit entry and patch for every one, the earlier ones included.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-retry-after-partial-failure-is-idempotent
	 */
	public function testARetryAuditsAndPatchesEveryOverrideAgain(): void {
		$this->build(failPatchOn: 8);
		try {
			$this->committer->commit(released: $this->released(), fileId: 5, userId: 'anna');
		} catch (\RuntimeException) {
			// The first attempt stops at relation 8.
		}

		$firstAttempt = $this->events;
		$this->build();
		$this->committer->commit(released: $this->released(), fileId: 5, userId: 'anna');

		$this->assertSame(['audit:7', 'patch:7', 'audit:8'], $firstAttempt);
		$this->assertSame(['audit:7', 'patch:7', 'audit:8', 'patch:8', 'audit:9', 'patch:9'], $this->events);
	}//end testARetryAuditsAndPatchesEveryOverrideAgain()

}//end class
