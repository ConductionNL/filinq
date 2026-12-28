<?php

/**
 * Tests for SigningRequestOwnership: whether a task event targets a filinq signing request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\SigningRequestOwnership;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A task is a filinq signing request's only with a sequence, an anchor object and a resolving binding.
 */
#[CoversClass(SigningRequestOwnership::class)]
class SigningRequestOwnershipTest extends TestCase {

	/**
	 * The settings double.
	 *
	 * @var SettingsServiceInterface&MockObject
	 */
	private SettingsServiceInterface&MockObject $settings;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var SigningRequestOwnership
	 */
	private SigningRequestOwnership $ownership;

	/**
	 * Build the class with doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings  = $this->createMock(SettingsServiceInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->ownership = new SigningRequestOwnership(settingsService: $this->settings, logger: $this->logger);

	}//end setUp()

	/**
	 * An empty sequence or object uuid is foreign without any lookup.
	 *
	 * @return void
	 */
	public function testEmptyIdsAreForeignWithoutALookup(): void {
		$this->settings->expects($this->never())->method('resolveSigningRequestBinding');

		$this->assertFalse($this->ownership->owns(sequenceUuid: '', objectUuid: 'o'));
		$this->assertFalse($this->ownership->owns(sequenceUuid: 's', objectUuid: ''));

	}//end testEmptyIdsAreForeignWithoutALookup()

	/**
	 * Without a binding or an object service every event is foreign.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredBindingFailsClosed(): void {
		$this->settings->method('resolveSigningRequestBinding')->willReturnOnConsecutiveCalls(null, ['register' => 'r', 'schema' => 's']);
		$this->settings->method('getObjectService')->willReturn(null);

		$this->assertFalse($this->ownership->owns(sequenceUuid: 's', objectUuid: 'o'));
		$this->assertFalse($this->ownership->owns(sequenceUuid: 's', objectUuid: 'o'));

	}//end testAnUnconfiguredBindingFailsClosed()

	/**
	 * The anchor object resolving in the bound register and schema makes the task filinq's.
	 *
	 * @return void
	 */
	public function testAResolvingAnchorObjectIsOwned(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('find')->willReturnOnConsecutiveCalls(new \stdClass(), null);
		$this->settings->method('resolveSigningRequestBinding')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->settings->method('getObjectService')->willReturn($service);

		$this->assertTrue($this->ownership->owns(sequenceUuid: 's', objectUuid: 'o'));
		$this->assertFalse($this->ownership->owns(sequenceUuid: 's', objectUuid: 'o'));

	}//end testAResolvingAnchorObjectIsOwned()

	/**
	 * A failing lookup is logged and fails closed.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndForeign(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('find')->willThrowException(new \RuntimeException('down'));
		$this->settings->method('resolveSigningRequestBinding')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->settings->method('getObjectService')->willReturn($service);
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse($this->ownership->owns(sequenceUuid: 's', objectUuid: 'o'));

	}//end testAFailingLookupIsLoggedAndForeign()
}//end class
