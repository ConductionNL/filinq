<?php

/**
 * Unit tests for SigningExpirationJob
 *
 * Asserts that the expiration job correctly identifies and marks past-deadline
 * signing requests as EXPIRED, logs audit events, and skips requests still
 * within their deadline.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/document-signing/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\BackgroundJob;

use OCA\Filinq\BackgroundJob\SigningExpirationJob;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SigningService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Tests for SigningExpirationJob deadline enforcement
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\BackgroundJob
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class SigningExpirationJobTest extends TestCase {

	/**
	 * @var SigningExpirationJob
	 */
	private SigningExpirationJob $job;

	/**
	 * @var SettingsService|MockObject
	 */
	private SettingsService|MockObject $settingsService;

	/**
	 * @var ObjectService|MockObject
	 */
	private ObjectService|MockObject $objectService;

	/**
	 * @var SigningAuditService|MockObject
	 */
	private SigningAuditService|MockObject $auditService;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $config;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectService = $this->createMock(ObjectService::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getObjectService')->willReturn($this->objectService);

		$this->auditService = $this->createMock(SigningAuditService::class);

		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnMap(
			[
				['filinq', 'signingRequest_register', '', 'signing'],
				['filinq', 'signingRequest_schema', '', 'signingRequest'],
			]
		);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(time());

		$this->job = new SigningExpirationJob(
			time: $timeFactory,
			settingsService: $this->settingsService,
			auditService: $this->auditService,
			config: $this->config,
			logger: $this->createMock(LoggerInterface::class),
			signingService: $this->createMock(SigningService::class)
		);

	}//end setUp()

	/**
	 * The job class extends TimedJob
	 *
	 * @return void
	 */
	public function testJobExtendsTimedJob(): void {
		$ref = new ReflectionClass(SigningExpirationJob::class);
		$this->assertTrue(
			$ref->isSubclassOf(\OCP\BackgroundJob\TimedJob::class),
			'SigningExpirationJob must extend TimedJob.'
		);

	}//end testJobExtendsTimedJob()

	/**
	 * run() marks a past-deadline request as EXPIRED and logs an audit event
	 *
	 * @return void
	 */
	public function testRunExpiresOverdueRequest(): void {
		$expiredRequest = [
			'id' => 'req-expired',
			'status' => 'PENDING',
			'deadline' => '2020-01-01T00:00:00+00:00',
			'signatureLevel' => 'SES',
			'provider' => 'native',
		];

		// findAll returns the expired request for both status checks.
		$this->objectService->method('findAll')
			->willReturnOnConsecutiveCalls([$expiredRequest], []);

		$this->objectService->expects($this->once())
			->method('saveObject')
			->with(...LegacyObjectArgs::with(method: 'saveObject', expected: [
					'object' => $this->callback(
					function (array $obj): bool {
						return $obj['status'] === 'EXPIRED';
					}
				),
					'register' => $this->anything(),
					'schema' => $this->anything(),
				]));

		$this->auditService->expects($this->once())
			->method('logEvent')
			->with(
				$this->callback(static fn (SigningAuditEvent $event): bool => $event->request->id === 'req-expired' && $event->action === 'EXPIRED')
			);

		// Invoke via reflection to call the protected run() method.
		$ref = new ReflectionClass($this->job);
		$method = $ref->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($this->job, []);

	}//end testRunExpiresOverdueRequest()

	/**
	 * An expired request lets its document go.
	 *
	 * @return void
	 */
	public function testAnExpiredRequestReleasesTheDocumentLock(): void {
		$lock = $this->createMock(\OCA\Filinq\Service\Signing\SigningDocumentLock::class);
		$lock->expects($this->once())->method('release')->with($this->callback(static fn (array $request): bool => $request['status'] === 'EXPIRED'));
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(time());
		$job = new SigningExpirationJob(
			time: $timeFactory,
			settingsService: $this->settingsService,
			auditService: $this->auditService,
			config: $this->config,
			logger: $this->createMock(LoggerInterface::class),
			signingService: $this->createMock(SigningService::class),
			documentLock: $lock
		);
		$this->objectService->method('findAll')->willReturnOnConsecutiveCalls(
			[['id' => 'req-expired', 'status' => 'PENDING', 'deadline' => '2020-01-01T00:00:00+00:00', 'documentFileId' => '1001']],
			[]
		);

		$method = (new ReflectionClass($job))->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($job, []);
	}//end testAnExpiredRequestReleasesTheDocumentLock()

	/**
	 * run() skips requests whose deadline is still in the future
	 *
	 * @return void
	 */
	public function testRunSkipsFutureDeadline(): void {
		$futureRequest = [
			'id' => 'req-future',
			'status' => 'PENDING',
			'deadline' => '2099-01-01T00:00:00+00:00',
		];

		$this->objectService->method('findAll')
			->willReturnOnConsecutiveCalls([$futureRequest], []);

		// No save should occur for non-expired requests.
		$this->objectService->expects($this->never())->method('saveObject');
		$this->auditService->expects($this->never())->method('logEvent');

		$ref = new ReflectionClass($this->job);
		$method = $ref->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($this->job, []);

	}//end testRunSkipsFutureDeadline()

	/**
	 * run() skips gracefully when register/schema config is not set
	 *
	 * @return void
	 */
	public function testRunSkipsWhenNotConfigured(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(time());

		$job = new SigningExpirationJob(
			time: $timeFactory,
			settingsService: $this->settingsService,
			auditService: $this->auditService,
			config: $config,
			logger: $this->createMock(LoggerInterface::class),
			signingService: $this->createMock(SigningService::class)
		);

		// findAll must not be called when register/schema is empty.
		$this->objectService->expects($this->never())->method('findAll');

		$ref = new ReflectionClass($job);
		$method = $ref->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($job, []);

	}//end testRunSkipsWhenNotConfigured()

	/**
	 * run() skips gracefully when OpenRegister is not available
	 *
	 * @return void
	 */
	public function testRunSkipsWhenOpenRegisterUnavailable(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getObjectService')->willReturn(null);

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(time());

		$job = new SigningExpirationJob(
			time: $timeFactory,
			settingsService: $settingsService,
			auditService: $this->auditService,
			config: $this->config,
			logger: $this->createMock(LoggerInterface::class),
			signingService: $this->createMock(SigningService::class)
		);

		$ref = new ReflectionClass($job);
		$method = $ref->getMethod('run');
		$method->setAccessible(true);

		// Should not throw.
		$method->invoke($job, []);

		$this->assertTrue(true);

	}//end testRunSkipsWhenOpenRegisterUnavailable()

	/**
	 * An expired request takes its still-PENDING signers with it: they end
	 * EXPIRED, so the daily signingDeadline reminder (status PENDING) stops for
	 * them. A signer who already signed keeps SIGNED, and an unreadable record
	 * does not stop the rest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-signing-request-expires
	 */
	public function testAnExpiredRequestExpiresItsPendingSigners(): void {
		$this->settingsService->method('resolveSignerRecordBinding')
			->willReturn(['register' => 'signing', 'schema' => 'signerRecord']);
		$records = [
			's1' => ['id' => 's1', 'status' => 'PENDING'],
			's2' => ['id' => 's2', 'status' => 'SIGNED'],
			's4' => ['id' => 's4', 'status' => 'PENDING'],
		];
		$this->objectService->method('findAll')->willReturnOnConsecutiveCalls(
			[['id' => 'req-x', 'status' => 'IN_PROGRESS', 'deadline' => '2020-01-01T00:00:00+00:00', 'signerIds' => ['s1', 's2', 's3', 's4']]],
			[]
		);
		$this->objectService->method('find')->willReturnCallback(
			static function (mixed ...$args) use ($records): array {
				$id = $args['id'] ?? $args[0];
				if (isset($records[$id]) === false) {
					throw new \RuntimeException('signer record unreadable');
				}

				return $records[$id];
			}
		);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (mixed ...$args) use (&$saved): array {
				$object  = $args['object'] ?? $args[0];
				$saved[] = [$object['id'] ?? '', $object['status'] ?? ''];
				return $object;
			}
		);

		$method = (new ReflectionClass($this->job))->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($this->job, []);

		$this->assertSame([['req-x', 'EXPIRED'], ['s1', 'EXPIRED'], ['s4', 'EXPIRED']], $saved);

	}//end testAnExpiredRequestExpiresItsPendingSigners()

}//end class
