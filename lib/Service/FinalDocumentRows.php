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
 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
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
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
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
	 * @spec openspec/changes/final-documents-frozen/specs/document-versions/spec.md
	 */
	public function write(array $record, ?string $uuid): array {

		try {
			$stored = $this->objectResolver->resolve()->saveObject(
				object: $record,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: FinalDocumentRepositoryInterface::REGISTER, schema: FinalDocumentRepositoryInterface::SCHEMA),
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
