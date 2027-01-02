<?php

/**
 * Filinq Object Event Registrar
 *
 * Wires Filinq's OpenRegister object-lifecycle
 * listeners — both the unfiltered create/update/delete registrations made at
 * `register()` time and the register/schema-filtered dossier listener that must
 * be declared from `boot()`. Extracted from `Application` so the bootstrap class
 * no longer references every collaborator in the app.
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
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

namespace OCA\Filinq\EventListener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\WebhookCatalogueEntry;
use OCA\OpenRegister\Event\WebhookEventDeclaration;
use OCA\OpenRegister\Event\WebhookEventLabel;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers OpenRegister object-lifecycle listeners.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) This class IS the list of
 * listeners the app registers, so its coupling is the count of them. The
 * fourteenth is DocumentRegistrationWriteGuard, which refuses a change to a
 * registration number before the write lands.
 */
class ObjectEventRegistrar {

	/**
	 * Where the unfiltered fallback is reported; taken from the container boot() is handed.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $logger = null;

	/**
	 * The translator that turns document writes into outward events. A string, to keep this registrar's coupling where it is.
	 *
	 * @var string
	 */
	private const DOCUMENT_EVENT_TRANSLATOR = 'OCA\\Filinq\\EventListener\\DocumentEventTranslator';

	/**
	 * The writes that raise outward document events: event class => schemas, so the translator is never built for another write.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const DOCUMENT_EVENT_SCHEMAS = [
		'OCA\\OpenRegister\\Event\\ObjectTransitionedEvent' => ['signingRequest'],
		ObjectCreatedEvent::class => ['anonymizationLink', 'generatedDocument', 'documentRegistration'],
	];

	/**
	 * The document events handed to OpenRegister's webhooks: class => [name, description].
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const WEBHOOK_EVENTS = [
		'OCA\\Filinq\\Event\\Webhook\\DocumentSignedEvent' => [
			'Document signed',
			'A signing request completed; names the signed file and the signing request',
		],
		'OCA\\Filinq\\Event\\Webhook\\DocumentAnonymisedEvent' => [
			'Document anonymised',
			'An anonymised copy was stored; names the source and anonymised files and the verification verdict',
		],
		'OCA\\Filinq\\Event\\Webhook\\DocumentGeneratedEvent' => [
			'Document generated',
			'A document was generated from a template; a failed generation raises nothing',
		],
		'OCA\\Filinq\\Event\\Webhook\\DocumentRegisteredEvent' => [
			'Document registered',
			'A document was registered as incoming or outgoing post with its registration number',
		],
	];

	/**
	 * Register the unfiltered object-lifecycle listeners.
	 *
	 * Deliberately NOT narrowed to a register/schema set: FilinqEventHandler
	 * identifies its work by PAYLOAD SHAPE (`looksLikeDossier()`,
	 * `detectPolicyShape()`) rather than by schema, and EnrichmentRunner
	 * enriches metadata on EVERY object on the instance regardless of
	 * register. Declaring any slug list here would silently drop work.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerWriteListeners(context: $context);

		$this->registerPreWriteGuards(context: $context);

		// A saved intake document is acknowledged to its sender after the save,
		// never inside receive() (intake-acknowledge-and-stamp D2). Named by
		// string, like the listeners below, to keep this class's coupling.
		$context->registerEventListener(
			ObjectCreatedEvent::class,
			'OCA\Filinq\EventListener\IntakeArrivalFollowUpListener'
		);

		$this->registerDeleteListeners(context: $context);

		$this->registerEngineSync(context: $context);

		// REGISTERED BY STRING, NOT BY `::class`. `EntityRelationDecisionUpdatedEvent`
		// belongs to OpenRegister, which is an OPTIONAL peer — a `use` plus
		// `::class` would resolve the class at registration time and make this
		// app unbootable wherever OpenRegister is absent. The listener itself
		// checks the type by name for the same reason.
		//
		// OpenRegister has dispatched this event from EntityRelationMapper for
		// some time and nothing here subscribed to it, so every operator
		// decision to publish an entity unredacted was dropped and its consent
		// record never created (ConductionNL/filinq#805). A missing subscriber
		// produces no error anywhere: the dispatch succeeds, there is simply
		// nobody on the other end.
		// BOTH ARGUMENTS ARE STRINGS, and the second one for a different reason
		// from the first. `registerEventListener` takes a SERVICE NAME and
		// resolves it from the container, so a `use` import here buys nothing at
		// runtime and costs a class dependency: importing it pushed this class
		// to a CouplingBetweenObjects of 13, which phpmd rejects. Naming it
		// inline keeps the registrar's coupling where it was.
		$context->registerEventListener(
			'OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent',
			'OCA\Filinq\EventListener\EntityRelationDecisionListener'
		);

	}//end register()

	/**
	 * The intake event listener, and the listeners that enrich and track consent on every created or updated object.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private function registerWriteListeners(IRegistrationContext $context): void {
		// The intake inbox listens to its own event. A channel says a document
		// arrived; only this app turns that into a document waiting for a clerk.
		$context->registerEventListener(
			'OCA\\Filinq\\Event\\IntakeDocumentReceivedEvent',
			'OCA\\Filinq\\EventListener\\IntakeDocumentReceivedListener'
		);

		// Register event listeners for OpenRegister events.
		// When documents are created/updated/deleted in OpenRegister,
		// Filinq will enrich metadata and manage consent tracking.
		$context->registerEventListener(ObjectCreatedEvent::class, FilinqEventListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, FilinqEventListener::class);

	}//end registerWriteListeners()

	/**
	 * The listeners on OpenRegister's delete event: metadata cleanup, the pseudonym key and offline publications.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private function registerDeleteListeners(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectDeletedEvent::class, FilinqEventListener::class);

		// A deleted anonymisation link takes its reversible-pseudonymisation
		// key with it. Listener named by string, like the one below, to keep
		// this class's coupling where it is.
		$context->registerEventListener(
			ObjectDeletedEvent::class,
			'OCA\Filinq\EventListener\PseudonymMapLinkDeletedListener'
		);

		// A publication goes offline when OpenRegister destroys its source
		// (specify-capability-rows, REQ-SCR-009).
		$context->registerEventListener(
			ObjectDeletedEvent::class,
			'OCA\Filinq\EventListener\PublicationSourceDestroyedListener'
		);

	}//end registerDeleteListeners()

	/**
	 * The listeners on OpenRegister's pre-write events: they refuse or complete a write before it lands.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private function registerPreWriteGuards(IRegistrationContext $context): void {
		// The PRE-write event, so a registration number already issued cannot be
		// moved. The past-tense listener above cannot do this: by the time it
		// fires the number has already changed. Verified rather than assumed:
		// MagicMapper dispatches ObjectUpdatingEvent before the update and
		// throws HookStoppedException when a listener stops propagation.
		$context->registerEventListener(
			\OCA\OpenRegister\Event\ObjectUpdatingEvent::class,
			DocumentRegistrationWriteGuard::class
		);
		// A house style managed by thematiq is changed only in thematiq
		// (templates-house-style-from-thematiq); named by string to keep this
		// class's coupling where it is.
		$context->registerEventListener(
			\OCA\OpenRegister\Event\ObjectUpdatingEvent::class,
			'OCA\\Filinq\\EventListener\\ManagedHuisstijlWriteGuard'
		);
		$this->registerCreateGuards(context: $context);

	}//end registerPreWriteGuards()

	/**
	 * The pre-write listeners that refuse a new Woo ground on `base` and complete a contract's notice deadline.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private function registerCreateGuards(IRegistrationContext $context): void {
		// Grondslagen-read-from-dossiq: a new Woo ground on `base` is refused;
		// the Woo grounds come from dossiq's list.
		$context->registerEventListener(
			'OCA\\OpenRegister\\Event\\ObjectCreatingEvent',
			BaseRefusalGroundGuard::class
		);
		// A contract saved without a notice deadline gets end date minus
		// notice period, however it is saved (contract-lifecycle-management).
		foreach (['ObjectCreatingEvent', 'ObjectUpdatingEvent'] as $preWrite) {
			$context->registerEventListener(
				'OCA\\OpenRegister\\Event\\' . $preWrite,
				'OCA\\Filinq\\EventListener\\ContractNoticeDeadlineListener'
			);
		}

	}//end registerCreateGuards()

	/**
	 * A prohibition or standing consent written or deleted in filinq is kept in
	 * OpenRegister's always and never lists (redaction-guarantees-from-the-engine 4,
	 * REQ-RWB-10). Named by string, like the listeners above, to keep this class's coupling.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	private function registerEngineSync(IRegistrationContext $context): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $objectEvent) {
			$context->registerEventListener($objectEvent, 'OCA\\Filinq\\EventListener\\PolicyRuleEngineSyncListener');
		}

	}//end registerEngineSync()

	/**
	 * Declare the register/schema-filtered listeners: the dossier listener and
	 * the document event translator.
	 *
	 * Auto-regen the dossier grondslagen summary when `checkedOn` is updated.
	 * Declared from boot() rather than register() so the OpenRegister guard is
	 * independent of this app's position in the bootstrap order.
	 *
	 * @param ContainerInterface $container The server container.
	 * @param string $appName The filinq app id, for log context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-connect-document-webhooks/specs/document-webhooks/spec.md#requirement-filinq-raises-four-document-events-whatever-path-wrote-the-record-req-cdw-001
	 */
	public function boot(ContainerInterface $container, string $appName): void {
		$dispatcher = $container->get(IEventDispatcher::class);
		$this->logger = $container->get(LoggerInterface::class);
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: DossierCheckedOnListener::class,
			scope: ['registers' => ['filinq'], 'schemas' => ['dossier'], 'appName' => $appName]
		);

		$this->registerDocumentEventTranslator(dispatcher: $dispatcher, appName: $appName);
		$this->declareWebhookEvents(dispatcher: $dispatcher);

	}//end boot()

	/**
	 * Route the writes that raise outward document events to the translator.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 * @param string           $appName    The app id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-connect-document-webhooks/specs/document-webhooks/spec.md#requirement-filinq-raises-four-document-events-whatever-path-wrote-the-record-req-cdw-001
	 */
	private function registerDocumentEventTranslator(IEventDispatcher $dispatcher, string $appName): void {
		foreach (self::DOCUMENT_EVENT_SCHEMAS as $event => $schemas) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: self::DOCUMENT_EVENT_TRANSLATOR,
				scope: ['registers' => ['filinq'], 'schemas' => $schemas, 'appName' => $appName]
			);
		}
	}//end registerDocumentEventTranslator()

	/**
	 * Hand the four document events to OpenRegister's webhook delivery.
	 *
	 * Each is declared with its name, description and the method returning its
	 * envelope, so OpenRegister delivers it and lists it in its event
	 * catalogue. An OpenRegister without app-declared webhook events is left
	 * alone: the events still fire in-process, and the settings section says
	 * delivery is not available.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-connect-document-webhooks/specs/document-webhooks/spec.md#requirement-delivery-is-openregister-s-req-cdw-004
	 */
	private function declareWebhookEvents(IEventDispatcher $dispatcher): void {
		$registry = '\\OCA\\OpenRegister\\Event\\AppWebhookEvents';
		// WebhookCatalogueEntry arrived after declareEvent and with the current declaration shape, so it implies both.
		$entry = '\\OCA\\OpenRegister\\Event\\WebhookCatalogueEntry';
		if (class_exists($registry) === false || class_exists($entry) === false) {
			return;
		}

		foreach (self::WEBHOOK_EVENTS as $event => [$name, $description]) {
			$registry::declareEvent(
				dispatcher: $dispatcher,
				declaration: new WebhookEventDeclaration(
					event: $event,
					entry: new WebhookCatalogueEntry(
						category: 'Filinq',
						label: new WebhookEventLabel(name: $name, description: $description)
					)
				)
			);
		}

	}//end declareWebhookEvents()

	/**
	 * Register an object-lifecycle listener that declares its interest up front.
	 *
	 * OpenRegister's `ObjectEventSubscription` records the register/schema slugs
	 * a listener reacts to and routes dispatches through a single shared proxy,
	 * so an uninterested listener is neither constructed nor invoked. When
	 * OpenRegister is absent — Filinq carries no hard dependency on it — this
	 * degrades to the plain global registration it replaced, which is exactly
	 * the behaviour every listener had before.
	 *
	 * MUST be called from boot(), never from register(). Nextcloud enables each
	 * app's autoloader immediately before calling that app's own register()
	 * (`OC\AppFramework\Bootstrap\Coordinator::registerApps()`), so at register()
	 * time OpenRegister's classes are only autoloadable to apps that boot after
	 * it. Filinq is app 21 of 92 and OpenRegister is 52, so the class_exists()
	 * guard below was ALWAYS false there and this app silently fell back to an
	 * unfiltered registration — one of seven fleet conversions that looked
	 * successful while being inert. boot() runs only after every app's
	 * register() has completed, which makes the guard order-independent.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string $event OpenRegister event class name.
	 * @param string $listener Listener class name.
	 * @param array<string, mixed> $scope The `registers` and `schemas` slugs the listener reacts to, and the filinq
	 *                                    `appName` for log context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-connect-document-webhooks/specs/document-webhooks/spec.md#requirement-filinq-raises-four-document-events-whatever-path-wrote-the-record-req-cdw-001
	 */
	private function registerFilteredObjectListener(
		IEventDispatcher $dispatcher,
		string $event,
		string $listener,
		array $scope,
	): void {
		$subscription = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';
		if (class_exists($subscription) === true) {
			$subscription::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: $scope['registers'],
				schemas: $scope['schemas']
			);
			return;
		}

		$this->registerUnfiltered(
			dispatcher: $dispatcher,
			binding: ['event' => $event, 'listener' => $listener, 'appName' => $scope['appName']]
		);

	}//end registerFilteredObjectListener()

	/**
	 * Register a listener without the register and schema narrowing, and say so in the log.
	 *
	 * @param IEventDispatcher      $dispatcher The event dispatcher.
	 * @param array<string, string> $binding    The `event` class, the `listener` service and the `appName` for the log context.
	 *
	 * @return void
	 */
	private function registerUnfiltered(IEventDispatcher $dispatcher, array $binding): void {
		// Loud on purpose. This fallback is correct but UNFILTERED, and while it
		// was silent it was indistinguishable from a working narrowing.
		$this->logger?->warning(
			'OpenRegister ObjectEventSubscription unavailable: ' . $binding['listener']
			. ' fell back to an UNFILTERED registration for ' . $binding['event']
			. ' and will be invoked on every object write instance-wide.',
			['app' => $binding['appName']]
		);

		$dispatcher->addServiceListener($binding['event'], $binding['listener']);

	}//end registerUnfiltered()
}//end class
