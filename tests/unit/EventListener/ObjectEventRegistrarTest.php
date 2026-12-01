<?php

/**
 * Unit tests for ObjectEventRegistrar.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\DocumentRegistrationWriteGuard;
use OCA\Filinq\EventListener\DossierCheckedOnListener;
use OCA\Filinq\EventListener\FilinqEventListener;
use OCA\Filinq\EventListener\ObjectEventRegistrar;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Which listeners the object-event registrar wires, at register and at boot.
 *
 * @covers \OCA\Filinq\EventListener\ObjectEventRegistrar
 */
class ObjectEventRegistrarTest extends TestCase {

	/**
	 * The server container before the test.
	 *
	 * @var object|null
	 */
	private ?object $server;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server = \OC::$server;
	}//end setUp()

	/**
	 * Restore the server container.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server = $this->server;
		parent::tearDown();
	}//end tearDown()

	/**
	 * Every listener is registered for its event, in order, with the optional peers named by string.
	 *
	 * @return void
	 */
	public function testRegisterWiresEveryListener(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects(self::exactly(16))->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new ObjectEventRegistrar())->register($context);

		self::assertSame(
			[
				['OCA\Filinq\Event\IntakeDocumentReceivedEvent', 'OCA\Filinq\EventListener\IntakeDocumentReceivedListener'],
				[ObjectCreatedEvent::class, FilinqEventListener::class],
				[ObjectUpdatedEvent::class, FilinqEventListener::class],
				['OCA\OpenRegister\Event\ObjectUpdatingEvent', DocumentRegistrationWriteGuard::class],
				['OCA\OpenRegister\Event\ObjectUpdatingEvent', 'OCA\Filinq\EventListener\ManagedHuisstijlWriteGuard'],
				['OCA\OpenRegister\Event\ObjectCreatingEvent', 'OCA\Filinq\EventListener\BaseRefusalGroundGuard'],
				['OCA\OpenRegister\Event\ObjectCreatingEvent', 'OCA\Filinq\EventListener\ContractNoticeDeadlineListener'],
				['OCA\OpenRegister\Event\ObjectUpdatingEvent', 'OCA\Filinq\EventListener\ContractNoticeDeadlineListener'],
				[ObjectCreatedEvent::class, 'OCA\Filinq\EventListener\IntakeArrivalFollowUpListener'],
				[ObjectDeletedEvent::class, FilinqEventListener::class],
				[ObjectDeletedEvent::class, 'OCA\Filinq\EventListener\PseudonymMapLinkDeletedListener'],
				[ObjectDeletedEvent::class, 'OCA\Filinq\EventListener\PublicationSourceDestroyedListener'],
				[ObjectCreatedEvent::class, 'OCA\Filinq\EventListener\PolicyRuleEngineSyncListener'],
				[ObjectUpdatedEvent::class, 'OCA\Filinq\EventListener\PolicyRuleEngineSyncListener'],
				[ObjectDeletedEvent::class, 'OCA\Filinq\EventListener\PolicyRuleEngineSyncListener'],
				['OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent', 'OCA\Filinq\EventListener\EntityRelationDecisionListener'],
			],
			$registered
		);
	}//end testRegisterWiresEveryListener()

	/**
	 * Without OpenRegister's filtered subscription, boot falls back to an unfiltered
	 * listener and says so loudly.
	 *
	 * @return void
	 */
	public function testBootFallsBackToAnUnfilteredListenerAndWarns(): void {
		self::assertFalse(class_exists('OCA\OpenRegister\Event\ObjectEventSubscription'), 'This test needs the subscription class absent.');

		$translator = 'OCA\Filinq\EventListener\DocumentEventTranslator';
		$transitioned = 'OCA\OpenRegister\Event\ObjectTransitionedEvent';
		$expected = [
			[ObjectUpdatedEvent::class, DossierCheckedOnListener::class],
			[$transitioned, $translator],
			[ObjectCreatedEvent::class, $translator],
		];

		$added = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects(self::exactly(3))->method('addServiceListener')
			->willReturnCallback(static function (string $event, string $listener) use (&$added): void {
				$added[] = [$event, $listener];
			});
		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::exactly(3))->method('warning')
			->willReturnCallback(static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context];
			});
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects(self::exactly(count: 2))->method('get')->willReturnMap(
			[[IEventDispatcher::class, $dispatcher], [LoggerInterface::class, $logger]]
		);
		// The logger comes from the container handed to boot(), never from a global lookup.
		\OC::$server = null;

		(new ObjectEventRegistrar())->boot($container, 'filinq');

		self::assertSame($expected, $added);
		$expectedWarnings = array_map(
			static fn (array $pair): array => [
				'OpenRegister ObjectEventSubscription unavailable: ' . $pair[1]
				. ' fell back to an UNFILTERED registration for ' . $pair[0]
				. ' and will be invoked on every object write instance-wide.',
				['app' => 'filinq'],
			],
			$expected
		);
		self::assertSame($expectedWarnings, $warnings);
	}//end testBootFallsBackToAnUnfilteredListenerAndWarns()

	/**
	 * With OpenRegister's filtered subscription, boot subscribes the dossier listener
	 * narrowed to the filinq register and dossier schema, without the fallback.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function testBootSubscribesFilteredWhenOpenRegisterOffersIt(): void {
		require_once __DIR__ . '/../../fixtures/openregister/ObjectEventSubscription.php';

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects(self::never())->method('addServiceListener');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[[IEventDispatcher::class, $dispatcher], [LoggerInterface::class, $this->createMock(originalClassName: LoggerInterface::class)]]
		);
		\OC::$server = null;

		(new ObjectEventRegistrar())->boot($container, 'filinq');

		$translator = 'OCA\Filinq\EventListener\DocumentEventTranslator';
		self::assertSame(
			[
				[$dispatcher, ObjectUpdatedEvent::class, DossierCheckedOnListener::class, ['filinq'], ['dossier']],
				[$dispatcher, 'OCA\OpenRegister\Event\ObjectTransitionedEvent', $translator, ['filinq'], ['signingRequest']],
				[$dispatcher, ObjectCreatedEvent::class, $translator, ['filinq'], ['anonymizationLink', 'generatedDocument', 'documentRegistration']],
			],
			\OCA\OpenRegister\Event\ObjectEventSubscription::$calls
		);
	}//end testBootSubscribesFilteredWhenOpenRegisterOffersIt()

	/**
	 * With OpenRegister's app-declared webhook events, boot hands it the four
	 * document events, each with its envelope method.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function testBootDeclaresTheFourDocumentEventsForWebhooks(): void {
		require_once __DIR__ . '/../../fixtures/openregister/ObjectEventSubscription.php';
		require_once __DIR__ . '/../../fixtures/openregister/AppWebhookEvents.php';

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[[IEventDispatcher::class, $dispatcher], [LoggerInterface::class, $this->createMock(originalClassName: LoggerInterface::class)]]
		);
		\OC::$server = null;

		(new ObjectEventRegistrar())->boot($container, 'filinq');

		$calls = \OCA\OpenRegister\Event\AppWebhookEvents::$calls;
		self::assertSame(
			[
				'OCA\Filinq\Event\Webhook\DocumentSignedEvent',
				'OCA\Filinq\Event\Webhook\DocumentAnonymisedEvent',
				'OCA\Filinq\Event\Webhook\DocumentGeneratedEvent',
				'OCA\Filinq\Event\Webhook\DocumentRegisteredEvent',
			],
			array_column($calls, 1)
		);
		self::assertSame(['Document signed', 'Document anonymised', 'Document generated', 'Document registered'], array_column($calls, 2));
		foreach ($calls as $call) {
			self::assertSame($dispatcher, $call[0]);
			self::assertSame('Filinq', $call[4]);
			self::assertSame('getPayload', $call[5]);
			self::assertTrue(method_exists($call[1], 'getPayload'), $call[1] . ' has no getPayload()');
		}
	}//end testBootDeclaresTheFourDocumentEventsForWebhooks()
}//end class
