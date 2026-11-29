<?php
/**
 * Contract of PortalSignerActs
 *
 * The acts of an invited signer who arrives from the portal, so the portal
 * signing receiver depends on this contract instead of the implementation.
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
 * Contract of PortalSignerActs.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
 */
interface PortalSignerActsInterface {
	/**
	 * Sign as the invited signer.
	 *
	 * @param array<string, mixed>      $signerRecord  The invited signer record the receiver bound.
	 * @param array<string, mixed>      $verifiedActor The actor from the verified assertion.
	 * @param array<string, mixed>|null $signatureData Consent and the optional drawn signature.
	 * @param array<string, mixed>|null $fields        The typed field values.
	 *
	 * @return array<string, mixed> The signer after the act.
	 */
	public function sign(array $signerRecord, array $verifiedActor, ?array $signatureData, ?array $fields): array;

	/**
	 * Decline as the invited signer.
	 *
	 * @param array<string, mixed> $signerRecord  The invited signer record the receiver bound.
	 * @param string               $reason        The signer's reason.
	 * @param array<string, mixed> $verifiedActor The actor from the verified assertion.
	 *
	 * @return array<string, mixed> The signer after the act.
	 */
	public function decline(array $signerRecord, string $reason, array $verifiedActor): array;

	/**
	 * Accept as the invited accept-only recipient.
	 *
	 * @param array<string, mixed> $signerRecord  The invited recipient record the receiver bound.
	 * @param array<string, mixed> $verifiedActor The actor from the verified assertion.
	 *
	 * @return array<string, mixed> The recipient after the act.
	 */
	public function accept(array $signerRecord, array $verifiedActor): array;

	/**
	 * Read the signing request the invited signer was bound to.
	 *
	 * @param array<string, mixed> $signerRecord The invited signer record the receiver bound.
	 *
	 * @return array<string, mixed>|null The request, or null.
	 */
	public function requestOf(array $signerRecord): ?array;
}//end interface
