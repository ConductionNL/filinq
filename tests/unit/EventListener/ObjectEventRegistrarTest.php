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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Which listeners the object-event registrar wires, at register and at boot.
 */
#[CoversClass(ObjectEventRegistrar::class)]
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
		$context = $this->createMock(type: IRegistrationContext::class);
		$context->expects(self::exactly(count: 16))->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new ObjectEventRegistrar())->register($context);

		self::assertSame(
			expected: [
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
			actual: $registered
		);
	}//end testRegisterWiresEveryListener()

	/**
	 * Without OpenRegister's filtered subscription, boot falls back to an unfiltered
	 * listener and says so loudly.
	 *
	 * @return void
	 */
	public function testBootFallsBackToAnUnfilteredListenerAndWarns(): void {
		self::assertFalse(
			condition: class_exists('OCA\OpenRegister\Event\ObjectEventSubscription'),
			message: 'This test needs the subscription class absent.'
		);

		$translator = 'OCA\Filinq\EventListener\DocumentEventTranslator';
		$transitioned = 'OCA\OpenRegister\Event\ObjectTransitionedEvent';
		$expected = [
			[ObjectUpdatedEvent::class, DossierCheckedOnListener::class],
			[$transitioned, $translator],
			[ObjectCreatedEvent::class, $translator],
		];

		$added = [];
		$dispatcher = $this->createMock(type: IEventDispatcher::class);
		$dispatcher->expects(self::exactly(count: 3))->method('addServiceListener')
			->willReturnCallback(static function (string $event, string $listener) use (&$added): void {
				$added[] = [$event, $listener];
			});
		$warnings = [];
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects(self::exactly(count: 3))->method('warning')
			->willReturnCallback(static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context];
			});
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects(self::exactly(count: 2))->method('get')->willReturnMap(
			[[IEventDispatcher::class, $dispatcher], [LoggerInterface::class, $logger]]
		);
		// The logger comes from the container handed to boot(), never from a global lookup.
		\OC::$server = null;

		(new ObjectEventRegistrar())->boot($container, 'filinq');

		self::assertSame(expected: $expected, actual: $added);
		$expectedWarnings = array_map(
			static fn (array $pair): array => [
				'OpenRegister ObjectEventSubscription unavailable: ' . $pair[1]
				. ' fell back to an UNFILTERED registration for ' . $pair[0]
				. ' and will be invoked on every object write instance-wide.',
				['app' => 'filinq'],
			],
			$expected
		);
		self::assertSame(expected: $expectedWarnings, actual: $warnings);
	}//end testBootFallsBackToAnUnfilteredListenerAndWarns()

	/**
	 * With OpenRegister's filtered subscription, boot subscribes the dossier listener
	 * narrowed to the filinq register and dossier schema, without the fallback.
	 *
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testBootSubscribesFilteredWhenOpenRegisterOffersIt(): void {
		require_once __DIR__ . '/../../fixtures/openregister/ObjectEventSubscription.php';

		$dispatcher = $this->createMock(type: IEventDispatcher::class);
		$dispatcher->expects(self::never())->method('addServiceListener');
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[[IEventDispatcher::class, $dispatcher], [LoggerInterface::class, $this->createMock(type: LoggerInterface::class)]]
		);
		\OC::$server = null;

		(new ObjectEventRegistrar())->boot($container, 'filinq');

		$translator = 'OCA\Filinq\EventListener\DocumentEventTranslator';
		self::assertSame(
			expected: [
				[$dispatcher, ObjectUpdatedEvent::class, DossierCheckedOnListener::class, ['filinq'], ['dossier']],
				[$dispatcher, 'OCA\OpenRegister\Event\ObjectTransitionedEvent', $translator, ['filinq'], ['signingRequest']],
				[$dispatcher, ObjectCreatedEvent::class, $translator, ['filinq'], ['anonymizationLink', 'generatedDocument', 'documentRegistration']],
			],
			actual: \OCA\OpenRegister\Event\ObjectEventSubscription::$calls
		);
	}//end testBootSubscribesFilteredWhenOpenRegisterOffersIt()

	/**
	 * With OpenRegister's app-declared webhook events, boot hands it the four
	 * document events, each with its envelope method.
	 *
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testBootDeclaresTheFourDocumentEventsForWebhooks(): void {
		require_once __DIR__ . '/../../fixtures/openregister/ObjectEventSubscription.php';
		require_once __DIR__ . '/../../fixtures/openregister/WebhookEventLabel.php';
		require_once __DIR__ . '/../../fixtures/openregister/WebhookCatalogueEntry.php';
		require_once __DIR__ . '/../../fixtures/openregister/WebhookEventDeclaration.php';
		require_once __DIR__ . '/../../fixtures/openregister/AppWebhookEvents.php';

		$dispatcher = $this->createMock(type: IEventDispatcher::class);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[[IEventDispatcher::class, $dispatcher], [LoggerInterface::class, $this->createMock(type: LoggerInterface::class)]]
		);
		\OC::$server = null;

		(new ObjectEventRegistrar())->boot($container, 'filinq');

		$calls = \OCA\OpenRegister\Event\AppWebhookEvents::$calls;
		self::assertSame(
			expected: [
				'OCA\Filinq\Event\Webhook\DocumentSignedEvent',
				'OCA\Filinq\Event\Webhook\DocumentAnonymisedEvent',
				'OCA\Filinq\Event\Webhook\DocumentGeneratedEvent',
				'OCA\Filinq\Event\Webhook\DocumentRegisteredEvent',
			],
			actual: array_column($calls, 1)
		);
		self::assertSame(
			expected: ['Document signed', 'Document anonymised', 'Document generated', 'Document registered'],
			actual: array_column($calls, 2)
		);
		foreach ($calls as $call) {
			self::assertSame(expected: $dispatcher, actual: $call[0]);
			self::assertSame(expected: 'Filinq', actual: $call[4]);
			self::assertSame(expected: 'getPayload', actual: $call[5]);
			self::assertTrue(condition: method_exists($call[1], 'getPayload'), message: $call[1] . ' has no getPayload()');
		}
	}//end testBootDeclaresTheFourDocumentEventsForWebhooks()
}//end class
