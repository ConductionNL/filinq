<?php

/**
 * The document lock of an open signing request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Kernel\AppIdentity;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILock;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Lock\LockContext;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Locks the document of a signing request while the request is open and lets go when it ends.
 *
 * The lock is an app lock under its own owner, so releasing it can never release the lock
 * a legal hold put on the same file. A file that is already locked, or a missing lock
 * provider, never stops a request from being created or concluded: the failure is logged.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningDocumentLock {

	/**
	 * The lock owner, distinct from the app's own so a legal hold's lock is never released here.
	 */
	public const OWNER = 'filinq-signing';

	/**
	 * Constructor.
	 *
	 * @param ILockManager    $lockManager The file lock manager.
	 * @param IRootFolder     $rootFolder  Resolves the document node.
	 * @param LoggerInterface $logger      Reports a lock that could not be taken or released.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ILockManager $lockManager,
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Lock the document of a new request for editing.
	 *
	 * @param array<string, mixed> $request The request, with documentFileId.
	 *
	 * @return bool True when the document is locked by this request.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function lock(array $request): bool {
		return $this->apply(request: $request, locking: true);
	}//end lock()

	/**
	 * Release the lock of a request that completed, was declined, expired or was cancelled.
	 *
	 * @param array<string, mixed> $request The request, with documentFileId.
	 *
	 * @return bool True when this request's lock was released.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function release(array $request): bool {
		return $this->apply(request: $request, locking: false);
	}//end release()

	/**
	 * Take or release the lock on the request's document.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param bool                 $locking True to lock, false to release.
	 *
	 * @return bool Whether the lock was taken or released.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Private switch between the two public verbs.
	 */
	private function apply(array $request, bool $locking): bool {
		$fileId = (int) ($request['documentFileId'] ?? 0);
		if ($fileId <= 0) {
			return false;
		}

		try {
			if ($this->lockManager->isLockProviderAvailable() === false) {
				return false;
			}

			$file = $this->rootFolder->getFirstNodeById($fileId);
			if ($file === null) {
				return false;
			}

			$context = new LockContext($file, ILock::TYPE_APP, self::OWNER);
			if ($locking === true) {
				$this->lockManager->lock($context);
				return true;
			}

			if ($this->lockedByUs(fileId: $fileId) === false) {
				return false;
			}

			$this->lockManager->unlock($context);
			return true;
		} catch (Throwable $exception) {
			$verb = 'released';
			if ($locking === true) {
				$verb = 'taken';
			}

			$this->logger->warning(
				'Filinq: the signing document lock could not be '.$verb.': '.$exception->getMessage(),
				['app' => AppIdentity::APP_ID, 'documentFileId' => $fileId]
			);
			return false;
		}
	}//end apply()

	/**
	 * Whether a signing lock is held on the file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return bool
	 */
	private function lockedByUs(int $fileId): bool {
		foreach ($this->lockManager->getLocks($fileId) as $lock) {
			if ($lock->getType() === ILock::TYPE_APP && $lock->getOwner() === self::OWNER) {
				return true;
			}
		}

		return false;
	}//end lockedByUs()
}//end class
