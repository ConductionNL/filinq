<?php

/**
 * Contract of AccessibleRegenerationService
 *
 * The public surface of the AccessibleRegenerationService service, so callers in other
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

use OCA\Filinq\Exception\AccessibleRegenerationRefused;
use OCA\Filinq\Exception\VeraPdfException;
use OCP\Files\File;
use RuntimeException;

/**
 * Contract of AccessibleRegenerationService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface AccessibleRegenerationServiceInterface {
	/**
	 * The generation a PDF came from: template, version and data, or null
	 * when Filinq did not generate it.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array{templateId: string, templateVersion: int|null, dataRefs: array<int, mixed>}|null The provenance.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-document-filinq-generated-can-be-regenerated-as-pdfua-an-imported-one-cannot-req-ddpum-008
	 */
	public function provenanceOf(int $fileId): ?array;

	/**
	 * Regenerate a generated PDF as PDF/UA and keep the copy only when it passes.
	 *
	 * @param File   $file   The PDF.
	 * @param string $userId Who asked, recorded on the generation.
	 *
	 * @return array{replaced: bool, report: array<string, mixed>} Whether a new version was stored, and the copy's verdict.
	 *
	 * @throws AccessibleRegenerationRefused When Filinq did not generate the PDF.
	 * @throws VeraPdfException When veraPDF gives no verdict on the copy; nothing is changed then.
	 * @throws RuntimeException When the copy cannot be rendered or stored.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-document-filinq-generated-can-be-regenerated-as-pdfua-an-imported-one-cannot-req-ddpum-008
	 */
	public function regenerate(File $file, string $userId): array;
}//end interface
