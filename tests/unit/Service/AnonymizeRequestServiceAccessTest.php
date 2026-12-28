<?php

/**
 * Unit tests for AnonymizeRequestService's session and file access checks.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCA\Filinq\Service\AnonymizeRequestValidator;
use OCA\Filinq\Service\UnredactedEntitiesValidator;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a session nothing is reachable; a folder is not a file.
 */
#[CoversClass(AnonymizeRequestService::class)]
#[UsesClass(AnonymizeRequestValidator::class)]
#[UsesClass(UnredactedEntitiesValidator::class)]
class AnonymizeRequestServiceAccessTest extends TestCase {

	/**
	 * The service for a session user, or for nobody.
	 *
	 * @param string|null $uid   The user, or null.
	 * @param array       $nodes What the user folder answers for any id.
	 *
	 * @return AnonymizeRequestService
	 */
	private function service(?string $uid, array $nodes=[]): AnonymizeRequestService {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn($nodes);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AnonymizeRequestService(
			logger: $this->createMock(LoggerInterface::class),
			anonymizationService: $this->createMock(AnonymizationService::class),
			l10n: $l10n,
			rootFolder: $root,
			userSession: $session
		);
	}

	/**
	 * Nobody signed in: no user id, and file access is a 401.
	 *
	 * @return void
	 */
	public function testWithoutASession(): void {
		$service = $this->service(uid: null);

		$this->assertSame('', $service->currentUserId());
		$this->assertSame(['status' => 401, 'body' => ['error' => 'Not authenticated']], $service->verifyFileAccess(fileId: 5));
	}

	/**
	 * A folder under the id is not found, the same as nothing.
	 *
	 * @return void
	 */
	public function testAFolderIsNotFound(): void {
		$service = $this->service(uid: 'anne', nodes: [$this->createMock(Folder::class)]);

		$this->assertSame('anne', $service->currentUserId());
		$denied = $service->verifyFileAccess(fileId: 5);
		$this->assertSame(404, $denied['status']);
	}
}
