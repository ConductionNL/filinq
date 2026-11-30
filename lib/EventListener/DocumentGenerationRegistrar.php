<?php

/**
 * Filinq Document Generation Registrar
 *
 * Wires Filinq's published document-generation contract: the
 * `filinq.generate-document` node on OpenRegister's flow catalogue, and the
 * DocumentGenerationRequestedEvent command other apps dispatch. Called from
 * RegistrationBootstrap::register(), which Application::register() delegates
 * to.
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCA\Filinq\Event\DocumentStampRequestedEvent;
use OCA\Filinq\Flow\FilinqFlowNodeListener;
use OCA\Filinq\Flow\RegisterFlowOperationsListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\WorkflowEngine\Events\LoadSettingsScriptsEvent;
use OCP\WorkflowEngine\Events\RegisterOperationsEvent;

/**
 * Registers the flow-node listener and the generation command listener.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
 */
class DocumentGenerationRegistrar {

	/**
	 * OpenRegister's node-registration event, as a string literal on purpose.
	 *
	 * During Filinq's own register() the `OCA\OpenRegister\` prefix is not on
	 * the autoloader yet, so the class cannot be probed here and must not be
	 * resolved. It does not need to be: the dispatcher keys listeners by name,
	 * so with OpenRegister absent the name is simply never dispatched and
	 * Filinq boots exactly as before.
	 *
	 * @var string
	 */
	public const FLOW_NODES_EVENT = 'OCA\\OpenRegister\\Service\\Flow\\RegisterFlowNodesEvent';

	/**
	 * Register the listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
	 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md#2-backend
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md#requirement-filinq-takes-a-scanned-batch-that-integriqs-watched-folder-hands-over-req-scw-001
	 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: self::FLOW_NODES_EVENT,
			listener: FilinqFlowNodeListener::class
		);

		$context->registerEventListener(
			event: DocumentGenerationRequestedEvent::class,
			listener: DocumentGenerationRequestedListener::class
		);

		// Cross-app stamping (work-stamp-text-on-every-page): a sibling app
		// dispatches DocumentStampRequestedEvent with a PDF and a text and
		// reads the PDF with the text on every page back from the event.
		$context->registerEventListener(
			event: DocumentStampRequestedEvent::class,
			listener: DocumentStampRequestedListener::class
		);

		// Nextcloud Flow (flow-operations): the four file operations, and the
		// script that renders their options in the Flow rule builder.
		$context->registerEventListener(
			event: RegisterOperationsEvent::class,
			listener: RegisterFlowOperationsListener::class
		);
		$context->registerEventListener(
			event: LoadSettingsScriptsEvent::class,
			listener: RegisterFlowOperationsListener::class
		);

		// Agent edits to an open document (edit-through-the-open-editor): the
		// relay that applies them through the editor, on the editor's pages.
		$context->registerEventListener(
			event: BeforeTemplateRenderedEvent::class,
			listener: EditorRelayScriptListener::class
		);

		// Vendor renders (template-engine-renders-through-a-vendor): integriq
		// reports how a render it handed to a vendor ended; keyed by name so
		// filinq boots without integriq.
		$context->registerEventListener(
			event: VendorRenderedListener::RENDERED_EVENT,
			listener: VendorRenderedListener::class
		);

		// Watched-folder scan intake (scan-intake-from-a-watched-folder):
		// integriq hands a scanned batch over; keyed by name so filinq boots
		// without integriq, and the listener checks the class before reading it.
		$context->registerEventListener(
			event: WatchedFileArrivedListener::ARRIVED_EVENT,
			listener: WatchedFileArrivedListener::class
		);

	}//end register()
}//end class
