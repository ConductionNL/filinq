<?php

/**
 * Signing folder: delegations that reach nothing, odd field placements and the sort order's edges.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Signing\SigningDelegationService;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\SigningFolderService;
use OCA\Filinq\Service\SigningMandateService;
use OCA\Filinq\Service\SigningService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(SigningFolderService::class)]
class SigningFolderServiceEdgeTest extends TestCase {

	/**
	 * @var SigningService&MockObject
	 */
	private SigningService&MockObject $signing;

	/**
	 * @var SigningActorResolver&MockObject
	 */
	private SigningActorResolver&MockObject $actors;

	/**
	 * @var SigningDelegationService&MockObject
	 */
	private SigningDelegationService&MockObject $delegations;

	/**
	 * The service over fresh doubles, with delegations.
	 *
	 * @return SigningFolderService
	 */
	private function service(): SigningFolderService {
		$this->signing = $this->createMock(SigningService::class);
		$this->actors = $this->createMock(SigningActorResolver::class);
		$this->delegations = $this->createMock(SigningDelegationService::class);
		$mandates = $this->createMock(SigningMandateService::class);
		$mandates->method('maySign')->willReturn(true);
		$mandates->method('typeReference')->willReturn('dossiq/besluit');

		return new SigningFolderService(
			signingService: $this->signing,
			actorResolver: $this->actors,
			mandateService: $mandates,
			delegations: $this->delegations
		);
	}//end service()

	/**
	 * A selection without a signed-in user is refused.
	 *
	 * @return void
	 */
	public function testASelectionNeedsAUser(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No authenticated user');

		$this->service()->signSelection(requestIds: ['a'], userId: '');
	}//end testASelectionNeedsAUser()

	/**
	 * When no delegator can reach the document, the delegate's own refusal stands
	 * and nothing is signed on anyone's behalf.
	 *
	 * @return void
	 */
	public function testDelegatorsThatReachNothingLeaveTheRefusal(): void {
		$service = $this->service();
		$this->delegations->method('delegatorsOf')->with('collega')->willReturn(['gone', 'not-a-signer']);
		$this->signing->method('getRequest')->willReturnCallback(
			static fn (string $requestId, string $callerUserId = ''): ?array => match ($callerUserId) {
				'not-a-signer' => ['id' => $requestId, 'signerIds' => ['s-1']],
				default => null,
			}
		);
		$this->actors->method('findSignerForUser')->willReturn(null);
		$this->signing->expects($this->never())->method('signOnBehalfOf');

		$result = $service->signSelection(requestIds: ['r-1'], userId: 'collega');

		$this->assertSame(0, $result['signed']);
		$this->assertSame(1, $result['refused']);
		$this->assertSame('r-1', $result['results'][0]['requestId']);
		$this->assertFalse($result['results'][0]['signed']);
	}//end testDelegatorsThatReachNothingLeaveTheRefusal()

	/**
	 * A delegator's request outside the delegation's types is left out of the delegate's folder.
	 *
	 * @return void
	 */
	public function testARefusedDelegatedRequestIsNotInTheFolder(): void {
		$service = $this->service();
		$this->delegations->method('activeDelegators')->willReturn(['wethouder']);
		$this->delegations->method('refusal')->willReturn('the delegation does not cover this type');
		$this->signing->method('listRequests')->willReturnCallback(
			static fn (string $callerUserId = ''): array => ($callerUserId === 'wethouder' ? [['id' => 'r-1', 'status' => 'PENDING', 'signerIds' => ['s-1']]] : [])
		);
		$this->actors->expects($this->never())->method('findSignerForUser');

		$this->assertSame(0, $service->folder(userId: 'collega')['total']);
	}//end testARefusedDelegatedRequestIsNotInTheFolder()

	/**
	 * Fields: none without placements as a list, and a non-text label reads as empty.
	 *
	 * @return void
	 */
	public function testFieldsOfOddPlacements(): void {
		$service = $this->service();
		$fieldsOf = new ReflectionMethod(SigningFolderService::class, 'fieldsOf');

		$this->assertSame([], $fieldsOf->invoke($service, ['fieldPlacements' => 'none', 'signerIds' => ['s-1']], 's-1'));
		$this->assertSame([], $fieldsOf->invoke($service, ['fieldPlacements' => [], 'signerIds' => ['s-2']], 's-1'));
		$this->assertSame(
			[['placement' => 0, 'label' => '', 'required' => false, 'validation' => null]],
			$fieldsOf->invoke($service, ['fieldPlacements' => [['type' => 'text', 'signerIndex' => 0, 'label' => ['nl' => 'IBAN']]], 'signerIds' => ['s-1']], 's-1')
		);
	}//end testFieldsOfOddPlacements()

	/**
	 * An undated deadline sorts after a dated one, from either side; an
	 * undated request date sorts last among equal deadlines.
	 *
	 * @return void
	 */
	public function testCompareEntriesEdges(): void {
		$service = $this->service();
		$compare = new ReflectionMethod(SigningFolderService::class, 'compareEntries');

		$this->assertSame(1, $compare->invoke($service, ['deadline' => ''], ['deadline' => '2026-10-01']));
		$this->assertSame(-1, $compare->invoke($service, ['deadline' => '2026-10-01'], ['deadline' => '']));
		$this->assertSame(0, $compare->invoke($service, ['requestedAt' => '2026-09-01'], ['requestedAt' => '2026-09-01']));
		$this->assertSame(1, $compare->invoke($service, ['requestedAt' => ''], ['requestedAt' => '2026-09-01']));
		$this->assertSame(-1, $compare->invoke($service, ['requestedAt' => '2026-09-01'], ['requestedAt' => '']));
		$this->assertLessThan(0, $compare->invoke($service, ['requestedAt' => '2026-08-01'], ['requestedAt' => '2026-09-01']));
	}//end testCompareEntriesEdges()
}//end class
