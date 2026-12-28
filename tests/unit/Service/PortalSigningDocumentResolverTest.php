<?php

/**
 * Unit tests for PortalSigningDocumentResolver
 *
 * @category  Tests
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

use OCA\Filinq\Service\PortalSigningDocumentResolver;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The resolver answers the initiator's file node, or null without throwing.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(PortalSigningDocumentResolver::class)]
class PortalSigningDocumentResolverTest extends TestCase {

	/**
	 * A resolver whose initiator folder answers the given nodes for getById.
	 *
	 * @param array<int, mixed> $nodes The nodes getById answers.
	 *
	 * @return PortalSigningDocumentResolver
	 */
	private function resolverFinding(array $nodes): PortalSigningDocumentResolver {
		$folder = $this->createMock(Folder::class);
		$folder->expects($this->once())->method('getById')->with(42)->willReturn($nodes);
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->once())->method('getUserFolder')->with('initiator')->willReturn($folder);

		return new PortalSigningDocumentResolver(rootFolder: $root);

	}//end resolverFinding()

	/**
	 * The first file node is answered; folders are skipped.
	 *
	 * @return void
	 */
	public function testTheFileNodeIsAnswered(): void {
		$file = $this->createMock(File::class);
		$resolver = $this->resolverFinding([$this->createMock(Folder::class), $file]);

		$this->assertSame($file, $resolver->resolve(['documentFileId' => '42', 'initiatorUserId' => 'initiator']));

	}//end testTheFileNodeIsAnswered()

	/**
	 * Only folders under the id is no document.
	 *
	 * @return void
	 */
	public function testNoFileNodeIsNull(): void {
		$resolver = $this->resolverFinding([$this->createMock(Folder::class)]);

		$this->assertNull($resolver->resolve(['documentFileId' => 42, 'initiatorUserId' => 'initiator']));

	}//end testNoFileNodeIsNull()

	/**
	 * A request without a file id or initiator never touches storage.
	 *
	 * @return void
	 */
	public function testAnIncompleteRequestIsNullWithoutLookup(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->never())->method('getUserFolder');
		$resolver = new PortalSigningDocumentResolver(rootFolder: $root);

		$this->assertNull($resolver->resolve(['documentFileId' => 0, 'initiatorUserId' => 'initiator']));
		$this->assertNull($resolver->resolve(['documentFileId' => 42]));

	}//end testAnIncompleteRequestIsNullWithoutLookup()

	/**
	 * An unreadable initiator folder is null, not an exception.
	 *
	 * @return void
	 */
	public function testAnUnreadableFolderIsNull(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new NotPermittedException('no'));
		$resolver = new PortalSigningDocumentResolver(rootFolder: $root);

		$this->assertNull($resolver->resolve(['documentFileId' => 42, 'initiatorUserId' => 'initiator']));

	}//end testAnUnreadableFolderIsNull()
}//end class
