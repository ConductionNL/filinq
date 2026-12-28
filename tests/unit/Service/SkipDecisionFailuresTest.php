<?php
/**
 * Tests for SkipDecisionFailures.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTime;
use OCA\Filinq\Exception\PolicyRejectedException;
use OCA\Filinq\Service\SkipDecision;
use OCA\Filinq\Service\SkipDecisionFailures;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A refused skip is reversed and named; a failed consent request leaves the skip and asks for a retry.
 *
 * @spec openspec/specs/consent-management/spec.md
 */
class SkipDecisionFailuresTest extends TestCase {

	private IManager $notifications;

	private ContainerInterface $container;

	private LoggerInterface $logger;

	/** @var array<int, array{subject: string, parameters: array<string, string>, user: string}> */
	private array $sent = [];

	/**
	 * Wire a notification manager that records what it sends.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->notifications = $this->createMock(IManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->notifications->method('createNotification')->willReturnCallback(function (): INotification {
			$notification = $this->createMock(INotification::class);
			$state = new \ArrayObject();
			foreach (['setApp', 'setDateTime', 'setObject'] as $setter) {
				$notification->method($setter)->willReturnSelf();
			}

			$notification->method('setUser')->willReturnCallback(function (string $uid) use ($notification, $state) {
				$state['user'] = $uid;
				return $notification;
			});
			$notification->method('setSubject')->willReturnCallback(function (string $subject, array $parameters) use ($notification, $state) {
				$state['subject'] = $subject;
				$state['parameters'] = $parameters;
				return $notification;
			});
			$notification->method('getUser')->willReturnCallback(fn () => $state['user'] ?? '');
			$notification->method('getSubject')->willReturnCallback(fn () => $state['subject'] ?? '');
			$notification->method('getSubjectParameters')->willReturnCallback(fn () => $state['parameters'] ?? []);

			return $notification;
		});
		$this->notifications->method('notify')->willReturnCallback(function (INotification $notification): void {
			$this->sent[] = [
				'subject' => $notification->getSubject(),
				'parameters' => $notification->getSubjectParameters(),
				'user' => $notification->getUser(),
			];
		});
	}//end setUp()

	/**
	 * The handler under test.
	 *
	 * @return SkipDecisionFailures
	 */
	private function failures(): SkipDecisionFailures {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-28T07:00:00Z'));

		return new SkipDecisionFailures($this->notifications, $time, $this->container, $this->logger);
	}//end failures()

	/**
	 * A user double.
	 *
	 * @return IUser
	 */
	private function operator(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('noor');

		return $user;
	}//end operator()

	/**
	 * A relation double.
	 *
	 * @return object
	 */
	private function relation(): object {
		return new class {
			public function getId(): int {
				return 5;
			}
		};
	}//end relation()

	/**
	 * A refused skip is set back to false for the acting user, who is told the rule and the entity.
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-prohibition-rejection-reverses-the-patch
	 *
	 * @return void
	 */
	public function testARefusedSkipIsReversedAndTheRuleNamed(): void {
		$relation = $this->relation();
		$operator = $this->operator();
		$mapper = new class {
			/** @var array<int, array<int, mixed>> */
			public array $calls = [];

			public function updateDecisionMetadata(mixed $relation, array $fields, mixed $user): void {
				$this->calls[] = [$relation, $fields, $user];
			}
		};
		$this->container->method('get')->with('OCA\OpenRegister\Db\EntityRelationMapper')->willReturn($mapper);

		$this->failures()->rejected(
			decision: new SkipDecision(relation: $relation, actingUser: $operator, entityText: 'Anneke Jansen'),
			rejection: new PolicyRejectedException(ruleUuid: 'rule-1', ruleName: 'Geen namen van minderjarigen')
		);

		$this->assertSame([[$relation, ['skipAnonymization' => false], $operator]], $mapper->calls);
		$this->assertSame(
			[[
				'subject' => SkipDecisionFailures::SUBJECT_REVERSED,
				'parameters' => ['rule' => 'Geen namen van minderjarigen', 'entity' => 'Anneke Jansen'],
				'user' => 'noor',
			]],
			$this->sent
		);
	}//end testARefusedSkipIsReversedAndTheRuleNamed()

	/**
	 * A reversal that fails is logged and the operator is still told.
	 *
	 * @return void
	 */
	public function testAFailingReversalIsLoggedAndStillNotified(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('OpenRegister is not installed'));
		$this->logger->expects($this->once())->method('error');

		$this->failures()->rejected(
			decision: new SkipDecision(relation: $this->relation(), actingUser: $this->operator(), entityText: 'Anneke Jansen'),
			rejection: new PolicyRejectedException(ruleUuid: 'rule-1', ruleName: 'Rule')
		);

		$this->assertCount(1, $this->sent);
	}//end testAFailingReversalIsLoggedAndStillNotified()

	/**
	 * A failed consent request asks for a retry and touches no relation.
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-generic-exception-preserves-the-patch
	 *
	 * @return void
	 */
	public function testAFailedRequestAsksForARetryAndKeepsTheSkip(): void {
		$this->container->expects($this->never())->method('get');

		$this->failures()->failed(decision: new SkipDecision(relation: $this->relation(), actingUser: $this->operator()));

		$this->assertSame(
			[['subject' => SkipDecisionFailures::SUBJECT_RETRY, 'parameters' => [], 'user' => 'noor']],
			$this->sent
		);
	}//end testAFailedRequestAsksForARetryAndKeepsTheSkip()

	/**
	 * A relation without an id reads as unknown, and an id as its string.
	 *
	 * @return void
	 */
	public function testTheRelationIdIsReadOrUnknown(): void {
		$this->assertSame('5', (new SkipDecision(relation: $this->relation(), actingUser: null))->relationId());
		$this->assertSame('unknown', (new SkipDecision(relation: null, actingUser: null))->relationId());
	}//end testTheRelationIdIsReadOrUnknown()

	/**
	 * Without an acting user nobody is notified, and nothing throws.
	 *
	 * @return void
	 */
	public function testNoActingUserNotifiesNobody(): void {
		$this->failures()->failed(decision: new SkipDecision(relation: $this->relation(), actingUser: null));

		$this->assertSame([], $this->sent);
	}//end testNoActingUserNotifiesNobody()
}//end class
