<?php

/**
 * Case system destination matching
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use InvalidArgumentException;

/**
 * Which case system destination a template maps to, and how a stored row reads.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 */
final class CaseSystemDestinationMatch {

	/**
	 * The refusal of a second active destination.
	 */
	public const DUPLICATE_ACTIVE = 'An active destination for this template already exists.';

	/**
	 * The fields an admin may set on a destination.
	 */
	private const DESTINATION_INPUT = [
		'templateNamespace',
		'templateId',
		'sourceId',
		'informatieobjecttype',
		'vertrouwelijkheidaanduiding',
		'bronorganisatie',
	];

	/**
	 * The destination fields copied into the delivery's metadata.
	 *
	 * @var string[]
	 */
	private const DESTINATION_FIELDS = ['informatieobjecttype', 'vertrouwelijkheidaanduiding', 'bronorganisatie'];

	/**
	 * A stable uuid for a destination a request names inline.
	 *
	 * A delivery requires a uuid `destinationId`, and an inline destination is
	 * not a stored object, so it had none: the delivery was refused and the
	 * document never queued for the case system (only a warning said so; live,
	 * 25 Nov 2026). The id is a name-based (version 5 style) uuid of the
	 * destination's own fields, so the same destination always gets the same
	 * id and a repeated request finds its existing delivery.
	 *
	 * @param array<string, mixed> $destination The request's destination.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
	 */
	public function inlineDestinationId(array $destination): string {
		unset($destination['id']);
		ksort($destination);
		$hash = sha1('filinq:case-system-destination:'.json_encode($destination));
		$hex  = substr($hash, 0, 12).'5'.substr($hash, 13, 3).dechex((hexdec($hash[16]) & 0x3) | 0x8).substr($hash, 17, 15);

		return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12)]);

	}//end inlineDestinationId()

	/**
	 * The first destination for this template (by its id), else for its namespace without a template id.
	 *
	 * @param array<int, array<string, mixed>> $destinations The active destinations.
	 * @param array<string, mixed>             $template     The template (`id`, `namespace`).
	 *
	 * @return array<string, mixed>|null The destination.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	public function firstMatch(array $destinations, array $template): ?array {
		$probes = [
			['templateId' => (string) ($template['id'] ?? '')],
			['templateId' => '', 'templateNamespace' => (string) ($template['namespace'] ?? '')],
		];
		foreach ($probes as $probe) {
			$found = $this->firstCovering(destinations: $destinations, probe: $probe);
			if ($found !== null) {
				return $found;
			}
		}

		return null;

	}//end firstMatch()

	/**
	 * The first destination covering what a probe names; none for an empty probe.
	 *
	 * @param array<int, array<string, mixed>> $destinations The active destinations.
	 * @param array<string, string>            $probe        A template id, or a namespace without one.
	 *
	 * @return array<string, mixed>|null The destination.
	 */
	private function firstCovering(array $destinations, array $probe): ?array {
		if (implode('', $probe) === '') {
			return null;
		}

		foreach ($destinations as $destination) {
			if ($this->coverSame(first: $probe, second: $destination) === true) {
				return $destination;
			}
		}

		return null;

	}//end firstCovering()

	/**
	 * Whether two destinations cover the same template, or the same namespace without a template.
	 *
	 * @param array<string, mixed> $first  One destination.
	 * @param array<string, mixed> $second The other.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	public function coverSame(array $first, array $second): bool {
		$template = (string) ($first['templateId'] ?? '');
		if ($template !== '') {
			return (string) ($second['templateId'] ?? '') === $template;
		}

		$namespace = (string) ($first['templateNamespace'] ?? '');

		return $namespace !== '' && (string) ($second['templateId'] ?? '') === '' && (string) ($second['templateNamespace'] ?? '') === $namespace;

	}//end coverSame()

	/**
	 * Refuse a destination that would be a second active one for its template or namespace.
	 *
	 * @param array<string, mixed>             $destination The destination about to be saved.
	 * @param array<int, array<string, mixed>> $declared    Every destination already declared.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When another active destination covers the same template or namespace.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-an-admin-declares-where-generated-documents-go-in-the-case-system-req-gsc-001
	 */
	public function assertSingleActive(array $destination, array $declared): void {
		if (($destination['active'] ?? false) !== true) {
			return;
		}

		$own = (string) ($destination['id'] ?? '');
		foreach ($declared as $other) {
			if (($other['active'] ?? false) !== true || ($own !== '' && (string) ($other['id'] ?? '') === $own)) {
				continue;
			}

			if ($this->coverSame(first: $destination, second: $other) === true) {
				throw new InvalidArgumentException(self::DUPLICATE_ACTIVE);
			}
		}

	}//end assertSingleActive()

	/**
	 * One stored object as an array, its id under `id`.
	 *
	 * @param mixed $entry An array or an object entity.
	 *
	 * @return array<string, mixed>|null The row.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	public function rowOf(mixed $entry): ?array {
		$row = $entry;
		if (is_object($entry) === true && method_exists($entry, 'jsonSerialize') === true) {
			$row = $entry->jsonSerialize();
		}

		if (is_array($row) === false) {
			return null;
		}

		$row['id'] ??= ($row['@self']['id'] ?? null);

		return $row;

	}//end rowOf()
	/**
	 * What filinq fills for integriq to map (design D6).
	 *
	 * @param array<string, mixed> $document The generatedDocument.
	 * @param array<string, mixed> $context  The author, creation date and MIME type, and the destination under 'destination'.
	 *
	 * @return array<string, mixed> The metadata.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	public function metadata(array $document, array $context): array {
		$fileName = basename((string) ($document['filePath'] ?? ''));
		$metadata = [
			'titel' => pathinfo($fileName, PATHINFO_FILENAME),
			'bestandsnaam' => $fileName,
			'formaat' => (string) ($context['mimeType'] ?? ''),
			'taal' => 'dut',
			'creatiedatum' => (string) ($context['createdAt'] ?? ''),
			'auteur' => (string) ($context['author'] ?? ''),
		];
		foreach (self::DESTINATION_FIELDS as $field) {
			$metadata[$field] = (string) ($context['destination'][$field] ?? '');
		}

		return $metadata;

	}//end metadata()

	/**
	 * Read and validate a destination from the request input.
	 *
	 * @param array<string, mixed> $input The request input.
	 *
	 * @return array<string, mixed> The destination fields.
	 *
	 * @throws InvalidArgumentException When it names neither a template nor a namespace, or has no source.
	 *
	 * @spec openspec/specs/case-system-delivery/spec.md
	 */
	public function fromInput(array $input): array {
		$destination = [];
		foreach (self::DESTINATION_INPUT as $field) {
			$destination[$field] = trim((string) ($input[$field] ?? ''));
		}

		$destination['active'] = ($input['active'] ?? false) === true;
		if ($destination['templateId'] === '' && $destination['templateNamespace'] === '') {
			throw new InvalidArgumentException('A destination names a template or a template namespace.');
		}

		if ($destination['sourceId'] === '') {
			throw new InvalidArgumentException('A destination names a bridge source.');
		}

		return $destination;

	}//end fromInput()
}//end class
