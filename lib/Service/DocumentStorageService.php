<?php

/**
 * Document Storage Service
 *
 * Single-responsibility service: validate a target path, resolve/create
 * the destination folder for a given Nextcloud user, dedupe the filename
 * using the platform convention, and write a generated document's bytes
 * into that user's Files. Used by both single-document generation
 * (DocumentService::generateDocument()) and the async bulk job
 * (BatchDocumentJob), the latter of which has no live session — only a
 * captured userId string — so this service takes userId explicitly rather
 * than pulling it from IUserSession.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Exception\DocumentFinalException;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service for storing generated documents in a user's Nextcloud Files
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/tasks.md#task-1
 */
class DocumentStorageService {

	/**
	 * HTTP status code used for a targetPath validation failure.
	 *
	 * @var int
	 */
	public const ERROR_CODE_INVALID_PATH = 400;

	/**
	 * HTTP status code used for a storage-layer execution failure
	 * (quota exceeded, permission denied, or any other Files-layer error
	 * encountered after targetPath validation already passed).
	 *
	 * @var int
	 */
	public const ERROR_CODE_STORAGE_FAILURE = 507;

	/**
	 * Allowed character set for a single path segment.
	 *
	 * @var string
	 */
	private const SEGMENT_PATTERN = '/^[A-Za-z0-9 _.\-]+$/';

	/**
	 * Constructor for DocumentStorageService.
	 *
	 * @param IRootFolder $rootFolder Root folder for per-user file operations
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param FinalDocumentService $finalDocuments The final-document guard
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
		private readonly FinalDocumentService $finalDocuments,
	) {

	}//end __construct()

	/**
	 * Validate a targetPath supplied by the caller.
	 *
	 * Must be relative (no leading '/'), must not contain a '..' path
	 * segment, and every path segment must match the allowed charset.
	 *
	 * @param string $targetPath The target path to validate
	 *
	 * @return void
	 *
	 * @throws Exception Code 400 if the path is invalid
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/tasks.md#task-1
	 */
	public function validateTargetPath(string $targetPath): void {
		if (trim($targetPath) === '') {
			throw new Exception(
				message: 'options.output.targetPath must not be empty',
				code: self::ERROR_CODE_INVALID_PATH
			);
		}

		if (str_starts_with($targetPath, '/') === true) {
			throw new Exception(
				message: 'options.output.targetPath must be relative (no leading "/")',
				code: self::ERROR_CODE_INVALID_PATH
			);
		}

		foreach (explode('/', $targetPath) as $segment) {
			$this->validateSegment(segment: $segment);
		}

	}//end validateTargetPath()

	/**
	 * Validate one segment of a targetPath: not empty, not `.` or `..`, and only allowed characters.
	 *
	 * @param string $segment The path segment
	 *
	 * @return void
	 *
	 * @throws Exception Code 400 if the segment is invalid
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/tasks.md#task-1
	 */
	private function validateSegment(string $segment): void {
		$problem = $this->segmentProblem(segment: $segment);
		if ($problem !== null) {
			throw new Exception(message: $problem, code: self::ERROR_CODE_INVALID_PATH);
		}

	}//end validateSegment()

	/**
	 * What is wrong with one segment of a targetPath, if anything.
	 *
	 * @param string $segment The path segment
	 *
	 * @return string|null The message, or null when the segment is allowed
	 */
	private function segmentProblem(string $segment): ?string {
		if ($segment === '') {
			return 'options.output.targetPath must not contain empty path segments';
		}

		if (in_array($segment, ['.', '..'], true) === true) {
			return 'options.output.targetPath must not contain "." or ".." path segments';
		}

		if (preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
			return "options.output.targetPath segment '{$segment}' contains disallowed characters";
		}

		return null;

	}//end segmentProblem()

	/**
	 * Store generated document bytes in a user's Files.
	 *
	 * Validates targetPath, creates the destination folder recursively
	 * (idempotent — existing segments are reused, never recreated), dedupes
	 * the filename via the platform's own `name (2).ext` convention, and
	 * writes the file.
	 *
	 * @param string $userId The Nextcloud user id to store the file for
	 * @param string $targetPath Relative folder path within the user's Files
	 * @param string $filename The desired filename (extension included)
	 * @param string $content The raw file content to write
	 *
	 * @return array{fileId: int, path: string, name: string, size: int}
	 *
	 * @throws DocumentFinalException When a document of this name is already final here
	 * @throws Exception Code 400 for an invalid targetPath, code 507 for a
	 *                   storage-layer execution failure
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function store(
		string $userId,
		string $targetPath,
		string $filename,
		string $content,
	): array {
		$this->validateTargetPath(targetPath: $targetPath);

		$this->refuseWhenTargetIsFinal(userId: $userId, targetPath: $targetPath, filename: $filename);

		try {
			$folder = $this->resolveFolder(userId: $userId, targetPath: $targetPath);
			$uniqueName = $folder->getNonExistingName($filename);
			$file = $folder->newFile($uniqueName, $content);

			return [
				'fileId' => $file->getId(),
				'path' => $file->getPath(),
				'name' => $uniqueName,
				'size' => $file->getSize(),
			];
		} catch (Throwable $e) {
			if ($e instanceof Exception && $e->getCode() === self::ERROR_CODE_STORAGE_FAILURE) {
				// Already a properly-coded/-messaged failure raised by
				// resolveFolder() itself (e.g. "path segment is not a
				// folder") — rethrow unchanged instead of double-wrapping.
				throw $e;
			}

			throw $this->storageFailure(exception: $e, context: ['userId' => $userId, 'targetPath' => $targetPath]);
		}//end try

	}//end store()

	/**
	 * Log a failed store and wrap it as one storage failure.
	 *
	 * @param Throwable                                 $exception What failed.
	 * @param array{userId: string, targetPath: string} $context   The user the document is stored for, and the
	 *                                                             folder it was stored in.
	 *
	 * @return Exception The storage failure to throw.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	private function storageFailure(Throwable $exception, array $context): Exception {
		// Any other exception or engine error is logged and wrapped as
		// one storage failure.
		$this->logger->error(
			message: 'Failed to store generated document: ' . $exception->getMessage(),
			context: $context + ['exception' => $exception]
		);

		return new Exception(
			message: 'Failed to store generated document in Files: ' . $exception->getMessage(),
			code: self::ERROR_CODE_STORAGE_FAILURE,
			previous: $exception
		);

	}//end storageFailure()

	/**
	 * Resolve the destination folder for a user, creating any missing
	 * path segments idempotently.
	 *
	 * @param string $userId The Nextcloud user id
	 * @param string $targetPath The relative folder path to resolve/create
	 *
	 * @return Folder The resolved destination folder
	 *
	 * @throws Exception Code 507 if a path segment exists but is not a folder
	 */
	private function resolveFolder(string $userId, string $targetPath): Folder {
		$folder = $this->rootFolder->getUserFolder($userId);
		$segments = explode('/', trim($targetPath, '/'));

		foreach ($segments as $segment) {
			if ($folder->nodeExists($segment) === false) {
				$folder->newFolder($segment);
			}

			$node = $folder->get($segment);
			if ($node instanceof Folder === false) {
				throw new Exception(
					message: "Path segment '{$segment}' exists but is not a folder",
					code: self::ERROR_CODE_STORAGE_FAILURE
				);
			}

			$folder = $node;
		}//end foreach

		return $folder;
	}//end resolveFolder()

	/**
	 * Refuse a generation that would land beside a final document of the same name.
	 *
	 * This is the guard on the merge and the batch correspondence path, which
	 * reach Files through this one method. Without it a regeneration writes
	 * `besluit (2).docx` next to a frozen `besluit.docx`: nothing is
	 * overwritten, and nothing links the two either, so the folder grows a
	 * second document that looks like the besluit and is not it. A correction
	 * supersedes the final version instead, which keeps the chain readable.
	 *
	 * A caller with no acting session is normal here: the async bulk job has
	 * only a captured user id. The check reads the finalisation record by file
	 * id, so it needs no session.
	 *
	 * @param string $userId The Nextcloud user id to store the file for.
	 * @param string $targetPath Relative folder path within the user's Files.
	 * @param string $filename The desired filename (extension included).
	 *
	 * @return void
	 *
	 * @throws DocumentFinalException When a document of this name is already final here.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	private function refuseWhenTargetIsFinal(string $userId, string $targetPath, string $filename): void {
		try {
			$folder = $this->rootFolder->getUserFolder($userId);
			if ($folder->nodeExists($targetPath) === false) {
				return;
			}

			$target = $folder->get($targetPath);
			if (($target instanceof Folder) === false || $target->nodeExists($filename) === false) {
				return;
			}

			$existing = $target->get($filename);
		} catch (DocumentFinalException $e) {
			throw $e;
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[DocumentStorageService] could not look up the target document before storing',
				context: ['file' => __FILE__, 'line' => __LINE__, 'targetPath' => $targetPath, 'error' => $e->getMessage()]
			);

			return;
		}//end try

		$this->finalDocuments->assertWritable(
			fileId: $existing->getId(),
			action: 'store a generated document over ' . $filename
		);

	}//end refuseWhenTargetIsFinal()
}//end class
