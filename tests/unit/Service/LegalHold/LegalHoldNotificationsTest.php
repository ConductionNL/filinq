<?php

/**
 * Unit tests for LegalHoldNotifications
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\LegalHold
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\LegalHold;

use OCA\Filinq\Service\LegalHold\LegalHoldNotifications;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each existing user is notified once; a failed notification is logged and skipped.
 */
#[CoversClass(LegalHoldNotifications::class)]
class LegalHoldNotificationsTest extends TestCase {

	/**
	 * Unknown users are skipped, a failing send is logged, the rest are notified once.
	 *
	 * @return void
	 */
	public function testOnlyExistingUsersAreNotifiedAndAFailureIsLogged(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid !== 'ghost');
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$sent = 0;
		$manager->method('notify')->willReturnCallback(
			static function () use (&$sent): void {
				$sent++;
				if ($sent === 2) {
					throw new RuntimeException('push down');
				}
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[LegalHoldNotifications] a hold notification could not be sent',
			['case' => 'case-1', 'user' => 'bob', 'error' => 'push down']
		);

		$service = new LegalHoldNotifications($manager, $users, $this->createMock(ITimeFactory::class), $logger);
		$notified = $service->notify(['anne', 'ghost', 'bob', 'anne', '', 'carl'], ['uuid' => 'case-1', 'name' => 'Zaak'], 'placed');

		$this->assertSame(['anne', 'carl'], $notified);
	}//end testOnlyExistingUsersAreNotifiedAndAFailureIsLogged()
}//end class
