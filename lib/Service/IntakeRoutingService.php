<?php

/**
 * Intake Routing Service
 *
 * Stores what a consuming app declared about inbound documents on one of its
 * record types: which group they go to, and whether somebody has to accept
 * them. Filinq applies the declaration and never invents one: the record type
 * vocabulary belongs to the app that owns the records.
 *
 * A record type with no declaration routes nowhere and needs no acceptance.
 * That is an ordinary answer, not a failure: most types have no routing, and a
 * default invented here would route documents to a group nobody chose.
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

use OCA\Filinq\Exception\IntakeRefusedException;
use OCA\Filinq\Kernel\Contracts\IntakeRoutingServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Reads and writes the routing a consuming app declared per record type.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 */
class IntakeRoutingService implements IntakeRoutingServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Store one declaration, replacing the app's earlier one for that type.
	 *
	 * @param string $declaringApp The app id making the declaration.
	 * @param string $typeReference The record type, in that app's vocabulary.
	 * @param string $routeTo The group inbound documents go to, or an empty string.
	 * @param bool $requiresAcceptance Whether the group has to accept the document.
	 *
	 * @return array<string, mixed> The stored declaration.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function declare(
		string $declaringApp,
		string $typeReference,
		string $routeTo,
		bool $requiresAcceptance,
	): array {
		if ($declaringApp === '' || $typeReference === '') {
			throw new IntakeRefusedException(
				message: 'A routing declaration names the app making it and the record type it is about.',
				status: 400
			);
		}

		$declaration = [
			'declaringApp' => $declaringApp,
			'typeReference' => $typeReference,
			'routeTo' => $routeTo,
			'requiresAcceptance' => $requiresAcceptance,
		];

		$existing = $this->find(declaringApp: $declaringApp, typeReference: $typeReference);

		$this->store(declaration: $declaration, existing: $existing);

		return $declaration;

	}//end declare()

	/**
	 * Write a routing declaration, over the one already stored for this record type.
	 *
	 * @param array<string, mixed>      $declaration The declaration.
	 * @param array<string, mixed>|null $existing    The stored declaration, or null when there is none.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function store(array $declaration, ?array $existing): void {
		try {
			$this->objectResolver->resolve()->saveObject(object: $declaration, options: $this->saveOptions(existing: $existing));
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'Could not store the routing declaration: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

	}//end store()

	/**
	 * The uuid a stored routing declaration is written under.
	 *
	 * @param array<string, mixed>|null $declaration The stored declaration, or null when there is none.
	 *
	 * @return string|null The uuid, or null for a new declaration.
	 */
	private function storedUuid(?array $declaration): ?string {
		if ($declaration !== null && ($declaration['uuid'] ?? '') !== '') {
			return (string)$declaration['uuid'];
		}

		return null;

	}//end storedUuid()

	/**
	 * The save options for a routing declaration: the register and schema, and the stored uuid when there is one.
	 *
	 * @param array<string, mixed>|null $existing The stored declaration, or null when there is none.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(?array $existing): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
			uuid: $this->storedUuid(declaration: $existing)
		);

	}//end saveOptions()

	/**
	 * The routing that applies to one record type.
	 *
	 * @param string $declaringApp The app that owns the record type.
	 * @param string $typeReference The record type.
	 *
	 * @return array<string, mixed>|null The declaration, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function find(string $declaringApp, string $typeReference): ?array {
		if ($declaringApp === '' || $typeReference === '') {
			return null;
		}

		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` reads `@self.register` and `@self.schema` as
			// numeric ids and answers a slug with zero rows and no error, so
			// every routing declaration read as absent and apply() stamped
			// `acceptance.required = false` on documents whose declaring app
			// had asked for acceptance. Filters stay BARE keys.
			$results = $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: self::SCHEMA,
				filters: [
					'declaringApp' => $declaringApp,
					'typeReference' => $typeReference,
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[IntakeRoutingService] could not read the routing declarations',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return null;
		}

		if (is_array($results) === false || $results === []) {
			return null;
		}

		return $this->normalise(row: $results[0]);

	}//end find()

	/**
	 * Read one OpenRegister row into the flat shape this service uses.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed>|null The declaration, or null when the row is not one.
	 *
	 * @spec exclude Shape adapter over an OpenRegister response.
	 */
	private function normalise(mixed $row): ?array {
		$row = $this->plainRow(row: $row);
		if (is_array($row) === false) {
			return null;
		}

		$fields = $this->fieldsOf(row: $row);
		$fields['uuid'] = (string)($fields['uuid'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? ($row['id'] ?? ''))));

		return $fields;

	}//end normalise()

	/**
	 * The row as it serialises, when it is a serialisable object.
	 *
	 * @param mixed $row The stored row.
	 *
	 * @return mixed The serialised row, or the row itself.
	 */
	private function plainRow(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return $row;

	}//end plainRow()

	/**
	 * The routing fields of a row: its wrapped `object` payload when it has one, otherwise the row.
	 *
	 * @param array<string, mixed> $row The plain row.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function fieldsOf(array $row): array {
		if (isset($row['object']) === true && is_array($row['object']) === true) {
			return $row['object'];
		}

		return $row;

	}//end fieldsOf()

	/**
	 * Apply the declaration of one record type to a document being filed.
	 *
	 * @param array<string, mixed> $document The intake document being assigned.
	 * @param string $declaringApp The app that owns the target record type.
	 * @param string $typeReference The target record type.
	 *
	 * @return array<string, mixed> The document, routed or deliberately not.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function apply(array $document, string $declaringApp, string $typeReference): array {
		$declaration = $this->find(declaringApp: $declaringApp, typeReference: $typeReference);
		if ($declaration === null) {
			$document['routing'] = '';
			$document['acceptance'] = ['required' => false];

			return $document;
		}

		$document['routing'] = (string)($declaration['routeTo'] ?? '');
		$document['acceptance'] = [
			'required' => (bool)($declaration['requiresAcceptance'] ?? false),
			'acceptedBy' => '',
			'acceptedAt' => '',
		];

		return $document;

	}//end apply()
}//end class
