<?php

/**
 * Delivery Request Reader
 *
 * Reads what a generation hands to the case-system delivery: why a document
 * cannot get a delivery, and the destination its options name.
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
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

/**
 * Pure reads over a generation's stored file, document row and options.
 */
final class DeliveryRequestReader {

	/**
	 * Why a generated document cannot get a delivery, or null when it can.
	 *
	 * @param array<string, mixed> $stored   `fileId` and `path` of the stored file.
	 * @param array<string, mixed> $document The generatedDocument row.
	 *
	 * @return string|null The warning, or null.
	 */
	public function refusalOf(array $stored, array $document): ?string {
		if (($stored['fileId'] ?? null) === null) {
			return CaseSystemDeliveryService::NOT_STORED;
		}

		if ((string) ($document['id'] ?? '') === '') {
			return CaseSystemDeliveryService::NO_RECORD;
		}

		return null;

	}//end refusalOf()

	/**
	 * The case-system destination a generation's options name, or null.
	 *
	 * @param array<string, mixed> $options The generation options.
	 *
	 * @return array<string, mixed>|null The override.
	 */
	public function overrideOf(array $options): ?array {
		$override = ($options['output']['caseSystem'] ?? null);
		if (is_array($override) === false) {
			return null;
		}

		return $override;

	}//end overrideOf()
}//end class
