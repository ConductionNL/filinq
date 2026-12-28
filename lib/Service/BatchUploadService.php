<?php

/**
 * Batch Upload Service
 *
 * Accepts multipart uploads from an anonymization batch request, persists
 * each file via FileUploadService, and hands the resulting file list to
 * BatchStateService to create a new batch record.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\ValidationBlockedException;
use OCA\Filinq\Kernel\Contracts\BatchUploadServiceInterface;
use OCP\IRequest;

/**
 * Collects and persists uploaded files that make up an anonymization batch.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class BatchUploadService implements BatchUploadServiceInterface {
	/**
	 * Constructor for BatchUploadService
	 *
	 * @param FileUploadService $uploadService Service that persists individual uploaded files.
	 * @param BatchStateService $stateService Service that creates and manages batch records.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FileUploadService $uploadService,
		private readonly BatchStateService $stateService,
	) {

	}//end __construct()

	/**
	 * Return the current user's identifier.
	 *
	 * @return string Current user ID, or an empty string when no user is signed in.
	 */
	public function getUserId(): string {
		return $this->uploadService->getCurrentUserId();
	}//end getUserId()

	/**
	 * Collect uploaded files from the request.
	 *
	 * Supports two multipart conventions: indexed fields (`files0`, `files1`, ...)
	 * and a single `files` field carrying an array of uploads.
	 *
	 * @param IRequest $request Incoming HTTP request holding the multipart uploads.
	 *
	 * @return array<int, array{name: string, tmp_name: string, error: int}> List of raw uploaded file entries.
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
	 */
	public function collectFiles(IRequest $request): array {
		$files = [];
		$index = 0;
		while (true) {
			$file = $request->getUploadedFile('files' . $index);
			if (empty($file) === true || isset($file['tmp_name']) === false) {
				if ($index === 0) {
					return self::arrayUploads(upload: $request->getUploadedFile('files'));
				}

				break;
			}

			$files[] = [
				'name' => (string)($file['name'] ?? ''),
				'tmp_name' => (string)$file['tmp_name'],
				'error' => (int)($file['error'] ?? UPLOAD_ERR_NO_FILE),
			];
			$index++;
		}//end while

		return $files;
	}//end collectFiles()

	/**
	 * The files of one `files[]` upload field, which PHP hands over as parallel arrays.
	 *
	 * @param mixed $upload The uploaded `files` field, or null when there is none.
	 *
	 * @return array<int, array{name: string, tmp_name: string, error: int}> The files.
	 */
	private static function arrayUploads(mixed $upload): array {
		if (empty($upload) === true || is_array($upload['tmp_name']) === false) {
			return [];
		}

		$files = [];
		$count = count($upload['tmp_name']);
		for ($i = 0; $i < $count; $i++) {
			$files[] = [
				'name' => (string)$upload['name'][$i],
				'tmp_name' => (string)$upload['tmp_name'][$i],
				'error' => (int)$upload['error'][$i],
			];
		}

		return $files;

	}//end arrayUploads()

	/**
	 * Persist a set of uploaded files and create a new batch record.
	 *
	 * Each entry is uploaded through FileUploadService. Failures are recorded
	 * on the resulting batch file entry rather than aborting the whole batch.
	 *
	 * @param string $userId User identifier to associate with the new batch.
	 * @param array<int, array<string, mixed>> $files Raw uploaded file entries as produced by collectFiles().
	 *
	 * @return array<string, mixed> The new batch record as returned by BatchStateService.
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
	 */
	public function processBatchUpload(string $userId, array $files): array {
		$batchFiles = [];
		foreach ($files as $uploaded) {
			$batchFiles[] = $this->batchFileOf(uploaded: $uploaded);
		}

		return $this->stateService->createBatch($userId, $batchFiles);
	}//end processBatchUpload()

	/**
	 * The batch file entry of one upload: stored and `uploaded`, or `error` with why.
	 *
	 * @param array<string, mixed> $uploaded One raw uploaded file entry (name, tmp_name, error).
	 *
	 * @return array<string, mixed> The batch file entry.
	 */
	private function batchFileOf(array $uploaded): array {
		$entry = $this->failedEntry(fileName: $uploaded['name']);
		if ($uploaded['error'] !== UPLOAD_ERR_OK) {
			$entry['error'] = 'Upload error: ' . $uploaded['error'];
			return $entry;
		}

		$content = file_get_contents($uploaded['tmp_name']);
		if ($content === false) {
			$entry['error'] = 'Failed to read file';
			return $entry;
		}

		return array_merge($entry, $this->storedFields(fileName: $uploaded['name'], content: $content));

	}//end batchFileOf()

	/**
	 * The batch file entry of an upload that has not been stored (yet): status `error`.
	 *
	 * @param string $fileName The uploaded file's name.
	 *
	 * @return array<string, mixed> The batch file entry.
	 */
	private function failedEntry(string $fileName): array {
		return [
			'fileId' => null,
			'fileName' => $fileName,
			'status' => 'error',
			'entityCount' => 0,
			'replacementCount' => 0,
			'error' => null,
		];

	}//end failedEntry()

	/**
	 * Store one upload and return the entry fields that say so.
	 *
	 * @param string $fileName The uploaded file's name.
	 * @param string $content  The uploaded file's content.
	 *
	 * @return array<string, mixed> fileId, fileName and status `uploaded`; or the error and findings of a blocked file.
	 */
	private function storedFields(string $fileName, string $content): array {
		try {
			$result = $this->uploadService->uploadFile($fileName, $content);
		} catch (ValidationBlockedException $e) {
			// Only this file is skipped; it stays an error entry with its findings for the batch report.
			return ['error' => $e->getMessage(), 'validationFindings' => $e->getFindings()];
		}

		return ['fileId' => $result['fileId'], 'fileName' => $result['fileName'], 'status' => 'uploaded'];

	}//end storedFields()
}//end class
