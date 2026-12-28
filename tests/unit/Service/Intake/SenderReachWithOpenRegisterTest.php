<?php

/**
 * Sender reach with openregister's notification classes loadable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Intake
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Intake;

use OCA\Filinq\Service\Intake\SenderReach;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * With openregister loadable, the sender parties are notified and a bare
 * address is mailed through openregister's own units.
 *
 * Runs in separate processes: the stubs it loads would make SenderReachTest,
 * which covers the absent peer, skip itself.
 */
#[CoversClass(SenderReach::class)]
#[RunTestsInSeparateProcesses]
class SenderReachWithOpenRegisterTest extends TestCase {

	/**
	 * Load openregister's notification class stubs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		include_once __DIR__ . '/../../../stubs/OpenRegisterMailStubs.php';
		include_once __DIR__ . '/../../../stubs/OpenRegisterPartyStubs.php';
	}//end setUp()

	/**
	 * The sender parties get one message; only array outcomes are kept, reindexed.
	 *
	 * @return void
	 */
	public function testSenderPartiesAreNotified(): void {
		$sent = [];
		$party = new class ($sent) {
			/**
			 * @param array<int, mixed> $sent Receives each call.
			 */
			public function __construct(private array &$sent) {
			}

			/**
			 * @param object $message The message.
			 * @param string $role    The role.
			 *
			 * @return array<int, mixed>
			 */
			public function notifyParties(object $message, string $role): array {
				$this->sent[] = [$message, $role];

				return [['party' => 'p-1', 'outcome' => 'dispatched'], 'noise', ['party' => 'p-2', 'outcome' => 'no-address']];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')
			->with('OCA\\OpenRegister\\Notifications\\Service\\Party\\PartyNotificationService')
			->willReturn($party);

		$outcomes = (new SenderReach($container))->notifySenderParties('doc-1', 'Ontvangen', 'Wij hebben uw brief ontvangen.');

		$this->assertSame(
			[['party' => 'p-1', 'outcome' => 'dispatched'], ['party' => 'p-2', 'outcome' => 'no-address']],
			$outcomes
		);
		$this->assertSame('sender', $sent[0][1]);
		$this->assertSame('doc-1', $sent[0][0]->objectUuid);
		$this->assertSame('Ontvangen', $sent[0][0]->subject);

	}//end testSenderPartiesAreNotified()

	/**
	 * A bare address is mailed through the email sender, and its outcome answered.
	 *
	 * @return void
	 */
	public function testABareAddressIsMailed(): void {
		$sender = $this->createMock('OCA\\OpenRegister\\Notifications\\Service\\Notification\\EmailSenderInterface');
		$sender->expects($this->once())->method('sendMailTo')->with(
			$this->callback(static fn (object $addressee): bool => $addressee->address === 'j.devries@example.nl'),
			$this->callback(static fn (object $content): bool => $content->subject === 'Ontvangen' && $content->body === 'Tekst')
		)->willReturn('dispatched');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($sender);

		$this->assertSame('dispatched', (new SenderReach($container))->mailAddress('j.devries@example.nl', 'Ontvangen', 'Tekst'));

	}//end testABareAddressIsMailed()

	/**
	 * Without the email sender in the container the address is not reached.
	 *
	 * @return void
	 */
	public function testNoSenderIsUnavailable(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no sender'));

		$this->assertSame(SenderReach::OUTCOME_UNAVAILABLE, (new SenderReach($container))->mailAddress('a@b.nl', 's', 'b'));

	}//end testNoSenderIsUnavailable()
}//end class
