<?php

/**
 * Unit tests for BatchAnonymizeChecks.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller\Support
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
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use OCA\Filinq\Controller\Support\BatchAnonymizeChecks;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a batch anonymise request is refused at the first failing check.
 */
#[CoversClass(BatchAnonymizeChecks::class)]
#[UsesClass(\OCA\Filinq\Controller\Support\BatchRunChoices::class)]
#[UsesClass(\OCA\Filinq\Controller\Support\OutputFormatChoice::class)]
#[UsesClass(\OCA\Filinq\Controller\Support\SanitizeChoice::class)]
class BatchAnonymizeChecksTest extends TestCase {

	/**
	 * The batch request service double.
	 *
	 * @var BatchRequestServiceInterface&MockObject
	 */
	private BatchRequestServiceInterface&MockObject $request;

	/**
	 * Build the checks over a request double and a config that returns the given defaults.
	 *
	 * @return BatchAnonymizeChecks The checks.
	 */
	private function checks(): BatchAnonymizeChecks {
		$this->request = $this->createMock(originalClassName: BatchRequestServiceInterface::class);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(callback: static fn (string $app, string $key, string $default = ''): string => $default);
		return new BatchAnonymizeChecks(batchRequest: $this->request, appConfig: $config, l10n: $this->createMock(originalClassName: IL10N::class));

	}//end checks()

	/**
	 * A body that fails validation is refused with its own status and body.
	 *
	 * @return void
	 */
	public function testAnInvalidBodyIsRefusedWithItsStatus(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(value: ['error' => ['status' => 400, 'body' => ['error' => 'bad']], 'request' => []]);

		$result = $checks->run(params: []);

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $result['refusal']);
		$this->assertSame(expected: 400, actual: $result['refusal']->getStatus());
		$this->assertSame(expected: ['error' => 'bad'], actual: $result['refusal']->getData());

	}//end testAnInvalidBodyIsRefusedWithItsStatus()

	/**
	 * An output format outside the valid set is refused before the entries are checked.
	 *
	 * @return void
	 */
	public function testAnInvalidOutputFormatIsRefusedBeforeTheEntries(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(value: ['error' => null, 'request' => ['unredactedEntities' => []]]);
		$this->request->expects($this->never())->method('validateUnredactedEntries');

		$result = $checks->run(params: ['outputFormat' => 'nonsense']);

		$this->assertSame(expected: 400, actual: $result['refusal']->getStatus());

	}//end testAnInvalidOutputFormatIsRefusedBeforeTheEntries()

	/**
	 * An unredacted-entries error refuses the batch with its status.
	 *
	 * @return void
	 */
	public function testAnUnredactedEntriesErrorRefusesTheBatch(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(value: ['error' => null, 'request' => ['unredactedEntities' => []]]);
		$this->request->method('validateUnredactedEntries')->willReturn(value: ['status' => 422, 'body' => ['error' => 'entries']]);

		$result = $checks->run(params: []);

		$this->assertSame(expected: 422, actual: $result['refusal']->getStatus());

	}//end testAnUnredactedEntriesErrorRefusesTheBatch()

	/**
	 * The engine gate refuses the batch when the entries pass.
	 *
	 * @return void
	 */
	public function testTheEngineGateRefusesTheBatch(): void {
		$checks = $this->checks();
		$this->request->method('validateBody')->willReturn(value: ['error' => null, 'request' => ['unredactedEntities' => []]]);
		$this->request->method('validateUnredactedEntries')->willReturn(value: null);
		$this->request->method('engineRefusal')->willReturn(value: ['refusal' => ['status' => 503, 'body' => ['error' => 'engine']]]);

		$result = $checks->run(params: []);

		$this->assertSame(expected: 503, actual: $result['refusal']->getStatus());
		$this->assertSame(expected: ['error' => 'engine'], actual: $result['refusal']->getData());

	}//end testTheEngineGateRefusesTheBatch()

	/**
	 * A request that passes every check comes back validated, with its scope and choices and no refusal.
	 *
	 * @return void
	 */
	public function testAPassingRequestReturnsItsChoicesAndNoRefusal(): void {
		$checks    = $this->checks();
		$validated = ['error' => null, 'request' => ['unredactedEntities' => []]];
		$this->request->method('validateBody')->willReturn(value: $validated);
		$this->request->method('validateUnredactedEntries')->willReturn(value: null);
		$this->request->method('engineRefusal')->willReturn(value: null);
		$this->request->method('resolveScope')->willReturn(value: 'dossier');

		$result = $checks->run(params: []);

		$this->assertNull(actual: $result['refusal']);
		$this->assertSame(expected: $validated, actual: $result['validated']);
		$this->assertSame(expected: 'dossier', actual: $result['scope']);
		$this->assertArrayHasKey(key: 'outputFormat', array: $result);
		$this->assertArrayHasKey(key: 'sanitize', array: $result);

	}//end testAPassingRequestReturnsItsChoicesAndNoRefusal()
}//end class
