<?php

/**
 * The rules of a signature given on behalf of another signer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Service\Support\SigningGuards;
use RuntimeException;

/**
 * The rules of a signature given on behalf of another signer.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SigningDelegation {

	/**
	 * Constructor.
	 *
	 * @param SigningGuards $guards The delegation check and the mandate service.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SigningGuards $guards,
	) {

	}//end __construct()


	/**
	 * The user whose signing authority a signature exercises.
	 *
	 * Without a delegator that is the acting user. With one, delegated signing
	 * must be available and a delegation from the delegator to the acting user
	 * must cover today, or the signature is refused (REQ-SCR-003).
	 *
	 * @param string|null $onBehalfOf  The signer a delegate signs for, or null
	 * @param string      $actorUserId The acting user
	 *
	 * @return string The signer's user ID
	 *
	 * @throws RuntimeException When no delegation covers it
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function signerUserId(?string $onBehalfOf, string $actorUserId): string {
		if ($onBehalfOf === null) {
			return $actorUserId;
		}

		if ($this->guards->delegations === null) {
			throw new RuntimeException('Signing refused: delegated signing is not available');
		}

		$this->guards->delegations->assertMayActFor(delegator: $onBehalfOf, delegate: $actorUserId, typeReference: null);

		return $onBehalfOf;
	}//end signerUserId()

	/**
	 * Refuse a delegated signature whose delegation does not cover the request's document type.
	 *
	 * @param array{onBehalfOf: string|null, actorUserId: string} $acting  The signer a delegate signs for (or null) and the acting user
	 * @param array<string, mixed>                                $request The signing request
	 *
	 * @return void
	 *
	 * @throws RuntimeException When no delegation covers the document type
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function assertCoversType(array $acting, array $request): void {
		if ($acting['onBehalfOf'] === null || $this->guards->delegations === null) {
			return;
		}

		$typeReference = (string) $this->guards->mandateService?->typeReference(request: $request);
		$this->guards->delegations->assertMayActFor(delegator: $acting['onBehalfOf'], delegate: $acting['actorUserId'], typeReference: $typeReference);
	}//end assertCoversType()

	/**
	 * Record both names on a delegated signature: `signedBy` is the delegate, `signedOnBehalfOf` the signer.
	 *
	 * @param array<string, mixed>                                $signer The signer record
	 * @param array{onBehalfOf: string|null, actorUserId: string} $acting The signer a delegate signs for (or null) and the acting user (the delegate)
	 *
	 * @return array<string, mixed> The signer record, stamped when delegated
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function stamp(array $signer, array $acting): array {
		if ($acting['onBehalfOf'] !== null) {
			$signer['signedBy']         = $acting['actorUserId'];
			$signer['signedOnBehalfOf'] = $acting['onBehalfOf'];
		}

		return $signer;
	}//end stamp()
}//end class
