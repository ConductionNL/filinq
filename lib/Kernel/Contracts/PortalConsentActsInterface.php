<?php
/**
 * Contract of PortalConsentActs
 *
 * The acts of a data subject who answers a publication consent from the
 * portal, so the portal consent receiver depends on this contract instead of
 * the implementation.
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
 * Contract of PortalConsentActs.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */
interface PortalConsentActsInterface {
	/**
	 * Record the data subject's consent on their own consent.
	 *
	 * @param string $contactId The verified `contactId` claim.
	 * @param string $consentId The consent the subject answers.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws \OCA\Filinq\Exception\PortalConsentRefused With the HTTP status as its code.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	public function consent(string $contactId, string $consentId): array;

	/**
	 * Record the data subject's objection, with its reason, on their own consent.
	 *
	 * @param string $contactId The verified `contactId` claim.
	 * @param string $consentId The consent the subject objects to.
	 * @param string $reason    The reason for the objection.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws \OCA\Filinq\Exception\PortalConsentRefused With the HTTP status as its code.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	public function object(string $contactId, string $consentId, string $reason): array;
}//end interface
