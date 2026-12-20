<?php

/**
 * Contract of TemplateImportService
 *
 * The public surface of the TemplateImportService service, so callers in other
 * components depend on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Filinq\Kernel\Contracts
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Kernel\Contracts;

use Exception;

/**
 * Contract of TemplateImportService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TemplateImportServiceInterface {
	/**
	 * Start an import from an uploaded ZIP or a folder in the user's Files.
	 *
	 * @param array<string, mixed> $fields  namespace (required), boundRegister, boundSchema, path.
	 * @param string|null          $archive The ZIP bytes, or null to read `path`.
	 * @param string               $userId  The user who starts it.
	 *
	 * @return array<string, mixed> The queued import job.
	 *
	 * @throws Exception With code 400 when the namespace, archive or folder is missing or unreadable.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-bulk-import-migrates-existing-template-estates-req-ddota-005
	 */
	public function start(array $fields, ?string $archive, string $userId): array;

	/**
	 * One import job.
	 *
	 * @param string $jobId The job's id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Exception With code 404 when there is no such job.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-bulk-import-migrates-existing-template-estates-req-ddota-005
	 */
	public function get(string $jobId): array;

	/**
	 * Run a queued import job to its end.
	 *
	 * @param string $jobId The job's id.
	 *
	 * @return array<string, mixed> The finished job.
	 *
	 * @throws Exception With code 404 when there is no such job.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-bulk-import-migrates-existing-template-estates-req-ddota-005
	 */
	public function run(string $jobId): array;
}//end interface
