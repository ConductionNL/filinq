<?php

/**
 * The order in which a batch anonymisation request is checked.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use OCA\Filinq\Controller\Support\BatchRunChecks;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(BatchRunChecks::class)]
class BatchRunChecksTest extends TestCase {

	/**
	 * The request service the checks ask.
	 *
	 * @var BatchRequestServiceInterface&MockObject
	 */
	private BatchRequestServiceInterface $request;

	/**
	 * The checks over a tenant with no stored defaults.
	 *
	 * @return BatchRunChecks
	 */
	private function checks(): BatchRunChecks {
		$this->request = $this->createMock(originalClassName: BatchRequestServiceInterface::class);
		$config        = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);
		$config->method('getValueBool')->willReturnArgument(2);

		return new BatchRunChecks(
			batchRequest: $this->request,
			appConfig: $config,
			l10n: $this->createMock(originalClassName: IL10N::class)
		);
	}//end checks()

	/**
	 * A body that fails validation is refused with its own status, and nothing else is asked.
	 *
	 * @return void
	 */
	public function testAnInvalidBodyIsRefusedFirst(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(['error' => ['body' => ['error' => 'bad body'], 'status' => 400]]);
		$this->request->expects($this->never())->method('validateUnredactedEntries');

		$result = $checks->check(params: []);

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $result['refusal']);
		$this->assertSame(expected: 400, actual: $result['refusal']->getStatus());
		$this->assertSame(expected: ['error' => 'bad body'], actual: $result['refusal']->getData());
	}//end testAnInvalidBodyIsRefusedFirst()

	/**
	 * Unredacted entries that fail validation refuse the run before the engine is asked.
	 *
	 * @return void
	 */
	public function testInvalidUnredactedEntriesAreRefused(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(['error' => null, 'request' => ['unredactedEntities' => ['x']]]);
		$this->request->method('validateUnredactedEntries')->willReturn(['body' => ['error' => 'unredacted'], 'status' => 422]);
		$this->request->expects($this->never())->method('engineRefusal');

		$result = $checks->check(params: []);

		$this->assertSame(expected: 422, actual: $result['refusal']->getStatus());
	}//end testInvalidUnredactedEntriesAreRefused()

	/**
	 * An engine that refuses stops a run whose entries are valid.
	 *
	 * @return void
	 */
	public function testAnEngineRefusalStopsTheRun(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(['error' => null, 'request' => ['unredactedEntities' => []]]);
		$this->request->method('validateUnredactedEntries')->willReturn(null);
		$this->request->method('engineRefusal')->willReturn(['refusal' => ['body' => ['error' => 'engine'], 'status' => 503]]);

		$result = $checks->check(params: []);

		$this->assertSame(expected: 503, actual: $result['refusal']->getStatus());
	}//end testAnEngineRefusalStopsTheRun()

	/**
	 * A request that passes every check comes back validated, with its scope and choices.
	 *
	 * @return void
	 */
	public function testAPassingRequestComesBackValidatedWithItsScope(): void {
		$checks    = $this->checks();
		$validated = ['error' => null, 'request' => ['unredactedEntities' => []]];
		$this->request->method('validateBody')->willReturn($validated);
		$this->request->method('validateUnredactedEntries')->willReturn(null);
		$this->request->method('engineRefusal')->willReturn(null);
		$this->request->method('resolveScope')->willReturn('all');

		$result = $checks->check(params: []);

		$this->assertNull(actual: $result['refusal']);
		$this->assertSame(expected: $validated, actual: $result['validated']);
		$this->assertSame(expected: 'all', actual: $result['scope']);
		$this->assertArrayHasKey(key: 'outputFormat', array: $result);
		$this->assertArrayHasKey(key: 'sanitize', array: $result);
	}//end testAPassingRequestComesBackValidatedWithItsScope()
}//end class
