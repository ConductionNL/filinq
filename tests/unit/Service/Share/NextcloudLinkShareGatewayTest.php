<?php

/**
 * Nextcloud's share manager behind LinkShareGateway: the link it makes, the
 * refusal, removing and probing a share, the link policy and the share right.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Share;

use DateTime;
use DateTimeImmutable;
use OCA\Filinq\Service\Share\NextcloudLinkShareGateway;
use OCA\Filinq\Service\Share\ShareGrant;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for NextcloudLinkShareGateway.
 */
#[CoversClass(NextcloudLinkShareGateway::class)]
#[UsesClass(ShareGrant::class)]
class NextcloudLinkShareGatewayTest extends TestCase {

	/**
	 * The root folder.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder $root;

	/**
	 * The share manager.
	 *
	 * @var IManager&MockObject
	 */
	private IManager $manager;

	/**
	 * The URL generator.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator $urls;

	/**
	 * The gateway under test.
	 *
	 * @var NextcloudLinkShareGateway
	 */
	private NextcloudLinkShareGateway $gateway;

	/**
	 * Build the gateway over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root    = $this->createMock(IRootFolder::class);
		$this->manager = $this->createMock(IManager::class);
		$this->urls    = $this->createMock(IURLGenerator::class);
		$this->gateway = new NextcloudLinkShareGateway($this->root, $this->manager, $this->urls);

	}//end setUp()

	/**
	 * Let the user folder of `alice` answer with this node.
	 *
	 * @param mixed $node The node getFirstNodeById returns.
	 *
	 * @return void
	 */
	private function userFolderFinds(mixed $node): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getFirstNodeById')->with(42)->willReturn($node);
		$this->root->method('getUserFolder')->with('alice')->willReturn($folder);

	}//end userFolderFinds()

	/**
	 * A share mock whose setters chain.
	 *
	 * @return IShare&MockObject
	 */
	private function chainingShare(): IShare {
		$share = $this->createMock(IShare::class);
		foreach (['setNode', 'setShareType', 'setPermissions', 'setSharedBy', 'setShareOwner', 'setExpirationDate', 'setNote', 'setPassword'] as $setter) {
			$share->method($setter)->willReturnSelf();
		}

		return $share;

	}//end chainingShare()

	/**
	 * A missing file is a 404.
	 *
	 * @return void
	 */
	public function testCreateLinkRefusesAMissingFile(): void {
		$this->userFolderFinds(null);
		$this->manager->expects($this->never())->method('newShare');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(404);
		$this->gateway->createLink(42, 'alice', new DateTimeImmutable('2027-01-01'), null, 'note');

	}//end testCreateLinkRefusesAMissingFile()

	/**
	 * A read-only link with the owner, expiry, note and password, and its URL.
	 *
	 * @return void
	 */
	public function testCreateLinkMakesAReadOnlyPasswordedLink(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('bob');
		$file = $this->createMock(File::class);
		$file->method('getOwner')->willReturn($owner);
		$this->userFolderFinds($file);

		$share = $this->chainingShare();
		$share->expects($this->once())->method('setNode')->with($file)->willReturnSelf();
		$share->expects($this->once())->method('setShareType')->with(IShare::TYPE_LINK)->willReturnSelf();
		$share->expects($this->once())->method('setPermissions')->with(Constants::PERMISSION_READ)->willReturnSelf();
		$share->expects($this->once())->method('setSharedBy')->with('alice')->willReturnSelf();
		$share->expects($this->once())->method('setShareOwner')->with('bob')->willReturnSelf();
		$share->expects($this->once())->method('setExpirationDate')
			->with($this->callback(static fn (DateTime $d): bool => $d->format('Y-m-d') === '2027-01-01'))
			->willReturnSelf();
		$share->expects($this->once())->method('setNote')->with('for the auditor')->willReturnSelf();
		$share->expects($this->once())->method('setPassword')->with('s3cret')->willReturnSelf();

		$created = $this->createMock(IShare::class);
		$created->method('getId')->willReturn('17');
		$created->method('getToken')->willReturn('tok');

		$this->manager->method('newShare')->willReturn($share);
		$this->manager->expects($this->once())->method('createShare')->with($share)->willReturn($created);
		$this->urls->expects($this->once())->method('linkToRouteAbsolute')
			->with('files_sharing.sharecontroller.showShare', ['token' => 'tok'])
			->willReturn('https://nc/s/tok');

		$result = $this->gateway->createLink(42, 'alice', new DateTimeImmutable('2027-01-01'), 's3cret', 'for the auditor');

		$this->assertSame(['id' => '17', 'url' => 'https://nc/s/tok'], $result);

	}//end testCreateLinkMakesAReadOnlyPasswordedLink()

	/**
	 * Without an owner the sharer owns it, an empty password is not set, and
	 * Nextcloud's refusal becomes a 403 carrying its reason.
	 *
	 * @return void
	 */
	public function testCreateLinkWrapsNextcloudsRefusal(): void {
		$file = $this->createMock(File::class);
		$file->method('getOwner')->willReturn(null);
		$this->userFolderFinds($file);

		$share = $this->chainingShare();
		$share->expects($this->once())->method('setShareOwner')->with('alice')->willReturnSelf();
		$share->expects($this->never())->method('setPassword');
		$this->manager->method('newShare')->willReturn($share);
		$this->manager->method('createShare')->willThrowException(new \Exception('Expiration date is too far'));

		try {
			$this->gateway->createLink(42, 'alice', new DateTimeImmutable('2027-01-01'), '', 'n');
			$this->fail('Expected a RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('Expiration date is too far', $e->getMessage());
			$this->assertSame(403, $e->getCode());
			$this->assertInstanceOf(\Exception::class, $e->getPrevious());
		}

	}//end testCreateLinkWrapsNextcloudsRefusal()

	/**
	 * Delete looks the share up under the internal provider and removes it.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheShare(): void {
		$share = $this->createMock(IShare::class);
		$this->manager->expects($this->once())->method('getShareById')->with('ocinternal:17')->willReturn($share);
		$this->manager->expects($this->once())->method('deleteShare')->with($share);

		$this->gateway->delete('17');

	}//end testDeleteRemovesTheShare()

	/**
	 * A share that is already gone is not an error.
	 *
	 * @return void
	 */
	public function testDeleteIgnoresAShareThatIsGone(): void {
		$this->manager->method('getShareById')->willThrowException(new \Exception('not found'));
		$this->manager->expects($this->never())->method('deleteShare');

		$this->gateway->delete('17');

	}//end testDeleteIgnoresAShareThatIsGone()

	/**
	 * Exists answers true for a found share and false for a missing one.
	 *
	 * @return void
	 */
	public function testExists(): void {
		$share = $this->createMock(IShare::class);
		$this->manager->method('getShareById')->willReturnCallback(
			static function (string $id) use ($share): IShare {
				if ($id === 'ocinternal:1') {
					return $share;
				}

				throw new \Exception('gone');
			}
		);

		$this->assertTrue($this->gateway->exists('1'));
		$this->assertFalse($this->gateway->exists('2'));

	}//end testExists()

	/**
	 * The enforced maximum is reported only when enforced.
	 *
	 * @return void
	 */
	public function testLinkPolicyEnforced(): void {
		$this->manager->method('shareApiLinkDefaultExpireDateEnforced')->willReturn(true);
		$this->manager->method('shareApiLinkDefaultExpireDays')->willReturn(30);
		$this->manager->method('shareApiLinkEnforcePassword')->willReturn(true);

		$this->assertSame(['maxDays' => 30, 'passwordRequired' => true], $this->gateway->linkPolicy());

	}//end testLinkPolicyEnforced()

	/**
	 * Without enforcement there is no maximum.
	 *
	 * @return void
	 */
	public function testLinkPolicyNotEnforced(): void {
		$this->manager->method('shareApiLinkDefaultExpireDateEnforced')->willReturn(false);
		$this->manager->expects($this->never())->method('shareApiLinkDefaultExpireDays');
		$this->manager->method('shareApiLinkEnforcePassword')->willReturn(false);

		$this->assertSame(['maxDays' => null, 'passwordRequired' => false], $this->gateway->linkPolicy());

	}//end testLinkPolicyNotEnforced()

	/**
	 * A shareable file may be shared; an unshareable one may not.
	 *
	 * @return void
	 */
	public function testMayShareFollowsTheShareRight(): void {
		$file = $this->createMock(File::class);
		$file->method('isShareable')->willReturnOnConsecutiveCalls(true, false);
		$this->userFolderFinds($file);

		$this->assertTrue($this->gateway->mayShare(42, 'alice'));
		$this->assertFalse($this->gateway->mayShare(42, 'alice'));

	}//end testMayShareFollowsTheShareRight()

	/**
	 * A folder is not a file, and a lookup failure is a no.
	 *
	 * @return void
	 */
	public function testMayShareRefusesAFolderAndALookupFailure(): void {
		$this->userFolderFinds($this->createMock(Folder::class));
		$this->assertFalse($this->gateway->mayShare(42, 'alice'));

		$root    = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new \Exception('no user'));
		$gateway = new NextcloudLinkShareGateway($root, $this->manager, $this->urls);
		$this->assertFalse($gateway->mayShare(42, 'alice'));

	}//end testMayShareRefusesAFolderAndALookupFailure()
}//end class
