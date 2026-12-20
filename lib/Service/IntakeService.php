<?php

/**
 * Intake Service
 *
 * The inbox between a channel and a case. A scanner, a shared mailbox and
 * digital post all deliver documents before anyone knows which record they
 * belong to; this service receives them, lists what is waiting, and records the
 * clerk's decision: assigned to a record, or rejected with a reason.
 *
 * The verbs live here rather than in the controller because the intake leaf on
 * another app's page reaches the same decisions over the same checks.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Event\IntakeDocumentReceivedEvent;
use OCA\Filinq\Event\Support\IntakeArrival;
use OCA\Filinq\Exception\IntakeRefusedException;
use OCA\Filinq\Kernel\Contracts\IntakeServiceInterface;
use OCA\Filinq\Service\Intake\IntakeOcrQueue;
use OCA\Filinq\Service\Support\IntakeFiling;
use OCA\Filinq\Service\Support\IntakeRouting;
use OCA\Filinq\Service\Support\IntakeSignals;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Receives, lists, assigns and rejects the documents waiting for a record.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
 */
class IntakeService implements IntakeServiceInterface {
	use ReadsCurrentUserId;

	/**
	 * Constructor.
	 *
	 * @param IntakeRepository $repository The intake document store.
	 * @param IntakeAuthorizationGate $gate The write-rights gate.
	 * @param IntakeFiling $filing File placement and the text recognition queue
	 * @param IntakeRouting $routingRules The default rules, routing and party suggestions
	 * @param IUserSession $userSession The current session.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param IntakeSignals $signals The handling deadline and the content hash of an arrival.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IntakeRepository $repository,
		private readonly IntakeAuthorizationGate $gate,
		private readonly IntakeFiling $filing,
		private readonly IntakeRouting $routingRules,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly IntakeSignals $signals,
	) {

	}//end __construct()

	/**
	 * Take in one delivered document and put it in the inbox.
	 *
	 * A second delivery under the same source reference does NOT make a second
	 * row: the first one is returned unchanged, whatever state it is in. A
	 * feeder that retries would otherwise fill the inbox with duplicates that
	 * no clerk can tell apart.
	 *
	 * @param IntakeDocumentReceivedEvent $event What the channel delivered.
	 *
	 * @return array<string, mixed> The stored intake document.
	 *
	 * @throws IntakeRefusedException When the channel is not one this app accepts.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 * @spec openspec/changes/archive/2026-09-29-intake-ocr-on-arrival/tasks.md#task-1.3
	 * @spec openspec/changes/intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-kvk-number-on-an-arrival-becomes-a-registry-suggestion-req-ibr-001
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-an-arrival-whose-content-came-before-is-marked-never-refused-req-iws-003
	 */
	public function receive(IntakeDocumentReceivedEvent $event): array {
		$channel = $event->getChannel();
		if (in_array(needle: $channel, haystack: IntakeDocumentReceivedEvent::CHANNELS, strict: true) === false) {
			throw new IntakeRefusedException(
				message: 'Unknown intake channel: ' . $channel,
				status: 400
			);
		}

		$existing = $this->previousDelivery(event: $event);
		if ($existing !== null) {
			return $existing;
		}

		$document = $this->stampedDocument(event: $event, channel: $channel);
		$document = $this->withSignals(document: $document, event: $event);

		// Reading on arrival: a scan or photo is marked `queued` before it is
		// stored and read by a background job after, so nobody has to start it.
		$stored = $this->repository->save(document: $this->filing->ocrQueue->mark(document: $document));
		$this->filing->ocrQueue->queue(document: $stored);
		// The base registry lookup runs after the save, in the background: a
		// slow registry never holds the channel's delivery (registry enrichment D1).
		$this->filing->registryQueue?->queue(document: $stored);

		return $stored;

	}//end receive()

	/**
	 * The intake document an earlier delivery under the same source reference made, if any.
	 *
	 * @param IntakeDocumentReceivedEvent $event What the channel delivered.
	 *
	 * @return array<string, mixed>|null The first intake document, or null for a first delivery.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function previousDelivery(IntakeDocumentReceivedEvent $event): ?array {
		$existing = $this->repository->findBySourceRef(sourceRef: $event->getSourceRef());
		if ($existing === null) {
			return null;
		}

		$this->logger->info(
			message: '[IntakeService] the channel delivered this document before, keeping the first intake document',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'sourceRef' => $event->getSourceRef(),
				'uuid' => ($existing['uuid'] ?? ''),
			]
		);

		return $existing;

	}//end previousDelivery()

	/**
	 * The new intake document with the routing defaults stamped and a party suggestion.
	 *
	 * @param IntakeDocumentReceivedEvent $event   What the channel delivered.
	 * @param string                      $channel The accepted channel.
	 *
	 * @return array<string, mixed> The document, not yet stored.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function stampedDocument(IntakeDocumentReceivedEvent $event, string $channel): array {
		$document = $this->documentFrom(event: $event);
		$fileId = $event->getFileId();

		// STAMPED BEFORE ANYTHING ELSE LOOKS AT IT. The defaults are a decision
		// somebody wrote down; a classifier's guess arrives later and is offered
		// beside the stamped value, never over it.
		$document = $this->routingRules->defaults->stamp(
			document: $document,
			channel: $channel,
			sender: $event->getSender()
		);

		if ($fileId !== null) {
			$document['partySuggestion'] = $this->routingRules->parties->suggestFor(fileId: $fileId);
		}

		return $document;

	}//end stampedDocument()

	/**
	 * The handling deadline and, when the file can be read, the content hash.
	 *
	 * Runs after the `sourceRef` skip, so a re-delivery never reaches it. A
	 * file whose bytes came before is marked with `duplicateOf`; the arrival
	 * is never refused for it, because two identical files may belong to two
	 * cases and the registrar decides.
	 *
	 * @param array<string, mixed>        $document The document being taken in.
	 * @param IntakeDocumentReceivedEvent $event    What the channel delivered.
	 *
	 * @return array<string, mixed> The document with its signals.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-every-waiting-document-has-a-handling-deadline-req-iws-001
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-an-arrival-whose-content-came-before-is-marked-never-refused-req-iws-003
	 */
	private function withSignals(array $document, IntakeDocumentReceivedEvent $event): array {
		$document['handlingDeadline'] = $this->signals->deadlines->deadlineFor(
			channel: $event->getChannel(),
			sender: $event->getSender(),
			receivedAt: (string)$document['receivedAt']
		);

		$fileId = $event->getFileId();
		if ($fileId === null) {
			return $document;
		}

		$contentHash = $this->signals->hasher->hashOf(fileId: $fileId);
		if ($contentHash === null) {
			return $document;
		}

		$document['contentHash'] = $contentHash;
		$earlier = $this->repository->findByContentHash(contentHash: $contentHash);
		if ($earlier !== null && ($earlier['uuid'] ?? '') !== '') {
			$document['duplicateOf'] = (string)$earlier['uuid'];
		}

		return $document;

	}//end withSignals()

	/**
	 * The inbox row a delivery starts as, before defaults are stamped on it.
	 *
	 * @param IntakeDocumentReceivedEvent $event What the channel delivered.
	 *
	 * @return array<string, mixed> The intake document.
	 */
	private function documentFrom(IntakeDocumentReceivedEvent $event): array {
		$document = [
			'channel' => $event->getChannel(),
			'subject' => $event->getSubject(),
			'sender' => $event->getSender(),
			'receivedAt' => ($event->getReceivedAt() ?? $this->now()),
			'fileName' => $event->getFileName(),
			'sourceRef' => $event->getSourceRef(),
			'status' => IntakeRepository::STATUS_RECEIVED,
		];

		if ($event->getFileId() !== null) {
			$document['file'] = $event->getFileId();
		}

		if ($event->getArrivedWith() !== '') {
			$document['arrivedWith'] = $event->getArrivedWith();
		}

		return $document;

	}//end documentFrom()

	/**
	 * Take in a message and everything that came attached to it.
	 *
	 * Each attachment is an intake document of its own naming the message it
	 * arrived with. Folding attachments into the message would lose exactly the
	 * case that matters: one attachment often belongs to a different record
	 * from the letter it came with, and a folded attachment has no way to say
	 * so.
	 *
	 * @param IntakeDocumentReceivedEvent $message What the channel delivered as the message.
	 * @param array<int, IntakeDocumentReceivedEvent> $attachments What came with it.
	 *
	 * @return array<int, array<string, mixed>> The message first, then its attachments.
	 *
	 * @throws IntakeRefusedException When a channel is not one this app accepts.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function receiveMessage(IntakeDocumentReceivedEvent $message, array $attachments = []): array {
		$stored = $this->receive(event: $message);
		$documents = [$stored];
		$messageUuid = (string)($stored['uuid'] ?? '');

		foreach ($attachments as $attachment) {
			$documents[] = $this->receive(
				event: new IntakeDocumentReceivedEvent(
					channel: $attachment->getChannel(),
					fileId: $attachment->getFileId(),
					fileName: $attachment->getFileName(),
					subject: $attachment->getSubject(),
					sender: $attachment->getSender(),
					arrival: new IntakeArrival(
						sourceRef: $attachment->getSourceRef(),
						receivedAt: $attachment->getReceivedAt(),
						arrivedWith: $messageUuid
					)
				)
			);
		}

		return $documents;

	}//end receiveMessage()

	/**
	 * Everything that arrived with one message, the message excluded.
	 *
	 * @param string $uuid The message's intake document.
	 *
	 * @return array<int, array<string, mixed>> The attachments.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function attachmentsOf(string $uuid): array {
		return $this->repository->findArrivedWith(uuid: $uuid);

	}//end attachmentsOf()

	/**
	 * The worklist of documents taken back off a record.
	 *
	 * @return array<int, array<string, mixed>> The detached documents.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function listDetached(): array {
		return $this->repository->findByStatus(status: IntakeRepository::STATUS_DETACHED);

	}//end listDetached()

	/**
	 * Everything waiting for a clerk.
	 *
	 * @return array<int, array<string, mixed>> The waiting documents.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	public function listWaiting(): array {
		return $this->repository->findWaiting();

	}//end listWaiting()

	/**
	 * Move a waiting document's handling deadline, with the reason it moved.
	 *
	 * @param string $uuid     The intake document.
	 * @param string $deadline The new deadline (Y-m-d).
	 * @param string $reason   Why it moved.
	 *
	 * @return array<string, mixed> The document.
	 *
	 * @throws IntakeRefusedException When the reason is missing, the date is not
	 *                                a date, the document left the inbox, or the
	 *                                registrar may not write the intake register.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-every-waiting-document-has-a-handling-deadline-req-iws-001
	 */
	public function changeDeadline(string $uuid, string $deadline, string $reason): array {
		$reason = trim($reason);
		if ($reason === '') {
			throw new IntakeRefusedException(
				message: 'Moving a deadline says why it moved.',
				status: 400
			);
		}

		$parts = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $deadline, $parts) !== 1
			|| checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false
		) {
			throw new IntakeRefusedException(
				message: 'A deadline is a date written as YYYY-MM-DD.',
				status: 400
			);
		}

		$document = $this->waiting(uuid: $uuid);
		$this->requireWrite(register: IntakeRepository::REGISTER, schema: IntakeRepository::SCHEMA);

		$document['handlingDeadline'] = $deadline;
		$document['deadlineReason'] = $reason;

		return $this->repository->save(document: $document, uuid: $uuid);

	}//end changeDeadline()

	/**
	 * Assign one waiting document to a record.
	 *
	 * @param string $uuid The intake document.
	 * @param array<string, mixed> $target The record, as `register`, `schema` and `id`,
	 *                                     optionally with the `declaringApp` and
	 *                                     `typeReference` the routing is declared against.
	 * This assigns the one document. To take everything that arrived with it
	 * along, call {@see assignWithAttachments()}.
	 *
	 * @return array<string, mixed> The assigned document.
	 *
	 * @throws IntakeRefusedException When the target is incomplete, the document
	 *                                has already left the inbox, or the clerk may
	 *                                not write one of the two schemas.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function assign(string $uuid, array $target): array {
		[$register, $schema, $id] = $this->assignmentTarget(target: $target);

		$document = $this->waiting(uuid: $uuid);
		$this->requireWrite(register: IntakeRepository::REGISTER, schema: IntakeRepository::SCHEMA);
		if ($this->gate->mayFileOnto(register: $register, schema: $schema, id: $id) === false) {
			throw new IntakeRefusedException(
				message: 'You may not file a document onto this record.',
				status: 403
			);
		}

		$placedAt = $this->filing->placement->place(
			fileId: (int)($document['file'] ?? 0),
			register: $register,
			schema: $schema,
			id: $id
		);

		$document = $this->routingRules->routing->apply(
			document: $this->markedAssigned(document: $document, assignedTo: ['register' => $register, 'schema' => $schema, 'id' => $id], placedAt: $placedAt),
			declaringApp: trim((string)($target['declaringApp'] ?? '')),
			typeReference: trim((string)($target['typeReference'] ?? ''))
		);

		$assigned = $this->repository->save(document: $document, uuid: $uuid);

		$arrivedWith = trim((string)($document['arrivedWith'] ?? ''));
		if ($arrivedWith !== '') {
			$this->noteOnMessage(messageUuid: $arrivedWith, attachmentUuid: $uuid, target: $target);
		}

		return $assigned;

	}//end assign()

	/**
	 * The record an assignment goes to, as register, schema and id; all three are required.
	 *
	 * @param array<string, mixed> $target The assignment target.
	 *
	 * @return array{0: string, 1: string, 2: string} Register, schema and id.
	 *
	 * @throws IntakeRefusedException When one of the three is missing (400).
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function assignmentTarget(array $target): array {
		$register = trim((string)($target['register'] ?? ''));
		$schema = trim((string)($target['schema'] ?? ''));
		$id = trim((string)($target['id'] ?? ''));

		if ($register === '' || $schema === '' || $id === '') {
			throw new IntakeRefusedException(
				message: 'An assignment names the register, the schema and the id of the record it goes to.',
				status: 400
			);
		}

		return [$register, $schema, $id];

	}//end assignmentTarget()

	/**
	 * The document marked assigned: where to, by whom, when, and where its file now sits.
	 *
	 * @param array<string, mixed>  $document   The waiting document.
	 * @param array<string, string> $assignedTo The record, as register, schema and id.
	 * @param string|null           $placedAt   The file's new path, or null when it did not move.
	 *
	 * @return array<string, mixed> The assigned document.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function markedAssigned(array $document, array $assignedTo, ?string $placedAt): array {
		$document['assignedTo'] = $assignedTo;
		$document['assignedBy'] = $this->currentUserId();
		$document['assignedAt'] = $this->now();
		$document['status'] = IntakeRepository::STATUS_ASSIGNED;
		if ($placedAt !== null) {
			$document['filePath'] = $placedAt;
		}

		return $document;

	}//end markedAssigned()

	/**
	 * Assign one waiting document and everything that arrived with it.
	 *
	 * The message is assigned first, so a refusal on the message itself stops
	 * before any attachment moves. An attachment that has already left the
	 * inbox is skipped rather than assigned twice.
	 *
	 * @param string $uuid The intake document of the message.
	 * @param array<string, mixed> $target The record, as `register`, `schema` and `id`,
	 *                                     optionally with the `declaringApp` and
	 *                                     `typeReference` the routing is declared against.
	 *
	 * @return array<string, mixed> The assigned message.
	 *
	 * @throws IntakeRefusedException When the message itself cannot be assigned.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function assignWithAttachments(string $uuid, array $target): array {
		$assigned = $this->assign(uuid: $uuid, target: $target);

		foreach ($this->repository->findArrivedWith(uuid: $uuid) as $attachment) {
			$attachmentUuid = (string)($attachment['uuid'] ?? '');
			if ($attachmentUuid === '' || (string)($attachment['status'] ?? '') !== IntakeRepository::STATUS_RECEIVED) {
				continue;
			}

			$this->assign(uuid: $attachmentUuid, target: $target);
		}

		return $assigned;

	}//end assignWithAttachments()

	/**
	 * Note on a message that one of its attachments went somewhere.
	 *
	 * An attachment assigned on its own is the interesting case: the letter
	 * goes to one record and one of its bijlagen to another. Both records say
	 * so, because a reader of either one would otherwise have to guess.
	 *
	 * @param string $messageUuid The message's intake document.
	 * @param string $attachmentUuid The attachment's intake document.
	 * @param array<string, mixed> $target Where the attachment went.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function noteOnMessage(string $messageUuid, string $attachmentUuid, array $target): void {
		$message = $this->repository->findByUuid(uuid: $messageUuid);
		if ($message === null) {
			return;
		}

		$notes = [];
		if (isset($message['attachmentNotes']) === true && is_array($message['attachmentNotes']) === true) {
			$notes = $message['attachmentNotes'];
		}

		$notes[] = [
			'attachment' => $attachmentUuid,
			'assignedTo' => [
				'register' => (string)($target['register'] ?? ''),
				'schema' => (string)($target['schema'] ?? ''),
				'id' => (string)($target['id'] ?? ''),
			],
			'assignedBy' => $this->currentUserId(),
			'assignedAt' => $this->now(),
		];

		$message['attachmentNotes'] = $notes;
		$this->repository->save(document: $message, uuid: $messageUuid);

	}//end noteOnMessage()

	/**
	 * Reject one waiting document, with the reason it was rejected for.
	 *
	 * @param string $uuid The intake document.
	 * @param string $reason Why it does not belong here.
	 *
	 * @return array<string, mixed> The rejected document.
	 *
	 * @throws IntakeRefusedException When there is no reason, the document has
	 *                                already left the inbox, or the clerk may not
	 *                                write the intake register.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	public function reject(string $uuid, string $reason): array {
		$reason = trim($reason);
		if ($reason === '') {
			throw new IntakeRefusedException(
				message: 'A rejection says why the document does not belong here.',
				status: 400
			);
		}

		$document = $this->waiting(uuid: $uuid);
		$this->requireWrite(register: IntakeRepository::REGISTER, schema: IntakeRepository::SCHEMA);

		return $this->repository->save(document: $this->rejected(document: $document, reason: $reason), uuid: $uuid);

	}//end reject()

	/**
	 * The document marked rejected, by the current user, now.
	 *
	 * @param array<string, mixed> $document The waiting document.
	 * @param string               $reason   Why it does not belong here.
	 *
	 * @return array<string, mixed> The document with its rejection.
	 */
	private function rejected(array $document, string $reason): array {
		$document['rejectReason'] = $reason;
		$document['rejectedBy'] = $this->currentUserId();
		$document['rejectedAt'] = $this->now();
		$document['status'] = IntakeRepository::STATUS_REJECTED;

		return $document;

	}//end rejected()

	/**
	 * Read one document that is still waiting, or refuse.
	 *
	 * @param string $uuid The intake document.
	 *
	 * @return array<string, mixed> The waiting document.
	 *
	 * @throws IntakeRefusedException When it does not exist or has already left the inbox.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function waiting(string $uuid): array {
		$document = $this->repository->findByUuid(uuid: $uuid);
		if ($document === null) {
			throw new IntakeRefusedException(
				message: 'This document is not in the intake inbox.',
				status: 404
			);
		}

		$status = (string)($document['status'] ?? '');
		// A DETACHED document is waiting again. It came back off a record with
		// a reason, and the whole point of the worklist is that a clerk can act
		// on it, so treating it as "already left the inbox" would strand it.
		if (in_array($status, [IntakeRepository::STATUS_RECEIVED, IntakeRepository::STATUS_DETACHED], true) === false) {
			throw new IntakeRefusedException(
				message: 'This document has already left the inbox: it is ' . $status . '.',
				status: 409
			);
		}

		return $document;

	}//end waiting()

	/**
	 * Refuse the caller when they may not write this schema.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return void
	 *
	 * @throws IntakeRefusedException When the write is not allowed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function requireWrite(string $register, string $schema): void {
		if ($this->gate->mayWrite(register: $register, schema: $schema) === true) {
			return;
		}

		throw new IntakeRefusedException(
			message: 'You may not write ' . $schema . ' in ' . $register . '.',
			status: 403
		);

	}//end requireWrite()

	/**
	 * Now, in ISO 8601.
	 *
	 * @return string The timestamp.
	 *
	 * @spec exclude Clock accessor with no behaviour of its own.
	 */
	private function now(): string {
		return gmdate(DATE_ATOM);

	}//end now()
}//end class
