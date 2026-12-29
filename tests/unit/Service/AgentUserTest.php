<?php

/**
 * Unit tests for AgentUser.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-mcp-generation-tools/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AgentUser;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests the user id the agent intake acts for.
 */
#[CoversClass(AgentUser::class)]
class AgentUserTest extends TestCase {

	/**
	 * A container whose session holds the given user.
	 *
	 * @param IUser|null $user The signed-in user, null for none.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerWith(?IUser $user): ContainerInterface {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(value: $user);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(IUserSession::class)->willReturn(value: $session);
		return $container;

	}//end containerWith()

	/**
	 * The signed-in user's id is returned.
	 *
	 * @return void
	 */
	public function testTheSignedInUsersIdIsReturned(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'griffier');

		$this->assertSame(expected: 'griffier', actual: (new AgentUser(container: $this->containerWith(user: $user)))->uid());

	}//end testTheSignedInUsersIdIsReturned()

	/**
	 * No signed-in user gives an empty id.
	 *
	 * @return void
	 */
	public function testNoSignedInUserGivesAnEmptyId(): void {
		$this->assertSame(expected: '', actual: (new AgentUser(container: $this->containerWith(user: null)))->uid());

	}//end testNoSignedInUserGivesAnEmptyId()

	/**
	 * A container that cannot give the session gives an empty id instead of an error.
	 *
	 * @return void
	 */
	public function testAContainerThatCannotResolveTheSessionGivesAnEmptyId(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(exception: new RuntimeException(message: 'no session'));

		$this->assertSame(expected: '', actual: (new AgentUser(container: $container))->uid());

	}//end testAContainerThatCannotResolveTheSessionGivesAnEmptyId()
}//end class
