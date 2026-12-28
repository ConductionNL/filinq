<?php

/**
 * The restore service's edges over plain doubles: a failed key lookup in the
 * status, ids that cannot be opened, a write that fails, and an audit trail
 * that fails after a refusal or after a granted restore.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Pseudonymisation;

use OCA\Filinq\Exception\PseudonymRestoreRefusedException;
use OCA\Filinq\Service\Pseudonymisation\PseudonymMapService;
use OCA\Filinq\Service\Pseudonymisation\PseudonymPairs;
use OCA\Filinq\Service\Pseudonymisation\PseudonymRestoreAudit;
use OCA\Filinq\Service\Pseudonymisation\PseudonymRestoreGate;
use OCA\Filinq\Service\Pseudonymisation\PseudonymRestoreService;
use OCA\Filinq\Service\Redaction\AnonymizationLinkReader;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for PseudonymRestoreService's failure branches.
 */
#[CoversClass(PseudonymRestoreService::class)]
#[UsesClass(PseudonymRestoreRefusedException::class)]
class PseudonymRestoreServiceEdgesTest extends TestCase {

	/**
	 * @var PseudonymRestoreGate&MockObject
	 */
	private PseudonymRestoreGate $gate;

	/**
	 * @var PseudonymRestoreAudit&MockObject
	 */
	private PseudonymRestoreAudit $audit;

	/**
	 * @var PseudonymMapService&MockObject
	 */
	private PseudonymMapService $maps;

	/**
	 * @var PseudonymPairs&MockObject
	 */
	private PseudonymPairs $pairs;

	/**
	 * @var AnonymizationLinkReader&MockObject
	 */
	private AnonymizationLinkReader $links;

	/**
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder $root;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gate   = $this->createMock(PseudonymRestoreGate::class);
		$this->audit  = $this->createMock(PseudonymRestoreAudit::class);
		$this->maps   = $this->createMock(PseudonymMapService::class);
		$this->pairs  = $this->createMock(PseudonymPairs::class);
		$this->links  = $this->createMock(AnonymizationLinkReader::class);
		$this->root   = $this->createMock(IRootFolder::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return PseudonymRestoreService
	 */
	private function service(): PseudonymRestoreService {
		return new PseudonymRestoreService($this->gate, $this->audit, $this->maps, $this->pairs, $this->links, $this->root, $this->logger);

	}//end service()

	/**
	 * Let `petra` open this node under id 9.
	 *
	 * @param mixed $node The node.
	 *
	 * @return void
	 */
	private function petraOpens(mixed $node): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getFirstNodeById')->with(9)->willReturn($node);
		$this->root->method('getUserFolder')->with('petra')->willReturn($folder);

	}//end petraOpens()

	/**
	 * A text copy with id 9 in a folder.
	 *
	 * @param Folder $parent The parent folder.
	 *
	 * @return File&MockObject
	 */
	private function textCopy(Folder $parent): File {
		$copy = $this->createMock(File::class);
		$copy->method('getId')->willReturn(9);
		$copy->method('getMimeType')->willReturn('text/plain');
		$copy->method('getContent')->willReturn('[PERSOON: 1]');
		$copy->method('getName')->willReturn('brief_anonymized');
		$copy->method('getParent')->willReturn($parent);

		return $copy;

	}//end textCopy()

	/**
	 * Status is null for an id that is not a file, a folder node, a failing
	 * lookup and a copy without a link.
	 *
	 * @return void
	 */
	public function testStatusIsNullWithoutAnOpenableLinkedCopy(): void {
		$this->assertNull($this->service()->status(0, 'petra'));
		$this->assertNull($this->service()->status(9, ''));

		$this->petraOpens($this->createMock(Folder::class));
		$this->assertNull($this->service()->status(9, 'petra'));

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('no user'));
		$service = new PseudonymRestoreService($this->gate, $this->audit, $this->maps, $this->pairs, $this->links, $root, $this->logger);
		$this->assertNull($service->status(9, 'petra'));

	}//end testStatusIsNullWithoutAnOpenableLinkedCopy()

	/**
	 * A copy whose link has no uuid has no status.
	 *
	 * @return void
	 */
	public function testStatusIsNullForALinkWithoutUuid(): void {
		$this->petraOpens($this->createMock(File::class));
		$this->links->method('forAnonymized')->with(9)->willReturn(['uuid' => '']);
		$this->maps->expects($this->never())->method('describe');

		$this->assertNull($this->service()->status(9, 'petra'));

	}//end testStatusIsNullForALinkWithoutUuid()

	/**
	 * A key that cannot be described is logged and reads as not reversible.
	 *
	 * @return void
	 */
	public function testStatusLogsAKeyThatCannotBeRead(): void {
		$this->petraOpens($this->createMock(File::class));
		$this->links->method('forAnonymized')->willReturn(['uuid' => 'link-1']);
		$this->maps->method('describe')->willThrowException(new RuntimeException('vault sealed'));
		$this->gate->expects($this->never())->method('mayRestore');
		$this->logger->expects($this->once())->method('warning')->with(
			'[PseudonymRestoreService] the key metadata could not be read',
			['linkId' => 'link-1', 'error' => 'vault sealed']
		);

		$this->assertSame(
			['linkId' => 'link-1', 'reversible' => false, 'entryCount' => 0, 'mayRestore' => false],
			$this->service()->status(9, 'petra')
		);

	}//end testStatusLogsAKeyThatCannotBeRead()

	/**
	 * A refusal whose audit write fails is logged and still thrown.
	 *
	 * @return void
	 */
	public function testARefusalSurvivesAFailingAuditWrite(): void {
		$this->gate->method('assertMayRestore')->willThrowException(
			new PseudonymRestoreRefusedException(reason: PseudonymRestoreRefusedException::REASON_NOT_ALLOWED, message: 'no')
		);
		$this->audit->method('record')->willThrowException(new RuntimeException('audit down'));
		$this->logger->expects($this->once())->method('error')->with(
			'[PseudonymRestoreService] a refused restore could not be written to the audit trail',
			['linkId' => 'link-1', 'userId' => 'bob', 'reason' => 'not_allowed', 'error' => 'audit down']
		);

		try {
			$this->service()->restore('link-1', 'bob');
			$this->fail('Expected a refusal');
		} catch (PseudonymRestoreRefusedException $e) {
			$this->assertSame(PseudonymRestoreRefusedException::REASON_NOT_ALLOWED, $e->getReason());
		}

	}//end testARefusalSurvivesAFailingAuditWrite()

	/**
	 * A restored copy that cannot be written is refused with write_failed.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsRefused(): void {
		$parent = $this->createMock(Folder::class);
		$parent->method('getNonExistingName')->willReturnArgument(0);
		$parent->method('newFile')->willThrowException(new RuntimeException('disk full'));
		$this->petraOpens($this->textCopy($parent));
		$this->links->method('byId')->willReturn(['anonymizedFileId' => 9]);
		$this->maps->method('readPairs')->willReturn(['uuid' => 'map-1', 'pairs' => []]);
		$this->pairs->method('reverse')->willReturn(['text' => 'Jan', 'restored' => 1]);

		try {
			$this->service()->restore('link-1', 'petra');
			$this->fail('Expected a refusal');
		} catch (PseudonymRestoreRefusedException $e) {
			$this->assertSame(PseudonymRestoreRefusedException::REASON_WRITE_FAILED, $e->getReason());
			$this->assertStringContainsString('disk full', $e->getMessage());
		}

	}//end testAFailedWriteIsRefused()

	/**
	 * A granted restore whose outcome cannot be recorded still returns the copy,
	 * and the name loses its suffix and has no extension when the copy had none.
	 *
	 * @return void
	 */
	public function testAFailedOutcomeRecordIsLoggedNotThrown(): void {
		$restored = $this->createMock(File::class);
		$restored->method('getId')->willReturn(10);
		$restored->method('getName')->willReturn('brief_restored');
		$restored->method('getPath')->willReturn('/petra/files/brief_restored');
		$parent = $this->createMock(Folder::class);
		$parent->method('getNonExistingName')->willReturnArgument(0);
		$parent->expects($this->once())->method('newFile')->with('brief_restored', 'Jan')->willReturn($restored);
		$this->petraOpens($this->textCopy($parent));
		$this->links->method('byId')->willReturn(['anonymizedFileId' => 9]);
		$this->maps->method('readPairs')->willReturn(['uuid' => 'map-1', 'pairs' => []]);
		$this->pairs->method('reverse')->willReturn(['text' => 'Jan', 'restored' => 1]);
		$this->audit->method('record')->willReturnCallback(
			static function (string $linkId, string $action): void {
				if ($action === PseudonymRestoreAudit::ACTION_RESTORED) {
					throw new RuntimeException('audit down');
				}
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			'[PseudonymRestoreService] the outcome of a granted restore could not be written to the audit trail',
			['linkId' => 'link-1', 'userId' => 'petra', 'error' => 'audit down']
		);

		$result = $this->service()->restore('link-1', 'petra');

		$this->assertSame(
			['mode' => 'copy', 'fileId' => 10, 'fileName' => 'brief_restored', 'path' => '/petra/files/brief_restored', 'restored' => 1],
			$result
		);

	}//end testAFailedOutcomeRecordIsLoggedNotThrown()
}//end class
