<?php

/**
 * Reads Settings Sources: what the settings service reads from OpenRegister and the app config.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/admin-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Support\FeatureToggleReader;
use RuntimeException;

/**
 * OpenRegister's services and the feature toggles, as the settings service hands
 * them out (used by the settings service, whose `$openRegister`, `$config`,
 * `$appName` and `$legalBasisProposal` properties it reads).
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
trait ReadsSettingsSources
{

	/**
	 * Checks if OpenRegister is installed and meets version requirements
	 *
	 * @return bool True if OpenRegister is installed and meets version requirements
	 */
	private function isOpenRegisterInstalled(): bool {
		return $this->openRegister->isInstalled();
	}//end isOpenRegisterInstalled()

	/**
	 * OpenRegister's lifecycle transition engine, or null when this OpenRegister has none.
	 *
	 * @return object|null The engine, exposing `transitionAsSystem()`.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md#requirement-a-cancelled-request-must-be-visibly-cancelled-and-must-not-be-re-signable
	 */
	public function getTransitionEngine(): ?object {
		return $this->openRegister->getTransitionEngine();
	}//end getTransitionEngine()

	/**
	 * Attempts to retrieve the OpenRegister service from the container
	 *
	 * @return \OCA\OpenRegister\Service\ObjectService|null The OpenRegister service
	 *
	 * @throws \RuntimeException If the service is not available
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getObjectService(): ?\OCA\OpenRegister\Service\ObjectService {
		return $this->openRegister->getObjectService();
	}//end getObjectService()

	/**
	 * A slug search on OpenRegister's ObjectService, in the form the installed OpenRegister declares.
	 *
	 * @return SlugSearch The search.
	 *
	 * Final, so a test double of this service still runs it over its own getObjectService().
	 *
	 * @throws RuntimeException If the ObjectService is not available
	 *
	 * @spec openspec/specs/openregister-bridge/spec.md
	 */
	final public function slugSearch(): SlugSearch {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException(message: 'OpenRegister ObjectService is not available.');
		}

		return new SlugSearch(objects: $objectService);
	}//end slugSearch()

	/**
	 * Load feature toggle settings from app config
	 *
	 * @return array<string, mixed> Feature toggle settings
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/archive/2026-09-29-intake-ocr-on-arrival/tasks.md#task-1.4
	 */
	private function loadFeatureToggles(): array {
		$reader = new FeatureToggleReader(config: $this->config, appName: $this->appName);

		return [
			// The scalar toggles, OCR document scanning and reading on arrival,
			// and the two group lists that decode (FeatureToggleReader).
			...$reader->read(),
			// Propose-grondslag-per-entity-type — instance-global map of
			// entity type → base slug(s), used to pre-fill a proposed
			// grondslag onto freshly-detected entities. Decoded to an
			// object so the settings UI can bind it directly.
			'filinq.grondslagen.entity_type_bases' => $this->legalBasisProposal->getMapping(),
			// Entity types left enabled for automatic detection. Returned as an
			// explicit list (all curated types when unset) so the settings UI
			// renders the selector all-on by default; an empty/complete
			// selection is treated as "all types" at detection time.
			'filinq.anonymisation.enabled_entity_types' => $this->legalBasisProposal->getEnabledEntityTypes(),
			...$reader->confidentiality(),
		];

	}//end loadFeatureToggles()

	/**
	 * The checked gate as OpenRegister has it, and where to change it.
	 *
	 * `enforced` when the engine requires a review, `advisory` when it does not;
	 * when OpenRegister cannot say, the stored filinq value is left as it reads.
	 *
	 * @return array<string, mixed> `filinq.review.checked_gate` and its source.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function checkedGateFromTheEngine(): array {
		$required = $this->openRegister->requiresReview();
		if ($required === null) {
			return [];
		}

		$mode = 'advisory';
		if ($required === true) {
			$mode = 'enforced';
		}

		return [
			'filinq.review.checked_gate' => $mode,
			'filinq.review.checked_gate_source' => [
				'app' => 'openregister',
				'setting' => 'anonymisation.requireReview',
				'url' => '/settings/admin/openregister',
			],
		];

	}//end checkedGateFromTheEngine()
}//end trait
