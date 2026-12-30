<?php

/**
 * Opens a mailbox archive's stream and copies it to a local file
 *
 * A stream that is already a plain local file is read in place; any other
 * storage is copied into the workspace, refusing on any failure.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\MailArchive
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\MailArchive;

use OCP\Files\File;
use Throwable;

/**
 * Gives an archive a local path, copying it when its storage has none.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
 */
class ArchiveStreamCopier {

	/**
	 * Open the archive for reading.
	 *
	 * @param File $archive The archive.
	 *
	 * @return resource The open stream.
	 *
	 * @throws MailArchiveRefused When the archive cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
	 */
	public function open(File $archive) {
		try {
			$source = $archive->fopen('r');
		} catch (Throwable $e) {
			throw new MailArchiveRefused(MailArchiveSplitter::UNREADABLE);
		}

		if (is_resource($source) === false) {
			throw new MailArchiveRefused(MailArchiveSplitter::UNREADABLE);
		}

		return $source;
	}//end open()

	/**
	 * The file's own path when the stream is a plain local file, else null.
	 *
	 * On local storage the stream is the file itself, so it is read in place
	 * and the stream is closed; on any other storage the stream stays open.
	 *
	 * @param resource $source The open stream.
	 *
	 * @return string|null The path, or null when the stream is not a plain local file.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
	 */
	public function plainFileUri($source): ?string {
		$meta = stream_get_meta_data($source);
		$uri  = (string) ($meta['uri'] ?? '');
		if ($meta['wrapper_type'] !== 'plainfile' || $uri === '' || is_file($uri) === false) {
			return null;
		}

		fclose($source);

		return $uri;
	}//end plainFileUri()

	/**
	 * Copy the stream into the workspace, refusing on any failure.
	 *
	 * @param resource $source The open stream.
	 * @param int      $fileId The archive's file id.
	 * @param string   $root   The directory the copy is made in.
	 *
	 * @return string The path of the copy.
	 *
	 * @throws MailArchiveRefused When the copy cannot be made.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-1
	 */
	public function copy($source, int $fileId, string $root): string {
		try {
			return $this->copyStream(source: $source, fileId: $fileId, root: $root);
		} catch (MailArchiveRefused $e) {
			throw $e;
		} catch (Throwable $e) {
			throw new MailArchiveRefused(MailArchiveSplitter::UNREADABLE);
		}
	}//end copy()

	/**
	 * Copy an open stream into a fresh file in the workspace, closing the stream.
	 *
	 * @param resource $source The open source stream.
	 * @param int      $fileId The archive's file id, for the copy's name.
	 * @param string   $root   The directory the copy is made in.
	 *
	 * @return string The copy's path.
	 *
	 * @throws MailArchiveRefused When the copy cannot be opened.
	 */
	private function copyStream($source, int $fileId, string $root): string {
		$copy = $root . '/filinq-mail-archive-copy-' . $fileId . '-' . bin2hex(random_bytes(4));
		$target = fopen($copy, 'wb');
		if (is_resource($target) === false) {
			fclose($source);
			throw new MailArchiveRefused(MailArchiveSplitter::UNREADABLE);
		}

		stream_copy_to_stream($source, $target);
		fclose($source);
		fclose($target);

		return $copy;

	}//end copyStream()
}//end class
