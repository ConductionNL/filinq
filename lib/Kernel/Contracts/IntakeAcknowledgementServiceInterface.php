<?php

/**
 * Contract of IntakeAcknowledgementService
 *
 * The public surface of the IntakeAcknowledgementService service, so callers in other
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
 * Contract of IntakeAcknowledgementService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface IntakeAcknowledgementServiceInterface {
	/**
	 * Acknowledge one saved intake document under its rule.
	 *
	 * @param array<string, mixed> $document The saved intake document, with its uuid.
	 * @param array<string, mixed> $rule     The intake default rule that matched it.
	 * @param array<string, mixed>|null $inbound The inbound registration naming the document, with its `uuid`,
	 *                                           `unit` and `registrationNumber`; null when there is none.
	 *
	 * @return array<string, mixed>|null The acknowledgement outcome (status, address, at, reason, and letter and
	 *                                   registration when there are), or null when the rule asks for none or the
	 *                                   document is no longer waiting.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp/specs/intake-acknowledgement/spec.md#requirement-a-matching-rule-acknowledges-receipt-to-the-sender-req-ias-001
	 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp/specs/intake-acknowledgement/spec.md#requirement-a-sender-who-refused-contact-is-not-written-to-req-ias-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AcknowledgementLetterText is a stateless helper.
	 */
	public function acknowledge(array $document, array $rule, array|null $inbound = null): array|null;
}//end interface
