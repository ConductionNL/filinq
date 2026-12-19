<?php

/**
 * Contract of CurrentCaller
 *
 * The public surface of the CurrentCaller service, so callers in other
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
 * Contract of CurrentCaller.
 *
 * @category Kernel
 * @package  OCA\Filinq\Kernel\Contracts
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CurrentCallerInterface {
	/**
	 * The caller's user id.
	 *
	 * @return string|null The uid, or null when nobody is signed in.
	 *
	 * @spec exclude session accessor with no behaviour of its own
	 */
	public function uid(): ?string;

	/**
	 * Whether the caller is an administrator.
	 *
	 * @return bool True for a signed-in administrator, false otherwise.
	 *
	 * @spec exclude session accessor with no behaviour of its own
	 */
	public function isAdmin(): bool;
}//end interface
