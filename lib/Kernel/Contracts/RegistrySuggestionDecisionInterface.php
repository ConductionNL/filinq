<?php

/**
 * Contract of RegistrySuggestionDecision
 *
 * The public surface of the RegistrySuggestionDecision service, so callers in other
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

use OCA\Filinq\Exception\IntakeRefusedException;

/**
 * Contract of RegistrySuggestionDecision.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface RegistrySuggestionDecisionInterface {
	/**
	 * Accept or dismiss the registry suggestion at one position of a document.
	 *
	 * @param string               $uuid     The intake document.
	 * @param int                  $index    The suggestion's position in `registrySuggestion`.
	 * @param string               $decision `accepted` or `dismissed`.
	 * @param array<string, mixed> $fields   Corrections to name, address or KvK number; others are ignored.
	 *
	 * @return array<string, mixed> The saved intake document.
	 *
	 * @throws IntakeRefusedException When the decision, document, suggestion or rights do not allow it.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) The method is a sequence of guard clauses, each
	 * refusing or answering early.
	 * @SuppressWarnings(PHPMD.NPathComplexity) The method is a sequence of guard clauses, each
	 * refusing or answering early.
	 *
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-person-accepts-or-dismisses-a-registry-suggestion-req-ibr-004
	 */
	public function decide(string $uuid, int $index, string $decision, array $fields = []): array;
}//end interface
