<?php

/**
 * PortalSigningScope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether a verified portal assertion may act on the signing receiver: its
 * audience is a signing audience (`signer`, or `client` for a client portal's
 * contact) and its trust is at least `substantial` on the ordered trust scale.
 *
 * @category  Portal
 * @package   OCA\Filinq\Portal
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Portal;

/**
 * The audience and trust check of the portal signing receiver.
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 * @spec openspec/changes/client-audience-signing/specs/portal-signing-actions/spec.md
 */
final class PortalSigningScope {
	/**
	 * The minimum trust level of a signing act, equal to the portal
	 * contribution's `SIGNING_MIN_TRUST`.
	 */
	public const MIN_TRUST = 'substantial';

	/**
	 * The ordered trust scale, lowest first.
	 *
	 * @var list<string>
	 */
	private const TRUST_ORDER = ['low', 'substantial', 'high'];

	/**
	 * The audiences the receiver serves, both scoped by the `signerEmail` claim.
	 *
	 * @var list<string>
	 */
	private const SIGNING_AUDIENCES = ['signer', 'client'];

	/**
	 * Whether the verified claims are for a signing audience at the minimum trust level.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return boolean True when both the audience and the trust level pass.
	 *
	 * @spec openspec/changes/client-audience-signing/specs/portal-signing-actions/spec.md
	 */
	public function allows(array $claims): bool {
		if (in_array((string)($claims['audience'] ?? ''), self::SIGNING_AUDIENCES, true) === false) {
			return false;
		}

		return $this->trustAtLeast(trust: (string)($claims['trust'] ?? ''), minimum: self::MIN_TRUST);

	}//end allows()

	/**
	 * Compare a trust level against a minimum on the ordered trust scale.
	 *
	 * @param string $trust   The candidate trust level.
	 * @param string $minimum The minimum required trust level.
	 *
	 * @return boolean True when the candidate is at or above the minimum.
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	public function trustAtLeast(string $trust, string $minimum): bool {
		$trustIndex   = array_search($trust, self::TRUST_ORDER, true);
		$minimumIndex = array_search($minimum, self::TRUST_ORDER, true);

		if ($trustIndex === false || $minimumIndex === false) {
			return false;
		}

		return $trustIndex >= $minimumIndex;

	}//end trustAtLeast()
}//end class
