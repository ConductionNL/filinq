<?php

/**
 * Contract of ScopeRedactionService
 *
 * The public surface of the ScopeRedactionService service, so callers in other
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

use OCP\Files\File;

/**
 * Contract of ScopeRedactionService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ScopeRedactionServiceInterface {
	/**
	 * The document's decisions, its page count and whether page scopes can be committed.
	 *
	 * @param File $file The document.
	 *
	 * @return array{decisions: list<array<string, mixed>>, pageCount: int, pageScopesAvailable: bool} The state.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.3
	 */
	public function state(File $file): array;

	/**
	 * Store a decision on a document, counting its pages.
	 *
	 * @param File                 $file   The document.
	 * @param array<string, mixed> $input  The decision as entered.
	 * @param string               $userId Who decided.
	 *
	 * @return array<string, mixed> The stored decision.
	 *
	 * @throws \OCA\Filinq\Service\Review\ScopeDecisionRefusedException When the decision does not fit; nothing is stored.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.1
	 */
	public function decide(File $file, array $input, string $userId): array;

	/**
	 * Commit a decision on a document, counting its pages.
	 *
	 * @param File                 $file   The document.
	 * @param array<string, mixed> $input  The decision.
	 * @param string               $userId Who commits.
	 *
	 * @return array{scope: string, withheld: bool, outputFileId: int|null, burnedPages: list<int>} The outcome.
	 *
	 * @throws \OCA\Filinq\Service\Review\ScopeDecisionRefusedException When the decision does not fit or the seam is absent; nothing is written.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function commitOn(File $file, array $input, string $userId): array;
}//end interface
