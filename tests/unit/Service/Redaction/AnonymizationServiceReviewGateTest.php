<?php

/**
 * The anonymise path hands the review to OpenRegister, and its refusal stops the run.
 *
 * There is no review gate in filinq any more (REQ-RWB-02): OpenRegister
 * refuses a copy nobody checked where the copy is written. What filinq still
 * owes is two things, asserted here on both public entry points: a Woo run
 * asks OpenRegister for four eyes (REQ-RWB-09), and OpenRegister's refusal
 * reaches the caller as filinq's RedactionNotReviewedException, with nothing
 * done after it.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeOptions;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\Redaction\FourEyesPolicy;
use OCA\Filinq\Tests\Unit\Service\BuildsAnonymizationService;
use PHPUnit\Framework\TestCase;

/**
 * Four eyes and OpenRegister's refusal on the anonymise entry points.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class AnonymizationServiceReviewGateTest extends TestCase {

	use BuildsAnonymizationService;

	/**
	 * One detection the run would black out.
	 */
	private const FOUND = [
		['entityType' => 'PERSON', 'text' => 'Fatima El-Amrani', 'start' => 120, 'end' => 136],
	];

	/**
	 * A run the four-eyes policy covers asks OpenRegister for four eyes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testARunUnderFourEyesAsksOpenRegisterForThem(): void {
		$seen = [];
		$service = $this->serviceWith(runner: $this->recordingRunner(seen: $seen), fourEyes: true);

		$service->anonymizeDocument(fileId: 42, entities: self::FOUND);
		$service->anonymizeDocumentWithBasisSummary(fileId: 42, entities: self::FOUND);

		$this->assertSame(expected: [true, true], actual: array_column($seen, 'fourEyes'));

	}//end testARunUnderFourEyesAsksOpenRegisterForThem()

	/**
	 * A run outside the policy leaves four eyes to OpenRegister's own setting.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testARunOutsideFourEyesLeavesOpenRegistersSetting(): void {
		$seen = [];
		$service = $this->serviceWith(runner: $this->recordingRunner(seen: $seen), fourEyes: false);

		$service->anonymizeDocument(fileId: 42, entities: self::FOUND, options: (new AnonymizeOptions())->withUserId(userId: 'noor'));

		$this->assertArrayHasKey(key: 'fourEyes', array: $seen[0]);
		$this->assertNull(actual: $seen[0]['fourEyes']);

	}//end testARunOutsideFourEyesLeavesOpenRegistersSetting()

	/**
	 * OpenRegister's refusal reaches the caller on both entry points.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testOpenRegistersRefusalReachesTheCaller(): void {
		$runner = $this->getMockBuilder(DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->expects($this->exactly(count: 2))
			->method('run')
			->willThrowException(
				new RedactionNotReviewedException(reason: 'no-mark', message: 'This document must be checked before it is anonymised.', document: '42')
			);

		$service = $this->serviceWith(runner: $runner, fourEyes: false);

		foreach (['anonymizeDocument', 'anonymizeDocumentWithBasisSummary'] as $entry) {
			try {
				$service->{$entry}(fileId: 42, entities: self::FOUND);
				$this->fail(message: $entry . ' wrote a copy OpenRegister refused');
			} catch (RedactionNotReviewedException $refusal) {
				$this->assertSame(expected: 'no-mark', actual: $refusal->getReason());
			}
		}

	}//end testOpenRegistersRefusalReachesTheCaller()

	/**
	 * A runner that records the options of every run.
	 *
	 * @param array<int, array<string, mixed>> $seen The options seen, by reference.
	 *
	 * @return DocumentAnonymizeRunner The runner.
	 */
	private function recordingRunner(array &$seen): DocumentAnonymizeRunner {
		$runner = $this->getMockBuilder(DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->method('run')->willReturnCallback(
			function (int $fileId, array $entities, array $options) use (&$seen): array {
				$seen[] = $options;
				return ['anonymizedFileId' => 99];
			}
		);

		return $runner;

	}//end recordingRunner()

	/**
	 * The service with this runner and a four-eyes policy that applies or not.
	 *
	 * @param DocumentAnonymizeRunner $runner   The runner.
	 * @param bool                    $fourEyes Whether the policy applies.
	 *
	 * @return AnonymizationService The service.
	 */
	private function serviceWith(DocumentAnonymizeRunner $runner, bool $fourEyes): AnonymizationService {
		$policy = $this->createMock(originalClassName: FourEyesPolicy::class);
		$policy->method('appliesTo')->willReturn($fourEyes);

		return $this->makeAnonymizationServiceFrom(deps: ['anonymizeRunner' => $runner, 'fourEyes' => $policy]);

	}//end serviceWith()
}//end class
