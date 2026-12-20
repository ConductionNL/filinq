<?php

/**
 * Filinq RecipientSplit
 *
 * A signing request's signers and its accept-only recipients, apart: an
 * accepter is never listed as a signer (signing-accept-only-recipient D3).
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

/**
 * The signers and the accept-only recipients of one request.
 *
 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
 */
final class RecipientSplit {

	/**
	 * The accept-only recipients' ids.
	 *
	 * @var list<string>
	 */
	private readonly array $accepted;

	/**
	 * The signer ids that are not accept-only recipients.
	 *
	 * @var list<mixed>
	 */
	private readonly array $signers;

	/**
	 * Split a request.
	 *
	 * @param array<string, mixed> $request A request carrying `signerIds` and, when known, `accepterIds`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	public function __construct(array $request) {
		$accepted = array_values(array_map('strval', (array) ($request['accepterIds'] ?? [])));
		$signers  = [];
		foreach ((array) ($request['signerIds'] ?? []) as $id) {
			if (in_array((string) $id, $accepted, true) === false) {
				$signers[] = $id;
			}
		}

		$this->accepted = $accepted;
		$this->signers  = $signers;

	}//end __construct()

	/**
	 * The signers, without the accept-only recipients.
	 *
	 * @return list<mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	public function signers(): array {
		return $this->signers;

	}//end signers()

	/**
	 * The accept-only recipients.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	public function accepted(): array {
		return $this->accepted;

	}//end accepted()
}//end class
