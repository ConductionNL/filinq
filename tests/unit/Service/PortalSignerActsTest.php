<?php
/**
 * Unit tests for PortalSignerActs.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\PortalSignerActs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each portal signer act runs once across organisations, with the literal reason.
 */
#[CoversClass(PortalSignerActs::class)]
final class PortalSignerActsTest extends TestCase {

	private const REASON = 'portal signing: the assertion-verified invited signer acts on their own signing request';

	private const ACTOR = ['email' => 'carla@example.org', 'trust' => 'substantial'];

	private const RECORD = ['id' => 'signer-1', 'signingRequestId' => 'req-1', 'email' => 'carla@example.org'];

	/**
	 * The signing service.
	 *
	 * @var SigningServiceInterface&MockObject
	 */
	private SigningServiceInterface&MockObject $signing;

	/**
	 * The reasons each cross-organisation run was given, and whether the act ran inside it.
	 *
	 * @var list<array{0: string, 1: bool}>
	 */
	private array $runs = [];

	/**
	 * Whether an act is running inside the cross-organisation run right now.
	 *
	 * @var boolean
	 */
	private bool $inside = false;

	/**
	 * The service over a signing mock and a resolver that records each run.
	 *
	 * @return PortalSignerActs The service.
	 */
	private function acts(): PortalSignerActs {
		$this->signing = $this->createMock(originalClassName: SigningServiceInterface::class);
		$objects = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$objects->method('acrossOrganisations')->willReturnCallback(
			function (string $reason, callable $operation): mixed {
				$this->inside = true;
				try {
					$result = $operation();
				} finally {
					$this->inside = false;
				}

				$this->runs[] = [$reason, true];
				return $result;
			}
		);

		return new PortalSignerActs(signing: $this->signing, objects: $objects);
	}//end acts()

	/**
	 * Sign passes every value on and runs inside the cross-organisation run.
	 *
	 * @return void
	 */
	public function testSignRunsAcrossOrganisations(): void {
		$acts = $this->acts();
		$this->signing->expects($this->once())->method('sign')
			->with('req-1', 'signer-1', self::ACTOR, ['consent' => true], ['name' => 'Carla'])
			->willReturnCallback(fn (): array => ['status' => 'SIGNED', 'inside' => $this->inside]);

		$result = $acts->sign(signerRecord: self::RECORD, verifiedActor: self::ACTOR, signatureData: ['consent' => true], fields: ['name' => 'Carla']);

		self::assertSame(expected: ['status' => 'SIGNED', 'inside' => true], actual: $result);
		self::assertSame(expected: [[self::REASON, true]], actual: $this->runs);
	}//end testSignRunsAcrossOrganisations()

	/**
	 * Decline, accept and the request read each run once across organisations.
	 *
	 * @return void
	 */
	public function testDeclineAcceptAndReadRunAcrossOrganisations(): void {
		$acts = $this->acts();
		$this->signing->expects($this->once())->method('decline')
			->with('req-1', 'signer-1', 'Wrong name', self::ACTOR)
			->willReturnCallback(fn (): array => ['status' => 'DECLINED', 'inside' => $this->inside]);
		$this->signing->expects($this->once())->method('accept')
			->with('req-1', 'signer-1', self::ACTOR)
			->willReturnCallback(fn (): array => ['status' => 'ACCEPTED', 'inside' => $this->inside]);
		$this->signing->expects($this->once())->method('getRequest')
			->with('req-1')
			->willReturnCallback(fn (): array => ['id' => 'req-1', 'inside' => $this->inside]);

		self::assertTrue(condition: $acts->decline(signerRecord: self::RECORD, reason: 'Wrong name', verifiedActor: self::ACTOR)['inside']);
		self::assertTrue(condition: $acts->accept(signerRecord: self::RECORD, verifiedActor: self::ACTOR)['inside']);
		self::assertSame(expected: ['id' => 'req-1', 'inside' => true], actual: $acts->requestOf(signerRecord: self::RECORD));
		self::assertSame(expected: [[self::REASON, true], [self::REASON, true], [self::REASON, true]], actual: $this->runs);
	}//end testDeclineAcceptAndReadRunAcrossOrganisations()

	/**
	 * A refusal from the signing service reaches the caller unchanged.
	 *
	 * @return void
	 */
	public function testARefusalPassesThrough(): void {
		$acts = $this->acts();
		$this->signing->method('sign')->willThrowException(new RuntimeException(message: "It is not this signer's turn yet"));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: "It is not this signer's turn yet");
		$acts->sign(signerRecord: ['uuid' => 'signer-2', 'signingRequestId' => 'req-1'], verifiedActor: self::ACTOR, signatureData: null, fields: null);
	}//end testARefusalPassesThrough()
}//end class
