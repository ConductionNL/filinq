<?php

/**
 * File Upload Service
 *
 * Service for uploading files to the user's Filinq folder.
 * Handles folder creation and unique file name resolution.
 * Extracted from FileListingService to reduce class complexity.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Exception\ValidationBlockedException;
use OCA\Filinq\Kernel\Contracts\FileUploadServiceInterface;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Service for uploading files to the Filinq folder
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class FileUploadService implements FileUploadServiceInterface {
	/**
	 * Constructor for FileUploadService
	 *
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param IRootFolder $rootFolder Root folder for file operations
	 * @param IUserSession $userSession User session for getting current user
	 * @param UploadPolicyService $uploadPolicy The policy an upload is checked against
	 * @param DocumentValidationService|null $validation The validation checks a stored upload runs; a blocking finding refuses it
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IRootFolder $rootFolder,
		private readonly IUserSession $userSession,
		private readonly UploadPolicyService $uploadPolicy,
		private readonly ?DocumentValidationService $validation=null,
	) {

	}//end __construct()

	/**
	 * Get the current user ID
	 *
	 * @return string The current user ID
	 *
	 * @throws Exception If no user is logged in
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function getCurrentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user is currently logged in.', 401);
		}

		return $user->getUID();
	}//end getCurrentUserId()

	/**
	 * Get the Filinq folder for the current user, creating it if needed
	 *
	 * @return \OCP\Files\Folder The Filinq folder
	 *
	 * @throws Exception If folder creation fails
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function getFilinqFolder(): \OCP\Files\Folder {
		$userId = $this->getCurrentUserId();
		$userFolder = $this->rootFolder->getUserFolder($userId);

		// ⚠️ THE FOLDER NAME STAYS `DocuDesk` ACROSS THE FILINQ RENAME. This is
		// a real directory in the user's Files tree holding every document the
		// app has uploaded or generated. Renaming it here moves nothing: the
		// app would create a new, empty `Filinq/` folder and every existing
		// document would be orphaned in a folder nothing reads, with no error
		// and nothing in the log. See DocumentService::DEFAULT_OUTPUT_FOLDER_PREFIX.
		if ($userFolder->nodeExists('DocuDesk') === false) {
			$userFolder->newFolder('DocuDesk');
		}

		$filinqNode = $userFolder->get('DocuDesk');
		if ($filinqNode instanceof \OCP\Files\Folder === false) {
			throw new Exception('DocuDesk path exists but is not a folder.');
		}

		return $filinqNode;
	}//end getFilinqFolder()

	/**
	 * Resolve a unique file name within a folder by appending a counter
	 *
	 * @param \OCP\Files\Folder $folder The folder to check for duplicates
	 * @param string $fileName The desired file name
	 *
	 * @return string A unique file name
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function resolveUniqueFileName(\OCP\Files\Folder $folder, string $fileName): string {
		$targetName = $fileName;
		$counter = 1;
		while ($folder->nodeExists($targetName) === true) {
			$pathInfo = pathinfo($fileName);
			$baseName = $pathInfo['filename'];
			$extension = '';
			if (isset($pathInfo['extension']) === true) {
				$extension = '.' . $pathInfo['extension'];
			}

			$targetName = $baseName . '_' . $counter . $extension;
			$counter++;
		}

		return $targetName;
	}//end resolveUniqueFileName()

	/**
	 * Upload a file to the user's Filinq folder
	 *
	 * @param string $fileName The name of the file to upload
	 * @param string $fileContent The raw file content
	 *
	 * @return array<string, mixed> Upload result with fileId, filePath, fileName, fileSize
	 *
	 * @throws Exception If the upload fails
	 * @throws \OCA\Filinq\Exception\UploadRefusedException If the administered policy refuses the file
	 * @throws ValidationBlockedException If a validation check set to `blocking` fails; the file is removed again
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 * @spec openspec/specs/document-validation-checks/spec.md
	 */
	public function uploadFile(string $fileName, string $fileContent): array {
		// CHECKED BEFORE THE BYTES ARE STORED, and before the name is even
		// resolved. A policy that refuses a file after writing it has already
		// put the file on the instance, which is the thing the policy exists
		// to prevent. The refusal travels as UploadRefusedException so every
		// write path answers it the same way.
		$this->uploadPolicy->check(fileName: $fileName, contents: $fileContent);

		try {
			$filinqFolder = $this->getFilinqFolder();
			$targetName = $this->resolveUniqueFileName(folder: $filinqFolder, fileName: $fileName);
			$file = $filinqFolder->newFile($targetName, $fileContent);

			$this->logger->info(
				'File uploaded to DocuDesk folder',
				['fileName' => $targetName, 'fileId' => $file->getId()]
			);

			return array_merge(
				[
					'fileId' => $file->getId(),
					'filePath' => $file->getPath(),
					'fileName' => $targetName,
					'fileSize' => $file->getSize(),
				],
				$this->validateStored(file: $file)
			);
		} catch (ValidationBlockedException $e) {
			throw $e;
		} catch (Exception $e) {
			$this->logger->error('Failed to upload file: ' . $e->getMessage(), ['exception' => $e]);
			throw new Exception('Failed to upload file: ' . $e->getMessage(), $e->getCode(), $e);
		}//end try

	}//end uploadFile()
	/**
	 * Run the validation checks on a stored file and refuse it on a blocking finding.
	 *
	 * @param \OCP\Files\File $file The file just stored.
	 *
	 * @return array<string, mixed> The verdict and findings, empty when no validator is wired.
	 *
	 * @throws ValidationBlockedException When a finding is blocking; the file is deleted first.
	 *
	 * @spec openspec/specs/document-validation-checks/spec.md
	 */
	private function validateStored(\OCP\Files\File $file): array {
		if ($this->validation === null) {
			return [];
		}

		$result = $this->validation->validate(file: $file);
		if ($result['validationStatus'] !== DocumentValidationService::STATUS_FAILED) {
			return $result;
		}

		// The file never enters the pipeline: remove the stored bytes before refusing.
		$file->delete();
		$this->logger->info('Upload refused by a blocking validation check', ['fileName' => $file->getName()]);
		throw new ValidationBlockedException(
			message: 'The document failed a blocking validation check.',
			findings: $result['validationFindings']
		);
	}//end validateStored()
}//end class
