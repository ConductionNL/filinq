<?php

/**
 * Contract of PdfUaVerdictTagger
 *
 * The public surface of the PdfUaVerdictTagger service, so callers in other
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

use InvalidArgumentException;

/**
 * Contract of PdfUaVerdictTagger.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PdfUaVerdictTaggerInterface {
	/**
	 * The verdict tag for a report, or NOT_CHECKED without one.
	 *
	 * @param array<string, mixed>|null $report The stored PDF/UA report.
	 *
	 * @return string One of TAGS.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
	 */
	public function verdictOf(?array $report): string;

	/**
	 * Tag a file with one verdict, removing the other two.
	 *
	 * @param int    $fileId  The file id.
	 * @param string $verdict One of TAGS.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException For a verdict that is not one of TAGS.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
	 */
	public function tag(int $fileId, string $verdict): void;
}//end interface
