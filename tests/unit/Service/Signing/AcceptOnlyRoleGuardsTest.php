<?php

/**
 * The role guards of an accept-only recipient: sign and accept refuse the wrong role, and the order holds across roles
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use OCA\Filinq\Service\Signing\SigningRecordReader;
use OCA\Filinq\Service\Signing\SigningRecordSteps;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\SigningService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Filinq\Service\Signing\GuardianConsentGuard;
use OCA\Filinq\Service\SignerAuth\SigningAssuranceGate;
use OCA\Filinq\Service\SigningRequestValidator;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Signing\RecipientRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A recipient who accepts cannot sign, a recipient who signs cannot accept, and a sequential request keeps its order.
 */
#[CoversClass(SigningRecordSteps::class)]
#[CoversClass(SigningRecordReader::class)]
#[UsesClass(RecipientRole::class)]
#[UsesClass(SigningGuards::class)]
class AcceptOnlyRoleGuardsTest extends TestCase {

	/**
	 * The steps of a signer's act, with the resolver answering the given recipient record.
	 *
	 * @param array<string, mixed> $recipient The record the resolver authorises.
	 *
	 * @return SigningRecordSteps The steps.
	 */
	private function steps(array $recipient): SigningRecordSteps {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('resolveSignerRecordBinding')->willReturn(['register' => 'signing', 'schema' => 'signer']);
		$resolver = $this->createMock(SigningActorResolver::class);
		$resolver->method('loadAuthorisedSigner')->willReturn($recipient);

		return new SigningRecordSteps(settingsService: $settings, actorResolver: $resolver, guards: new SigningGuards(
			$this->createMock(SigningRequestValidator::class),
			$this->createMock(GuardianConsentGuard::class),
			$this->createMock(SigningAssuranceGate::class)
		));
	}//end steps()

	/**
	 * An accept-only recipient who calls sign is answered 422 and nothing is signed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-accept-only/spec.md#scenario-an-accept-only-recipient-cannot-sign-through-the-api
	 */
	public function testAnAcceptOnlyRecipientCannotSign(): void {
		$act = ['requestId' => 'req-1', 'signerId' => 'officer', 'verifiedActor' => null];

		try {
			$this->steps(recipient: ['id' => 'officer', 'role' => 'accept', 'status' => 'PENDING'])->loadSigningSigner(act: $act, userId: 'officer');
			self::fail('An accept-only recipient must not be allowed to sign.');
		} catch (RuntimeException $e) {
			self::assertSame(422, $e->getCode());
			self::assertSame('This document asks you to accept it, not to sign it', $e->getMessage());
			self::assertSame(SigningService::ACCEPT_NOT_SIGN, $e->getMessage());
		}

		$tenant = ['id' => 'tenant', 'role' => 'sign', 'status' => 'PENDING'];
		self::assertSame($tenant, $this->steps(recipient: $tenant)->loadSigningSigner(act: $act, userId: 'tenant'));
	}//end testAnAcceptOnlyRecipientCannotSign()

	/**
	 * A recipient who signs cannot accept; an accept-only recipient can.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-accept-only/spec.md#scenario-an-accept-only-recipient-cannot-sign-through-the-api
	 */
	public function testARecipientWhoSignsCannotAccept(): void {
		$target = ['req-1', 'tenant'];
		$actor  = ['verifiedActor' => null, 'actorUserId' => 'tenant'];

		try {
			$this->steps(recipient: ['id' => 'tenant', 'role' => 'sign', 'status' => 'PENDING'])->loadAcceptingSigner(target: $target, actor: $actor);
			self::fail('A recipient who signs must not be allowed to accept.');
		} catch (RuntimeException $e) {
			self::assertSame(422, $e->getCode());
			self::assertSame(SigningService::SIGN_NOT_ACCEPT, $e->getMessage());
		}

		$officer = ['id' => 'officer', 'role' => 'accept', 'status' => 'PENDING'];
		self::assertSame($officer, $this->steps(recipient: $officer)->loadAcceptingSigner(target: $target, actor: $actor));
	}//end testARecipientWhoSignsCannotAccept()

	/**
	 * The reader over a request whose recipients are the given records, by id.
	 *
	 * @param array<string, array<string, mixed>> $records The signer records by id.
	 *
	 * @return SigningRecordReader The reader.
	 */
	private function reader(array $records): SigningRecordReader {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(static fn (string $id): array => $records[$id]);
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('resolveSignerRecordBinding')->willReturn(['register' => 'signing', 'schema' => 'signer']);
		$settings->method('getObjectService')->willReturn($objects);

		return new SigningRecordReader(settingsService: $settings);
	}//end reader()

	/**
	 * In a sequential request the officer cannot accept before the tenant has signed, and can after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-accept-only/spec.md#scenario-order-holds-across-roles
	 */
	public function testTheOfficerCannotAcceptBeforeTheTenantHasSigned(): void {
		$request = ['signingMode' => 'sequential', 'signerIds' => ['tenant', 'officer']];
		$officer = ['id' => 'officer', 'order' => 1, 'role' => 'accept', 'status' => 'PENDING'];
		$waiting = $this->reader(records: ['tenant' => ['order' => 0, 'role' => 'sign', 'status' => 'PENDING'], 'officer' => $officer]);

		try {
			$waiting->assertEarlierRecipientsDone(request: $request, signer: $officer);
			self::fail('The officer must wait for the tenant.');
		} catch (RuntimeException $e) {
			self::assertSame(409, $e->getCode());
		}

		$signed = $this->reader(records: ['tenant' => ['order' => 0, 'role' => 'sign', 'status' => 'SIGNED'], 'officer' => $officer]);
		$signed->assertEarlierRecipientsDone(request: $request, signer: $officer);

		$parallel = $this->reader(records: ['tenant' => ['order' => 0, 'role' => 'sign', 'status' => 'PENDING'], 'officer' => $officer]);
		$parallel->assertEarlierRecipientsDone(request: ['signingMode' => 'parallel'] + $request, signer: $officer);
	}//end testTheOfficerCannotAcceptBeforeTheTenantHasSigned()
}//end class
