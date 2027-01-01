<?php

/**
 * Unit tests for DocumentVersionService.
 *
 * Covers the document-versions capability: listing a readable document's
 * Nextcloud file versions (newest-first, current distinguished), rejecting a
 * non-readable document, requiring write access to restore, and degrading
 * gracefully to a `versions-unavailable` notice when files_versions is disabled.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Audit\DocumentActionAudit;
use OCA\Filinq\Exception\ComparisonException;
use OCA\Filinq\Exception\DocumentFinalException;
use OCA\Filinq\Service\DocumentVersionService;
use OCA\Filinq\Service\FinalDocumentService;
use OCP\App\IAppManager;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for DocumentVersionService.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class DocumentVersionServiceTest extends TestCase {

	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $logger;

	/**
	 * @var IRootFolder|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $rootFolder;

	/**
	 * @var IUserSession|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $userSession;

	/**
	 * @var IAppManager|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $appManager;

	/**
	 * @var ContainerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $container;

	/**
	 * @var FinalDocumentService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $finalDocuments;

	/**
	 * Set up shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->finalDocuments = $this->createMock(FinalDocumentService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

	}//end setUp()

	/**
	 * Build the service under test.
	 *
	 * @return DocumentVersionService
	 */
	private function buildService(?DocumentActionAudit $audit = null): DocumentVersionService {
		return new DocumentVersionService(
			logger: $this->logger,
			rootFolder: $this->rootFolder,
			userSession: $this->userSession,
			appManager: $this->appManager,
			container: $this->container,
			finalDocuments: $this->finalDocuments,
			audit: $audit
		);

	}//end buildService()

	/**
	 * Build a File mock with the given permissions and current-file metadata.
	 *
	 * @param int $permissions The NC permission bitmask.
	 *
	 * @return File|\PHPUnit\Framework\MockObject\MockObject
	 */
	private function mockFile(int $permissions) {
		$file = $this->createMock(File::class);
		$file->method('getPermissions')->willReturn($permissions);
		$file->method('getMTime')->willReturn(2000);
		$file->method('getSize')->willReturn(1234);
		$file->method('getOwner')->willReturn(null);

		return $file;
	}//end mockFile()

	/**
	 * Wire the user folder to return the given nodes for getById().
	 *
	 * @param array<int, mixed> $nodes The nodes to return.
	 *
	 * @return void
	 */
	private function wireFolder(array $nodes): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn($nodes);
		$this->rootFolder->method('getUserFolder')->willReturn($folder);

	}//end wireFolder()

	/**
	 * Build an IVersion-like object exposing the accessors the service reads.
	 *
	 * @param int $timestamp The version timestamp.
	 * @param int $size The version size.
	 *
	 * @return object
	 */
	private function mockVersion(int $timestamp, int $size): object {
		return new class($timestamp, $size) {
			/**
			 * @param int $ts The timestamp.
			 * @param int $sz The size.
			 */
			public function __construct(
				private int $ts,
				private int $sz,
			) {
			}

			/**
			 * @return int
			 */
			public function getTimestamp(): int {
				return $this->ts;
			}

			/**
			 * @return int
			 */
			public function getSize(): int {
				return $this->sz;
			}
		};

	}//end mockVersion()

	/**
	 * Versions are listed newest-first with the current version distinguished.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-versions-are-listed-newest-first-on-the-detail-tab
	 */
	public function testListVersionsNewestFirstWithCurrentMarked(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);

		$versionManager = new class($this->mockVersion(1000, 10), $this->mockVersion(1500, 20)) {

			/**
			 * @param object $a Older version.
			 * @param object $b Newer prior version.
			 */
			public function __construct(
				private object $a,
				private object $b,
			) {
			}

			/**
			 * @param mixed $user The user.
			 * @param mixed $file The file.
			 *
			 * @return array<int, object>
			 */
			public function getVersionsForFile($user, $file): array {
				return [$this->a, $this->b];
			}
		};
		$this->container->method('get')->willReturn($versionManager);

		$result = $this->buildService()->listVersions(fileId: 42);

		$this->assertCount(3, $result, 'Current + two prior versions.');
		$this->assertSame(2000, $result[0]['timestamp'], 'Current (mtime 2000) is newest.');
		$this->assertTrue($result[0]['isCurrent']);
		$this->assertSame(1500, $result[1]['timestamp']);
		$this->assertSame(1000, $result[2]['timestamp']);
		$this->assertFalse($result[2]['isCurrent']);

	}//end testListVersionsNewestFirstWithCurrentMarked()

	/**
	 * The current content and two prior versions, as the version manager lists them.
	 *
	 * @return object The version manager.
	 */
	private function twoPriorVersions(): object {
		return new class($this->mockVersion(1000, 10), $this->mockVersion(1500, 20)) {

			/**
			 * @param object $a Older version.
			 * @param object $b Newer prior version.
			 */
			public function __construct(
				private object $a,
				private object $b,
			) {
			}

			/**
			 * @param mixed $user The user.
			 * @param mixed $file The file.
			 *
			 * @return array<int, object>
			 */
			public function getVersionsForFile($user, $file): array {
				return [$this->a, $this->b];
			}
		};

	}//end twoPriorVersions()

	/**
	 * Each row carries the facts its actions need: the file id, the download
	 * timestamp (0 for the current content), and that only a prior version of
	 * a document that is not final can be restored or compared.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	public function testListVersionsRowsCarryTheirActionFacts(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE)]);
		$this->container->method('get')->willReturn($this->twoPriorVersions());
		$this->finalDocuments->method('refusalFor')->with(42)->willReturn(null);

		$result = $this->buildService()->listVersions(fileId: 42);

		$this->assertSame(42, $result[0]['fileId']);
		$this->assertSame(0, $result[0]['downloadTimestamp'], 'The current content downloads as version 0.');
		$this->assertFalse($result[0]['restorable'], 'The current content is never restored.');
		$this->assertFalse($result[0]['comparable'], 'The current content is not compared with itself.');
		$this->assertSame(1500, $result[1]['downloadTimestamp']);
		$this->assertTrue($result[1]['restorable']);
		$this->assertTrue($result[1]['comparable']);

	}//end testListVersionsRowsCarryTheirActionFacts()

	/**
	 * A reader who may only read the file is not offered Restore, because the
	 * restore route resolves the file for writing and would refuse it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	public function testListVersionsOffersNoRestoreToAReadOnlyReader(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);
		$this->container->method('get')->willReturn($this->twoPriorVersions());
		$this->finalDocuments->method('refusalFor')->with(42)->willReturn(null);

		$result = $this->buildService()->listVersions(fileId: 42);

		$this->assertFalse($result[1]['restorable'], 'A read-only reader cannot restore.');
		$this->assertTrue($result[1]['comparable'], 'Comparing only reads, so it stays offered.');

	}//end testListVersionsOffersNoRestoreToAReadOnlyReader()

	/**
	 * Each row says when it was written as an ISO date and its size in words,
	 * so the declared list shows them without a custom view.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	public function testListVersionsRowsCarryTheirDisplayFacts(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);
		$this->container->method('get')->willReturn($this->twoPriorVersions());
		$this->finalDocuments->method('refusalFor')->with(42)->willReturn(null);

		$result = $this->buildService()->listVersions(fileId: 42);

		$this->assertSame('1970-01-01T00:33:20+00:00', $result[0]['modifiedAt']);
		$this->assertSame('1970-01-01T00:25:00+00:00', $result[1]['modifiedAt']);
		$this->assertSame('1.2 KB', $result[0]['sizeLabel']);
		$this->assertSame('20 B', $result[1]['sizeLabel']);

	}//end testListVersionsRowsCarryTheirDisplayFacts()

	/**
	 * A final document offers no restore on any row, but still compares.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	public function testListVersionsOfAFinalDocumentOfferNoRestore(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);
		$this->container->method('get')->willReturn($this->twoPriorVersions());
		$this->finalDocuments->method('refusalFor')->willReturn('This document is final.');

		$result = $this->buildService()->listVersions(fileId: 42);

		$this->assertSame([false, false, false], array_column($result, 'restorable'));
		$this->assertSame([false, true, true], array_column($result, 'comparable'));

	}//end testListVersionsOfAFinalDocumentOfferNoRestore()

	/**
	 * Listing a document the caller cannot read is rejected (404) — no disclosure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-listing-is-scoped-to-the-callers-file-permissions
	 */
	public function testListVersionsRejectsUnreadableDocument(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		// getById returns nothing (no access / not found are indistinguishable).
		$this->wireFolder([]);

		$this->expectException(ComparisonException::class);

		try {
			$this->buildService()->listVersions(fileId: 42);
		} catch (ComparisonException $e) {
			$this->assertSame(404, $e->getStatusCode());
			throw $e;
		}

	}//end testListVersionsRejectsUnreadableDocument()

	/**
	 * files_versions disabled yields the graceful versions-unavailable notice (422).
	 *
	 * @return void
	 */
	public function testListVersionsGracefulWhenFilesVersionsDisabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);

		try {
			$this->buildService()->listVersions(fileId: 42);
			$this->fail('Expected ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame(422, $e->getStatusCode());
			$this->assertSame('versions-unavailable', $e->getReason());
		}

	}//end testListVersionsGracefulWhenFilesVersionsDisabled()

	/**
	 * Restore is rejected for a read-only caller (no write permission → 404).
	 *
	 * @return void
	 */
	public function testRestoreRejectedForReadOnlyCaller(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		// Read-only file: PERMISSION_READ without PERMISSION_UPDATE.
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);

		try {
			$this->buildService()->restoreVersion(fileId: 42, versionTimestamp: 1000);
			$this->fail('Expected ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame(404, $e->getStatusCode());
		}

	}//end testRestoreRejectedForReadOnlyCaller()

	/**
	 * A file the caller cannot see answers 404 whether or not it is final, so
	 * the final check never runs before the access check.
	 *
	 * @return void
	 */
	public function testRestoreOfUnseenFinalFileAnswersNotFound(): void {
		$this->wireFolder([]);
		$this->finalDocuments->expects($this->never())->method('assertWritable');

		try {
			$this->buildService()->restoreVersion(fileId: 42, versionTimestamp: 1000);
			$this->fail('Expected ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame(404, $e->getStatusCode());
		}

	}//end testRestoreOfUnseenFinalFileAnswersNotFound()

	/**
	 * A writer restoring a final document gets the final refusal.
	 *
	 * @return void
	 */
	public function testRestoreOfFinalFileIsRefusedForWriter(): void {
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE)]);
		$this->finalDocuments->expects($this->once())->method('assertWritable')
			->willThrowException(new DocumentFinalException(message: 'This document is final.'));

		// A refused restore wrote no version, so nothing enters the trail.
		$audit = $this->createMock(DocumentActionAudit::class);
		$audit->expects($this->never())->method('record');

		$this->expectException(DocumentFinalException::class);
		$this->buildService(audit: $audit)->restoreVersion(fileId: 42, versionTimestamp: 1000);

	}//end testRestoreOfFinalFileIsRefusedForWriter()

	/**
	 * Restore delegates to IVersionManager::rollback for a writer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-versions/spec.md#scenario-restore-a-prior-version-preserves-the-current-state
	 */
	public function testRestoreRollsBackForWriter(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE)]);

		$version = $this->mockVersion(1000, 10);
		$rolledBack = false;
		$versionManager = new class($version, $rolledBack) {

			/**
			 * @var bool
			 */
			public bool $rolled = false;

			/**
			 * @param object $v The version.
			 * @param bool $r Unused seed.
			 */
			public function __construct(
				private object $v,
				bool $r,
			) {
			}

			/**
			 * @param mixed $user The user.
			 * @param mixed $file The file.
			 *
			 * @return array<int, object>
			 */
			public function getVersionsForFile($user, $file): array {
				return [$this->v];
			}

			/**
			 * @param mixed $version The version to roll back.
			 *
			 * @return void
			 */
			public function rollback($version): void {
				$this->rolled = true;
			}
		};
		$this->container->method('get')->willReturn($versionManager);

		// The restore is a new current version: the trail says so, once (REQ-SCR-007).
		$audit = $this->createMock(DocumentActionAudit::class);
		$audit->expects($this->once())->method('record')->with(42, 'versioned', ['restoredFrom' => 1000])->willReturn(true);

		$this->buildService(audit: $audit)->restoreVersion(fileId: 42, versionTimestamp: 1000);

		$this->assertTrue($versionManager->rolled, 'rollback() must be invoked for a writer.');

	}//end testRestoreRollsBackForWriter()
	/**
	 * A version manager that throws while listing is versions-unavailable; an
	 * owner lookup that throws leaves the author empty first.
	 *
	 * @return void
	 */
	public function testListVersionsFailureIsVersionsUnavailable(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$file = $this->createMock(File::class);
		$file->method('getPermissions')->willReturn(Constants::PERMISSION_READ);
		$file->method('getOwner')->willThrowException(new \RuntimeException('no owner'));
		$this->wireFolder([$file]);
		$this->container->method('get')->willReturn(
			new class {
				/**
				 * @param mixed $user The user.
				 * @param mixed $file The file.
				 *
				 * @return array<int, object>
				 */
				public function getVersionsForFile($user, $file): array {
					throw new \RuntimeException('versions backend down');
				}
			}
		);
		$this->logger->expects($this->exactly(2))->method('debug');

		try {
			$this->buildService()->listVersions(fileId: 42);
			$this->fail('Expected a ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame(422, $e->getStatusCode());
			$this->assertSame('versions-unavailable', $e->getReason());
		}

	}//end testListVersionsFailureIsVersionsUnavailable()

	/**
	 * A version's label is listed when the version carries one.
	 *
	 * @return void
	 */
	public function testListVersionsCarriesTheLabel(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);
		$labelled = new class {
			/**
			 * @return int
			 */
			public function getTimestamp(): int {
				return 1000;
			}

			/**
			 * @return string
			 */
			public function getLabel(): string {
				return 'Vastgesteld';
			}
		};
		$this->container->method('get')->willReturn(
			new class($labelled) {
				/**
				 * @param object $v The version.
				 */
				public function __construct(private object $v) {
				}

				/**
				 * @param mixed $user The user.
				 * @param mixed $file The file.
				 *
				 * @return array<int, object>
				 */
				public function getVersionsForFile($user, $file): array {
					return [$this->v];
				}
			}
		);

		$result = $this->buildService()->listVersions(fileId: 42);

		$this->assertSame('', $result[0]['label']);
		$this->assertSame('Vastgesteld', $result[1]['label']);

	}//end testListVersionsCarriesTheLabel()

	/**
	 * A restore whose version manager fails answers versions-unavailable, and a
	 * ComparisonException from inside passes through unchanged.
	 *
	 * @return void
	 */
	public function testRestoreFailuresAreReported(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE)]);
		$manager = new class {
			/**
			 * @var \Throwable
			 */
			public \Throwable $error;

			/**
			 * @param mixed $user The user.
			 * @param mixed $file The file.
			 *
			 * @return array<int, object>
			 */
			public function getVersionsForFile($user, $file): array {
				throw $this->error;
			}
		};
		$this->container->method('get')->willReturn($manager);

		$manager->error = new \RuntimeException('disk');
		try {
			$this->buildService()->restoreVersion(fileId: 42, versionTimestamp: 1000);
			$this->fail('Expected a ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame('versions-unavailable', $e->getReason());
		}

		$inner = new ComparisonException(statusCode: 409, reason: 'conflict', message: 'inner');
		$manager->error = $inner;
		try {
			$this->buildService()->restoreVersion(fileId: 42, versionTimestamp: 1000);
			$this->fail('Expected a ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame($inner, $e);
		}

	}//end testRestoreFailuresAreReported()

	/**
	 * A session that ends between the file check and the listing answers not-found.
	 *
	 * @return void
	 */
	public function testASessionThatEndsMidwayAnswersNotFound(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->wireFolder([$this->mockFile(Constants::PERMISSION_READ)]);
		$this->container->method('get')->willReturn(new \stdClass());

		try {
			$this->buildService()->listVersions(fileId: 42);
			$this->fail('Expected a ComparisonException');
		} catch (ComparisonException $e) {
			$this->assertSame(404, $e->getStatusCode());
			$this->assertSame('not-found', $e->getReason());
		}

	}//end testASessionThatEndsMidwayAnswersNotFound()
}//end class
