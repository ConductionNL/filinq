<?php

/**
 * Unit tests for FinalDocumentUnfreezeService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\FinalDocumentRepository;
use OCA\Filinq\Service\FinalDocumentService;
use OCA\Filinq\Service\FinalDocumentUnfreezeService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Asserts that unfreezing needs the named right and a reason, that both are
 * recorded, and that the mark it leaves cannot be cleared.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class FinalDocumentUnfreezeServiceTest extends TestCase {

	/**
	 * Objects the fake OpenRegister was asked to store.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * Reasons the unfreeze gave the system seam.
	 *
	 * @var array<int, string>
	 */
	private array $seamReasons = [];

	/**
	 * One stored final record.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function finalRecord(): array {
		return [
			'uuid' => 'version-1',
			'fileId' => 4711,
			'versionLabel' => '',
			'documentName' => 'Besluit.docx',
			'status' => 'final',
			'finalisedBy' => 'anna',
			'finalisedByName' => 'Anna de Boer',
			'finalisedAt' => '2026-09-03T14:05:00+00:00',
			'finalReason' => 'Het besluit is genomen',
			'unfrozen' => false,
		];

	}//end finalRecord()

	/**
	 * Build the service.
	 *
	 * @param bool $holdsRight Whether the acting user holds the named right.
	 * @param array<int, array<string, mixed>> $rows The stored records.
	 * @param bool $authenticated Whether anybody is signed in.
	 *
	 * @return FinalDocumentUnfreezeService The service.
	 */
	private function service(bool $holdsRight, array $rows, bool $authenticated = true): FinalDocumentUnfreezeService {
		$this->written = [];

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsBySlug')->willReturn($rows);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$arguments): array {
				$arguments = LegacyObjectArgs::positional(method: 'saveObject', args: $arguments);
				$object = ($arguments[0] ?? []);
				$this->written[] = $object;

				return ($object + ['uuid' => 'version-1']);
			}
		);

		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);
		$this->seamReasons = [];
		$resolver->method('acrossOrganisations')->willReturnCallback(
			function (string $reason, callable $operation): mixed {
				$this->seamReasons[] = $reason;

				return $operation();
			}
		);

		$repository = new FinalDocumentRepository($resolver, $this->createMock(LoggerInterface::class));

		$session = $this->createMock(IUserSession::class);
		if ($authenticated === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('boris');
			$user->method('getDisplayName')->willReturn('Boris Jansen');
			$session->method('getUser')->willReturn($user);
		} else {
			$session->method('getUser')->willReturn(null);
		}

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturn($holdsRight);

		// The real guard, not a double: `isFinal()` is the rule this service
		// asks before it unfreezes anything, and a double would answer whatever
		// the test told it to rather than what the record says.
		$finalDocuments = new FinalDocumentService(
			$repository,
			$this->createMock(IRootFolder::class),
			$session,
			$this->createMock(LoggerInterface::class)
		);

		return new FinalDocumentUnfreezeService(
			$repository,
			$finalDocuments,
			$session,
			$groupManager,
			$this->createMock(LoggerInterface::class)
		);

	}//end service()

	/**
	 * Without the named right, unfreezing is refused and the right is named.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testUnfreezingNeedsTheNamedRight(): void {
		$service = $this->service(holdsRight: false, rows: [$this->finalRecord()]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/filinq-final-document-admins/');

		$service->unfreeze(fileId: 4711, reason: 'The besluit named the wrong street');

	}//end testUnfreezingNeedsTheNamedRight()

	/**
	 * An unauthenticated caller cannot unfreeze at all.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testAnUnauthenticatedCallerCannotUnfreeze(): void {
		$service = $this->service(holdsRight: true, rows: [$this->finalRecord()], authenticated: false);

		$this->expectException(RuntimeException::class);

		$service->unfreeze(fileId: 4711, reason: 'no session');

	}//end testAnUnauthenticatedCallerCannotUnfreeze()

	/**
	 * Unfreezing without a reason is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testUnfreezingNeedsAReason(): void {
		$service = $this->service(holdsRight: true, rows: [$this->finalRecord()]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/needs a reason/');

		$service->unfreeze(fileId: 4711, reason: '   ');

	}//end testUnfreezingNeedsAReason()

	/**
	 * A recorded unfreeze names the person, the moment and the reason, and leaves the mark.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-an-unfreeze-leaves-a-scar
	 */
	public function testAnUnfreezeIsRecordedWithPersonMomentAndReason(): void {
		$service = $this->service(holdsRight: true, rows: [$this->finalRecord()]);

		$stored = $service->unfreeze(fileId: 4711, reason: 'The besluit named the wrong street');

		$this->assertTrue($stored['unfrozen']);
		$this->assertSame('boris', $stored['unfrozenBy']);
		$this->assertSame('The besluit named the wrong street', $stored['unfrozenReason']);
		$this->assertNotSame('', (string)$stored['unfrozenAt']);
		$this->assertSame('draft', $stored['status']);

		// Final has no transition out, so the unfreeze writes through the
		// logged seam, with its reason, and only that once.
		$this->assertCount(expectedCount: 1, haystack: $this->seamReasons);
		$this->assertStringContainsString(needle: 'unfreezes', haystack: $this->seamReasons[0]);

		// The facts that made it final are not erased by unfreezing it.
		$this->assertSame('anna', $stored['finalisedBy']);
		$this->assertSame('Het besluit is genomen', $stored['finalReason']);

	}//end testAnUnfreezeIsRecordedWithPersonMomentAndReason()

	/**
	 * A document nobody made final has nothing to unfreeze.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testADocumentThatIsNotFinalHasNothingToUnfreeze(): void {
		$service = $this->service(holdsRight: true, rows: []);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/not final/');

		$service->unfreeze(fileId: 4711, reason: 'nothing to do');

	}//end testADocumentThatIsNotFinalHasNothingToUnfreeze()

	/**
	 * A stored record that is a draft, not final, has nothing to unfreeze either.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testAStoredDraftHasNothingToUnfreeze(): void {
		$draft = [...$this->finalRecord(), 'status' => 'draft'];
		$service = $this->service(holdsRight: true, rows: [$draft]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/not final/');

		$service->unfreeze(fileId: 4711, reason: 'nothing to do');

	}//end testAStoredDraftHasNothingToUnfreeze()

	/**
	 * The mark cannot be cleared once it is there.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testTheMarkCannotBeCleared(): void {
		$service = $this->service(holdsRight: true, rows: []);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/cannot be taken back/');

		$service->refuseClearingTheMark(
			incoming: ['unfrozen' => false],
			stored: ['unfrozen' => true]
		);

	}//end testTheMarkCannotBeCleared()

	/**
	 * A write that keeps the mark is allowed through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function testAWriteThatKeepsTheMarkIsAllowed(): void {
		$service = $this->service(holdsRight: true, rows: []);

		$service->refuseClearingTheMark(
			incoming: ['unfrozen' => true, 'finalReason' => 'corrected'],
			stored: ['unfrozen' => true]
		);

		$this->addToAssertionCount(1);

	}//end testAWriteThatKeepsTheMarkIsAllowed()

	/**
	 * A final record without a uuid has nothing to unfreeze, and nothing is written.
	 *
	 * @return void
	 */
	public function testAFinalRecordWithoutAUuidIsRefused(): void {
		$record = $this->finalRecord();
		unset($record['uuid']);
		$service = $this->service(holdsRight: true, rows: [$record]);

		try {
			$service->unfreeze(fileId: 4711, reason: 'Typfout in het besluit');
			$this->fail('A record without a uuid was unfrozen.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('no finalisation record', $e->getMessage());
		}

		$this->assertSame([], $this->written);

	}//end testAFinalRecordWithoutAUuidIsRefused()

	/**
	 * A record that was never unfrozen may be written with or without the mark.
	 *
	 * @return void
	 */
	public function testANeverUnfrozenRecordHasNoMarkToGuard(): void {
		$service = $this->service(holdsRight: false, rows: []);

		$service->refuseClearingTheMark(incoming: ['unfrozen' => false], stored: ['unfrozen' => false]);

		$this->assertSame([], $this->written);

	}//end testANeverUnfrozenRecordHasNoMarkToGuard()

	/**
	 * Nobody signed in may not unfreeze; an admin may without the group.
	 *
	 * @return void
	 */
	public function testMayUnfreezeForAnonymousAndAdmin(): void {
		$this->assertFalse($this->service(holdsRight: true, rows: [], authenticated: false)->mayUnfreeze());

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('isAdmin')->with('admin')->willReturn(true);
		$groups->expects($this->never())->method('isInGroup');
		$admin = new FinalDocumentUnfreezeService(
			$this->createMock(FinalDocumentRepository::class),
			$this->createMock(FinalDocumentService::class),
			$session,
			$groups,
			$this->createMock(LoggerInterface::class)
		);

		$this->assertTrue($admin->mayUnfreeze());

	}//end testMayUnfreezeForAnonymousAndAdmin()
}//end class
