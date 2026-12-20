<?php

/**
 * Contract of PdfConversionService
 *
 * The public surface of the PdfConversionService service, so callers in other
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

use OCA\Filinq\Exception\ConversionFailedException;
use OCP\Files\File;

/**
 * Contract of PdfConversionService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PdfConversionServiceInterface {
	/**
	 * Convert the source file to PDF via the backend cascade.
	 *
	 * @param File $source Source file (any supported input format).
	 * @param array<string, mixed> $opts Per-call options: `accessible` (tagged PDF/UA
	 *                                   through LibreOffice only), `pdfa` (keep PDF/A with it).
	 *
	 * @return File The newly written PDF file node.
	 *
	 * @throws ConversionFailedException When no backend in the cascade succeeded.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-conversion-routes-through-the-nextcloud-conversion-broker
	 * @spec openspec/changes/archive/2026-09-29-pdfua-accessible-output/tasks.md#task-1.1
	 */
	public function convertToPdf(File $source, array $opts = []): File;
}//end interface
