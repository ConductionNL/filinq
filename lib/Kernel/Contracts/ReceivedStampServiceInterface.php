<?php

/**
 * Contract of ReceivedStampService
 *
 * The public surface of the ReceivedStampService service, so callers in other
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

/**
 * Contract of ReceivedStampService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ReceivedStampServiceInterface {
	/**
	 * Write a stamped copy beside the arrived file and answer its file id.
	 *
	 * Only a PDF is stamped. The arrived file is read, never written. Null
	 * when the file is gone, is not a PDF or cannot be stamped; the arrival
	 * is never failed for it.
	 *
	 * @param int    $fileId The arrived file's id.
	 * @param string $date   The received date as the stamp shows it.
	 * @param string $number The registration number, or ''.
	 *
	 * @return int|null The stamped copy's file id.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp/specs/intake-acknowledgement/spec.md#requirement-a-received-stamp-goes-on-a-copy-never-on-what-arrived-req-ias-003
	 */
	public function stampFile(int $fileId, string $date, string $number = ''): int|null;
}//end interface
