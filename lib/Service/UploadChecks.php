<?php

/**
 * Upload Checks
 *
 * The two checks every upload passes: the administered upload policy before
 * the bytes are stored, and the document validation checks after. A blocking
 * validation finding removes the stored file again, so a document that fails
 * one never enters the pipeline.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-validation-checks/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\ValidationBlockedException;
use OCP\Files\File;
use Throwable;

/**
 * Checks an upload before and after it is stored.
 *
 * @spec openspec/specs/document-validation-checks/spec.md
 */
class UploadChecks {
	/**
	 * Hold the policy and the validation checks.
	 *
	 * @param UploadPolicyService       $policy     The administered upload policy.
	 * @param DocumentValidationService $validation The document validation checks.
	 */
	public function __construct(
		private readonly UploadPolicyService $policy,
		private readonly DocumentValidationService $validation,
	) {
	}//end __construct()

	/**
	 * Check the bytes against the upload policy before they are stored.
	 *
	 * @param string $fileName The name the file was uploaded under.
	 * @param string $contents The raw bytes.
	 *
	 * @return void
	 *
	 * @throws \OCA\Filinq\Exception\UploadRefusedException When the policy refuses the file.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function beforeStore(string $fileName, string $contents): void {
		$this->policy->check(fileName: $fileName, contents: $contents);
	}//end beforeStore()

	/**
	 * Validate a stored file; a blocking finding removes it and refuses the upload.
	 *
	 * @param File $file The file just stored.
	 *
	 * @return array<string, mixed> The verdict and findings, for the upload result.
	 *
	 * @throws ValidationBlockedException When a finding is blocking; the file is deleted first.
	 * @throws Throwable                  When the validation itself fails; the file is deleted first.
	 *
	 * @spec openspec/specs/document-validation-checks/spec.md
	 */
	public function afterStore(File $file): array {
		$result = $this->validated(file: $file);
		if (($result['validationStatus'] ?? '') !== DocumentValidationService::STATUS_FAILED) {
			return $result;
		}

		// The file never enters the pipeline: remove the stored bytes before refusing.
		$file->delete();
		throw new ValidationBlockedException(
			message: 'The document failed a blocking validation check.',
			findings: ($result['validationFindings'] ?? [])
		);
	}//end afterStore()

	/**
	 * Run the intake validation; a run that fails removes the stored file before the error travels on.
	 *
	 * @param File $file The file just stored.
	 *
	 * @return array<string, mixed> The verdict and findings at intake.
	 *
	 * @throws Throwable When the validation itself fails; the file is deleted first.
	 *
	 * @spec openspec/specs/document-validation-checks/spec.md
	 */
	private function validated(File $file): array {
		try {
			return $this->atIntake(result: $this->validation->validate(file: $file));
		} catch (Throwable $exception) {
			// Fail closed: a file whose validation did not run never stays in the folder.
			$file->delete();
			throw $exception;
		}
	}//end validated()

	/**
	 * Drop the metadata findings an intake cannot satisfy and re-derive the verdict.
	 *
	 * At intake no record or document type exists yet, so every required field is
	 * missing by definition; the metadata check runs on the record once it exists.
	 *
	 * @param array<string, mixed> $result The verdict and findings of the validation run.
	 *
	 * @return array<string, mixed> The same result without metadata findings.
	 *
	 * @spec openspec/specs/document-validation-checks/spec.md
	 */
	private function atIntake(array $result): array {
		$findings = array_values(
			array_filter(
				(array) ($result['validationFindings'] ?? []),
				static fn (mixed $finding): bool => (is_array($finding) === false
					|| ($finding['checkId'] ?? '') !== DocumentValidationService::CHECK_METADATA_INCOMPLETE)
			)
		);

		if (count($findings) === count((array) ($result['validationFindings'] ?? []))) {
			return $result;
		}

		$result['validationFindings'] = $findings;
		$result['validationStatus']   = $this->validation->aggregate(findings: $findings);
		return $result;
	}//end atIntake()
}//end class
