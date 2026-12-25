<?php

/**
 * Contract of CorrespondenceSendService
 *
 * The public surface of the CorrespondenceSendService service, so callers in other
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

use OCA\Filinq\Exception\CorrespondenceSendRefused;

/**
 * Contract of CorrespondenceSendService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CorrespondenceSendServiceInterface {
	/**
	 * Where and under which subject a letter would go, without composing or sending it.
	 *
	 * The same refusals as {@see send()}, so the confirm dialog shows them
	 * before the officer confirms.
	 *
	 * @param string $templateId The template the letter is composed from.
	 * @param array $dataRefs The data references, the first being the recipient.
	 *
	 * @return array{to: string, subject: string}
	 *
	 * @throws CorrespondenceSendRefused 400, 404 or 422.
	 *
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/tasks.md#task-3
	 */
	public function preview(string $templateId, array $dataRefs): array;

	/**
	 * Compose the letter as an email and send it to the recipient's address.
	 *
	 * @param string $templateId The template the letter is composed from.
	 * @param array $dataRefs The data references, the first being the recipient.
	 * @param array $options userId, huisstijlId, caseReference, recipientType, attachPdf.
	 *
	 * @return array{status: string, to: string, subject: string, sentAt: string|null, warnings: array, registerEntry: array}
	 *
	 * @throws CorrespondenceSendRefused 400, 404 or 422, before anything is composed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/specs/letter-correspondence-generation/spec.md#requirement-a-composed-letter-can-be-sent-by-email-req-lcs-01
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/tasks.md#task-4
	 *
	 * The send never reaches OpenRegister's email leaf: the leaf links Mail-app
	 * messages by account and message id, which a message sent through IMailer
	 * does not have, so a send with or without the leaf installed is the same send.
	 */
	public function send(string $templateId, array $dataRefs, array $options = []): array;
}//end interface
