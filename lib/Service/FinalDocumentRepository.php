<?php

/**
 * Final Document Repository
 *
 * Reads and writes the `documentVersion` finalisation records in the `filinq`
 * register. It is the only class that knows the register, the schema and the
 * stored shape, so the guard, the correction and the unfreeze all see one
 * version record rather than three readings of the same rows.
 *
 * It stores no file bytes and no version history. Nextcloud `files_versions`
 * stays the only version store, exactly as the document-versions spec requires;
 * a record here says what is true about one version, not what it contained.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Support\LanguageMapText;
use OCA\Filinq\Kernel\Contracts\FinalDocumentRepositoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Stores and finds the finalisation record of a document version.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
 */
class FinalDocumentRepository implements FinalDocumentRepositoryInterface {

	/**
	 * The fields the register declares translatable.
	 */
	private const TRANSLATABLE = ['documentName', 'finalReason', 'unfrozenReason'];


	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param TemplateLanguageService|null $languages The reader's language; without it only plain dossier names are read.
	 * @param IUserSession|null $userSession The reader.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
		private readonly ?TemplateLanguageService $languages=null,
		private readonly ?IUserSession $userSession=null,
	) {

	}//end __construct()

	/**
	 * Find every finalisation record for one document, newest last.
	 *
	 * 🔴 Returns null, not an empty array, when the register could not be read.
	 * The guard above this fails closed on null, and it can only do that if
	 * "no rows" and "no answer" arrive as different values. An unreachable
	 * register is exactly when an unnoticed write to a final document is most
	 * likely.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<int, array<string, mixed>>|null The records, or null when the register could not be read.
	 *
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
	 */
	public function findForFile(int $fileId): ?array {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` has a numeric-id contract on `@self.register`
			// and `@self.schema`; handed `filinq` and `documentVersion` it
			// returns ZERO ROWS AND NO ERROR. Zero rows arrive here as `[]`
			// rather than `null`, so FinalDocumentService::refusalFor() walks
			// an empty list, returns no refusal, and assertWritable() lets the
			// write through. Every final document was writable.
			$results = $this->objectResolver->slugSearch()->search(
				register: self::REGISTER,
				schema: self::SCHEMA,
				filters: ['fileId' => $fileId]
			);
		} catch (DoesNotExistException $e) {
			// The register or the schema is not on this instance, so nothing
			// was ever finalised. That is an answer, not a failed read: an
			// instance that never imported `documentVersion` has no frozen
			// documents, and refusing every write over it would take editing
			// down for a feature nobody enabled.
			$this->logger->warning(
				message: '[FinalDocumentRepository] no documentVersion schema on this instance, so nothing is final',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $e->getMessage()]
			);

			return [];
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FinalDocumentRepository] could not read the finalisation records',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $e->getMessage()]
			);

			return null;
		}

		if (is_array($results) === false) {
			return [];
		}

		$records = [];
		foreach ($results as $result) {
			$records[] = $this->normalise(row: $result);
		}

		return $records;

	}//end findForFile()

	/**
	 * Find the record describing a document's current content.
	 *
	 * The current content is the record with an empty `versionLabel`. A record
	 * that names a `files_versions` label describes an older set of bytes, and
	 * those are frozen by the file store rather than by this guard.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<string, mixed>|null The record, or null when there is none.
	 *
	 * @throws RuntimeException When the register could not be read.
	 *
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
	 */
	public function findCurrent(int $fileId): ?array {
		$records = $this->findForFile(fileId: $fileId);
		if ($records === null) {
			throw new RuntimeException(
				message: 'Could not read the finalisation record of this document.'
			);
		}

		foreach ($records as $record) {
			if ((string)($record['versionLabel'] ?? '') === '') {
				return $record;
			}
		}

		return null;

	}//end findCurrent()

	/**
	 * Every document record one person created.
	 *
	 * @param string $userId The user id.
	 *
	 * @return array<int, array<string, mixed>> Their records.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function findByCreator(string $userId): array {
		if ($userId === '') {
			return [];
		}

		try {
			// Slugs, so `searchObjectsBySlug`. See findForFile() above.
			$results = $this->objectResolver->slugSearch()->search(
				register: self::REGISTER,
				schema: self::SCHEMA,
				filters: ['createdByUser' => $userId]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FinalDocumentRepository] could not read one person\'s document records',
				context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'error' => $e->getMessage()]
			);

			return [];
		}

		if (is_array($results) === false) {
			return [];
		}

		$records = [];
		foreach ($results as $result) {
			$records[] = $this->normalise(row: $result);
		}

		return $records;

	}//end findByCreator()

	/**
	 * The dossier each file belongs to, by file id.
	 *
	 * A dossier's members are the files in its own folder (`@self.files`) and
	 * the file references in `documents`. A file in more than one dossier is
	 * named by the first one read. An unreadable register answers an empty map:
	 * the files are then listed on their own, which is what they were before.
	 *
	 * @return array<int, array{id: string, name: string}> The dossier by file id.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function dossiersByFile(): array {
		return $this->dossierIndex()->byFile();

	}//end dossiersByFile()

	/**
	 * Every dossier the caller may read, as an index by member file and by folder.
	 *
	 * @return DossierFileIndex The index, empty when the dossiers cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function dossierIndex(): DossierFileIndex {
		try {
			$results = $this->objectResolver->slugSearch()->search(
				register: self::REGISTER,
				schema: self::DOSSIER_SCHEMA,
				filters: []
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FinalDocumentRepository] could not read the dossiers',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return new DossierFileIndex();
		}

		$index = new DossierFileIndex();
		foreach ((array) $results as $result) {
			$data = $result;
			if (is_object($result) === true && method_exists($result, 'jsonSerialize') === true) {
				$data = $result->jsonSerialize();
			}

			$fields = $this->normalise(row: $result);
			$name   = $this->dossierName(name: $fields['name'] ?? null);

			if (is_array($data) === false || $name === '') {
				continue;
			}

			$self = (array) ($data['@self'] ?? []);
			$index->add(
				dossier: ['id' => (string) $fields['uuid'], 'name' => $name],
				members: array_merge((array) ($self['files'] ?? []), (array) ($fields['documents'] ?? [])),
				folder: (int) ($self['folder'] ?? 0)
			);
		}

		return $index;

	}//end dossierIndex()

	/**
	 * A dossier's display name: a plain name, or a translatable name resolved
	 * in the reader's language. A translatable name needs the language service.
	 *
	 * @param mixed $name The stored name.
	 *
	 * @return string The name, '' when there is none to show.
	 */
	private function dossierName(mixed $name): string {
		if (is_string($name) === true) {
			return $name;
		}

		if (is_array($name) === false || $this->languages === null) {
			return '';
		}

		$language = $this->languages->resolveUserLanguage(user: $this->userSession?->getUser());

		return (string) $this->languages->resolveFieldValue(fieldValue: $name, preferredLanguage: $language)['value'];

	}//end dossierName()

	/**
	 * Every document record linked to one domain.
	 *
	 * 🔴 The domain filter is applied in the READING, not in the query.
	 * OpenRegister's object filters are scalar equality: a filter on `domains`
	 * would be compared against an ARRAY of references and would answer the
	 * empty set with a confident zero rather than an error. Reading the rows
	 * and matching here is slower and correct.
	 *
	 * @param array<string, mixed> $domain The domain, as register, schema and id.
	 *
	 * @return array<int, array<string, mixed>> The records on that domain.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function findByDomain(array $domain): array {
		$reference = new DomainReference(domain: $domain);
		if ($reference->isComplete() === false) {
			return [];
		}

		try {
			// Slugs, so `searchObjectsBySlug`. See findForFile() above. No
			// filter: the domain match is done in PHP below, deliberately.
			$results = $this->objectResolver->slugSearch()->search(
				register: self::REGISTER,
				schema: self::SCHEMA,
				filters: []
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FinalDocumentRepository] could not read the document records of a domain',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return [];
		}

		if (is_array($results) === false) {
			return [];
		}

		$records = [];
		foreach ($results as $result) {
			$record = $this->normalise(row: $result);
			if ($reference->isNamedBy(record: $record) === true) {
				$records[] = $record;
			}
		}

		return $records;

	}//end findByDomain()

	/**
	 * Find one record by its uuid.
	 *
	 * @param string $uuid The record uuid.
	 *
	 * @return array<string, mixed>|null The record, or null when there is none.
	 *
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
	 */
	public function findByUuid(string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		try {
			// Find, not getObject: OpenRegister's getObject() takes no
			// arguments and answers with the service's current object context,
			// so the named arguments below would have thrown and this method
			// would have answered null for every record that exists.
			$object = $this->objectResolver->resolve()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FinalDocumentRepository] could not read one finalisation record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'error' => $e->getMessage()]
			);

			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->normalise(row: $object);

	}//end findByUuid()

	/**
	 * Write a finalisation record, creating it when its uuid is not known yet.
	 *
	 * @param array<string, mixed> $record The record to store.
	 * @param string|null $uuid The uuid to write under, or null to create one.
	 *
	 * @return array<string, mixed> The stored record.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
	 */
	public function save(array $record, ?string $uuid = null): array {
		unset($record['uuid']);

		// OpenRegister starts a version in draft and refuses any other state
		// on create; final is reached by its draft -> final transition. Writing
		// final straight away made every finalisation fail (live, 25 Nov 2026).
		$status = (string) ($record['status'] ?? '');
		if ($uuid === null && $status !== '' && $status !== self::STATUS_DRAFT) {
			$created = $this->write(record: ['status' => self::STATUS_DRAFT] + $record, uuid: null);
			$uuid = (string) ($created['uuid'] ?? '');
			if ($uuid === '') {
				throw new RuntimeException(message: 'Could not store the finalisation record: the draft has no uuid.');
			}
		}

		return $this->write(record: $record, uuid: $uuid);

	}//end save()

	/**
	 * Write the unfrozen record of a final version back to draft.
	 *
	 * The one way out of `final` is the declared `unfreeze` transition, which
	 * the register authorises for the unfreeze right holders only
	 * (`filinq-final-document-admins`; OpenRegister always admits `admin`).
	 * FinalDocumentUnfreezeService admits the caller first, with a reason,
	 * after marking the record unfrozen for good (REQ-FDF-05). The write goes
	 * through the logged seam so it reaches a record another organisation
	 * holds. Before the transition was declared, OpenRegister refused every
	 * unfreeze with 400 "No transition allows moving status from final to
	 * draft" (seen live 29 and 30 Nov 2026).
	 *
	 * @param array<string, mixed> $record The unfrozen record.
	 * @param string $uuid The record's uuid.
	 *
	 * @return array<string, mixed> The stored record.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/specs/document-versions/spec.md#requirement-an-administrator-may-unfreeze-and-it-is-recorded-forever-req-fdf-05
	 */
	public function saveUnfrozen(array $record, string $uuid): array {
		unset($record['uuid']);

		// Write() throws when OpenRegister refuses, so the seam either stores
		// the record or the unfreeze fails loudly.
		$stored = [];
		$this->objectResolver->acrossOrganisations(
			reason: 'an administrator unfreezes a final document version with a recorded reason (REQ-FDF-05)',
			operation: function () use ($record, $uuid, &$stored): void {
				$stored = $this->write(record: $record, uuid: $uuid);
			}
		);

		return $stored;

	}//end saveUnfrozen()

	/**
	 * Write one finalisation record as given.
	 *
	 * @param array<string, mixed> $record The record to store.
	 * @param string|null $uuid The uuid to write under, or null to create one.
	 *
	 * @return array<string, mixed> The stored record.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
	 */
	private function write(array $record, ?string $uuid): array {

		try {
			$stored = $this->objectResolver->resolve()->saveObject(
				object: $record,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
					uuid: $uuid,
					actor: new SaveActor(unowned: true)
				),
				_rbac: false
			);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FinalDocumentRepository] could not store a finalisation record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => ($record['fileId'] ?? null), 'error' => $e->getMessage()]
			);

			throw new RuntimeException(
				message: 'Could not store the finalisation record: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}//end try

		$normalised = $this->normalise(row: $stored);
		if (($normalised['uuid'] ?? '') === '' && $uuid !== null) {
			$normalised['uuid'] = $uuid;
		}

		return $normalised;

	}//end write()

	/**
	 * Read one OpenRegister row into the flat record shape this app uses.
	 *
	 * OpenRegister answers with an entity, an array, or an array wrapping the
	 * data under `object`, depending on the caller and the version. Reading all
	 * three here keeps every consumer from re-discovering that.
	 *
	 * @param mixed $row The row as OpenRegister returned it.
	 *
	 * @return array<string, mixed> The flat record, including its `uuid`.
	 *
	 * @spec exclude Shape adapter over an OpenRegister response; no behaviour of its own.
	 */
	private function normalise(mixed $row): array {
		$record = (new StoredRecordFields())->read(row: $row);

		// The register declares these translatable, so OpenRegister answers
		// them as a language map; every reader here wants the text (the
		// refusal sentence and the final panel showed no reason, and building
		// the sentence raised "Array to string conversion"; live, 25 Nov 2026).
		$text = new LanguageMapText();
		foreach (self::TRANSLATABLE as $field) {
			if (array_key_exists($field, $record) === true) {
				$record[$field] = $text->text(value: $record[$field]);
			}
		}

		return $record;

	}//end normalise()
}//end class
