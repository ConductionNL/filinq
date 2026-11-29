<?php

/**
 * Portal Signer Acts
 *
 * The acts of an invited signer who arrives from the portal, run across organisations.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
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

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Service\DocumentObjectServiceResolver;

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
class PortalSignerActs {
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
	 * @param string                    $requestId     The signing request id.
	 * @param string                    $signerId      The invited signer record id.
	 * @param array<string, mixed>      $verifiedActor The actor from the verified assertion.
	 * @param array<string, mixed>|null $signatureData Consent and the optional drawn signature.
	 * @param array<string, mixed>|null $fields        The typed field values.
	 *
	 * @return array<string, mixed> The signer after the act.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function sign(string $requestId, string $signerId, array $verifiedActor, ?array $signatureData, ?array $fields): array {
		return $this->asSystem(
			act: fn (): array => $this->signing->sign(
				requestId: $requestId,
				signerId: $signerId,
				verifiedActor: $verifiedActor,
				signatureData: $signatureData,
				fields: $fields
			)
		);
	}//end sign()

	/**
	 * Decline as the invited signer.
	 *
	 * @param string               $requestId     The signing request id.
	 * @param string               $signerId      The invited signer record id.
	 * @param string               $reason        The signer's reason.
	 * @param array<string, mixed> $verifiedActor The actor from the verified assertion.
	 *
	 * @return array<string, mixed> The signer after the act.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function decline(string $requestId, string $signerId, string $reason, array $verifiedActor): array {
		return $this->asSystem(
			act: fn (): array => $this->signing->decline(
				requestId: $requestId,
				signerId: $signerId,
				reason: $reason,
				verifiedActor: $verifiedActor
			)
		);
	}//end decline()

	/**
	 * Accept as the invited accept-only recipient.
	 *
	 * @param string               $requestId     The signing request id.
	 * @param string               $signerId      The invited recipient record id.
	 * @param array<string, mixed> $verifiedActor The actor from the verified assertion.
	 *
	 * @return array<string, mixed> The recipient after the act.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function accept(string $requestId, string $signerId, array $verifiedActor): array {
		return $this->asSystem(
			act: fn (): array => $this->signing->accept(requestId: $requestId, signerId: $signerId, verifiedActor: $verifiedActor)
		);
	}//end accept()

	/**
	 * Read the signing request the invited signer was bound to.
	 *
	 * @param string $requestId The signing request id.
	 *
	 * @return array<string, mixed>|null The request, or null.
	 *
	 * @spec openspec/changes/portal-signing-actions/specs/portal-signing-actions/spec.md
	 */
	public function getRequest(string $requestId): ?array {
		return $this->asSystem(act: fn (): ?array => $this->signing->getRequest(requestId: $requestId));
	}//end getRequest()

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
