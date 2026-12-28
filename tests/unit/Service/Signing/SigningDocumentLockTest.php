<?php

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use OCA\Filinq\Service\Signing\SigningDocumentLock;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILock;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Lock\LockContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A signing request locks its document while it is open and lets go when it ends.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningDocumentLockTest extends TestCase {

	private function lockOf(string $owner): ILock {
		$lock = $this->createMock(ILock::class);
		$lock->method('getType')->willReturn(ILock::TYPE_APP);
		$lock->method('getOwner')->willReturn($owner);
		return $lock;
	}

	private function subject(ILockManager $manager, ?File $file = null): SigningDocumentLock {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn($file);
		return new SigningDocumentLock($manager, $root, $this->createMock(LoggerInterface::class));
	}

	public function testANewRequestLocksItsDocumentUnderTheSigningOwner(): void {
		$manager = $this->createMock(ILockManager::class);
		$manager->method('isLockProviderAvailable')->willReturn(true);
		$manager->expects($this->once())->method('lock')->with($this->callback(
			static fn (LockContext $context): bool => $context->getType() === ILock::TYPE_APP && $context->getOwner() === SigningDocumentLock::OWNER
		));

		$this->assertTrue($this->subject($manager, $this->createMock(File::class))->lock(['documentFileId' => '42']));
	}

	public function testTheLockEndsWithTheRequest(): void {
		$manager = $this->createMock(ILockManager::class);
		$manager->method('isLockProviderAvailable')->willReturn(true);
		$manager->method('getLocks')->willReturn([$this->lockOf(SigningDocumentLock::OWNER)]);
		$manager->expects($this->once())->method('unlock');

		$this->assertTrue($this->subject($manager, $this->createMock(File::class))->release(['documentFileId' => '42']));
	}

	public function testALegalHoldLockIsNeverReleased(): void {
		$manager = $this->createMock(ILockManager::class);
		$manager->method('isLockProviderAvailable')->willReturn(true);
		$manager->method('getLocks')->willReturn([$this->lockOf('filinq')]);
		$manager->expects($this->never())->method('unlock');

		$this->assertFalse($this->subject($manager, $this->createMock(File::class))->release(['documentFileId' => '42']));
	}

	public function testALockThatCannotBeTakenNeverStopsTheRequest(): void {
		$manager = $this->createMock(ILockManager::class);
		$manager->method('isLockProviderAvailable')->willReturn(true);
		$manager->method('lock')->willThrowException(new RuntimeException('already locked'));

		$this->assertFalse($this->subject($manager, $this->createMock(File::class))->lock(['documentFileId' => '42']));
	}

	public function testWithoutAProviderOrAFileNothingIsLocked(): void {
		$none = $this->createMock(ILockManager::class);
		$none->method('isLockProviderAvailable')->willReturn(false);
		$none->expects($this->never())->method('lock');
		$this->assertFalse($this->subject($none, $this->createMock(File::class))->lock(['documentFileId' => '42']));

		$manager = $this->createMock(ILockManager::class);
		$manager->method('isLockProviderAvailable')->willReturn(true);
		$manager->expects($this->never())->method('lock');
		$this->assertFalse($this->subject($manager, null)->lock(['documentFileId' => '42']));
		$this->assertFalse($this->subject($manager, $this->createMock(File::class))->lock([]));
	}
}
