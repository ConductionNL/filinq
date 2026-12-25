<?php

/**
 * Contract of IntegrityScanService
 *
 * The public surface of the IntegrityScanService service, so callers in other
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
 * Contract of IntegrityScanService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface IntegrityScanServiceInterface {
	/**
	 * The three kinds of finding.
	 */
	public const KINDS = ['missing', 'changed', 'orphaned'];

	/**
	 * Scan every dossier, final document and anonymisation link, and store the run.
	 *
	 * @param string $trigger What started it: nightly, command or admin.
	 *
	 * @return array<string, mixed> The stored run: times, `checked`, a count per kind and `findings`.
	 *
	 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-1-the-scan-service-finds-the-three-kinds
	 */
	public function run(string $trigger): array;

	/**
	 * The most recent stored run, by its start time.
	 *
	 * Only reads: nothing is scanned or written.
	 *
	 * @return array<string, mixed>|null The run, or null when no run was stored yet.
	 *
	 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-3-the-admin-section-reads-and-starts-a-scan
	 */
	public function last(): ?array;
}//end interface
