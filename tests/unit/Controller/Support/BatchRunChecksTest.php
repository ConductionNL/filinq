<?php

/**
 * Tests for BatchRunChecks: the order in which a batch anonymisation request is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use OCA\Filinq\Controller\Support\BatchRunChecks;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The body is checked first, then the choices, then the entries and the engine gate.
 */
#[CoversClass(BatchRunChecks::class)]
class BatchRunChecksTest extends TestCase {

	/**
	 * The request service double.
	 *
	 * @var BatchRequestServiceInterface&MockObject
	 */
	private BatchRequestServiceInterface&MockObject $batchRequest;

	/**
	 * The class under test.
	 *
	 * @var BatchRunChecks
	 */
	private BatchRunChecks $checks;

	/**
	 * Build the class with doubles; the tenant defaults read as unset.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->batchRequest = $this->createMock(BatchRequestServiceInterface::class);
		$appConfig          = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->checks = new BatchRunChecks(batchRequest: $this->batchRequest, appConfig: $appConfig, l10n: $l10n);

	}//end setUp()

	/**
	 * A body error is answered with its status and nothing else is checked.
	 *
	 * @return void
	 */
	public function testABodyErrorIsTheFirstRefusal(): void {
		$this->batchRequest->method('validateBody')->willReturn(['error' => ['body' => ['error' => 'bad'], 'status' => 422]]);
		$this->batchRequest->expects($this->never())->method('validateUnredactedEntries');

		$result = $this->checks->check(params: []);

		$this->assertSame(422, $result['refusal']->getStatus());
		$this->assertSame(['error' => 'bad'], $result['refusal']->getData());

	}//end testABodyErrorIsTheFirstRefusal()

	/**
	 * An invalid output format is refused with 400 before the entries are looked at.
	 *
	 * @return void
	 */
	public function testAnInvalidChoiceIsRefusedBeforeTheEntries(): void {
		$this->batchRequest->method('validateBody')->willReturn(['error' => null, 'request' => ['unredactedEntities' => []]]);
		$this->batchRequest->expects($this->never())->method('validateUnredactedEntries');

		$result = $this->checks->check(params: ['outputFormat' => 'docx']);

		$this->assertSame(400, $result['refusal']->getStatus());

	}//end testAnInvalidChoiceIsRefusedBeforeTheEntries()

	/**
	 * An entries error, or else the engine gate's refusal, ends the run with its own status.
	 *
	 * @return void
	 */
	public function testTheEntriesAndTheEngineGateRefuseLast(): void {
		$this->batchRequest->method('validateBody')->willReturn(['error' => null, 'request' => ['unredactedEntities' => ['x']]]);
		$this->batchRequest->method('validateUnredactedEntries')->willReturnOnConsecutiveCalls(
			['body' => ['error' => 'entries'], 'status' => 400],
			null
		);
		$this->batchRequest->method('engineRefusal')->willReturn(['refusal' => ['body' => ['error' => 'engine'], 'status' => 503]]);

		$entries = $this->checks->check(params: []);
		$engine  = $this->checks->check(params: []);

		$this->assertSame(['error' => 'entries'], $entries['refusal']->getData());
		$this->assertSame(503, $engine['refusal']->getStatus());
		$this->assertSame(['error' => 'engine'], $engine['refusal']->getData());

	}//end testTheEntriesAndTheEngineGateRefuseLast()

	/**
	 * A request that passes everything carries its validated body, scope and choices.
	 *
	 * @return void
	 */
	public function testAPassingRequestCarriesItsChoices(): void {
		$validated = ['error' => null, 'request' => ['unredactedEntities' => []]];
		$this->batchRequest->method('validateBody')->willReturn($validated);
		$this->batchRequest->method('validateUnredactedEntries')->willReturn(null);
		$this->batchRequest->method('engineRefusal')->willReturn([]);
		$this->batchRequest->method('resolveScope')->willReturn('all');

		$result = $this->checks->check(params: ['outputFormat' => 'pdf', 'sanitize' => true]);

		$this->assertNull($result['refusal']);
		$this->assertSame($validated, $result['validated']);
		$this->assertSame('all', $result['scope']);
		$this->assertSame('pdf', $result['outputFormat']);
		$this->assertTrue($result['sanitize']);

	}//end testAPassingRequestCarriesItsChoices()
}//end class
