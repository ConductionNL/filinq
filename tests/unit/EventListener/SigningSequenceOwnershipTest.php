<?php

/**
 * Unit tests for SigningSequenceOwnership
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\SigningSequenceOwnership;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * A sequence is Filinq's only when its anchor object resolves in the signingRequest binding; anything else fails closed.
 */
#[CoversClass(SigningSequenceOwnership::class)]
final class SigningSequenceOwnershipTest extends TestCase {

	/**
	 * The ownership check over a settings service with the given binding and object service.
	 *
	 * @param array|null           $binding The signingRequest binding, or null when unconfigured.
	 * @param ObjectService|null   $objects The object service, or null when unavailable.
	 * @param LoggerInterface|null $logger  The logger, or a mock that expects nothing in particular.
	 *
	 * @return SigningSequenceOwnership The check.
	 */
	private function ownership(?array $binding, ?ObjectService $objects, ?LoggerInterface $logger = null): SigningSequenceOwnership {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('resolveSigningRequestBinding')->willReturn($binding);
		$settings->method('getObjectService')->willReturn($objects);

		return new SigningSequenceOwnership(settingsService: $settings, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end ownership()

	/**
	 * An anchor object found in the binding's register and schema makes the sequence Filinq's.
	 *
	 * @return void
	 */
	public function testAnObjectFoundInTheBindingIsOurs(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturn(new stdClass());

		$this->assertTrue($this->ownership(binding: ['register' => 'filinq', 'schema' => 'signingRequest'], objects: $objects)->isFilinqSequenceTask(sequenceUuid: 'seq-1', objectUuid: 'obj-1'));
	}//end testAnObjectFoundInTheBindingIsOurs()

	/**
	 * A task outside a sequence, or without an anchor object, never reaches the lookup.
	 *
	 * @return void
	 */
	public function testAMissingSequenceOrObjectIsNotOursWithoutALookup(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');
		$ownership = $this->ownership(binding: ['register' => 'filinq', 'schema' => 'signingRequest'], objects: $objects);

		$this->assertFalse($ownership->isFilinqSequenceTask(sequenceUuid: '', objectUuid: 'obj-1'));
		$this->assertFalse($ownership->isFilinqSequenceTask(sequenceUuid: 'seq-1', objectUuid: ''));
	}//end testAMissingSequenceOrObjectIsNotOursWithoutALookup()

	/**
	 * Without a binding or an object service every sequence is foreign.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredBindingOrMissingObjectServiceFailsClosed(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(new stdClass());

		$this->assertFalse($this->ownership(binding: null, objects: $objects)->isFilinqSequenceTask(sequenceUuid: 'seq-1', objectUuid: 'obj-1'));
		$this->assertFalse($this->ownership(binding: ['register' => 'filinq', 'schema' => 'signingRequest'], objects: null)->isFilinqSequenceTask(sequenceUuid: 'seq-1', objectUuid: 'obj-1'));
	}//end testAnUnconfiguredBindingOrMissingObjectServiceFailsClosed()

	/**
	 * A lookup that throws cannot prove ownership: it is logged and the sequence is foreign.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsLoggedAndFailsClosed(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willThrowException(new RuntimeException('database down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('obj-1'));

		$this->assertFalse($this->ownership(binding: ['register' => 'filinq', 'schema' => 'signingRequest'], objects: $objects, logger: $logger)->isFilinqSequenceTask(sequenceUuid: 'seq-1', objectUuid: 'obj-1'));
	}//end testAFailedLookupIsLoggedAndFailsClosed()
}//end class
