<?php

/**
 * The rows of the Shared links page (share-document-links).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Share;

use OCA\Filinq\Service\Share\DocumentShareLister;
use OCA\Filinq\Service\Share\DocumentShareStore;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DocumentShareLister::class)]
class DocumentShareListerTest extends TestCase {

	private DocumentShareStore&MockObject $store;

	private IGroupManager&MockObject $groups;

	protected function setUp(): void {
		$this->store  = $this->createMock(DocumentShareStore::class);
		$this->groups = $this->createMock(IGroupManager::class);
	}

	private function lister(?string $uid): DocumentShareLister {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new DocumentShareLister($this->store, $session, $this->groups);
	}

	public function testAClerkListsOnlyTheirOwnLinksWithWhatLeftAndWhetherTheyMayTakeThemBack(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->store->expects($this->once())->method('listAll')->with('clara')->willReturn(
			[
				['uuid' => 'u-1', 'status' => 'active', 'sharedBy' => 'clara', 'files' => [['name' => 'Besluit.pdf', 'version' => 'v2'], ['name' => 'Bijlage.pdf']]],
				['uuid' => 'u-2', 'status' => 'revoked', 'sharedBy' => 'clara', 'files' => []],
			]
		);

		$rows = $this->lister('clara')->listShares()['results'];

		$this->assertSame(['u-1', 'u-2'], array_column($rows, 'id'));
		$this->assertSame('Besluit.pdf (v2), Bijlage.pdf', $rows[0]['what']);
		$this->assertSame([true, false], array_column($rows, 'mayTakeBack'));
	}

	public function testAnAdminListsEveryLinkAndMayTakeBackAnActiveOneOfSomeoneElse(): void {
		$this->groups->method('isAdmin')->willReturn(true);
		$this->store->expects($this->once())->method('listAll')->with(null)->willReturn(
			[['uuid' => 'u-3', 'status' => 'active', 'sharedBy' => 'pieter', 'files' => ['junk']]]
		);

		$row = $this->lister('root')->listShares()['results'][0];

		$this->assertSame(['', true], [$row['what'], $row['mayTakeBack']]);
	}

	public function testAClerkMayNotTakeBackSomeoneElsesLink(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->store->method('listAll')->willReturn([['uuid' => 'u-4', 'status' => 'active', 'sharedBy' => 'pieter']]);

		$this->assertFalse($this->lister('clara')->listShares()['results'][0]['mayTakeBack']);
	}

	public function testListingLinksNeedsASignedInUser(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(401);
		$this->lister(null)->listShares();
	}
}
