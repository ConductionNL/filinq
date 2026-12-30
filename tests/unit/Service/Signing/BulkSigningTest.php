<?php

/**
 * Unit tests for BulkSigning.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use Exception;
use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Service\Signing\BulkSigning;
use OCA\Filinq\Service\SigningActorResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * One outcome per request when the current user signs several at once.
 */
#[CoversClass(BulkSigning::class)]
class BulkSigningTest extends TestCase {

	/**
	 * The signing service double.
	 *
	 * @var SigningServiceInterface&MockObject
	 */
	private SigningServiceInterface $signing;

	/**
	 * The actor resolver double.
	 *
	 * @var SigningActorResolver&MockObject
	 */
	private SigningActorResolver $actors;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->signing = $this->createMock(SigningServiceInterface::class);
		$this->actors  = $this->createMock(SigningActorResolver::class);
		$this->actors->method('currentUserId')->willReturn('alice');

	}//end setUp()

	/**
	 * Run the collaborator.
	 *
	 * @param array<string> $ids The request IDs.
	 *
	 * @return array<string, array<string, mixed>> The outcomes.
	 */
	private function signAll(array $ids): array {
		return (new BulkSigning(signing: $this->signing, actors: $this->actors))->run(requestIds: $ids);
	}//end signAll()

	/**
	 * A request with a signer record for the user is signed as that signer.
	 *
	 * @return void
	 */
	public function testARequestWithASignerRecordIsSigned(): void {
		$this->signing->method('getRequest')->with('r1', 'alice')->willReturn(['signerIds' => ['s1', 's2']]);
		$this->actors->method('findSignerForUser')->with(['s1', 's2'], 'alice')->willReturn('s2');
		$this->signing->expects($this->once())->method('sign')->with('r1', 's2')->willReturn(['status' => 'SIGNED']);

		$this->assertSame(
			['r1' => ['success' => true, 'signer' => ['status' => 'SIGNED']]],
			$this->signAll(['r1'])
		);

	}//end testARequestWithASignerRecordIsSigned()

	/**
	 * An unreadable request reports one generic message and is never signed.
	 *
	 * @return void
	 */
	public function testAnUnreadableRequestIsNotAccessible(): void {
		$this->signing->method('getRequest')->willReturn(null);
		$this->signing->expects($this->never())->method('sign');

		$this->assertSame(
			['r1' => ['success' => false, 'error' => 'Request not accessible']],
			$this->signAll(['r1'])
		);

	}//end testAnUnreadableRequestIsNotAccessible()

	/**
	 * A request without a signer record for the user is not signed.
	 *
	 * @return void
	 */
	public function testARequestWithoutASignerRecordIsRefused(): void {
		$this->signing->method('getRequest')->willReturn([]);
		$this->actors->method('findSignerForUser')->with([], 'alice')->willReturn(null);
		$this->signing->expects($this->never())->method('sign');

		$this->assertSame(
			['r1' => ['success' => false, 'error' => 'No pending signer record found for current user']],
			$this->signAll(['r1'])
		);

	}//end testARequestWithoutASignerRecordIsRefused()

	/**
	 * A thrown failure becomes that request's message and the rest still run.
	 *
	 * @return void
	 */
	public function testAThrownFailureDoesNotStopTheOtherRequests(): void {
		$this->signing->method('getRequest')->willReturn(['signerIds' => ['s1']]);
		$this->actors->method('findSignerForUser')->willReturn('s1');
		$this->signing->method('sign')->willReturnCallback(
			static function (string $requestId): array {
				if ($requestId === 'r1') {
					throw new Exception(message: 'already signed');
				}

				return ['status' => 'SIGNED'];
			}
		);

		$this->assertSame(
			[
				'r1' => ['success' => false, 'error' => 'already signed'],
				'r2' => ['success' => true, 'signer' => ['status' => 'SIGNED']],
			],
			$this->signAll(['r1', 'r2'])
		);

	}//end testAThrownFailureDoesNotStopTheOtherRequests()
}//end class
