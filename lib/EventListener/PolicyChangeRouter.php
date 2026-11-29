<?php

/**
 * Policy Change Router
 *
 * Routes a changed policy record to the retroactive policy layer.
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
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

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Kernel\Contracts\PolicyRetroactiveServiceInterface;

/**
 * Recognises prohibition and consent records by their shape and applies the matching retroactive policy step.
 *
 * @spec openspec/specs/metadata-enrichment/spec.md
 */
class PolicyChangeRouter {

	/**
	 * Route policy-surface mutations to the retroactive layer.
	 *
	 * Identifies the changed object as a `publicationProhibition` or a
	 * `publicationConsent` (scope=entity / scope=document) using payload-shape
	 * heuristics rather than schema-ID lookups, since:
	 *   - the event's `$object->getSchema()` returns a schema *ID* (numeric),
	 *     not a slug, so we would need an extra DB round-trip per event;
	 *   - the discriminating fields (`reason` + `legalAuthority` for
	 *     prohibitions; `scope` for consents) are stable across versions.
	 *
	 * For non-policy events this is a cheap no-op and returns immediately.
	 *
	 * @param ObjectChange $change The changed object's payload and the kind of change.
	 * @param ObjectEventServices $services The logger and the retroactive policy applicator.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 */
	public function route(ObjectChange $change, ObjectEventServices $services): void {
		$shape = $this->detectPolicyShape(objectData: $change->objectData);
		if ($shape === null) {
			return;
		}

		try {
			if ($shape === 'prohibition') {
				$this->routeProhibition(change: $change, services: $services);
				return;
			}

			if ($shape === 'standing_consent') {
				$this->routeStandingConsent(change: $change, retroactive: $services->retroactive);
			}

			// Document_consent shape (workflow record): not a policy rule, no-op.
		} catch (\Exception $e) {
			$services->logger->warning(
				'Filinq: retroactive policy dispatch failed',
				['error' => $e->getMessage(), 'reason' => $change->reason]
			);
		}
	}//end route()

	/**
	 * Apply a changed prohibition, or remove its rule when it was deleted.
	 *
	 * @param ObjectChange $change The changed prohibition and the kind of change.
	 * @param ObjectEventServices $services The logger and the retroactive policy applicator.
	 *
	 * @return void
	 */
	private function routeProhibition(ObjectChange $change, ObjectEventServices $services): void {
		if ($change->reason === 'deleted') {
			$services->retroactive->applyRuleRemoval();
			return;
		}

		$resolved = $services->retroactive->applyProhibitionMutation(prohibition: $change->objectData);
		if ($resolved > 0) {
			$services->logger->info(
				'Filinq: prohibition mutation force-resolved in-flight records',
				['resolved' => $resolved, 'reason' => $change->reason]
			);
		}
	}//end routeProhibition()

	/**
	 * Apply a changed standing consent, or remove its rule when it was deleted.
	 *
	 * @param ObjectChange $change The changed consent and the kind of change.
	 * @param PolicyRetroactiveServiceInterface $retroactive The retroactive policy applicator.
	 *
	 * @return void
	 */
	private function routeStandingConsent(ObjectChange $change, PolicyRetroactiveServiceInterface $retroactive): void {
		if ($change->reason === 'deleted') {
			$retroactive->applyRuleRemoval();
			return;
		}

		$retroactive->applyStandingConsentMutation();
	}//end routeStandingConsent()

	/**
	 * Classify a payload as a policy record by structural signature.
	 *
	 * @param array<string, mixed> $objectData The changed object's payload.
	 *
	 * @return string|null 'prohibition', 'standing_consent', 'document_consent', or null.
	 */
	private function detectPolicyShape(array $objectData): ?string {
		if ($this->looksLikeProhibition(objectData: $objectData) === true) {
			return 'prohibition';
		}

		if (isset($objectData['consentStatus']) === true) {
			return $this->detectConsentScope(objectData: $objectData);
		}

		return null;
	}//end detectPolicyShape()

	/**
	 * Structural test for a `publicationProhibition` payload.
	 *
	 * A prohibition is identified by the combination of `matchRules` plus
	 * `reason` or `legalAuthority`, and the absence of a `consentStatus` field
	 * (consent records always carry it).
	 *
	 * @param array<string, mixed> $objectData The changed object's payload.
	 *
	 * @return bool True when the payload is a prohibition record.
	 */
	private function looksLikeProhibition(array $objectData): bool {
		$hasMatchRules = isset($objectData['matchRules']) === true
			&& is_array($objectData['matchRules']) === true
			&& count($objectData['matchRules']) > 0;
		if ($hasMatchRules === false) {
			return false;
		}

		if (isset($objectData['consentStatus']) === true) {
			return false;
		}

		// `reason` is translatable: OpenRegister hands it over as a language
		// map, which a string cast turns into "Array" with a warning.
		$hasReason = $this->hasText(value: ($objectData['reason'] ?? null));

		return $hasReason === true || isset($objectData['legalAuthority']) === true;
	}//end looksLikeProhibition()

	/**
	 * Whether a value holds text: a non-empty scalar, or a language map with
	 * at least one non-empty translation.
	 *
	 * @param mixed $value The raw field value.
	 *
	 * @return bool True when the value carries text.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function hasText(mixed $value): bool {
		if (is_array($value) === true) {
			foreach ($value as $translation) {
				if ($this->hasText(value: $translation) === true) {
					return true;
				}
			}

			return false;
		}

		return is_scalar($value) === true && (string) $value !== '';
	}//end hasText()

	/**
	 * Classify a consent payload by its `scope` field.
	 *
	 * @param array<string, mixed> $objectData The changed object's payload.
	 *
	 * @return string 'standing_consent' for scope=entity, otherwise 'document_consent'.
	 */
	private function detectConsentScope(array $objectData): string {
		$scope = (string)($objectData['scope'] ?? 'document');
		if ($scope === 'entity') {
			return 'standing_consent';
		}

		return 'document_consent';
	}//end detectConsentScope()
}//end class
