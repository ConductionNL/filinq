<?php

/**
 * Signing Delegation Input
 *
 * The checks a new signing delegation must pass before it is stored.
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
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use InvalidArgumentException;

/**
 * Two different parties, a real period in order, and at least one
 * `<app>/<schema>` document type.
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
 */
final class SigningDelegationInput {

	/**
	 * Refuse a delegation that does not name two different parties.
	 *
	 * @param string $delegator The signer giving the authority, trimmed
	 * @param string $delegate  The colleague receiving it, trimmed
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a party is missing or both are the same.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function assertParties(string $delegator, string $delegate): void {
		if ($delegator === '' || $delegate === '') {
			throw new InvalidArgumentException('A delegation names the signer and the colleague');
		}

		if ($delegator === $delegate) {
			throw new InvalidArgumentException('A signer cannot delegate to themselves');
		}

	}//end assertParties()

	/**
	 * Refuse a delegation period that is not two real dates in order.
	 *
	 * @param string $from  First day, Y-m-d
	 * @param string $until Last day, Y-m-d
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a date is missing or wrong, or the period ends before it starts.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function assertPeriod(string $from, string $until): void {
		if ($this->isDate(value: $from) === false || $this->isDate(value: $until) === false) {
			throw new InvalidArgumentException('A delegation needs a start and an end date (YYYY-MM-DD)');
		}

		if ($until < $from) {
			throw new InvalidArgumentException('A delegation cannot end before it starts');
		}

	}//end assertPeriod()

	/**
	 * The delegated document types, trimmed, each an `<app>/<schema>` reference.
	 *
	 * @param array<int, mixed> $types The types as given
	 *
	 * @return list<string> The trimmed types, in the given order.
	 *
	 * @throws InvalidArgumentException When a type is not a reference, or none is given.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	public function cleanTypes(array $types): array {
		$cleanTypes = [];
		foreach ($types as $type) {
			$type = trim((string) $type);
			if (preg_match('#^[a-z0-9_-]+/[A-Za-z0-9_-]+$#', $type) !== 1) {
				throw new InvalidArgumentException('A delegated document type is an <app>/<schema> reference');
			}

			$cleanTypes[] = $type;
		}

		if ($cleanTypes === []) {
			throw new InvalidArgumentException('A delegation names at least one document type');
		}

		return $cleanTypes;

	}//end cleanTypes()

	/**
	 * Whether a value is a real Y-m-d date.
	 *
	 * @param string $value The value
	 *
	 * @return bool
	 */
	private function isDate(string $value): bool {
		$date = date_create_immutable_from_format('!Y-m-d', $value);

		return $date !== false && $date->format('Y-m-d') === $value;

	}//end isDate()
}//end class
