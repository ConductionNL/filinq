<?php

/**
 * Unit tests for SigningActorResolver: missing signer records and missing sessions.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the resolver answers when there is no signer or no session.
 */
#[CoversClass(SigningActorResolver::class)]
class SigningActorResolverTest extends TestCase {

	/**
	 * A resolver with nobody signed in, over an object store answering the given signers.
	 *
	 * @param array<string, array<string, mixed>|null> $signers Signer id to record (null for none).
	 *
	 * @return SigningActorResolver
	 */
	private function resolver(array $signers): SigningActorResolver {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(static fn (string $id = ''): ?array => ($signers[$id] ?? null));
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new SigningActorResolver(
			settingsService: $settings,
			config: $this->createMock(IAppConfig::class),
			userSession: $session,
			request: $this->createMock(IRequest::class)
		);
	}

	/**
	 * A signer id with no record is refused, naming the id.
	 *
	 * @return void
	 */
	public function testAMissingSignerRecordIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Signer record not found: s-9');

		$this->resolver(signers: [])->loadAuthorisedSigner(requestId: 'r-1', signerId: 's-9', verifiedActor: null, actorUserId: 'anne', action: 'sign');
	}

	/**
	 * Without a session there is no acting identity and no current user.
	 *
	 * @return void
	 */
	public function testWithoutASessionThereIsNoActor(): void {
		$resolver = $this->resolver(signers: []);

		$this->assertSame('', $resolver->currentUserId());
		$this->assertSame(['portal:', 'External signer'], $resolver->resolveActingIdentity(verifiedActor: []));
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No authenticated user');
		$resolver->resolveActingIdentity();
	}

	/**
	 * No pending signer for the user is null; an empty user id is never a signer.
	 *
	 * @return void
	 */
	public function testNoMatchingSigner(): void {
		$resolver = $this->resolver(
			signers: [
				's-1' => ['userId' => 'anne', 'status' => 'SIGNED'],
				's-2' => ['userId' => 'bram', 'status' => 'PENDING'],
			]
		);

		$this->assertNull($resolver->findSignerForUser(signerIds: ['s-1', 's-2'], userId: 'anne'));
		$this->assertSame('s-2', $resolver->findSignerForUser(signerIds: ['s-1', 's-2'], userId: 'bram'));
		$this->assertFalse($resolver->isSignerOf(requestId: 'r-1', signerIds: ['s-1'], userId: ''));
	}
}
