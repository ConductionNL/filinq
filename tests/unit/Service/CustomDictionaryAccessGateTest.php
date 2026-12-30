<?php

/**
 * Unit tests for CustomDictionaryAccessGate::callerHasAccess.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-07-23-custom-dictionary-recognition/specs/custom-dictionary-recognition/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\CustomDictionaryAccessGate;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Record access fails closed: no organisation, no user, no OpenRegister.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(CustomDictionaryAccessGate::class)]
class CustomDictionaryAccessGateTest extends TestCase {

	/**
	 * A record of organisation org-1.
	 *
	 * @var array<string, mixed>
	 */
	private const RECORD = ['@self' => ['organisation' => 'org-1']];

	/**
	 * Build the gate.
	 *
	 * @param bool            $user      Whether a user is logged in.
	 * @param array<int, string> $apps   Installed apps.
	 * @param object|null     $orgs      The OrganisationService stand-in.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CustomDictionaryAccessGate The gate.
	 */
	private function gate(bool $user, array $apps, ?object $orgs = null, ?LoggerInterface $logger = null): CustomDictionaryAccessGate {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(($user === true) ? $this->createMock(IUser::class) : null);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($apps);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\OrganisationService')->willReturn($orgs ?? new \stdClass());

		return new CustomDictionaryAccessGate(
			$container,
			$appManager,
			$session,
			$logger ?? $this->createMock(LoggerInterface::class),
			$this->createMock(IGroupManager::class)
		);
	}//end gate()

	/**
	 * An organisation service answering per uuid.
	 *
	 * @return object The stand-in.
	 */
	private function organisations(): object {
		return new class {
			/**
			 * Only org-1 is accessible.
			 *
			 * @param string $uuid The organisation.
			 *
			 * @return bool Whether accessible.
			 */
			public function hasAccessToOrganisation(string $uuid): bool {
				return $uuid === 'org-1';
			}
		};
	}//end organisations()

	/**
	 * The organisation decides, for a logged-in user with OpenRegister.
	 *
	 * @return void
	 */
	public function testTheOrganisationDecides(): void {
		$gate = $this->gate(user: true, apps: ['openregister'], orgs: $this->organisations());

		$this->assertTrue($gate->callerHasAccess(self::RECORD));
		$this->assertFalse($gate->callerHasAccess(['@self' => ['organisation' => 'org-2']]));
	}//end testTheOrganisationDecides()

	/**
	 * No organisation, a malformed @self, or no user each deny.
	 *
	 * @return void
	 */
	public function testMissingOrganisationOrUserDenies(): void {
		$gate = $this->gate(user: true, apps: ['openregister'], orgs: $this->organisations());
		$this->assertFalse($gate->callerHasAccess([]));
		$this->assertFalse($gate->callerHasAccess(['@self' => 'org-1']));
		$this->assertSame([], $gate->selfMeta(['@self' => 'org-1']));

		$this->assertFalse($this->gate(user: false, apps: ['openregister'], orgs: $this->organisations())->callerHasAccess(self::RECORD));
	}//end testMissingOrganisationOrUserDenies()

	/**
	 * Without OpenRegister the check fails closed and warns.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterAccessIsDeniedAndWarned(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('denying access (fail-closed)'),
			$this->callback(static fn (array $context): bool => $context['error'] === 'OpenRegister is not available.')
		);

		$this->assertFalse($this->gate(user: true, apps: ['files'], logger: $logger)->callerHasAccess(self::RECORD));
	}//end testWithoutOpenRegisterAccessIsDeniedAndWarned()
}//end class
