<?php

/**
 * The user the agent intake acts for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-mcp-generation-tools/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads the signed-in user's id from the session, resolved through the container.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-mcp-generation-tools/tasks.md#task-1.3
 */
class AgentUser {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the user session.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * The user the agent acts for, or an empty string without one.
	 *
	 * @return string The user id.
	 *
	 * @spec openspec/changes/archive/2026-12-06-mcp-generation-tools/tasks.md#task-1.3
	 */
	public function uid(): string {
		try {
			return (string) ($this->container->get(id: IUserSession::class)->getUser()?->getUID() ?? '');
		} catch (Throwable) {
			return '';
		}

	}//end uid()
}//end class
