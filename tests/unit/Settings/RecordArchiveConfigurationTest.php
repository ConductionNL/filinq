<?php

/**
 * The record schemas OpenRegister's archival stack manages, and the
 * auto-delete annotation that must stay off them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Correspondence, generated documents and publication records carry an
 * `archive` block in the keys OpenRegister reads; no record schema carries
 * `x-openregister-archival`, and every remaining annotation has the object shape.
 *
 * The keys were read on OpenRegister `development`: `RetentionService::applyArchivalMetadata()`
 * reads `enabled`, `defaultNominatie` and `defaultBewaartermijn`, `ClassificationOverride`
 * reads `classification`, and `ArchiveActionDateCalculator` reads `afleidingswijze`
 * with `closureField` (afgehandeld, termijn) or `bronEigenschap` (eigenschap).
 */
class RecordArchiveConfigurationTest extends TestCase {

	/**
	 * Per record schema: the derivation method and the key naming its date field.
	 */
	private const RECORDS = [
		'correspondence'    => ['afgehandeld', 'closureField', 'generatedAt'],
		'generatedDocument' => ['afgehandeld', 'closureField', 'generatedAt'],
		'publicationRecord' => ['eigenschap', 'bronEigenschap', 'publicatiedatum'],
	];

	/**
	 * The schemas of the register.
	 *
	 * @return array<string, array<string, mixed>> Schemas by slug.
	 */
	private function schemas(): array {
		$parsed = json_decode(json: (string) file_get_contents(filename: __DIR__ . '/../../../lib/Settings/filinq_register.json'), associative: true);
		$this->assertIsArray(actual: $parsed);

		return $parsed['components']['schemas'];

	}//end schemas()

	/**
	 * The three record schemas switch archiving on with a category and a date
	 * field that exists on the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archiefwet-retention-engine/spec.md#scenario-archive-configuration-names-the-category-derivation-method-and-trigger-field
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-each-record-schema-names-its-category-and-trigger-field
	 */
	public function testTheRecordSchemasCarryAnArchiveBlock(): void {
		$schemas = $this->schemas();

		foreach (self::RECORDS as $slug => [$method, $key, $field]) {
			$archive = $schemas[$slug]['archive'];
			$this->assertTrue(condition: $archive['enabled'], message: $slug);
			$this->assertSame(expected: $method, actual: $archive['afleidingswijze'], message: $slug);
			$this->assertSame(expected: $field, actual: $archive[$key], message: $slug);
			$this->assertArrayHasKey(key: $field, array: $schemas[$slug]['properties'], message: $slug . ' declares its date field');
			$this->assertIsString(actual: $archive['classification'], message: $slug);
			$this->assertArrayNotHasKey(key: 'classificatie', array: $archive, message: 'OpenRegister reads classification');
		}

	}//end testTheRecordSchemasCarryAnArchiveBlock()

	/**
	 * Correspondence keeps a destroy term as the default, now through a
	 * destruction list rather than the hourly sweep: the five years of its
	 * selectielijst row 6.1.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-correspondence-archival-after-7-years
	 */
	public function testCorrespondenceKeepsItsTermWithoutTheSweep(): void {
		$correspondence = $this->schemas()['correspondence'];

		$this->assertArrayNotHasKey(key: 'x-openregister-archival', array: $correspondence);
		$this->assertSame(expected: 'vernietigen', actual: $correspondence['archive']['defaultNominatie']);
		$this->assertSame(expected: 'P5Y', actual: $correspondence['archive']['defaultBewaartermijn']);

	}//end testCorrespondenceKeepsItsTermWithoutTheSweep()

	/**
	 * A document takes its category per record: the archive block names
	 * `retentionClass` as the override OpenRegister reads (`ClassificationOverride`),
	 * declares no schema-wide category, dates from a field the schema has, and
	 * keeps the old ten-year destroy term as the default for a document without
	 * one, now through a destruction list (REQ-DDARE-008).
	 *
	 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/tasks.md#task-2.2
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archiefwet-retention-engine/spec.md#scenario-a-document-takes-its-category-from-its-own-retention-class
	 */
	public function testADocumentTakesItsCategoryFromItsRetentionClass(): void {
		$document = $this->schemas()['managedDocument'];
		$archive = $document['archive'];

		$this->assertArrayNotHasKey(key: 'x-openregister-archival', array: $document);
		$this->assertTrue(condition: $archive['enabled']);
		$this->assertSame(expected: 'retentionClass', actual: $archive['classificationProperty']);
		$this->assertSame(expected: 'string', actual: $document['properties']['retentionClass']['type']);
		$this->assertArrayNotHasKey(key: 'classification', array: $archive);
		$this->assertSame(expected: 'eigenschap', actual: $archive['afleidingswijze']);
		$this->assertArrayHasKey(key: $archive['bronEigenschap'], array: $document['properties']);
		$this->assertSame(expected: 'vernietigen', actual: $archive['defaultNominatie']);
		$this->assertSame(expected: 'P10Y', actual: $archive['defaultBewaartermijn']);

	}//end testADocumentTakesItsCategoryFromItsRetentionClass()

	/**
	 * Each record schema names its VNG Selectielijst 2020 result number, not
	 * a placeholder (REQ-DDARE-009).
	 *
	 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/tasks.md#task-1.4
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archiefwet-retention-engine/spec.md#scenario-a-placeholder-or-wrong-code-is-a-production-blocker-not-a-cosmetic-gap
	 */
	public function testTheCategoriesAreSelectielijstResults(): void {
		$schemas = $this->schemas();

		$this->assertSame(
			expected: ['correspondence' => '6.1', 'generatedDocument' => '19.1', 'publicationRecord' => '20.1.2'],
			actual: array_map(
				static fn (string $slug): string => $schemas[$slug]['archive']['classification'],
				array_combine(array_keys(self::RECORDS), array_keys(self::RECORDS))
			)
		);

	}//end testTheCategoriesAreSelectielijstResults()

	/**
	 * No schema with an archive category, fixed or per record, declares the
	 * auto-delete annotation (REQ-DDARE-008).
	 *
	 * @return void
	 */
	public function testNoArchivedSchemaCarriesTheSweepAnnotation(): void {
		$both = [];
		foreach ($this->schemas() as $slug => $schema) {
			$archive = $schema['archive'] ?? null;
			$classified = (is_array($archive) === true && (isset($archive['classification']) === true || isset($archive['classificationProperty']) === true));
			if ($classified === true && array_key_exists(key: 'x-openregister-archival', array: $schema) === true) {
				$both[] = $slug;
			}
		}

		$this->assertSame(expected: [], actual: $both);

	}//end testNoArchivedSchemaCarriesTheSweepAnnotation()

	/**
	 * Every remaining annotation uses the object shape OpenRegister validates (REQ-DDARE-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archiefwet-retention-engine/spec.md#scenario-operational-log-annotations-use-the-object-shape-or-head-validates
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-batch-job-archival-after-1-year
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-a-bare-string-annotation-is-refused-on-schema-save
	 */
	public function testEveryRemainingAnnotationHasTheObjectShape(): void {
		$bare = [];
		foreach ($this->schemas() as $slug => $schema) {
			if (array_key_exists(key: 'x-openregister-archival', array: $schema) === false) {
				continue;
			}

			$retention = ($schema['x-openregister-archival']['retention'] ?? null);
			if (is_array($retention) === false || is_string($retention['default'] ?? null) === false) {
				$bare[] = $slug;
			}
		}

		$this->assertSame(expected: [], actual: $bare);
		$this->assertSame(expected: 'P1Y', actual: $this->schemas()['batchCorrespondenceJob']['x-openregister-archival']['retention']['default']);

	}//end testEveryRemainingAnnotationHasTheObjectShape()

	/**
	 * With an OpenRegister checkout beside the app, its schema entity declares
	 * the `archive` column that `Schema::hydrate()` fills through its setter on
	 * import, and its calculator still reads the keys used here.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-each-record-schema-names-its-category-and-trigger-field
	 */
	public function testOpenRegisterReadsTheseKeys(): void {
		$root = __DIR__ . '/../../../../openregister/lib';
		if (is_dir(filename: $root) === false) {
			$this->markTestSkipped(message: 'No OpenRegister checkout beside the app; the literals above stand in for it.');
		}

		$schema = (string) file_get_contents(filename: $root . '/Db/Schema.php');
		$calculator = (string) file_get_contents(filename: $root . '/Service/Archival/ArchiveActionDateCalculator.php');

		$this->assertStringContainsString(needle: 'protected ?array $archive', haystack: $schema);
		$this->assertStringContainsString(needle: 'setArchive(', haystack: $schema);
		$this->assertStringContainsString(needle: "'eigenschap' => ['bronEigenschap'", haystack: $calculator);
		$this->assertStringContainsString(needle: "'afgehandeld' => ['closureField'", haystack: $calculator);

	}//end testOpenRegisterReadsTheseKeys()
}//end class
