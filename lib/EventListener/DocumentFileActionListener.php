<?php

/**
 * Writes a document's file actions into its audit trail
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
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Event\Webhook\DocumentSignedEvent;
use OCA\Filinq\Kernel\Contracts\DocumentActionAuditInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\AbstractNodeEvent;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Share\Events\ShareCreatedEvent;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns Nextcloud's file events into document actions: a written file is
 * edited, a file about to be deleted is deleted, a new share is shared. A
 * completed signing request is signed: every signing provider ends in the
 * request's `complete` transition, which filinq turns into
 * {@see DocumentSignedEvent} whatever path wrote it, so one listener writes
 * one entry per completed signing.
 *
 * Reads are not listened to: Nextcloud raises a read for every preview,
 * thumbnail and sync, which would bury the trail. Opening and downloading are
 * written by the endpoints that serve them.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
 */
class DocumentFileActionListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param DocumentActionAuditInterface $audit  The document trail.
	 * @param LoggerInterface     $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentActionAuditInterface $audit,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Write the action of this event on the file it is about, when that file is a document.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	public function handle(Event $event): void {
		try {
			[$fileId, $action, $context] = $this->actionOf(event: $event);
			if ($fileId > 0) {
				$this->audit->record(fileId: $fileId, action: $action, context: $context);
			}
		} catch (Throwable $e) {
			// A file action must never fail because its trail could not be written.
			$this->logger->warning(
				message: '[DocumentFileActionListener] a file action could not be audited',
				context: ['event' => $event::class, 'error' => $e->getMessage()]
			);
		}

	}//end handle()

	/**
	 * The file id, action and context of an event; file id 0 for an event about no file.
	 *
	 * @param Event $event The event.
	 *
	 * @return array{0: int, 1: string, 2: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	private function actionOf(Event $event): array {
		if ($event instanceof DocumentSignedEvent) {
			return $this->signedOf(event: $event);
		}

		if ($event instanceof ShareCreatedEvent) {
			return $this->sharedOf(event: $event);
		}

		if ($event instanceof AbstractNodeEvent) {
			return $this->nodeActionOf(event: $event);
		}

		return [0, '', []];

	}//end actionOf()

	/**
	 * The shared file of a share event; a shared folder is not a document action.
	 *
	 * @param ShareCreatedEvent $event The share event.
	 *
	 * @return array{0: int, 1: string, 2: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	private function sharedOf(ShareCreatedEvent $event): array {
		$share = $event->getShare();
		if ($share->getNodeType() !== 'file') {
			return [0, '', []];
		}

		return [$share->getNodeId(), 'shared', []];

	}//end sharedOf()

	/**
	 * The edited or deleted file of a node event; other node events and folders are no document action.
	 *
	 * @param AbstractNodeEvent $event The node event.
	 *
	 * @return array{0: int, 1: string, 2: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	private function nodeActionOf(AbstractNodeEvent $event): array {
		$action = $this->nodeActionName(event: $event);
		if ($action === '') {
			return [0, '', []];
		}

		$node = $event->getNode();
		if (($node instanceof File) === false) {
			return [0, '', []];
		}

		return [(int) $node->getId(), $action, []];

	}//end nodeActionOf()

	/**
	 * The audit action of a node event: edited, deleted, or '' for any other node event.
	 *
	 * @param AbstractNodeEvent $event The node event.
	 *
	 * @return string The action name.
	 *
	 * @spec exclude Helper of nodeActionOf(); the behaviour is specified there.
	 */
	private function nodeActionName(AbstractNodeEvent $event): string {
		if ($event instanceof NodeWrittenEvent) {
			return 'edited';
		}

		if ($event instanceof BeforeNodeDeletedEvent) {
			return 'deleted';
		}

		return '';

	}//end nodeActionName()

	/**
	 * The signed file of a completed signing request, with the request and level.
	 *
	 * @param DocumentSignedEvent $event The signed event.
	 *
	 * @return array{0: int, 1: string, 2: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-register/spec.md#requirement-every-action-on-a-document-is-in-its-audit-trail-req-scr-007
	 */
	private function signedOf(DocumentSignedEvent $event): array {
		$payload = $event->getPayload();
		$fileId  = ($payload['document']['fileId'] ?? null);
		if (is_numeric($fileId) === false) {
			return [0, '', []];
		}

		return [
			(int) $fileId,
			'signed',
			['signingRequestId' => ($payload['signingRequestId'] ?? null), 'signatureLevel' => ($payload['signatureLevel'] ?? null)],
		];

	}//end signedOf()
}//end class
