<?php

/**
 * Contract of RegistryEnrichmentService
 *
 * The public surface of the RegistryEnrichmentService service, so callers in other
 * components depend on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Filinq\Kernel\Contracts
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

namespace OCA\Filinq\Kernel\Contracts;

/**
 * Contract of RegistryEnrichmentService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface RegistryEnrichmentServiceInterface {
	/**
	 * The registry suggestions and the lookup note for one intake document.
	 *
	 * A lookup that cannot run adds a note saying why and touches nothing
	 * else; a document without detected identifiers gets neither.
	 *
	 * @param array<string, mixed> $document The stored intake document.
	 *
	 * @return array{registrySuggestion: list<array<string, mixed>>, registryLookupNote: string} What to set on it.
	 *
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-kvk-number-on-an-arrival-becomes-a-registry-suggestion-req-ibr-001
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-lookup-that-cannot-run-says-why-req-ibr-003
	 */
	public function enrich(array $document): array;
}//end interface
