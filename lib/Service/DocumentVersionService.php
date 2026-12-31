<?php

/**
 * Document Version Service
 *
 * Thin, read/restore consumer of the Nextcloud `files_versions` capability for a
 * document's underlying Nextcloud file. Introduces NO Filinq-owned version
 * storage: versions are read exclusively from Nextcloud via `IVersionManager`.
 * Subjects are resolved through the requesting user's folder, so a file the user
 * cannot read is indistinguishable from a non-existent one (IDOR-safe, ADR-005),
 * and restore requires write access.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Audit\DocumentActionAudit;
use OCA\Filinq\Exception\ComparisonException;
use OCA\Filinq\Kernel\Contracts\DocumentVersionServiceInterface;
use OCP\App\IAppManager;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service listing, reading and restoring a document's Nextcloud file versions.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-versions/spec.md
 */
class DocumentVersionService implements DocumentVersionServiceInterface {
	use ReadsVersionContent;

	/**
	 * Fully-qualified IVersionManager class (resolved lazily so the app
	 * degrades gracefully when files_versions is disabled).
	 *
	 * @var string
	 */
	private const VERSION_MANAGER = 'OCA\Files_Versions\Versions\IVersionManager';

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param IRootFolder $rootFolder Root folder for user-scoped file access.
	 * @param IUserSession $userSession Current user session.
	 * @param IAppManager $appManager App manager (files_versions availability).
	 * @param ContainerInterface $container DI container for lazy IVersionManager resolution.
	 * @param FinalDocumentService $finalDocuments The final-document guard.
	 * @param DocumentActionAudit|null $audit Writes a restore into the document's trail; null writes nothing.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IRootFolder $rootFolder,
		private readonly IUserSession $userSession,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly FinalDocumentService $finalDocuments,
		private readonly ?DocumentActionAudit $audit = null,
	) {

	}//end __construct()

	/**
	 * List a document's Nextcloud file versions, newest first.
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param int $limit Maximum entries to return.
	 * @param int $offset Entries to skip (pagination).
	 *
	 * @return array<int, array<string, mixed>> The version entries (newest first).
	 *
	 * @throws ComparisonException 404 (not readable) / 422 (versions-unavailable).
	 *
	 * @spec openspec/specs/document-versions/spec.md
	 */
	public function listVersions(int $fileId, int $limit = 50, int $offset = 0): array {
		$file = $this->resolveFile(fileId: $fileId, requireWrite: false);
		$versionManager = $this->resolveVersionManager();
		$user = $this->requireUser();

		// The current file content is itself the newest version.
		$entries = [$this->currentEntry(file: $file)];

		try {
			$versions = $versionManager->getVersionsForFile($user, $file);
			foreach ($versions as $version) {
				$entries[] = $this->versionEntry(version: $version, fallback: $entries[0]['author']);
			}
		} catch (Throwable $e) {
			$this->logger->debug('Version listing failed', ['fileId' => $fileId, 'exception' => $e->getMessage()]);
			throw new ComparisonException(statusCode: 422, reason: 'versions-unavailable', message: 'version manager error');
		}

		// Newest first.
		usort($entries, static fn (array $a, array $b): int => ($b['timestamp'] <=> $a['timestamp']));

		$final = $this->finalDocuments->refusalFor(fileId: $fileId) !== null;

		return array_map(
			fn (array $entry): array => $this->withRowFacts(entry: $entry, fileId: $fileId, final: $final),
			array_slice($entries, $offset, $limit)
		);
	}//end listVersions()

	/**
	 * Add what a version list row needs to offer its actions: the file id, the
	 * timestamp the download route takes (0 for the current content), and
	 * whether restore and compare apply to it. Restore is never offered on the
	 * current content or on a final document; the restore route still refuses
	 * a final document on its own.
	 *
	 * @param array<string, mixed> $entry  The version entry.
	 * @param int                  $fileId The Nextcloud file id.
	 * @param bool                 $final  Whether the document is final.
	 *
	 * @return array<string, mixed> The entry with its row facts.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	private function withRowFacts(array $entry, int $fileId, bool $final): array {
		$current = ($entry['isCurrent'] === true);

		$entry['fileId']            = $fileId;
		$entry['downloadTimestamp'] = 0;
		if ($current === false) {
			$entry['downloadTimestamp'] = $entry['timestamp'];
		}

		$entry['restorable']        = ($current === false && $final === false);
		$entry['comparable']        = ($current === false);
		$entry['modifiedAt']        = gmdate(format: 'c', timestamp: (int)$entry['timestamp']);
		$entry['sizeLabel']         = $this->sizeLabel(bytes: (int)$entry['size']);

		return $entry;

	}//end withRowFacts()

	/**
	 * A file size in bytes, KB or MB with one decimal, as the version list shows it.
	 *
	 * @param int $bytes The size in bytes.
	 *
	 * @return string The size for a reader.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	private function sizeLabel(int $bytes): string {
		if ($bytes < 1024) {
			return $bytes.' B';
		}

		if ($bytes < 1048576) {
			return number_format(num: ($bytes / 1024), decimals: 1, decimal_separator: '.', thousands_separator: '').' KB';
		}

		return number_format(num: ($bytes / 1048576), decimals: 1, decimal_separator: '.', thousands_separator: '').' MB';

	}//end sizeLabel()

	/**
	 * The list entry of the file's current content.
	 *
	 * @param File $file The file.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function currentEntry(File $file): array {
		return [
			'timestamp' => $file->getMTime(),
			'author' => $this->fileAuthor(file: $file),
			'size' => $file->getSize(),
			'label' => '',
			'isCurrent' => true,
		];

	}//end currentEntry()

	/**
	 * The list entry of one stored version.
	 *
	 * @param mixed  $version  The stored version.
	 * @param string $fallback The author to use when the version names none.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function versionEntry(mixed $version, string $fallback): array {
		return [
			'timestamp' => (int)$version->getTimestamp(),
			'author' => $this->versionAuthor(version: $version, fallback: $fallback),
			'size' => $this->versionSize(version: $version),
			'label' => $this->versionLabel(version: $version),
			'isCurrent' => false,
		];

	}//end versionEntry()

	/**
	 * Read the bytes of a specific version (for open/download).
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param int $versionTimestamp The version timestamp (0 = current file).
	 *
	 * @return string The version bytes.
	 *
	 * @throws ComparisonException 404 / 422.
	 *
	 * @spec openspec/specs/document-versions/spec.md
	 */
	public function readVersion(int $fileId, int $versionTimestamp): string {
		$file = $this->resolveFile(fileId: $fileId, requireWrite: false);

		if ($versionTimestamp === 0) {
			try {
				return $file->getContent();
			} catch (Throwable $e) {
				throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'version');
			}
		}

		$versionManager = $this->resolveVersionManager();
		$user = $this->requireUser();

		try {
			foreach ($versionManager->getVersionsForFile($user, $file) as $version) {
				if ((int)$version->getTimestamp() === $versionTimestamp) {
					return $this->contentOf(versionManager: $versionManager, version: $version);
				}
			}
		} catch (Throwable $e) {
			$this->logger->debug('Version read failed', ['fileId' => $fileId, 'exception' => $e->getMessage()]);
		}

		throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'version');
	}//end readVersion()

	/**
	 * Restore a prior version. Requires write access; Nextcloud preserves the
	 * current state as a new version on rollback.
	 *
	 * A final document refuses the restore: FinalDocumentService::assertWritable()
	 * throws DocumentFinalException, which the controller renders as a 409. That
	 * is written here as prose rather than as a second `@throws` tag because
	 * phpmd counts a docblock type towards this class's coupling, and the class
	 * sits on the ceiling.
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param int $versionTimestamp The version timestamp to restore.
	 *
	 * @return void
	 *
	 * @throws ComparisonException 404 (not writeable) / 422 / 404 (unknown version).
	 *
	 * @spec openspec/specs/document-versions/spec.md
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function restoreVersion(int $fileId, int $versionTimestamp): void {
		// Access first: a file the caller cannot write answers 404 whether or
		// not it is final, so finality never leaks for an unseen file.
		$file = $this->resolveFile(fileId: $fileId, requireWrite: true);

		// Restoring replaces the file's content, which is a write like any
		// other. It is the API's file-replacement path, so it asks the same
		// service the editors ask.
		$this->finalDocuments->assertWritable(
			fileId: $fileId,
			action: 'restore an earlier version of this document'
		);

		$versionManager = $this->resolveVersionManager();
		$user = $this->requireUser();

		try {
			foreach ($versionManager->getVersionsForFile($user, $file) as $version) {
				if ((int)$version->getTimestamp() === $versionTimestamp) {
					$versionManager->rollback($version);
					// Restoring writes a new current version: the document's
					// trail records it (specify-capability-rows REQ-SCR-007).
					$this->audit?->record(fileId: $fileId, action: 'versioned', context: ['restoredFrom' => $versionTimestamp]);
					return;
				}
			}
		} catch (ComparisonException $e) {
			throw $e;
		} catch (Throwable $e) {
			$this->logger->debug('Version restore failed', ['fileId' => $fileId, 'exception' => $e->getMessage()]);
			throw new ComparisonException(statusCode: 422, reason: 'versions-unavailable', message: 'version manager error');
		}

		throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'version');
	}//end restoreVersion()

	/**
	 * Resolve a file through the requesting user's folder, enforcing read or
	 * write access. Returns the File node or throws 404 — without distinguishing
	 * "does not exist" from "no access" (ADR-005).
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param bool $requireWrite Whether write (update) permission is required.
	 *
	 * @return File The resolved file.
	 *
	 * @throws ComparisonException 404 when not resolvable or insufficient access.
	 */
	private function resolveFile(int $fileId, bool $requireWrite): File {
		$node = $this->visibleFile(fileId: $fileId);
		if ($this->grants(file: $node, requireWrite: $requireWrite) === false) {
			// No write (or read) access — 404, no existence disclosure.
			throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'Document not found.');
		}

		return $node;
	}//end resolveFile()

	/**
	 * The file with this id in the requesting user's folder.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return File The file.
	 *
	 * @throws ComparisonException 404 when there is no user, no such node, or the node is not a file.
	 */
	private function visibleFile(int $fileId): File {
		$nodes = $this->userNodesById(fileId: $fileId);
		if (empty($nodes) === true) {
			throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'Document not found.');
		}

		$node = $nodes[0];
		if (($node instanceof File) === false) {
			throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'Document not found.');
		}

		return $node;

	}//end visibleFile()

	/**
	 * The nodes with this id in the requesting user's folder.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<int, mixed> The nodes.
	 *
	 * @throws ComparisonException 404 when nobody is signed in or the id is not positive.
	 */
	private function userNodesById(int $fileId): array {
		$user = $this->userSession->getUser();
		if ($user === null || $fileId <= 0) {
			throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'Document not found.');
		}

		return $this->rootFolder->getUserFolder($user->getUID())->getById($fileId);

	}//end userNodesById()

	/**
	 * Whether the file's permissions include read, or update when writing.
	 *
	 * @param File $file         The file.
	 * @param bool $requireWrite Whether write (update) permission is required.
	 *
	 * @return bool True when every needed permission bit is set.
	 */
	private function grants(File $file, bool $requireWrite): bool {
		$needed = Constants::PERMISSION_READ;
		if ($requireWrite === true) {
			$needed = Constants::PERMISSION_UPDATE;
		}

		return ($file->getPermissions() & $needed) === $needed;

	}//end grants()

	/**
	 * Resolve the IVersionManager, degrading gracefully when files_versions is off.
	 *
	 * @return mixed The IVersionManager instance.
	 *
	 * @throws ComparisonException 422 versions-unavailable.
	 */
	private function resolveVersionManager(): mixed {
		if ($this->appManager->isEnabledForUser('files_versions') === false) {
			throw new ComparisonException(statusCode: 422, reason: 'versions-unavailable', message: 'files_versions disabled');
		}

		try {
			return $this->container->get(self::VERSION_MANAGER);
		} catch (Throwable $e) {
			throw new ComparisonException(statusCode: 422, reason: 'versions-unavailable', message: 'version manager unavailable');
		}

	}//end resolveVersionManager()

	/**
	 * Require an authenticated user.
	 *
	 * @return \OCP\IUser The current user.
	 *
	 * @throws ComparisonException 404 when unauthenticated.
	 */
	private function requireUser(): \OCP\IUser {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new ComparisonException(statusCode: 404, reason: 'not-found', message: 'Document not found.');
		}

		return $user;
	}//end requireUser()

	/**
	 * Best-effort author (owner UID) of the current file.
	 *
	 * @param File $file The file.
	 *
	 * @return string The owner UID or ''.
	 */
	private function fileAuthor(File $file): string {
		try {
			$owner = $file->getOwner();
			if ($owner !== null) {
				return $owner->getUID();
			}
		} catch (Throwable $e) {
			$this->logger->debug('File owner lookup failed', ['exception' => $e->getMessage()]);
		}

		return '';
	}//end fileAuthor()

	/**
	 * Best-effort author of a version, tolerating NC API variations.
	 *
	 * @param mixed $version The IVersion object.
	 * @param string $fallback Fallback author when the version exposes none.
	 *
	 * @return string The author label.
	 */
	private function versionAuthor(mixed $version, string $fallback): string {
		return $this->declaredAuthor(version: $version) ?? $this->versionUserId(version: $version) ?? $fallback;
	}//end versionAuthor()

	/**
	 * The author a version names itself, when it names a non-empty one.
	 *
	 * @param mixed $version The IVersion object.
	 *
	 * @return string|null The author, or null.
	 */
	private function declaredAuthor(mixed $version): ?string {
		if (method_exists($version, 'getAuthor') === false) {
			return null;
		}

		$author = $version->getAuthor();
		if (is_string($author) === true && $author !== '') {
			return $author;
		}

		return null;

	}//end declaredAuthor()

	/**
	 * The id of the user a version belongs to, when the version exposes one.
	 *
	 * @param mixed $version The IVersion object.
	 *
	 * @return string|null The user id, or null.
	 */
	private function versionUserId(mixed $version): ?string {
		if (method_exists($version, 'getUser') === false) {
			return null;
		}

		$userObj = $version->getUser();
		if ($userObj === null || method_exists($userObj, 'getUID') === false) {
			return null;
		}

		return (string)$userObj->getUID();

	}//end versionUserId()

	/**
	 * Best-effort size of a version.
	 *
	 * @param mixed $version The IVersion object.
	 *
	 * @return int The size in bytes.
	 */
	private function versionSize(mixed $version): int {
		if (method_exists($version, 'getSize') === true) {
			return (int)$version->getSize();
		}

		return 0;
	}//end versionSize()

	/**
	 * Best-effort human label of a version.
	 *
	 * @param mixed $version The IVersion object.
	 *
	 * @return string The label, or ''.
	 */
	private function versionLabel(mixed $version): string {
		if (method_exists($version, 'getLabel') === true) {
			return (string)$version->getLabel();
		}

		return '';
	}//end versionLabel()
}//end class
