<?php

/**
 * Case System Delivery Service
 *
 * Picks where a stored generated document goes in the case system and
 * records one delivery per document and destination, for integriq's push
 * synchronisation to send. Filinq never calls a ZGW or StUF endpoint itself.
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
 *
 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\CaseSystemDeliveryServiceInterface;
use OCA\Filinq\Service\Support\CaseSystemDestinationMatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IUserManager;
use RuntimeException;
use Throwable;

/**
 * Destinations and deliveries (design D2, D5, D6).
 *
 * A template-specific destination wins over a namespace one, and a request
 * may name its own. At most one destination is active per template and per
 * namespace. A document gets one delivery per destination: asking again
 * answers the delivery that exists, so the case system never receives a
 * duplicate from filinq.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
 */
class CaseSystemDeliveryService implements CaseSystemDeliveryServiceInterface {

	/**
	 * The register the bridge lands in.
	 */
	public const REGISTER = 'filinq';

	/**
	 * The destination schema.
	 */
	public const DESTINATION_SCHEMA = 'caseSystemDestination';

	/**
	 * The delivery schema.
	 */
	public const DELIVERY_SCHEMA = 'caseSystemDelivery';

	/**
	 * The status a new delivery waits in.
	 */
	public const READY = 'ready_for_writeback';

	/**
	 * The refusal of a second active destination.
	 */
	public const DUPLICATE_ACTIVE = 'An active destination for this template already exists.';

	/**
	 * The status a delivery the case system refused waits in.
	 */
	public const FAILED = 'writeback_failed';

	/**
	 * The answer for a delivery that does not exist.
	 */
	public const NOT_FOUND = 'Delivery not found.';

	/**
	 * The refusal of a retry on a delivery that did not fail.
	 */
	public const NOT_FAILED = 'Only a failed delivery can be retried.';

	/**
	 * The refusal of a case-system request that files nothing (design D3).
	 */
	public const MUST_STORE = 'A document sent to the case system must be stored first. Use output mode files or both.';

	/**
	 * The warning when a destination applied but the store failed (design D3).
	 */
	public const NOT_STORED = 'Not sent to the case system: the document was not stored.';

	/**
	 * The warning when the generatedDocument entry could not be written, so there is nothing to deliver.
	 */
	public const NO_RECORD = 'Not sent to the case system: the generated document could not be recorded.';

	/**
	 * The prefix of the warning when the delivery itself could not be written (design D4).
	 */
	public const NOT_RECORDED = 'Not sent to the case system: ';

	/**
	 * The generated document schema the delivery is linked from.
	 */
	public const DOCUMENT_SCHEMA = 'generatedDocument';

	/**
	 * The mime type of each output format.
	 */
	private const MIME_TYPES = [
		'pdf' => 'application/pdf',
		'odf' => 'application/vnd.oasis.opendocument.text',
		'html' => 'text/html',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	];

	/**
	 * Which destination a template maps to, and the metadata a delivery sends.
	 *
	 * @var CaseSystemDestinationMatch
	 */
	private readonly CaseSystemDestinationMatch $destinationMatch;

	/**
	 * The most destinations read at once.
	 */
	private const DESTINATION_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objects OpenRegister's ObjectService.
	 * @param IUserManager|null             $users   Names the generating user as the delivery's author.
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objects,
		private readonly ?IUserManager $users=null,
	) {
		$this->destinationMatch = new CaseSystemDestinationMatch();
	}//end __construct()

	/**
	 * Record the delivery of one generation and link it from its generatedDocument (design D3, D4).
	 *
	 * Never throws: a failure to record becomes a warning, so the generation
	 * itself still succeeds.
	 *
	 * @param array<string, mixed> $template   The template (`id`, `namespace`).
	 * @param array<string, mixed> $document   The generatedDocument entry just written ([] when it failed).
	 * @param array<string, mixed> $generation `stored` (`fileId`, `path`), `options` and `format` of the generation.
	 *
	 * @return array{document: array<string, mixed>, delivery: array<string, mixed>|null, warnings: array<int, string>}
	 *         The entry (with `caseSystemDeliveryId` when linked), the delivery and any warnings.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
	 */
	public function recordGeneration(array $template, array $document, array $generation): array {
		$outcome = ['document' => $document, 'delivery' => null, 'warnings' => []];
		$options = (array) ($generation['options'] ?? []);

		$found = $this->lookupDestination(template: $template, options: $options);
		if ($found['warning'] !== null) {
			$outcome['warnings'][] = $found['warning'];
		}

		$destination = $found['destination'];
		if ($destination === null) {
			return $outcome;
		}

		return $this->recordDelivery(
			outcome: $outcome,
			generated: ['document' => $document, 'destination' => $destination, 'generation' => $generation]
		);

	}//end recordGeneration()

	/**
	 * Find the destination of a generation; a lookup that fails becomes a warning.
	 *
	 * @param array<string, mixed> $template The template (`id`, `namespace`).
	 * @param array<string, mixed> $options  The generation's options.
	 *
	 * @return array{destination: array<string, mixed>|null, warning: string|null} The destination, or why none was found.
	 */
	private function lookupDestination(array $template, array $options): array {
		try {
			$destination = $this->destinationFor(template: $template, override: self::overrideOf(options: $options));
		} catch (Throwable $e) {
			return ['destination' => null, 'warning' => self::NOT_RECORDED . $e->getMessage()];
		}

		return ['destination' => $destination, 'warning' => null];

	}//end lookupDestination()

	/**
	 * Deliver one generation to its destination, unless its stored file is refused; a failure becomes a warning.
	 *
	 * @param array<string, mixed> $outcome   The outcome so far.
	 * @param array<string, mixed> $generated `document` (the generatedDocument entry), `destination` and `generation`.
	 *
	 * @return array<string, mixed> The outcome with the delivery, or with the warning that says why not.
	 */
	private function recordDelivery(array $outcome, array $generated): array {
		$document = $this->destinationMatch->rowOf(entry: $generated['document']) ?? [];
		$refusal  = $this->refusalOf(stored: (array) ($generated['generation']['stored'] ?? []), document: $document);
		if ($refusal !== null) {
			$outcome['warnings'][] = $refusal;
			return $outcome;
		}

		try {
			return $this->deliverGenerated(outcome: $outcome, generated: ['document' => $document] + $generated);
		} catch (Throwable $e) {
			$outcome['warnings'][] = self::NOT_RECORDED . $e->getMessage();
		}

		return $outcome;

	}//end recordDelivery()

	/**
	 * Deliver a stored generated document and link the delivery on its entry.
	 *
	 * @param array<string, mixed> $outcome   The outcome so far.
	 * @param array<string, mixed> $generated `document` (the generatedDocument row), `destination` (the matching destination) and `generation`
	 *                                        (`stored`, `options` and `format`).
	 *
	 * @return array<string, mixed> The outcome with the delivery and the linked entry.
	 */
	private function deliverGenerated(array $outcome, array $generated): array {
		['document' => $document, 'destination' => $destination, 'generation' => $generation] = $generated;
		$stored   = (array) ($generation['stored'] ?? []);
		$options  = (array) ($generation['options'] ?? []);
		$delivery = $this->deliver(
			document: $document + ['fileId' => $stored['fileId'], 'filePath' => ($stored['path'] ?? '')],
			destination: $destination,
			context: $this->contextFor(options: $options, format: (string) ($generation['format'] ?? ''))
		);
		$outcome['delivery'] = $delivery;
		$outcome['document'] = $this->link(document: $document, deliveryId: (string) ($delivery['id'] ?? ''));

		return $outcome;

	}//end deliverGenerated()

	/**
	 * Why a generated document cannot get a delivery, or null when it can.
	 *
	 * @param array<string, mixed> $stored   `fileId` and `path` of the stored file.
	 * @param array<string, mixed> $document The generatedDocument row.
	 *
	 * @return string|null The warning, or null.
	 */
	private function refusalOf(array $stored, array $document): ?string {
		if (($stored['fileId'] ?? null) === null) {
			return self::NOT_STORED;
		}

		if ((string) ($document['id'] ?? '') === '') {
			return self::NO_RECORD;
		}

		return null;

	}//end refusalOf()

	/**
	 * The case-system destination a generation's options name, or null.
	 *
	 * @param array<string, mixed> $options The generation options.
	 *
	 * @return array<string, mixed>|null The override.
	 */
	private static function overrideOf(array $options): ?array {
		$override = ($options['output']['caseSystem'] ?? null);
		if (is_array($override) === false) {
			return null;
		}

		return $override;

	}//end overrideOf()

	/**
	 * The statuses the bridge panel lists: waiting and failed.
	 */
	private const OPEN_STATUSES = [self::READY, self::FAILED];

	/**
	 * Every declared destination, for the bridge panel.
	 *
	 * @return array<int, array<string, mixed>> The destinations.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-an-admin-declares-where-generated-documents-go-in-the-case-system-req-gsc-001
	 */
	public function listDestinations(): array {
		return $this->destinations();

	}//end listDestinations()

	/**
	 * The waiting and failed deliveries, for the bridge panel.
	 *
	 * @return array<int, array<string, mixed>> The deliveries, waiting ones first.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-deliverys-outcome-is-visible-and-a-failure-can-be-retried-req-gsc-003
	 */
	public function openDeliveries(): array {
		$open = [];
		foreach (self::OPEN_STATUSES as $status) {
			$rows = $this->rows(schema: self::DELIVERY_SCHEMA, filters: ['deliveryStatus' => $status], limit: self::DESTINATION_LIMIT);
			$open = array_merge($open, $rows);
		}

		return $open;

	}//end openDeliveries()

	/**
	 * Create or update a destination; a second active one for the same template or namespace is refused.
	 *
	 * @param array<string, mixed> $input The destination fields, with `id` to update an existing one.
	 *
	 * @return array<string, mixed> The destination as stored.
	 *
	 * @throws InvalidArgumentException When it names neither a template nor a namespace, has no source,
	 *                                  or would be a second active destination.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-an-admin-declares-where-generated-documents-go-in-the-case-system-req-gsc-001
	 */
	public function saveDestination(array $input): array {
		$destination = $this->destinationMatch->fromInput(input: $input);
		$id = trim((string) ($input['id'] ?? ''));
		$this->assertSingleActive(destination: $destination + ['id' => $id]);
		$uuid = null;
		if ($id !== '') {
			$uuid = $id;
		}

		$saved = $this->objects->resolve()->saveObject(
			object: $destination,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::DESTINATION_SCHEMA),
				uuid: $uuid
			)
		);

		return ($this->destinationMatch->rowOf(entry: $saved) ?? ($destination + ['id' => $id]));

	}//end saveDestination()

	/**
	 * Put a failed delivery back in the queue, on the same object (REQ-GSC-003, design D5).
	 *
	 * @param string $id The delivery id.
	 *
	 * @return array<string, mixed> The delivery, waiting again.
	 *
	 * @throws RuntimeException 404 when there is no such delivery, 409 when it is not in `writeback_failed`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-deliverys-outcome-is-visible-and-a-failure-can-be-retried-req-gsc-003
	 */
	public function retry(string $id): array {
		$row = $this->failedDelivery(id: $id);
		$fields = $row;
		unset($fields['@self'], $fields['id'], $fields['errorMessage']);
		$fields['deliveryStatus'] = self::READY;

		$saved = $this->objects->resolve()->saveObject(
			object: $fields,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::DELIVERY_SCHEMA),
				uuid: (string) ($row['id'] ?? $id)
			)
		);

		return ($this->destinationMatch->rowOf(entry: $saved) ?? ($fields + ['id' => $id]));

	}//end retry()

	/**
	 * Find a delivery that is in `writeback_failed`.
	 *
	 * @param string $id The delivery id.
	 *
	 * @return array<string, mixed> The delivery row.
	 *
	 * @throws RuntimeException 404 when there is no such delivery, 409 when it is not failed.
	 */
	private function failedDelivery(string $id): array {
		$row = $this->deliveryRow(id: $id);
		if ($row === null) {
			throw new RuntimeException(self::NOT_FOUND, 404);
		}

		if (($row['deliveryStatus'] ?? '') !== self::FAILED) {
			throw new RuntimeException(self::NOT_FAILED, 409);
		}

		return $row;

	}//end failedDelivery()

	/**
	 * The stored delivery record with this id, or null when the id is empty or unknown.
	 *
	 * @param string $id The delivery record's id.
	 *
	 * @return array<string, mixed>|null The delivery record.
	 */
	private function deliveryRow(string $id): ?array {
		if ($id === '') {
			return null;
		}

		return $this->destinationMatch->rowOf(
			entry: $this->objects->resolve()->find(
				id: $id,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::DELIVERY_SCHEMA),
				_rbac: false
			)
		);

	}//end deliveryRow()

	/**
	 * Who generated the document, when, and in which mime type (design D6).
	 *
	 * @param array<string, mixed> $options The generation options (`userId`).
	 * @param string               $format  The output format.
	 *
	 * @return array<string, mixed> The context deliver() takes.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	private function contextFor(array $options, string $format): array {
		$userId = (string) ($options['userId'] ?? '');
		$author = $userId;
		$user   = null;
		if ($userId !== '' && $this->users !== null) {
			$user = $this->users->get($userId);
		}

		if ($user !== null) {
			$author = $user->getDisplayName();
		}

		return [
			'author' => $author,
			'generatedBy' => $userId,
			'createdAt' => date('Y-m-d'),
			'mimeType' => (self::MIME_TYPES[$format] ?? 'application/octet-stream'),
		];

	}//end contextFor()

	/**
	 * Put the delivery's id on its generatedDocument; unchanged when it is already there.
	 *
	 * @param array<string, mixed> $document   The generatedDocument entry, its id under `id`.
	 * @param string               $deliveryId The delivery id.
	 *
	 * @return array<string, mixed> The entry as stored.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	private function link(array $document, string $deliveryId): array {
		if ($deliveryId === '' || (string) ($document['caseSystemDeliveryId'] ?? '') === $deliveryId) {
			return $document;
		}

		$documentId = (string) $document['id'];
		$fields     = $document;
		unset($fields['@self'], $fields['id']);
		$fields['caseSystemDeliveryId'] = $deliveryId;

		$saved = $this->objects->resolve()->saveObject(
			object: $fields,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::DOCUMENT_SCHEMA),
				uuid: $documentId
			)
		);

		return ($this->destinationMatch->rowOf(entry: $saved) ?? ($fields + ['id' => $documentId]));

	}//end link()

	/**
	 * Where a document from this template goes, or null when nowhere.
	 *
	 * A request's own destination wins; then an active destination for the
	 * template; then an active one for the template's namespace.
	 *
	 * @param array<string, mixed>      $template The template (`id`, `namespace`).
	 * @param array<string, mixed>|null $override The request's `options.output.caseSystem`, if any.
	 *
	 * @return array<string, mixed>|null The destination.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-an-admin-declares-where-generated-documents-go-in-the-case-system-req-gsc-001
	 */
	public function destinationFor(array $template, ?array $override=null): ?array {
		if ($override !== null && $override !== []) {
			return $override + ['id' => $this->destinationMatch->inlineDestinationId(destination: $override)];
		}

		$active = array_values(array_filter($this->destinations(), static fn (array $d): bool => ($d['active'] ?? false) === true));

		return $this->destinationMatch->firstMatch(destinations: $active, template: $template);

	}//end destinationFor()

	/**
	 * Refuse a destination that would be a second active one for its template or namespace.
	 *
	 * @param array<string, mixed> $destination The destination about to be saved.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When another active destination covers the same template or namespace.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-an-admin-declares-where-generated-documents-go-in-the-case-system-req-gsc-001
	 */
	public function assertSingleActive(array $destination): void {
		if (($destination['active'] ?? false) !== true) {
			return;
		}

		$own = (string) ($destination['id'] ?? '');
		foreach ($this->destinations() as $other) {
			if (($other['active'] ?? false) !== true || ($own !== '' && (string) ($other['id'] ?? '') === $own)) {
				continue;
			}

			if ($this->destinationMatch->coverSame(first: $destination, second: $other) === true) {
				throw new InvalidArgumentException(self::DUPLICATE_ACTIVE);
			}
		}

	}//end assertSingleActive()

	/**
	 * The delivery of a stored document to a destination; the existing one when there is one.
	 *
	 * @param array<string, mixed> $document    The generatedDocument (`id`, `fileId`, `filePath`, `format`).
	 * @param array<string, mixed> $destination The destination from destinationFor().
	 * @param array<string, mixed> $context     `author` (display name), `generatedBy` (user id), `createdAt` (Y-m-d), `mimeType`.
	 *
	 * @return array<string, mixed> The delivery.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
	 */
	public function deliver(array $document, array $destination, array $context): array {
		$documentId    = (string) ($document['id'] ?? '');
		$destinationId = (string) ($destination['id'] ?? '');

		$existing = $this->existingDelivery(documentId: $documentId, destinationId: $destinationId);
		if ($existing !== null) {
			return $existing;
		}

		$delivery = [
			'generatedDocumentId' => $documentId,
			'destinationId' => $destinationId,
			'sourceId' => (string) ($destination['sourceId'] ?? ''),
			'fileId' => (int) ($document['fileId'] ?? 0),
			'metadata' => $this->destinationMatch->metadata(document: $document, context: $context + ['destination' => $destination]),
			'deliveryStatus' => self::READY,
			'generatedBy' => (string) ($context['generatedBy'] ?? ''),
		];
		if ((string) ($destination['zaakUrl'] ?? '') !== '') {
			$delivery['zaakUrl'] = (string) $destination['zaakUrl'];
		}

		$saved = $this->objects->resolve()->saveObject(
			object: $delivery,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::DELIVERY_SCHEMA))
		);

		return ($this->destinationMatch->rowOf(entry: $saved) ?? $delivery);

	}//end deliver()

	/**
	 * Every declared destination.
	 *
	 * @return array<int, array<string, mixed>> The destinations.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	private function destinations(): array {
		return $this->rows(schema: self::DESTINATION_SCHEMA, filters: [], limit: self::DESTINATION_LIMIT);

	}//end destinations()

	/**
	 * The delivery of this document to this destination, if one exists.
	 *
	 * @param string $documentId    The generatedDocument id.
	 * @param string $destinationId The destination id ('' for a request's own destination).
	 *
	 * @return array<string, mixed>|null The delivery.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	private function existingDelivery(string $documentId, string $destinationId): ?array {
		if ($documentId === '') {
			return null;
		}

		$rows = $this->rows(schema: self::DELIVERY_SCHEMA, filters: ['generatedDocumentId' => $documentId], limit: self::DESTINATION_LIMIT);
		foreach ($rows as $row) {
			if ((string) ($row['destinationId'] ?? '') === $destinationId) {
				return $row;
			}
		}

		return null;

	}//end existingDelivery()

	/**
	 * Rows of one schema in the register, as arrays.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Extra filters.
	 * @param int                  $limit   The most rows.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	private function rows(string $schema, array $filters, int $limit): array {
		$found = $this->objects->resolve()->findAll(
			config: [
				'filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters),
				'limit' => $limit,
			],
			_rbac: false
		);

		$rows = [];
		foreach ($found as $entry) {
			$row = $this->destinationMatch->rowOf(entry: $entry);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;

	}//end rows()
}//end class
