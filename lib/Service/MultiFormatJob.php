<?php

/**
 * Multi Format Job
 *
 * One request to generate a document in several formats.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

/**
 * The template (with its id), the data references, the validated formats and
 * the request options of one multi-format generation.
 *
 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.4
 */
final class MultiFormatJob {

	/**
	 * @param array<string, mixed> $template The template, with its id.
	 * @param array                $dataRefs The data references.
	 * @param string[]             $formats  The formats, validated and deduplicated.
	 * @param array<string, mixed> $options  The request options (userId, caseId, ...).
	 * @param string|null          $requestedTemplateId The template id as the caller asked for it (id or slug);
	 *                                                  null falls back to the template's own id.
	 */
	public function __construct(
		public readonly array $template,
		public readonly array $dataRefs,
		public readonly array $formats,
		public readonly array $options,
		public readonly ?string $requestedTemplateId=null,
	) {
	}//end __construct()

	/**
	 * The template id as the caller asked for it, for the render and the target folder.
	 *
	 * @return string The requested id, or the template's own id.
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.4
	 */
	public function templateId(): string {
		return ($this->requestedTemplateId ?? (string) ($this->template['id'] ?? ''));
	}//end templateId()

	/**
	 * Whose Files the outputs go in.
	 *
	 * @return string The user id.
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.4
	 */
	public function userId(): string {
		return (string) $this->options['userId'];
	}//end userId()
}//end class
