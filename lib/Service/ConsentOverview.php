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
 * @copyright 2026 Conduction B.V.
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
	public function build(array $consents): array {
		$rows = array_map([$this, 'withPolicyFlag'], $this->documentRecords(consents: $consents));

		return [
			'results' => $rows,
			'stats'   => [
				'total'    => count($rows),
				'pending'  => $this->countStatus(rows: $rows, status: 'pending'),
				'approved' => $this->countStatus(rows: $rows, status: 'consent_given'),
				'objected' => $this->countStatus(rows: $rows, status: 'objection_received'),
			],
		];
	}//end build()

	/**
	 * The records of scope document, in their order.
	 *
	 * @param array<int, array<string, mixed>> $consents The consent records
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function documentRecords(array $consents): array {
		return array_values(
			array_filter(
				$consents,
				static fn (array $consent): bool => (($consent['scope'] ?? 'document') === 'document')
			)
		);
	}//end documentRecords()

	/**
	 * The record with the marker the table shows beside an entity the policy pre-empted.
	 *
	 * @param array<string, mixed> $consent The consent record
	 *
	 * @return array<string, mixed>
	 */
	private function withPolicyFlag(array $consent): array {
		$consent['policyFlag'] = '';
		if (empty($consent['policyMatch']) === false) {
			$consent['policyFlag'] = 'policy';
		}

		return $consent;
	}//end withPolicyFlag()

	/**
	 * How many rows have this consent status.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows
	 * @param string                           $status The consent status
	 *
	 * @return int
	 */
	private function countStatus(array $rows, string $status): int {
		return count(array_filter($rows, static fn (array $row): bool => (($row['consentStatus'] ?? null) === $status)));
	}//end countStatus()
}//end class
