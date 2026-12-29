<?php

/**
 * Document Finality Rule Service
 *
 * A consuming app declares which states of one of its record types make that
 * type's documents final. Filinq stores the declaration against the type
 * reference and applies it when the state changes, so a besluit freezes
 * because the decision was taken rather than because somebody remembered to
 * press a button.
 *
 * Filinq does not define the record type vocabulary. Case types and result
 * types belong to dossiq, and this service only records what dossiq declared
 * (ADR-022).
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Support\LanguageMapText;
use DateTimeImmutable;
use OCA\Filinq\Exception\DocumentFinalException;
use OCA\Filinq\Kernel\Contracts\DocumentFinalityRuleServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Stores and applies the declarations that make a document final.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 */
class DocumentFinalityRuleService implements DocumentFinalityRuleServiceInterface {

	/**
	 * The OpenRegister register holding Filinq's schemas.
	 *
	 * @var string
	 */
	private const REGISTER = 'filinq';

	/**
	 * The schema holding the declarations.
	 *
	 * @var string
	 */
	private const SCHEMA = 'documentFinalityRule';

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param FinalDocumentService $finalDocuments The finalisation service.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly FinalDocumentService $finalDocuments,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Store a consuming app's declaration for one record type.
	 *
	 * @param string $declaringApp App id of the consuming app, such as dossiq.
	 * @param string $typeReference That app's own reference for the record type.
	 * @param array<int, string> $finalStates The states that make its documents final.
	 * @param string $documentRole Which document of the record the rule covers, or '' for every one.
	 * @param string $reasonTemplate The reason written on the version, or '' to name the transition.
	 * @param string|null $declaredBy The user id storing the declaration.
	 *
	 * @return array<string, mixed> The stored declaration.
	 *
	 * @throws RuntimeException When the declaration is incomplete or cannot be stored.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function declareRule(
		string $declaringApp,
		string $typeReference,
		array $finalStates,
		string $documentRole = '',
		string $reasonTemplate = '',
		?string $declaredBy = null,
	): array {
		$states = $this->declaredStates(declaration: compact('declaringApp', 'typeReference', 'finalStates'));

		$existing = $this->find(declaringApp: $declaringApp, typeReference: $typeReference, documentRole: $documentRole);

		$record = compact('declaringApp', 'typeReference', 'documentRole', 'reasonTemplate') + [
			'finalStates' => $states,
			'declaredBy' => (string)$declaredBy,
			'declaredAt' => (new DateTimeImmutable())->format(DATE_ATOM),
		];

		return $this->store(record: $record, existing: $existing);

	}//end declareRule()

	/**
	 * The states of a declaration, after checking it names an app, a type and a final state.
	 *
	 * @param array{declaringApp: string, typeReference: string, finalStates: array<int, mixed>} $declaration The
	 *        app that declares the rule, the record type it is about and the declared states.
	 *
	 * @return array<int, string> The trimmed, non-empty states.
	 *
	 * @throws RuntimeException When the declaration is incomplete.
	 */
	private function declaredStates(array $declaration): array {
		if (trim($declaration['declaringApp']) === '' || trim($declaration['typeReference']) === '') {
			throw new RuntimeException(
				message: 'A finality declaration names the app that made it and the record type it is about.'
			);
		}

		$states = $this->nonEmptyStates(finalStates: $declaration['finalStates']);
		if ($states === []) {
			throw new RuntimeException(
				message: 'A finality declaration names at least one state that makes a document final.'
			);
		}

		return $states;

	}//end declaredStates()

	/**
	 * The trimmed, non-empty states of a declaration.
	 *
	 * @param array<int, mixed> $finalStates The declared states.
	 *
	 * @return array<int, string> The states that remain.
	 */
	private function nonEmptyStates(array $finalStates): array {
		$states = [];
		foreach ($finalStates as $state) {
			$state = trim((string)$state);
			if ($state !== '') {
				$states[] = $state;
			}
		}

		return $states;

	}//end nonEmptyStates()

	/**
	 * Save a declaration, over the existing record for the same type when there is one.
	 *
	 * @param array<string, mixed> $record The declaration to save.
	 * @param array<string, mixed>|null $existing The stored declaration it replaces, or null.
	 *
	 * @return array<string, mixed> The stored declaration.
	 *
	 * @throws RuntimeException When the declaration cannot be stored.
	 */
	private function store(array $record, ?array $existing): array {
		try {
			$objectService = $this->objectResolver->resolve();
			$uuid = (string)($existing['uuid'] ?? '');
			$target = null;
			if ($uuid !== '') {
				$target = $uuid;
			}

			$stored = $objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
					uuid: $target
				)
			);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'Could not store the finality declaration: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}//end try

		return $this->flatten(row: $stored);

	}//end store()

	/**
	 * Find the declaration for one record type, if a consuming app made one.
	 *
	 * @param string $declaringApp App id of the consuming app.
	 * @param string $typeReference That app's reference for the record type.
	 * @param string $documentRole Which document of the record, or '' for every one.
	 *
	 * @return array<string, mixed>|null The declaration, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function find(string $declaringApp, string $typeReference, string $documentRole = ''): ?array {
		$results = $this->declarationRows(declaringApp: $declaringApp, typeReference: $typeReference);
		if (is_array($results) === false) {
			return null;
		}

		foreach ($results as $result) {
			$record = $this->flatten(row: $result);
			if ((string)($record['documentRole'] ?? '') === $documentRole) {
				return $record;
			}
		}

		return null;

	}//end find()

	/**
	 * The declaration rows a consuming app made for one record type.
	 *
	 * @param string $declaringApp   App id of the consuming app.
	 * @param string $typeReference  That app's reference for the record type.
	 *
	 * @return mixed The rows, or null when they could not be read.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	private function declarationRows(string $declaringApp, string $typeReference): mixed {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` answers a slug with zero rows and no error, so
			// no declaration ever matched, applyStateChange() returned an
			// empty list, and no document was ever finalised by a consuming
			// app's state change. `$documentRole` is matched by find() rather
			// than here, so it stays out of the filters.
			return $this->objectResolver->slugSearch()->search(
				register: self::REGISTER,
				schema: self::SCHEMA,
				filters: ['declaringApp' => $declaringApp, 'typeReference' => $typeReference]
			);
		} catch (Throwable $e) {
			$this->warnUnreadable(declaration: compact('declaringApp', 'typeReference'), e: $e);
			return null;
		}

	}//end declarationRows()

	/**
	 * Log that the finality declarations could not be read.
	 *
	 * @param array{declaringApp: string, typeReference: string} $declaration The consuming app's id and its
	 *                                                                        reference for the record type.
	 * @param Throwable                                          $e           What went wrong.
	 *
	 * @return void
	 */
	private function warnUnreadable(array $declaration, Throwable $e): void {
		$this->logger->warning(
			message: '[DocumentFinalityRuleService] could not read the finality declarations',
			context: ['file' => __FILE__, 'line' => __LINE__] + $declaration + ['error' => $e->getMessage()]
		);

	}//end warnUnreadable()

	/**
	 * Apply the declaration when a consuming app reports a state change.
	 *
	 * Nothing is frozen when no declaration covers the type: a record type with
	 * no declaration changes state and no document changes with it. A document
	 * that is already final is left alone rather than re-finalised, so a
	 * repeated state change is harmless.
	 *
	 * @param string $declaringApp App id of the consuming app.
	 * @param string $typeReference That app's reference for the record type.
	 * @param string $state The state the record has reached.
	 * @param array<int, int> $fileIds The documents of that record.
	 * @param string $documentRole Which document of the record, or '' for every one.
	 *
	 * @return array<int, array<string, mixed>> The versions this call made final, empty when none.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function applyStateChange(
		string $declaringApp,
		string $typeReference,
		string $state,
		array $fileIds,
		string $documentRole = '',
	): array {
		$rule = $this->find(declaringApp: $declaringApp, typeReference: $typeReference, documentRole: $documentRole);
		if ($rule === null) {
			return [];
		}

		$states = $rule['finalStates'];
		if (is_array($states) === false || in_array($state, $states, true) === false) {
			return [];
		}

		// The reasonTemplate is translatable: OpenRegister answers a language map.
		$reason = (new LanguageMapText())->text(value: ($rule['reasonTemplate'] ?? ''));
		if ($reason === '') {
			$reason = sprintf('%s reached the status "%s".', $typeReference, $state);
		}

		return $this->finaliseAll(fileIds: $fileIds, reason: $reason);

	}//end applyStateChange()

	/**
	 * Finalise each document, skipping invalid ids and documents that are already final.
	 *
	 * A failure on one document is logged and the rest still run.
	 *
	 * @param array<int, int> $fileIds The documents.
	 * @param string $reason The reason written on each version.
	 *
	 * @return array<int, array<string, mixed>> The versions made final.
	 */
	private function finaliseAll(array $fileIds, string $reason): array {
		$finalised = [];
		foreach ($fileIds as $fileId) {
			$fileId = (int)$fileId;
			if ($fileId <= 0) {
				continue;
			}

			try {
				$finalised[] = $this->finalDocuments->finalise(fileId: $fileId, reason: $reason);
			} catch (DocumentFinalException $e) {
				// Already final. The state change repeated, or two rules cover
				// the same document; either way the first moment is the one the
				// archive needs and it stays.
				$this->logger->debug(
					message: '[DocumentFinalityRuleService] a declared rule found a document already final',
					context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'reason' => $e->getMessage()]
				);
			} catch (Throwable $e) {
				$this->logger->error(
					message: '[DocumentFinalityRuleService] could not apply a declared rule to a document',
					context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $e->getMessage()]
				);
			}//end try
		}//end foreach

		return $finalised;

	}//end finaliseAll()

	/**
	 * Read one OpenRegister row into a flat record.
	 *
	 * @param mixed $row The row as OpenRegister returned it.
	 *
	 * @return array<string, mixed> The flat record, including its `uuid`.
	 *
	 * @spec exclude Shape adapter over an OpenRegister response; no behaviour of its own.
	 */
	private function flatten(mixed $row): array {
		$data = $row;
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$data = $row->jsonSerialize();
		}

		if (is_array($data) === false) {
			return [];
		}

		$fields = $data;
		if (isset($data['object']) === true && is_array($data['object']) === true) {
			$fields = $data['object'];
		}

		$fields['uuid'] = (string)($fields['uuid'] ?? ($data['uuid'] ?? ($data['id'] ?? '')));

		return $fields;

	}//end flatten()
}//end class
