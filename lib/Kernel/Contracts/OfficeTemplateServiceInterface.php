<?php

/**
 * Contract of OfficeTemplateService
 *
 * The public surface of the OfficeTemplateService service, so callers in other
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
use OCA\Filinq\Exception\OfficeSourceRefusedException;

/**
 * Contract of OfficeTemplateService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface OfficeTemplateServiceInterface {
	/**
	 * Create an office template from an uploaded file.
	 *
	 * @param array<string, mixed> $fields   The template fields (name and namespace required).
	 * @param string               $fileName The uploaded file's name.
	 * @param string               $bytes    The uploaded file's content.
	 *
	 * @return array{template: array<string, mixed>, converted: bool, tagReport: array<string, mixed>}
	 *
	 * @throws OfficeSourceRefusedException When the file or its tags are refused (422).
	 * @throws Exception                    When name or namespace is missing or invalid (400).
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
	 */
	public function create(array $fields, string $fileName, string $bytes): array;

	/**
	 * Give an office template a new source file, as a new version.
	 *
	 * The previous source stays stored and its version keeps pointing at it.
	 * The template's edit lock applies: a template locked by someone else is
	 * refused (409) by the template service, which also snapshots the version.
	 *
	 * @param string      $id        The template's id.
	 * @param string      $fileName  The uploaded file's name.
	 * @param string      $bytes     The uploaded file's content.
	 * @param string|null $changelog What changed, for the version history.
	 *
	 * @return array{template: array<string, mixed>, converted: bool, tagReport: array<string, mixed>}
	 *
	 * @throws OfficeSourceRefusedException When the file or its tags are refused (422).
	 * @throws Exception                    When the template is unknown (404), not an office template (409) or locked (409).
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/template-management/spec.md
	 */
	public function replaceSource(string $id, string $fileName, string $bytes, ?string $changelog=null): array;

	/**
	 * Set which data path each tag of an office template reads, such as an
	 * imported template's `naam_aanvrager` reading `aanvrager.naam`.
	 *
	 * An empty path removes that tag's mapping. Saved as a template change,
	 * so the edit lock and the version history apply.
	 *
	 * @param string               $id       The template's id.
	 * @param array<string, mixed> $fieldMap Tag => data path.
	 *
	 * @return array<string, mixed> The saved template.
	 *
	 * @throws Exception With code 400 for a tag the template does not have or a
	 *                   path that is no field path, 404 for an unknown template,
	 *                   409 for a Twig or locked template.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-bulk-import-migrates-existing-template-estates-req-ddota-005
	 */
	public function setFieldMap(string $id, array $fieldMap): array;
}//end interface
