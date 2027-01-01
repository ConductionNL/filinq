<?php

/**
 * Consent overview
 *
 * Shapes the caller's consent records into the answer the Consent page reads:
 * the per-document rows and the four key figures above them.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

/**
 * The rows and key figures of the Consent page.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 */
final class ConsentOverview {
	/**
	 * Keep the per-document records, mark the policy-pre-empted ones and count them by status.
	 *
	 * A record without a scope counts as a document record. Records of scope
	 * entity belong to the Standing consents page and are left out of both the
	 * rows and the figures.
	 *
	 * @param array<int, array<string, mixed>> $consents The caller's consent records
	 *
	 * @return array{results: array<int, array<string, mixed>>, stats: array{total: int, pending: int, approved: int, objected: int}}
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
	 */
	public static function build(array $consents): array {
		$documents = array_filter(
			$consents,
			static fn (array $consent): bool => (($consent['scope'] ?? 'document') === 'document')
		);
		// A record the entity policy pre-empted carries a `policy` marker the table shows beside its entity.
		$rows = array_values(
			array_map(
				static function (array $consent): array {
					$consent['policyFlag'] = 'policy';
					if (empty($consent['policyMatch']) === true) {
						$consent['policyFlag'] = '';
					}

					return $consent;
				},
				$documents
			)
		);

		$count = static fn (string $status): int => count(
			array_filter($rows, static fn (array $row): bool => (($row['consentStatus'] ?? null) === $status))
		);

		return [
			'results' => $rows,
			'stats'   => [
				'total'    => count($rows),
				'pending'  => $count('pending'),
				'approved' => $count('consent_given'),
				'objected' => $count('objection_received'),
			],
		];
	}//end build()
}//end class
