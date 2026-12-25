<?php

/**
 * Contract of DocumentDraftService
 *
 * The public surface of the DocumentDraftService service, so callers in other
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
 * Contract of DocumentDraftService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DocumentDraftServiceInterface {
	/**
	 * The register and schema of a draft.
	 */
	public const REGISTER = 'filinq';
	public const SCHEMA   = 'documentDraft';

	/**
	 * Render a generation and save it as a draft in stage `editing`.
	 *
	 * @param string $templateId The template.
	 * @param array  $dataRefs   Data references: [{register, schema, id}, ...].
	 * @param array  $options    Generation options: format, adHocData, listRefs, huisstijlId, output,
	 *                           filename, wizardContext ({wizardId, answers, step}).
	 * @param string $origin     Where the generation started: correspondence, document or wizard.
	 *
	 * @return array{id: string, stage: string, html: string, warnings: array<int, string>, expiresAt: string}
	 *
	 * @throws Exception 400 for an unknown origin, 409 for a template with a plain-language version,
	 *                   503 without OpenRegister.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.1
	 */
	public function create(string $templateId, array $dataRefs, array $options, string $origin): array;

	/**
	 * Produce, file and log a draft's edited text, then close the draft.
	 *
	 * @param string $draftId The draft.
	 * @param string $userId  The session user, who must own the draft.
	 *
	 * @return array<string, mixed> The generation result, plus `draftId` and `recordId`.
	 *
	 * @throws Exception 404 when the draft is not the user's, 409 when it is not being edited,
	 *                   422 when a wizard draft's answers do not pass, 503 without OpenRegister.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.3
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.4
	 */
	public function finish(string $draftId, string $userId): array;
}//end interface
