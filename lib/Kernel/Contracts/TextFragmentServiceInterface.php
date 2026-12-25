<?php

/**
 * Contract of TextFragmentService
 *
 * The public surface of the TextFragmentService service, so callers in other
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

use Exception;

/**
 * Contract of TextFragmentService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TextFragmentServiceInterface {
	/**
	 * A page of fragments.
	 *
	 * @param array<string, mixed> $filters Field filters (namespace, category, ...).
	 * @param int                  $limit   The page size.
	 * @param int                  $offset  The offset.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int}
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-reusable-text-fragments-bouwstenen-resolve-in-templates-req-ddota-004
	 */
	public function list(array $filters=[], int $limit=20, int $offset=0): array;

	/**
	 * One fragment.
	 *
	 * @param string $id The fragment's id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Exception With code 404 when there is no such fragment.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-reusable-text-fragments-bouwstenen-resolve-in-templates-req-ddota-004
	 */
	public function get(string $id): array;

	/**
	 * Create a fragment.
	 *
	 * @param array<string, mixed> $data The fragment.
	 *
	 * @return array<string, mixed> The saved fragment.
	 *
	 * @throws Exception With code 400 when a required field is missing or the slug is malformed,
	 *                   409 when the slug is taken in the namespace.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-reusable-text-fragments-bouwstenen-resolve-in-templates-req-ddota-004
	 */
	public function create(array $data): array;

	/**
	 * Update a fragment.
	 *
	 * @param string               $id   The fragment's id.
	 * @param array<string, mixed> $data The changed fields.
	 *
	 * @return array<string, mixed> The saved fragment.
	 *
	 * @throws Exception With code 404, 400 or 409 as for create().
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-reusable-text-fragments-bouwstenen-resolve-in-templates-req-ddota-004
	 */
	public function update(string $id, array $data): array;

	/**
	 * Delete a fragment.
	 *
	 * @param string $id The fragment's id.
	 *
	 * @return void
	 *
	 * @throws Exception With code 404 when there is no such fragment.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-reusable-text-fragments-bouwstenen-resolve-in-templates-req-ddota-004
	 */
	public function delete(string $id): void;
}//end interface
