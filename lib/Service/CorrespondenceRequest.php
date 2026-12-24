<?php

/**
 * Correspondence Request
 *
 * The template and request options one correspondence generation runs with.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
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

namespace OCA\Filinq\Service;

/**
 * The template ID and the options shared by every letter of one generation request.
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
 */
class CorrespondenceRequest {

	/**
	 * @param string               $templateId The UUID of the template
	 * @param array<string, mixed> $options    Generation options: format, register, schema, huisstijlId,
	 *                                         caseReference, recipientType, userId
	 */
	public function __construct(
		public readonly string $templateId,
		public readonly array $options,
	) {
	}//end __construct()

	/**
	 * The data reference that points one recipient's object in the request's register and schema.
	 *
	 * @param string $recipientId The recipient UUID
	 *
	 * @return array<int, array{register: mixed, schema: mixed, id: string}> The data references
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function recipientRefs(string $recipientId): array {
		return [
			[
				'register' => ($this->options['register'] ?? ''),
				'schema' => ($this->options['schema'] ?? ''),
				'id' => $recipientId,
			],
		];
	}//end recipientRefs()

	/**
	 * A recipient's batch result after a successful generation.
	 *
	 * @param string               $recipientId The recipient UUID
	 * @param array<string, mixed> $result      The generation result (content, warnings)
	 *
	 * @return array<string, mixed> The batch result
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function batchSuccess(string $recipientId, array $result): array {
		return [
			'recipientId' => $recipientId,
			'status' => 'success',
			'content' => $result['content'],
			'warnings' => $result['warnings'],
		];
	}//end batchSuccess()

	/**
	 * A recipient's batch result after a failed generation.
	 *
	 * @param string $recipientId The recipient UUID
	 * @param string $message     The failure message
	 *
	 * @return array<string, mixed> The batch result
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function batchError(string $recipientId, string $message): array {
		return [
			'recipientId' => $recipientId,
			'status' => 'error',
			'error' => $message,
		];
	}//end batchError()

	/**
	 * The log outcome for a recipient whose generation failed.
	 *
	 * @param array<int, mixed> $dataRefs The recipient's data references
	 * @param string            $message  The failure message
	 *
	 * @return array<string, mixed> The outcome to log
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function failedOutcome(array $dataRefs, string $message): array {
		return [
			'templateName' => '',
			'dataRefs'     => $dataRefs,
			'status'       => 'failed',
			'errorMessage' => $message,
		];
	}//end failedOutcome()
}//end class
