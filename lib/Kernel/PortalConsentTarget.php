<?php

/**
 * PortalConsentTarget
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Kernel
 * @package   OCA\Filinq\Kernel
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Kernel;

/**
 * The consent a verified data subject answers: the subject's `contactId` claim and the consent id.
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */
final class PortalConsentTarget {
	/**
	 * Constructor.
	 *
	 * @param string $contactId The verified `contactId` claim.
	 * @param string $consentId The consent the subject answers.
	 */
	public function __construct(
		public readonly string $contactId,
		public readonly string $consentId,
	) {
	}//end __construct()
}//end class
