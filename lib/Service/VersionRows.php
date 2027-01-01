<?php

/**
 * Version Rows
 *
 * Builds the rows of a document's version list: the entry of the current
 * content, the entry of each stored version, and the facts a row needs for its
 * actions and columns. Split from DocumentVersionService so that service keeps
 * to resolving, reading and restoring.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\Constants;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The rows of a document's version list.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
 */
class VersionRows {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for failed owner lookups.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Add what a version list row needs to offer its actions: the file id, the
	 * timestamp the download route takes (0 for the current content), and
	 * whether restore and compare apply to it. Restore is never offered on the
	 * current content, and on an earlier version only when the caller allows it
	 * (the document is not final and the reader may write the file); the restore
	 * route still refuses both on its own.
	 *
	 * @param array<string, mixed> $entry          The version entry.
	 * @param int                  $fileId         The Nextcloud file id.
	 * @param bool                 $restoreAllowed Whether the document may be restored by this reader.
	 *
	 * @return array<string, mixed> The entry with its row facts.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
	 */
	public function withRowFacts(array $entry, int $fileId, bool $restoreAllowed): array {
		$current = ($entry['isCurrent'] === true);

		$entry['fileId']            = $fileId;
		$entry['downloadTimestamp'] = 0;
		if ($current === false) {
			$entry['downloadTimestamp'] = $entry['timestamp'];
		}

		$entry['restorable']        = ($current === false && $restoreAllowed === true);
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
	public function sizeLabel(int $bytes): string {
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
	public function currentEntry(File $file): array {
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
	public function versionEntry(mixed $version, string $fallback): array {
		return [
			'timestamp' => (int)$version->getTimestamp(),
			'author' => $this->versionAuthor(version: $version, fallback: $fallback),
			'size' => $this->versionSize(version: $version),
			'label' => $this->versionLabel(version: $version),
			'isCurrent' => false,
		];

	}//end versionEntry()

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

	/**
	 * Whether the file's permissions include read, or update when writing.
	 *
	 * @param File $file         The file.
	 * @param bool $requireWrite Whether write (update) permission is required.
	 *
	 * @return bool True when every needed permission bit is set.
	 */
	public function grants(File $file, bool $requireWrite): bool {
		$needed = Constants::PERMISSION_READ;
		if ($requireWrite === true) {
			$needed = Constants::PERMISSION_UPDATE;
		}

		return ($file->getPermissions() & $needed) === $needed;

	}//end grants()
}//end class
