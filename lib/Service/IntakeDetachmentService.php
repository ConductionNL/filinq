<?php

/**
 * Intake Detachment Service
 *
 * Takes a document off the record it was filed on and puts it back on the
 * worklist, carrying the reason and the person who detached it. A document
 * removed from a case used to land nowhere: it was off the case and in nobody's
 * list, and the only trace was the file itself.
 *
 * A document that never had an intake record gets one HERE, in `detached`.
 * Uploads straight onto a record are the common case, and refusing to detach
 * them because they never passed through the inbox would make the worklist
 * useless exactly where it is needed.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Exception\IntakeRefusedException;
use OCA\Filinq\Kernel\Contracts\IntakeDetachmentServiceInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Returns a filed document to the worklist, with the reason it came back.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 */
class IntakeDetachmentService implements IntakeDetachmentServiceInterface {
	use ReadsCurrentUserId;

	/**
	 * Constructor.
	 *
	 * @param IntakeRepository $repository The intake document store.
	 * @param IntakeAuthorizationGate $gate The write-rights gate.
	 * @param IUserSession $userSession The current session.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IntakeRepository $repository,
		private readonly IntakeAuthorizationGate $gate,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Take one document off the record it is filed on.
	 *
	 * @param int $fileId The Nextcloud file id of the document.
	 * @param string $reason Why it does not belong on that record.
	 * @param string $documentName The document's name, for a record that has to be created here.
	 *
	 * @return array<string, mixed> The intake document, now on the worklist.
	 *
	 * @throws IntakeRefusedException When there is no reason, or the user may not write the intake register.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function detach(int $fileId, string $reason, string $documentName = ''): array {
		$reason = trim($reason);
		$this->refuseUnlessAllowed(reason: $reason);

		$existing = $this->repository->findByFile(fileId: $fileId);
		if ($existing === null) {
			$this->logger->info(
				message: '[IntakeDetachmentService] the document never passed through the inbox, giving it a record now',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId]
			);
		}

		$document = ($existing ?? $this->recordFor(fileId: $fileId, documentName: $documentName));
		$uuid = $this->uuidOf(document: $existing);
		if ($uuid === null) {
			[$document, $uuid] = $this->recordAsAssigned(document: $document);
		}

		$document['status'] = IntakeRepository::STATUS_DETACHED;
		$document['detachReason'] = $reason;
		$document['detachedBy'] = $this->currentUserId();
		$document['detachedAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return $this->repository->save(document: $document, uuid: $uuid);

	}//end detach()

	/**
	 * Refuse a detach without a reason, or by a user who may not write the intake register.
	 *
	 * @param string $reason The trimmed reason.
	 *
	 * @return void
	 *
	 * @throws IntakeRefusedException When there is no reason, or the user may not write the intake register.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function refuseUnlessAllowed(string $reason): void {
		if ($reason === '') {
			throw new IntakeRefusedException(
				message: 'Detaching a document says why it does not belong on that record.',
				status: 400
			);
		}

		$this->refuseUnlessWriter();

	}//end refuseUnlessAllowed()

	/**
	 * Refuse a user who may not write the intake register.
	 *
	 * @return void
	 *
	 * @throws IntakeRefusedException When the user may not write the intake register.
	 */
	private function refuseUnlessWriter(): void {
		if ($this->gate->mayWrite(register: IntakeRepository::REGISTER, schema: IntakeRepository::SCHEMA) === false) {
			throw new IntakeRefusedException(message: 'You may not write the intake register.', status: 403);
		}

	}//end refuseUnlessWriter()

	/**
	 * Store a new intake record the way the lifecycle lets it reach `detached`.
	 *
	 * OpenRegister starts a new intake document in `received` and refuses any
	 * other state on create, and `detach` leaves only from `assigned`. A
	 * document taken off a record was on that record, so its new intake
	 * record is created `received` and then recorded `assigned`; the caller
	 * then detaches it. Writing `detached` straight away answered 500 on a
	 * live run (25 Nov 2026).
	 *
	 * @param array<string, mixed> $document The record to create.
	 *
	 * @return array{0: array<string, mixed>, 1: string|null} The stored record and its uuid.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function recordAsAssigned(array $document): array {
		$document['status'] = IntakeRepository::STATUS_RECEIVED;
		$created = $this->repository->save(document: $document, uuid: null);
		$uuid = $this->uuidOf(document: $created);

		$created['status'] = IntakeRepository::STATUS_ASSIGNED;
		$assigned = $this->repository->save(document: $created, uuid: $uuid);

		return [$assigned, $uuid];

	}//end recordAsAssigned()

	/**
	 * The intake record for a document that never passed through the inbox.
	 *
	 * @param int $fileId The Nextcloud file id of the document.
	 * @param string $documentName The document's name.
	 *
	 * @return array<string, mixed> The record, before the detachment is stamped on it.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function recordFor(int $fileId, string $documentName): array {
		return [
			'channel' => 'scan',
			'subject' => $documentName,
			'sender' => '',
			'receivedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'file' => $fileId,
			'fileName' => $documentName,
			'sourceRef' => 'detached-' . $fileId,
		];

	}//end recordFor()

	/**
	 * The uuid to write under: the existing record's, or null to create one.
	 *
	 * An existing record with a blank uuid is written as a create, not as an
	 * update against the empty string.
	 *
	 * @param array<string, mixed>|null $document The record found, or null when there was none.
	 *
	 * @return string|null The uuid, or null.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function uuidOf(?array $document): ?string {
		$uuid = trim((string)($document['uuid'] ?? ''));
		if ($uuid === '') {
			return null;
		}

		return $uuid;

	}//end uuidOf()
}//end class
