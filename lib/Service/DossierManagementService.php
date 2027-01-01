<?php

/**
 * Dossier Management Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Index and detail aggregation for the dossier surface, plus the membership
 * operations behind it: create, rename (with bound-folder sync), link and
 * unlink documents, and lifecycle transitions.
 *
 * MEMBERSHIP IS A UNION, NOT A FOLDER. A dossier keeps a bound home folder
 * (`@self.folder`) as the physical home of the files it owns, but membership
 * is the deduplicated union of that folder's files and the explicit
 * `documents[]` references — so one document can belong to several dossiers
 * without being copied. A reference whose target is gone or unreadable is
 * surfaced as a visible marker and never silently dropped: a dossier that
 * quietly lists four of its five documents is worse than one that says the
 * fifth is missing.
 *
 * WRITES ARE FULL-PAYLOAD. OpenRegister saves are PUT-semantic, so every
 * update here carries the whole object forward. A rename that posted only
 * `name` would null `bases`, `checkedOn`, `status` and `documents`.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Closure;
use OCA\Filinq\Kernel\Contracts\DossierManagementServiceInterface;
use OCA\Filinq\Service\LegalHold\LegalHoldFanOut;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Aggregates and mutates dossiers for the dossier-management surface.
 *
 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The aggregation deliberately
 *     wires existing capabilities (bases, folder enumeration, batch state,
 *     anonymisation links) rather than reimplementing any of them.
 */
class DossierManagementService implements DossierManagementServiceInterface {

	/**
	 * The register every filinq schema lives in.
	 *
	 * Aliased rather than repeated: DossierObjectReader owns the definition
	 * now that three classes read it, and a second literal here is a second
	 * thing to forget when the register moves.
	 *
	 * @var string
	 */
	private const REGISTER = DossierObjectReader::REGISTER;

	/**
	 * The dossier schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA = DossierObjectReader::SCHEMA;

	/**
	 * The status a dossier without one is read as.
	 *
	 * `status` is optional and existing objects were deliberately not
	 * migrated, so absence is a value with a meaning, not missing data.
	 *
	 * @var string
	 */
	public const DEFAULT_STATUS = DossierObjectReader::DEFAULT_STATUS;

	/**
	 * The declared lifecycle, mirroring `x-openregister-lifecycle` on the schema.
	 *
	 * Mirrored, not owned: OpenRegister's guard is the authority and rejects an
	 * out-of-order write regardless of what this map says. It exists so the UI
	 * can offer only the legal targets instead of offering all five and letting
	 * the operator discover the rule by being refused.
	 *
	 * @var array<string, list<string>>
	 */
	private const TRANSITIONS = [
		'open' => ['in-review'],
		'in-review' => ['processed', 'open'],
		'processed' => ['published', 'closed'],
		'published' => ['closed'],
		'closed' => [],
	];

	/**
	 * Constructor.
	 *
	 * @param DossierObjectRepository $repository Dossier object + folder resolution.
	 * @param DossierFileService $files The filesystem half: home folders and file nodes.
	 * @param DossierContextService $context The live context a dossier is shown with.
	 * @param DossierObjectReader $reader Object-shape reading.
	 * @param LoggerInterface $logger Logger.
	 * @param LegalHoldFanOut $holds Whether the dossier is under a legal hold.
	 */
	public function __construct(
		private readonly DossierObjectRepository $repository,
		private readonly DossierFileService $files,
		private readonly DossierContextService $context,
		private readonly DossierObjectReader $reader,
		private readonly LoggerInterface $logger,
		private readonly LegalHoldFanOut $holds,
	) {

	}//end __construct()

	/**
	 * Every dossier the caller can read, with its live context.
	 *
	 * @return array<int, array<string, mixed>> Index rows.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function index(): array {
		$objectService = $this->requireObjectService();

		$objects = $this->reader->findAllOf(objectService: $objectService, schema: self::SCHEMA);

		$rows = [];
		foreach ($objects as $object) {
			$row = $this->rowOf(object: $object);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;

	}//end index()

	/**
	 * One dossier as an index row, or null when the object has no uuid.
	 *
	 * @param mixed $object The dossier object.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	private function rowOf(mixed $object): ?array {
		$payload = $this->reader->payloadOf(object: $object);
		$uuid    = $this->reader->uuidOf(object: $object, payload: $payload);
		if ($uuid === '') {
			return null;
		}

		$members = $this->context->members(object: $object, payload: $payload);

		return ['id' => $uuid] + $this->headOf(payload: $payload) + $this->basesOf(payload: $payload) + [
			'status' => $this->reader->statusOf(payload: $payload),
			'checkedOn' => (string)($payload['checkedOn'] ?? ''),
			'documentCount' => count($members['documents']),
			'missingCount' => $members['missing'],
		];

	}//end rowOf()

	/**
	 * The resolved legal bases of a dossier, and their labels as one text.
	 *
	 * @param array<string, mixed> $payload The dossier payload.
	 *
	 * @return array{bases: array<int, array<string, mixed>>, basesText: string} The bases.
	 */
	private function basesOf(array $payload): array {
		$bases = $this->context->resolveBases(payload: $payload);

		return ['bases' => $bases, 'basesText' => implode(', ', array_column($bases, 'label'))];

	}//end basesOf()

	/**
	 * The name and description of a dossier.
	 *
	 * @param array<string, mixed> $payload The dossier payload.
	 *
	 * @return array{name: string, description: string} The head.
	 */
	private function headOf(array $payload): array {
		return ['name' => (string)($payload['name'] ?? ''), 'description' => (string)($payload['description'] ?? '')];

	}//end headOf()

	/**
	 * One dossier with its documents, grondslagen, batch runs and publication state.
	 *
	 * @param string $dossierId The dossier object UUID.
	 *
	 * @return array<string, mixed> The aggregated dossier.
	 *
	 * @throws RuntimeException When the caller cannot read the dossier.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 * @spec openspec/specs/companion-page-context/spec.md#requirement-the-dossier-detail-names-its-home-folder-req-ckod-002
	 */
	public function detail(string $dossierId): array {
		$object = $this->requireReadable(dossierId: $dossierId);
		$payload = $this->reader->payloadOf(object: $object);
		$status = $this->reader->statusOf(payload: $payload);
		$folder = $this->files->homeFolder(object: $object, payload: $payload);

		// The dossier's home folder, so the AI companion can scope a question
		// to it (hermiq chat-about-a-document-cites-its-sources, task 5);
		// null when the dossier has none.
		return ['id' => $dossierId, 'folderId' => $folder?->getId()] + $this->headOf(payload: $payload) + [
			'status' => $status,
			'availableTransitions' => (self::TRANSITIONS[$status] ?? []),
			'checkedOn' => (string)($payload['checkedOn'] ?? ''),
			'bases' => $this->context->resolveBases(payload: $payload),
			'documents' => $this->context->members(object: $object, payload: $payload)['documents'],
			'batchRuns' => $this->context->batchRuns(object: $object, payload: $payload),
		] + $this->publicationAndCapabilities();

	}//end detail()

	/**
	 * The publication state and the optional capabilities the detail reports.
	 *
	 * Presence gates. Each optional capability is HIDDEN when absent, never
	 * offered-and-broken: a "mark as checked" action that 404s is worse than
	 * no action at all. Both are in-app capabilities that have not shipped yet
	 * (anonymization-review-workbench, woo-publicatie-pipeline), so they are
	 * reported absent from the one place that decides it. When either lands,
	 * flip it here and the detail picks it up.
	 *
	 * @return array<string, mixed> The publication and the capabilities.
	 */
	private function publicationAndCapabilities(): array {
		$publication = $this->context->publication();

		return ['publication' => $publication, 'capabilities' => ['reviewWorkbench' => false, 'publicationPipeline' => $publication['installed']]];

	}//end publicationAndCapabilities()

	/**
	 * Create a dossier bound to a home folder.
	 *
	 * @param string $name The dossier name; also the home-folder name.
	 * @param string $description Optional free text.
	 * @param array<int, string> $bases Grondslag slugs.
	 *
	 * @return array<string, mixed> The created dossier's detail shape.
	 *
	 * @throws RuntimeException When the name is empty or the save fails.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function create(string $name, string $description = '', array $bases = []): array {
		$name = trim($name);
		if ($name === '') {
			throw new RuntimeException('A dossier needs a name.', 400);
		}

		$objectService = $this->requireObjectService();
		$folder = $this->files->createHomeFolder(name: $name);

		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA));
		$dossier = $this->newDossier(fields: compact('name', 'description', 'bases'), folderId: $folder->getId());
		$saved   = $objectService->saveObject(object: $dossier, options: $options);

		$payload = $this->reader->payloadOf(object: $saved);

		return $this->detail(dossierId: $this->reader->uuidOf(object: $saved, payload: $payload));

	}//end create()

	/**
	 * The object a new dossier is saved as.
	 *
	 * @param array{name: string, description: string, bases: array<int, mixed>} $fields   The trimmed name, the
	 *                                                                                description and the legal bases.
	 * @param int                                                              $folderId The dossier's home folder.
	 *
	 * @return array<string, mixed> The object.
	 */
	private function newDossier(array $fields, int $folderId): array {
		return [
			'@self' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'folder' => $folderId],
			'name' => $fields['name'],
			'description' => $fields['description'],
			'bases' => array_values($fields['bases']),
			'documents' => [],
				// Written explicitly, not left to the reader's default.
				// OpenRegister's lifecycle guard compares the STORED value, and
				// an absent status is `""` to it — from which no transition is
				// declared. A dossier created without this could never take its
				// first transition: the UI offered "Start review" and the save
				// came back 409 "No transition allows moving from ''".
			'status' => self::DEFAULT_STATUS,
		];

	}//end newDossier()

	/**
	 * Rename a dossier and keep its bound home folder in sync.
	 *
	 * The object rename ALWAYS succeeds; the folder rename is best-effort and
	 * reports rather than blocks. A caller without write permission, or a
	 * sibling already holding the target name, must not cost the operator
	 * their rename — and a name collision must never merge two folders.
	 *
	 * @param string $dossierId The dossier object UUID.
	 * @param string $name The new name.
	 *
	 * @return array<string, mixed> The detail shape plus a `folderWarning` key.
	 *
	 * @throws RuntimeException When the name is empty or the caller cannot read the dossier.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function rename(string $dossierId, string $name): array {
		$name = trim($name);
		if ($name === '') {
			throw new RuntimeException('A dossier needs a name.', 400);
		}

		$object = $this->requireReadable(dossierId: $dossierId);
		$payload = $this->reader->payloadOf(object: $object);

		$warning = $this->files->renameHomeFolder(object: $object, payload: $payload, name: $name);
		$this->save(payload: ($payload + []), changes: ['name' => $name]);

		$detail = $this->detail(dossierId: $dossierId);
		$detail['folderWarning'] = $warning;

		return $detail;

	}//end rename()

	/**
	 * Move a dossier to a new lifecycle status.
	 *
	 * @param string $dossierId The dossier object UUID.
	 * @param string $status The target status.
	 *
	 * @return array<string, mixed> The refreshed detail shape.
	 *
	 * @throws RuntimeException When the transition is not declared, or the save is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function transition(string $dossierId, string $status): array {
		$object = $this->requireReadable(dossierId: $dossierId);
		$payload = $this->reader->payloadOf(object: $object);
		$current = $this->reader->statusOf(payload: $payload);

		$this->assertDeclared(current: $current, status: $status);
		$payload = $this->settled(payload: $payload, status: $status);

		$this->save(payload: $payload, changes: ['status' => $status]);

		return $this->detail(dossierId: $dossierId);

	}//end transition()

	/**
	 * Refuse a move the lifecycle does not declare.
	 *
	 * Refused here as well as by OpenRegister. The server-side guard is the
	 * authority, but answering 409 with both states reads far better than the
	 * generic rejection the guard produces.
	 *
	 * @param string $current The dossier's current status.
	 * @param string $status  The requested status.
	 *
	 * @return void
	 *
	 * @throws RuntimeException 409 when the move is not declared.
	 */
	private function assertDeclared(string $current, string $status): void {
		if (in_array($status, (self::TRANSITIONS[$current] ?? []), true) === false) {
			throw new RuntimeException(sprintf('A dossier cannot move from "%s" to "%s".', $current, $status), 409);
		}

	}//end assertDeclared()

	/**
	 * A payload with its initial status written, when a legacy dossier holds none.
	 *
	 * A dossier stored before `status` existed holds no value, and the
	 * lifecycle guard reads that as `""` rather than as the initial state, so
	 * every legacy dossier is frozen until the initial state is written once.
	 * Settle it first, then transition. Both writes are full-payload.
	 *
	 * @param array<string, mixed> $payload The dossier payload.
	 * @param string               $status  The requested status.
	 *
	 * @return array<string, mixed> The payload to transition from.
	 */
	private function settled(array $payload, string $status): array {
		if (trim((string)($payload['status'] ?? '')) === '' && $status !== self::DEFAULT_STATUS) {
			$this->save(payload: $payload, changes: ['status' => self::DEFAULT_STATUS]);
			$payload['status'] = self::DEFAULT_STATUS;
		}

		return $payload;

	}//end settled()

	/**
	 * Add an existing file to a dossier by reference, without moving it.
	 *
	 * Link semantics: the file stays where it is and the dossier gains a
	 * reference, so the same document can be a member of several dossiers.
	 *
	 * @param string $dossierId The dossier object UUID.
	 * @param int $fileId The Nextcloud file node id.
	 *
	 * @return array<string, mixed> The refreshed detail shape.
	 *
	 * @throws RuntimeException When the caller cannot read the dossier or the file.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function linkDocument(string $dossierId, int $fileId): array {
		$object = $this->requireReadable(dossierId: $dossierId);
		$payload = $this->reader->payloadOf(object: $object);

		if ($this->files->nodeFor(fileId: $fileId) === null) {
			throw new RuntimeException('That file does not exist or you cannot read it.', 404);
		}

		$documents = $this->reader->documentRefs(payload: $payload);
		if (in_array((string)$fileId, $documents, true) === false) {
			$documents[] = (string)$fileId;
			$this->save(payload: $payload, changes: ['documents' => $documents]);
		}

		return $this->detail(dossierId: $dossierId);

	}//end linkDocument()

	/**
	 * Remove a document from a dossier.
	 *
	 * Two different operations behind one verb, and the caller is told which
	 * one it will be by {@see self::removalMode()} before confirming:
	 *
	 *  - The file lives in this dossier's home folder and no other dossier
	 *    references it → it is moved to the TRASHBIN, recoverable. Never a
	 *    hard delete.
	 *  - The file is a reference (lives elsewhere, or another dossier also
	 *    holds it) → only this dossier's membership reference is dropped and
	 *    the file is untouched.
	 *
	 * @param string $dossierId The dossier object UUID.
	 * @param int $fileId The Nextcloud file node id.
	 *
	 * @return array<string, mixed> The refreshed detail shape.
	 *
	 * @throws RuntimeException When the caller cannot read the dossier, or with 423 while it is under a legal hold.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function removeDocument(string $dossierId, int $fileId): array {
		$object = $this->requireReadable(dossierId: $dossierId);
		if ($this->holds->heldAsSeenBy(ref: $dossierId) === true) {
			throw new RuntimeException('This dossier is under a legal hold; its documents cannot be removed.', 423);
		}
		$payload = $this->reader->payloadOf(object: $object);

		$this->unlinkRef(payload: $payload, fileId: $fileId);

		if ($this->removalMode(dossierId: $dossierId, fileId: $fileId) === 'trash') {
			$this->files->trash(fileId: $fileId);
		}

		return $this->detail(dossierId: $dossierId);

	}//end removeDocument()

	/**
	 * Drop a file's reference from a dossier's documents; nothing is written when it was not there.
	 *
	 * @param array<string, mixed> $payload The dossier payload.
	 * @param int                  $fileId  The file id.
	 *
	 * @return void
	 */
	private function unlinkRef(array $payload, int $fileId): void {
		$documents = $this->reader->documentRefs(payload: $payload);
		$remaining = array_values(array_filter($documents, static fn (string $ref): bool => $ref !== (string)$fileId));
		if ($remaining !== $documents) {
			$this->save(payload: $payload, changes: ['documents' => $remaining]);
		}

	}//end unlinkRef()

	/**
	 * Whether removing this file would trash it or merely unlink it.
	 *
	 * Exposed so the confirmation dialog can SAY which one it is. A confirm
	 * that reads "remove?" for both is how an operator deletes a file they
	 * meant to unlink.
	 *
	 * @param string $dossierId The dossier object UUID.
	 * @param int $fileId The Nextcloud file node id.
	 *
	 * @return string Either 'trash' or 'unlink'.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
	 */
	public function removalMode(string $dossierId, int $fileId): string {
		try {
			$object = $this->requireReadable(dossierId: $dossierId);
			$payload = $this->reader->payloadOf(object: $object);
		} catch (Throwable $e) {
			return 'unlink';
		}

		if ($this->trashable(dossier: ['object' => $object, 'payload' => $payload, 'id' => $dossierId], fileId: $fileId) === true) {
			return 'trash';
		}

		return 'unlink';

	}//end removalMode()

	/**
	 * Whether a file belongs to this dossier alone: in its home folder and held by no other dossier.
	 *
	 * @param array{object: mixed, payload: array<string, mixed>, id: string} $dossier The dossier object, its payload
	 *                                                                                and its object UUID.
	 * @param int                                                             $fileId  The file id.
	 *
	 * @return bool True when removing the document may also trash the file.
	 */
	private function trashable(array $dossier, int $fileId): bool {
		$node = $this->files->nodeFor(fileId: $fileId);
		if ($node === null) {
			return false;
		}

		$folder = $this->files->homeFolder(object: $dossier['object'], payload: $dossier['payload']);

		return ($folder !== null
			&& $this->files->isInFolder(node: $node, folder: $folder) === true
			&& $this->referencedElsewhere(dossierId: $dossier['id'], fileId: $fileId) === false);

	}//end trashable()

	// -----------------------------------------------------------------
	// Aggregation helpers
	// -----------------------------------------------------------------

	// -----------------------------------------------------------------
	// Object + filesystem helpers
	// -----------------------------------------------------------------

	/**
	 * The dossier object, or a refusal.
	 *
	 * ⚠️ The guard is only as strong as the schema's cascade. `dossier`
	 * declares `read: ["authenticated"]`, so OpenRegister admits any
	 * authenticated user in the organisation and this resolves to an existence
	 * test. That is enforced HERE rather than bypassed: passing `_rbac: false`
	 * would make the endpoint unconditionally open, and tightening the cascade
	 * is a separate decision (ConductionNL/filinq#441). The FILE half is real —
	 * every listing below runs through the caller's own view.
	 *
	 * @param string $dossierId The dossier object UUID.
	 *
	 * @return object The dossier object.
	 *
	 * @throws RuntimeException When it is absent or unreadable.
	 */
	private function requireReadable(string $dossierId): object {
		$objectService = $this->requireObjectService();

		$object = $objectService->find(
			id: $dossierId,
			options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA)
		);

		if ($object === null) {
			throw new RuntimeException('Dossier not found, or you cannot read it: ' . $dossierId, 404);
		}

		return $object;

	}//end requireReadable()

	/**
	 * OpenRegister's object service, or a refusal.
	 *
	 * @return object The object service.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 */
	private function requireObjectService(): object {
		$objectService = $this->repository->objectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available.', 503);
		}

		return $objectService;

	}//end requireObjectService()

	/**
	 * Write changes onto a dossier as a FULL payload.
	 *
	 * THE PAYLOAD IS THE WHOLE INPUT. This used to take the object too and
	 * never read it, which phpmd reports as an unused parameter and which cost
	 * every call site a named argument that carried nothing: the register and
	 * schema are constants and the identity travels inside `@self`.
	 *
	 * @param array<string, mixed> $payload Its current payload.
	 * @param array<string, mixed> $changes The fields to change.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the save is refused.
	 */
	private function save(array $payload, array $changes): void {
		$objectService = $this->requireObjectService();

		// Everything forward, then the change on top. OR saves are
		// PUT-semantic: posting only the changed key nulls the rest.
		$next = ($payload + []);
		foreach ($changes as $key => $value) {
			$next[$key] = $value;
		}

		$next['@self'] = $this->selfOf(payload: $payload);
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA));

		try {
			$objectService->saveObject(object: $next, options: $options);
		} catch (Throwable $e) {
			// A lifecycle refusal arrives here. Surfacing the message keeps
			// the rejection readable instead of a bare 500.
			throw new RuntimeException($e->getMessage(), 409, $e);
		}

	}//end save()

	/**
	 * The `@self` block of a payload, pointing at the dossier register and schema.
	 *
	 * @param array<string, mixed> $payload The dossier payload.
	 *
	 * @return array<string, mixed> The block; a non-array `@self` is replaced.
	 */
	private function selfOf(array $payload): array {
		$self = ($payload['@self'] ?? []);
		if (is_array($self) === false) {
			$self = [];
		}

		return (['register' => self::REGISTER, 'schema' => self::SCHEMA] + $self);

	}//end selfOf()

	/**
	 * Whether another dossier also references this file.
	 *
	 * @param string $dossierId The dossier being removed from.
	 * @param int $fileId The Nextcloud file node id.
	 *
	 * @return bool True when at least one other dossier references it.
	 */
	private function referencedElsewhere(string $dossierId, int $fileId): bool {
		$objectService = $this->repository->objectService();
		if ($objectService === null) {
			return false;
		}

		try {
			$objects = $this->reader->findAllOf(objectService: $objectService, schema: self::SCHEMA);
		} catch (Throwable $e) {
			// Fail SAFE: unable to prove the file is unreferenced, so treat it
			// as referenced and unlink rather than trash.
			return true;
		}

		$held = array_filter($objects, $this->heldByAnother(dossierId: $dossierId, fileId: $fileId));

		return $held !== [];

	}//end referencedElsewhere()

	/**
	 * The test whether a dossier other than this one references the file.
	 *
	 * @param string $dossierId The dossier object UUID that does not count.
	 * @param int    $fileId    The file id.
	 *
	 * @return Closure(mixed): bool True for a dossier object that is another dossier holding the file.
	 */
	private function heldByAnother(string $dossierId, int $fileId): Closure {
		return function (mixed $object) use ($dossierId, $fileId): bool {
			$payload = $this->reader->payloadOf(object: $object);
			if ($this->reader->uuidOf(object: $object, payload: $payload) === $dossierId) {
				return false;
			}

			return in_array((string)$fileId, $this->reader->documentRefs(payload: $payload), true);
		};

	}//end heldByAnother()

	// -----------------------------------------------------------------
	// Payload helpers
	// -----------------------------------------------------------------

}//end class
