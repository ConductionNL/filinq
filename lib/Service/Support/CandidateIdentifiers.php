<?php

/**
 * Candidate identifiers
 *
 * Reads the BSN and KVK number of a consent record, so a policy rule can match on them.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

/**
 * The identifiers a record carries: `bsn` and `kvk`, from its own keys and from `resolvedIdentifiers`.
 */
class CandidateIdentifiers {

	/**
	 * The identifier keys a policy rule can match on.
	 *
	 * @var array<int, string>
	 */
	private const KEYS = ['bsn', 'kvk'];

	/**
	 * The string identifiers of a record. A key in `resolvedIdentifiers` wins over the record's own key.
	 *
	 * @param array<string, mixed> $object The record.
	 *
	 * @return array<string, string> The identifiers by key.
	 */
	public function read(array $object): array {
		$resolved = $object['resolvedIdentifiers'] ?? null;
		$sources  = [$object];
		if (is_array($resolved) === true) {
			$sources[] = $resolved;
		}

		$identifiers = [];
		foreach ($sources as $source) {
			foreach (self::KEYS as $key) {
				if (is_string($source[$key] ?? null) === true) {
					$identifiers[$key] = $source[$key];
				}
			}
		}

		return $identifiers;

	}//end read()
}//end class
