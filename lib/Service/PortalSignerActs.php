<?php

/**
 * Portal Signer Acts
 *
 * The acts of an invited signer who arrives from the portal, run across organisations.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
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

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\PortalSignerActsInterface;
use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;

/**
 * Runs the sign, decline, accept and view acts of a portal signer as the system.
 *
 * A portal signer has no Nextcloud user and no organisation, so under the
 * organisation filter the signing request and the signer's own record read as
 * missing and every act failed (seen live: "not found in any magic table").
 * The portal signing receiver calls this only after it verified the portaliq
 * assertion, re-checked audience and trust, and bound the asserted email to an
 * invited signerRecord on the exact request; SigningService then checks the
 * actor against that record again. The reason is a literal, so no request
 * value steers the cross-organisation run. See docs/authorization-decisions.md.
 *
 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
 */
class PortalSignerActs implements PortalSignerActsInterface {
	/**
	 * Why these acts may see every organisation; logged with each run.
	 */
	private const REASON = 'portal signing: the assertion-verified invited signer acts on their own signing request';

	/**
	 * Constructor.
	 *
	 * @param SigningServiceInterface       $signing The signing service that performs and checks each act.
	 * @param DocumentObjectServiceResolver $objects Runs an operation across organisations, through the logged seam.
	 */
	public function __construct(
		private readonly SigningServiceInterface $signing,
		private readonly DocumentObjectServiceResolver $objects,
	) {
	}//end __construct()

	/**
	 * Sign as the invited signer.
	 *
	 * @param array<string, mixed>      $signerRecord  The invited signer record the receiver bound.
	 * @param array<string, mixed>      $verifiedActor The actor from the verified assertion.
	 * @param array<string, mixed>|null $signatureData Consent and the optional drawn signature.
	 * @param array<string, mixed>|null $fields        The typed field values.
	 *
	 * @return array<string, mixed> The signer after the act.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function sign(array $signerRecord, array $verifiedActor, ?array $signatureData, ?array $fields): array {
		return $this->asSystem(
			act: fn (): array => $this->signing->sign(
				requestId: self::requestIdOf(signerRecord: $signerRecord),
				signerId: self::signerIdOf(signerRecord: $signerRecord),
				verifiedActor: $verifiedActor,
				signatureData: $signatureData,
				fields: $fields
			)
		);
	}//end sign()

	/**
	 * Decline as the invited signer.
	 *
	 * @param array<string, mixed> $signerRecord  The invited signer record the receiver bound.
	 * @param string               $reason        The signer's reason.
	 * @param array<string, mixed> $verifiedActor The actor from the verified assertion.
	 *
	 * @return array<string, mixed> The signer after the act.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function decline(array $signerRecord, string $reason, array $verifiedActor): array {
		return $this->asSystem(
			act: fn (): array => $this->signing->decline(
				requestId: self::requestIdOf(signerRecord: $signerRecord),
				signerId: self::signerIdOf(signerRecord: $signerRecord),
				reason: $reason,
				verifiedActor: $verifiedActor
			)
		);
	}//end decline()

	/**
	 * Accept as the invited accept-only recipient.
	 *
	 * @param array<string, mixed> $signerRecord  The invited recipient record the receiver bound.
	 * @param array<string, mixed> $verifiedActor The actor from the verified assertion.
	 *
	 * @return array<string, mixed> The recipient after the act.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function accept(array $signerRecord, array $verifiedActor): array {
		return $this->asSystem(
			act: fn (): array => $this->signing->accept(
				requestId: self::requestIdOf(signerRecord: $signerRecord),
				signerId: self::signerIdOf(signerRecord: $signerRecord),
				verifiedActor: $verifiedActor
			)
		);
	}//end accept()

	/**
	 * Read the signing request the invited signer was bound to.
	 *
	 * @param array<string, mixed> $signerRecord The invited signer record the receiver bound.
	 *
	 * @return array<string, mixed>|null The request, or null.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function requestOf(array $signerRecord): ?array {
		return $this->asSystem(act: fn (): ?array => $this->signing->getRequest(requestId: self::requestIdOf(signerRecord: $signerRecord)));
	}//end requestOf()

	/**
	 * The signing request id a signer record belongs to.
	 *
	 * @param array<string, mixed> $signerRecord The signer record.
	 *
	 * @return string The request id.
	 */
	private static function requestIdOf(array $signerRecord): string {
		return (string) ($signerRecord['signingRequestId'] ?? '');
	}//end requestIdOf()

	/**
	 * The id of a signer record, from `id` or else `uuid`.
	 *
	 * @param array<string, mixed> $signerRecord The signer record.
	 *
	 * @return string The record id.
	 */
	private static function signerIdOf(array $signerRecord): string {
		return (string) ($signerRecord['id'] ?? $signerRecord['uuid'] ?? '');
	}//end signerIdOf()

	/**
	 * Run one act across organisations with the literal reason.
	 *
	 * @param callable $act The signing service call.
	 *
	 * @return mixed What the act returns.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	private function asSystem(callable $act): mixed {
		return $this->objects->acrossOrganisations(reason: self::REASON, operation: $act);
	}//end asSystem()
}//end class
