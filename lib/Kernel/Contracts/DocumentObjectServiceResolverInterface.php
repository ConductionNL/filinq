<?php

/**
 * Contract of DocumentObjectServiceResolver
 *
 * The public surface of the DocumentObjectServiceResolver service, so callers in other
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

use RuntimeException;

/**
 * Contract of DocumentObjectServiceResolver.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DocumentObjectServiceResolverInterface {
	/**
	 * Get the ObjectService from OpenRegister.
	 *
	 * @return \OCA\OpenRegister\Service\ObjectService The ObjectService instance
	 *
	 * @throws RuntimeException If OpenRegister is not available
	 */
	public function resolve(): \OCA\OpenRegister\Service\ObjectService;

	/**
	 * Run an operation across organisations through the logged SystemContextSeam.
	 *
	 * For a read or write a portal subject (no Nextcloud user, so no
	 * organisation) must reach; the reason is a literal at the call site.
	 * A seam that cannot be had throws, so the caller refuses rather than
	 * reading scoped.
	 *
	 * @param literal-string    $reason    Why this operation may see every organisation.
	 * @param callable(): mixed $operation The operation.
	 *
	 * @return mixed What the operation answered.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-5.1
	 */
	public function acrossOrganisations(string $reason, callable $operation): mixed;
}//end interface
