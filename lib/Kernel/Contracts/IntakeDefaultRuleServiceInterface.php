<?php

/**
 * Contract of IntakeDefaultRuleService
 *
 * The public surface of the IntakeDefaultRuleService service, so callers in other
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
 * Contract of IntakeDefaultRuleService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface IntakeDefaultRuleServiceInterface {
	/**
	 * One rule by its uuid, as match() reads the rule set.
	 *
	 * The registry lookup reads the rule an intake document was stamped with,
	 * so the purpose it declares for a BRP lookup is the one the organisation
	 * wrote down for that channel and sender.
	 *
	 * @param string $uuid The rule's uuid, as `defaultRule` names it on a document.
	 *
	 * @return array<string, mixed>|null The rule, or null when none has that uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-the-brp-is-asked-only-under-a-declared-purpose-req-ibr-002
	 */
	public function findRule(string $uuid): ?array;
}//end interface
