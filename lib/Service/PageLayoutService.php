<?php

/**
 * Page Layout Service
 *
 * The paper a generated document leaves the building on: size, margins, header,
 * footer, logo, and whether the first page differs the way briefpapier usually
 * does.
 *
 * A layout is VERSIONED, and editing one makes a new version rather than
 * changing the old one. A besluit sent in March was sent on March's paper; a
 * layout edited in April that rewrote it would change what the organisation
 * says it sent, and nothing on the document would say it had changed.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\PageLayoutServiceInterface;
use OCA\Filinq\Service\Support\LanguageMapText;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Resolves, versions and applies a page layout.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */
class PageLayoutService implements PageLayoutServiceInterface {

	/**
	 * The layout texts the register marks translatable.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_FIELDS = ['name', 'header', 'footer', 'firstPageHeader', 'firstPageFooter'];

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
	 * The layout a template names, at the version it names.
	 *
	 * A template that names no version gets the ACTIVE one, which is the
	 * current paper. A template that names version 2 gets version 2, even
	 * after version 3 exists: that is the whole reason versions exist.
	 *
	 * @param string $name The layout name.
	 * @param int|null $version The version it names, or null for the active one.
	 *
	 * @return array<string, mixed>|null The layout, or null when there is none.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function resolve(string $name, ?int $version = null): ?array {
		if ($name === '') {
			return null;
		}

		$versions = $this->versionsOf(name: $name);
		if ($versions === []) {
			return null;
		}

		if ($version !== null) {
			return $this->numbered(versions: $versions, version: $version);
		}

		return $this->activeOrNewest(versions: $versions);

	}//end resolve()

	/**
	 * The first stored version carrying a layout version number.
	 *
	 * @param array<int, array<string, mixed>> $versions The stored versions.
	 * @param int $version The version number.
	 *
	 * @return array<string, mixed>|null The version, or null when none carries the number.
	 */
	private function numbered(array $versions, int $version): ?array {
		foreach ($versions as $candidate) {
			if ((int)($candidate['layoutVersion'] ?? 0) === $version) {
				return $candidate;
			}
		}

		return null;
	}//end numbered()

	/**
	 * The first active version, or else the first one.
	 *
	 * @param array<int, array<string, mixed>> $versions The stored versions, newest first, never empty.
	 *
	 * @return array<string, mixed> The version.
	 */
	private function activeOrNewest(array $versions): array {
		foreach ($versions as $candidate) {
			if (($candidate['active'] ?? false) === true) {
				return $candidate;
			}
		}

		return $versions[0];
	}//end activeOrNewest()

	/**
	 * Every layout at its active version, for the admin list.
	 *
	 * @return array<int, array<string, mixed>> The active layouts, by name.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function activeLayouts(): array {
		$layouts = $this->search(filters: ['active' => true]);
		usort(
			$layouts,
			static fn (array $left, array $right): int => strcmp((string)($left['name'] ?? ''), (string)($right['name'] ?? ''))
		);

		return $layouts;

	}//end activeLayouts()

	/**
	 * Write the first version of a new layout.
	 *
	 * The version bookkeeping is the service's, never the caller's, exactly as
	 * for an edit.
	 *
	 * @param string $name The layout name.
	 * @param array<string, mixed> $fields The paper, margins, header, footer, logo and first-page fields.
	 *
	 * @return array<string, mixed> The stored version 1.
	 *
	 * @throws RuntimeException When the name is empty or already taken, or the write fails.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function create(string $name, array $fields): array {
		$name = trim($name);
		if ($name === '') {
			throw new RuntimeException(message: 'A page layout needs a name.');
		}

		if ($this->resolve(name: $name) !== null) {
			throw new RuntimeException(message: 'There is already a page layout called ' . $name . '.');
		}

		unset($fields['uuid']);
		$fields['name'] = $name;
		$fields['layoutVersion'] = 1;
		$fields['supersedes'] = '';
		$fields['active'] = true;

		return $this->save(layout: $fields);

	}//end create()

	/**
	 * Edit a layout by writing the next version of it.
	 *
	 * The earlier version is left on disk and only marked inactive. Documents
	 * and templates naming it keep resolving to exactly what they were made
	 * with.
	 *
	 * @param string $name The layout name.
	 * @param array<string, mixed> $changes The fields to change.
	 *
	 * @return array<string, mixed> The new version.
	 *
	 * @throws RuntimeException When there is no such layout, or the write fails.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function edit(string $name, array $changes): array {
		$current = $this->resolve(name: $name);
		if ($current === null) {
			throw new RuntimeException(message: 'There is no page layout called ' . $name . '.');
		}

		unset($changes['layoutVersion'], $changes['supersedes'], $changes['name']);

		$next = array_merge($current, $changes);
		$next['name'] = $name;
		$next['layoutVersion'] = ((int)($current['layoutVersion'] ?? 1) + 1);
		$next['supersedes'] = (string)($current['uuid'] ?? '');
		$next['active'] = true;
		unset($next['uuid']);

		$stored = $this->save(layout: $next);

		$retired = $current;
		$retired['active'] = false;
		$this->save(layout: $retired, uuid: (string)($current['uuid'] ?? ''));

		return $stored;

	}//end edit()

	/**
	 * The PDF options one layout asks for.
	 *
	 * @param array<string, mixed> $layout The layout.
	 *
	 * @return array<string, mixed> The options, in the shape the render pipeline takes.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function pdfOptions(array $layout): array {
		$orientation = 'P';
		if (((string)($layout['orientation'] ?? 'portrait')) === 'landscape') {
			$orientation = 'L';
		}

		$options = [
			'format' => (string)($layout['paperSize'] ?? 'A4'),
			'orientation' => $orientation,
			'header' => (string)($layout['header'] ?? ''),
			'footer' => (string)($layout['footer'] ?? ''),
		];

		if (isset($layout['margins']) === true && is_array($layout['margins']) === true) {
			$options['margin'] = $layout['margins'];
		}

		if (($layout['firstPageDiffers'] ?? false) === true) {
			$options['firstPage'] = [
				'header' => (string)($layout['firstPageHeader'] ?? ''),
				'footer' => (string)($layout['firstPageFooter'] ?? ''),
			];
		}

		if ((int)($layout['logo'] ?? 0) > 0) {
			$options['logoFileId'] = (int)$layout['logo'];
		}

		return $options;

	}//end pdfOptions()

	/**
	 * Record on a generated document which layout version made it.
	 *
	 * @param array<string, mixed> $document The generated-document entry.
	 * @param array<string, mixed>|null $layout The layout it rendered through.
	 *
	 * @return array<string, mixed> The entry, naming the layout version.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function stamp(array $document, ?array $layout): array {
		if ($layout === null) {
			return $document;
		}

		$document['layoutId'] = (string)($layout['uuid'] ?? '');
		$document['layoutVersion'] = (int)($layout['layoutVersion'] ?? 0);

		return $document;

	}//end stamp()

	/**
	 * Every version of one layout, newest version first.
	 *
	 * @param string $name The layout name.
	 *
	 * @return array<int, array<string, mixed>> The versions.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function versionsOf(string $name): array {
		$versions = $this->search(filters: ['name' => $name]);

		usort(
			$versions,
			static fn (array $left, array $right): int => ((int)($right['layoutVersion'] ?? 0) <=> (int)($left['layoutVersion'] ?? 0))
		);

		return $versions;

	}//end versionsOf()

	/**
	 * The stored layouts matching the filters, as plain field arrays.
	 *
	 * @param array<string, mixed> $filters The OpenRegister filters.
	 *
	 * @return array<int, array<string, mixed>> The layouts.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	private function search(array $filters): array {
		$results = $this->readRows(filters: $filters);

		$versions = [];
		foreach ($results as $result) {
			$data = $this->plainRow(row: $result);
			if (is_array($data) === true) {
				$versions[] = $this->layoutFields(data: $data);
			}
		}

		return $versions;

	}//end search()

	/**
	 * Read the page layout rows that match the filters; an unreadable store reads as no rows.
	 *
	 * @param array<string, mixed> $filters The search filters.
	 *
	 * @return array<int|string, mixed> The raw rows.
	 */
	private function readRows(array $filters): array {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` answers a slug with zero rows and no error, so
			// resolve() found no version, stamp() stamped no layout, and the
			// layout list rendered empty.
			$results = $this->searchRows(filters: $filters);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[PageLayoutService] could not read the page layouts',
				context: ['file' => __FILE__, 'line' => __LINE__, 'filters' => $filters, 'error' => $e->getMessage()]
			);

			return [];
		}

		if (is_array($results) === false) {
			return [];
		}

		return $results;

	}//end readRows()

	/**
	 * Search the page layout rows that match the filters, by slug.
	 *
	 * @param array<string, mixed> $filters The search filters.
	 *
	 * @return mixed The raw search result.
	 */
	private function searchRows(array $filters): mixed {
		return $this->objectResolver->slugSearch()->search(
			register: IntakeRepository::REGISTER,
			schema: self::SCHEMA,
			filters: $filters
		);

	}//end searchRows()

	/**
	 * A search row as its serialized form when it can serialize itself.
	 *
	 * @param mixed $row The row.
	 *
	 * @return mixed The plain row.
	 */
	private function plainRow(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return $row;
	}//end plainRow()

	/**
	 * The layout fields of a plain row, with the uuid the row or its envelope carries.
	 *
	 * @param array<string, mixed> $data The plain row.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function layoutFields(array $data): array {
		$fields = $data;
		if (isset($data['object']) === true && is_array($data['object']) === true) {
			$fields = $data['object'];
		}

		$fields['uuid'] = (string)($fields['uuid'] ?? ($data['uuid'] ?? ($data['@self']['id'] ?? ($data['id'] ?? ''))));

		// The register marks the texts translatable, so OpenRegister answers them
		// as a language map ({"nl": "Pagina 1"}). A layout is one paper: the
		// render options, the version list and the name lookup take its text.
		$text = new LanguageMapText();
		foreach (self::TEXT_FIELDS as $field) {
			if (isset($fields[$field]) === true && is_array($fields[$field]) === true) {
				$fields[$field] = $text->text(value: $fields[$field]);
			}
		}

		return $fields;
	}//end layoutFields()

	/**
	 * Write one layout.
	 *
	 * @param array<string, mixed> $layout The layout.
	 * @param string $uuid The uuid to write under, or an empty string to create one.
	 *
	 * @return array<string, mixed> The stored layout.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	private function save(array $layout, string $uuid = ''): array {
		// A layout read back from OpenRegister carries its identity as `id` and
		// `@self` too. Left in, OpenRegister updates THAT object: a new version
		// overwrote the old one and the retire write then turned it back into
		// version 1, so an edit left one inactive version 1 (live, 30 Nov 2026).
		// The uuid argument alone names the object written to.
		unset($layout['uuid'], $layout['id'], $layout['@self']);

		$stored = $this->write(layout: $layout, uuid: $uuid);

		if (is_array($stored) === false) {
			return $layout;
		}

		return $stored;

	}//end save()

	/**
	 * Write a layout to OpenRegister, mapping any failure to a RuntimeException.
	 *
	 * @param array<string, mixed> $layout The layout fields without their identity.
	 * @param string               $uuid   The uuid to update, or an empty string to create.
	 *
	 * @return mixed The stored object as OpenRegister returns it.
	 *
	 * @throws RuntimeException When the write fails.
	 */
	private function write(array $layout, string $uuid): mixed {
		try {
			return $this->storeObject(layout: $layout, uuid: $uuid);
		} catch (Throwable $e) {
			throw new RuntimeException(
				message: 'Could not store the page layout: ' . $e->getMessage(),
				code: 0,
				previous: $e
			);
		}

	}//end write()

	/**
	 * Save a layout in OpenRegister.
	 *
	 * @param array<string, mixed> $layout The layout fields without their identity.
	 * @param string               $uuid   The uuid to update, or an empty string to create.
	 *
	 * @return mixed The stored object as OpenRegister returns it.
	 */
	private function storeObject(array $layout, string $uuid): mixed {
		$target = null;
		if ($uuid !== '') {
			$target = $uuid;
		}

		return $this->objectResolver->resolve()->saveObject(
			object: $layout,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: IntakeRepository::REGISTER, schema: self::SCHEMA),
				uuid: $target
			)
		);

	}//end storeObject()
}//end class
