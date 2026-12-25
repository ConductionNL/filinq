<?php

/**
 * Contract of MdtoTransferService
 *
 * The public surface of the MdtoTransferService service, so callers in other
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
 * Contract of MdtoTransferService.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MdtoTransferServiceInterface {
	/**
	 * Where a record stands before overbrenging: the gate verdict, whether a
	 * transport is configured, and the prefill proposals for the MDTO panel.
	 *
	 * @param string $uuid The record UUID.
	 *
	 * @return array<string, mixed> complete, missing, transportConfigured, supplement, proposals.
	 *
	 * @spec openspec/changes/archive/2026-11-25-tmlo-mdto-metadata/specs/tmlo-mdto-metadata/spec.md#requirement-completeness-validation-gates-overbrenging-req-ddtmm-004
	 */
	public function status(string $uuid): array;

	/**
	 * The sidecar of a record, for download or manual delivery.
	 *
	 * @param string $uuid   The record UUID.
	 * @param string $format `xml` or `json`.
	 *
	 * @return array{fileName: string, mimeType: string, content: string}
	 *
	 * @spec openspec/changes/archive/2026-11-25-tmlo-mdto-metadata/specs/tmlo-mdto-metadata/spec.md#requirement-deterministic-mdto-sidecar-per-document-and-dossier-req-ddtmm-005
	 */
	public function export(string $uuid, string $format='xml'): array;

	/**
	 * Hand a record to the e-depot through OpenRegister.
	 *
	 * @param string $uuid The record UUID.
	 *
	 * @return array<string, mixed> `status`: blocked (with `missing`), manual, transferred or failed (with `transferStatus`).
	 *
	 * @spec openspec/changes/archive/2026-11-25-tmlo-mdto-metadata/specs/tmlo-mdto-metadata/spec.md#requirement-e-depot-handoff-rides-openregisters-transfer-stack-req-ddtmm-006
	 */
	public function transfer(string $uuid): array;
}//end interface
