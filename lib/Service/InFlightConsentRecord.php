<?php

/**
 * InFlightConsentRecord — reads the parts of a publicationConsent record the retroactive sweep decides on.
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

/**
 * Reads on one publicationConsent record for the retroactive prohibition sweep.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-adding-a-prohibition-must-force-resolve-in-flight-per-document-records
 */
final class InFlightConsentRecord {

	/**
	 * Statuses considered "in-flight" — eligible for retroactive force-resolve.
	 *
	 * `anonymized` is terminal (the goal state); excluded so already-resolved
	 * records are not re-written.
	 *
	 * @var array<int, string>
	 */
	private const IN_FLIGHT_STATUSES = [
		'pending',
		'consent_given',
		'objection_received',
		'no_response',
	];

	/**
	 * Whether a consent record is a document record still in flight that no policy claimed yet.
	 *
	 * @param array<string, mixed> $record The publicationConsent record.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-adding-a-prohibition-must-force-resolve-in-flight-per-document-records
	 */
	public function isUnclaimedInFlight(array $record): bool {
		if (($record['scope'] ?? 'document') !== 'document') {
			return false;
		}

		$status = (string)($record['consentStatus'] ?? '');
		if (in_array($status, self::IN_FLIGHT_STATUSES, true) === false) {
			return false;
		}

		// An unset or null policyMatch is unclaimed, and so is an empty string, which isset() accepts.
		return isset($record['policyMatch']) === false || $record['policyMatch'] === '';

	}//end isUnclaimedInFlight()

	/**
	 * Pull `bsn` / `kvk` identifiers from a record if present.
	 *
	 * The schema does not currently formalise these fields on
	 * `publicationConsent`, but seed data and future extensions may; an
	 * empty result is fine.
	 *
	 * @param array<string, mixed> $object The record.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-adding-a-prohibition-must-force-resolve-in-flight-per-document-records
	 */
	public function identifiers(array $object): array {
		$identifiers = $this->stringKeys(source: $object);

		$resolved = ($object['resolvedIdentifiers'] ?? null);
		if (is_array($resolved) === true) {
			$identifiers = array_merge($identifiers, $this->stringKeys(source: $resolved));
		}

		return $identifiers;

	}//end identifiers()

	/**
	 * The `bsn` and `kvk` entries of an array that hold a string.
	 *
	 * @param array<mixed> $source The array to read.
	 *
	 * @return array<string, string>
	 */
	private function stringKeys(array $source): array {
		$found = [];
		foreach (['bsn', 'kvk'] as $key) {
			if (isset($source[$key]) === true && is_string($source[$key]) === true) {
				$found[$key] = $source[$key];
			}
		}

		return $found;

	}//end stringKeys()
}//end class
