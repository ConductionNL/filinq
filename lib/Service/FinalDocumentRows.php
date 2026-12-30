<?php

/**
 * Stores one finalisation record in OpenRegister and reads a row back into the flat record shape.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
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

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\FinalDocumentRepositoryInterface;
use OCA\Filinq\Service\Support\LanguageMapText;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The write half and the row shape of the final-document records.
 *
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 */
class FinalDocumentRows {

	private const TRANSLATABLE = ['documentName', 'finalReason', 'unfrozenReason'];

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface               $logger         Logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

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
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function write(array $record, ?string $uuid): array {
		$normalised = $this->normalise(row: $this->store(record: $record, uuid: $uuid));
		if (($normalised['uuid'] ?? '') === '' && $uuid !== null) {
			$normalised['uuid'] = $uuid;
		}

		return $normalised;

	}//end write()

	/**
	 * Save one finalisation record, unowned, in the final-document register.
	 *
	 * @param array<string, mixed> $record The record to store.
	 * @param string|null          $uuid   The uuid to write under, or null to create one.
	 *
	 * @return mixed The row as OpenRegister returned it.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	private function store(array $record, ?string $uuid): mixed {
		$target = new ObjectFindTarget(register: FinalDocumentRepositoryInterface::REGISTER, schema: FinalDocumentRepositoryInterface::SCHEMA);
		try {
			return $this->objectResolver->resolve()->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: $target, uuid: $uuid, actor: new SaveActor(unowned: true)),
				_rbac: false
			);
		} catch (Throwable $e) {
			throw $this->failure(record: $record, error: $e);
		}

	}//end store()

	/**
	 * Log a failed write and wrap it in the exception callers see.
	 *
	 * @param array<string, mixed> $record The record that could not be stored.
	 * @param Throwable            $error  Why the write failed.
	 *
	 * @return RuntimeException The exception to throw.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	private function failure(array $record, Throwable $error): RuntimeException {
		$this->logger->error(
			message: '[FinalDocumentRows] could not store a finalisation record',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => ($record['fileId'] ?? null), 'error' => $error->getMessage()]
		);

		return new RuntimeException(
			message: 'Could not store the finalisation record: ' . $error->getMessage(),
			code: 0,
			previous: $error
		);

	}//end failure()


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
	public function normalise(mixed $row): array {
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
