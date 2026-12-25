<?php

/**
 * Contract of ReceiptCaptureService
 *
 * The public surface of the ReceiptCaptureService service, so callers in other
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

use OCA\Filinq\Exception\ReceiptCaptureRefusedException;

/**
 * Contract of ReceiptCaptureService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ReceiptCaptureServiceInterface {
	/**
	 * Store a captured receipt in the user's Files and extract it.
	 *
	 * @param string               $userId   The signed-in user, whose Files hold the receipt.
	 * @param string               $fileName The name the photo arrived under.
	 * @param string               $contents The bytes.
	 * @param array<string, mixed> $request  `docType`, `sourceApp` and `callbackEvent` for the extraction.
	 *
	 * @return array<string, mixed> The stored `financialExtraction`, with `capturedFileId`.
	 *
	 * @throws ReceiptCaptureRefusedException (413) When the photo is above 20 MB, (415) when its type or format is not taken,
	 *                                        including every refusal of the upload policy.
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/tasks.md#task-2.1
	 */
	public function capture(string $userId, string $fileName, string $contents, array $request): array;
}//end interface
