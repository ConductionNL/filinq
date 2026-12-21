<?php

/**
 * Unit tests for the layout, periodic and archive declarations
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts what the register declares about the paper, the bundle, the schedule
 * and the review, none of which has a surface that would show it otherwise.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class DocumentProductionSchemaTest extends TestCase {

	/**
	 * The parsed register descriptor.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function descriptor(): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json');
		$this->assertIsString($raw);

		$parsed = json_decode($raw, true);
		$this->assertIsArray($parsed);

		return $parsed;

	}//end descriptor()

	/**
	 * The three new schemas are declared and listed on the register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function testTheThreeSchemasAreDeclaredAndListed(): void {
		$descriptor = $this->descriptor();
		$listed = $descriptor['components']['registers']['filinq']['schemas'];

		foreach (['pageLayout', 'periodicDocument', 'archiveJob'] as $slug) {
			$this->assertArrayHasKey($slug, $descriptor['components']['schemas']);
			$this->assertContains($slug, $listed);
			$this->assertTrue($descriptor['components']['schemas'][$slug]['hardValidation']);
		}

	}//end testTheThreeSchemasAreDeclaredAndListed()

	/**
	 * A template saved without a page format or orientation gets A4 portrait:
	 * the register declares those defaults on the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-page-format-defaults
	 */
	public function testATemplateWithoutAFormatIsSavedAsA4Portrait(): void {
		$properties = $this->descriptor()['components']['schemas']['template']['properties'];

		$this->assertSame('A4', $properties['format']['default']);
		$this->assertContains('A4', $properties['format']['enum']);
		$this->assertSame('P', $properties['orientation']['default']);
		$this->assertSame(['P', 'L'], $properties['orientation']['enum']);
		$this->assertNotContains('format', $this->descriptor()['components']['schemas']['template']['required'] ?? []);
		$this->assertNotContains('orientation', $this->descriptor()['components']['schemas']['template']['required'] ?? []);

	}//end testATemplateWithoutAFormatIsSavedAsA4Portrait()

	/**
	 * The template schema carries the properties the template service reads
	 * and is searchable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-template-schema-in-openregister
	 */
	public function testTheTemplateSchemaCarriesItsPropertiesAndIsSearchable(): void {
		$schema = $this->descriptor()['components']['schemas']['template'];

		foreach (['name', 'description', 'content', 'namespace', 'format', 'orientation', 'slug', 'tenantId'] as $property) {
			$this->assertArrayHasKey($property, $schema['properties'], $property);
		}

		$this->assertTrue($schema['searchable']);
		$this->assertContains('template', $this->descriptor()['components']['registers']['filinq']['schemas']);

	}//end testTheTemplateSchemaCarriesItsPropertiesAndIsSearchable()

	/**
	 * A layout carries a version and what it supersedes, which is what keeps
	 * an April edit from rewriting a March besluit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function testALayoutIsVersionedAndSaysWhatItReplaced(): void {
		$layout = $this->descriptor()['components']['schemas']['pageLayout'];

		$this->assertSame('integer', $layout['properties']['layoutVersion']['type']);
		$this->assertArrayHasKey('supersedes', $layout['properties']);
		$this->assertContains('layoutVersion', $layout['required']);
		foreach (['paperSize', 'margins', 'header', 'footer', 'logo', 'firstPageDiffers'] as $name) {
			$this->assertArrayHasKey($name, $layout['properties']);
		}

	}//end testALayoutIsVersionedAndSaysWhatItReplaced()

	/**
	 * A generated document records the layout version, the view and the review.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function testAGeneratedDocumentRecordsWhatMadeItAndWhenItComesBack(): void {
		$document = $this->descriptor()['components']['schemas']['generatedDocument'];

		foreach (
			[
				'layoutId',
				'layoutVersion',
				'viewSlug',
				'recordCount',
				'reviewInterval',
				'reviewDate',
				'reviewedAt',
				'owner',
			] as $name
		) {
			$this->assertArrayHasKey($name, $document['properties'], $name . ' is missing from generatedDocument.');
		}

		// 1.2.0 since `documents-in-and-out-of-the-building`: the record gained
		// the plain-language rendition's file, the formal document it explains,
		// its source and the acceptance behind a machine draft. 1.3.0 since
		// `leaf-integrations`, which added the leaf declarations that make this
		// record visible on another app's page. The version is pinned here on
		// purpose — an importer will skip a schema whose `properties`,
		// `required` and `authorization` are all unchanged, so a number that
		// never moves is how a property edit lands on one instance and not on
		// the next. 1.4.0 since `multi-format-output` (`outputs`). 1.5.0 since
		// `generated-document-names-its-template-version` (optional templateVersion).
		// 1.6.0 since `guided-document-wizard` (optional wizardContext).
		// 1.7.0 since `generate-store-in-case-system` (optional caseSystemDeliveryId) and,
		// separately, `office-template-authoring` (optional templateType and fragments);
		// 1.8.0 since `template-library-leaf` (optional sourceObject) and, separately,
		// once both 1.7.0 lines were on one schema; 1.9.0 since
		// `generate-draft-and-attended-edit` (optional draftId and editedBy) and, separately,
		// once both 1.8.0 lines were; 1.10.0 once both 1.9.0 lines are on one schema;
		// 1.11.0 since `template-engine-renders-through-a-vendor` (state pending, vendorJobId, engine);
		// 1.12.0 since `archiefwet-retention-engine` (the archive block);
		// 1.13.0 since `template-engine-renders-through-a-vendor` task 2.3 (outputFolder, outputName);
		// 1.14.0 since `archiefwet-retention-engine` task 1.4 (classification 19.1);
		// 1.14.1 since documentDueForReview is a scheduled rule OpenRegister runs.
		$this->assertSame(expected: '1.14.1', actual: $document['version']);
		$this->assertArrayHasKey(key: 'outputFolder', array: $document['properties']);
		$this->assertArrayHasKey(key: 'outputName', array: $document['properties']);
		$this->assertSame(['twig', 'office'], $document['properties']['templateType']['enum']);
		$this->assertSame('array', $document['properties']['fragments']['type']);
		$this->assertArrayHasKey('caseSystemDeliveryId', $document['properties']);
		$this->assertArrayHasKey('sourceObject', $document['properties']);
		$this->assertArrayHasKey(
			'documentDueForReview',
			$document['x-openregister-notifications'],
			'A due document notifies its owner through the notification dialect, not through a bespoke mail.'
		);
		// A rule OpenRegister runs: scheduled on the review date, for the owner.
		$due = $document['x-openregister-notifications']['documentDueForReview'];
		$this->assertSame(expected: 'scheduled', actual: $due['trigger']['type']);
		$this->assertSame(expected: ['operator' => 'before', 'value' => 'now'], actual: $due['trigger']['filter']['reviewDate']);
		$this->assertArrayHasKey(key: 'reviewDate', array: $document['properties']);
		$this->assertSame(expected: [['kind' => 'field', 'field' => 'owner']], actual: $due['recipients']);

	}//end testAGeneratedDocumentRecordsWhatMadeItAndWhenItComesBack()

	/**
	 * A template can declare a plain-language counterpart, and the record can carry it.
	 *
	 * 🔴 AN UNDECLARED PROPERTY IS DROPPED IN SILENCE. If the descriptor stopped
	 * carrying `plainLanguage`, every template would come back without its
	 * counterpart and every generation would quietly produce the formal letter
	 * only. No error, no warning, and the first person to notice would be
	 * somebody who could not read their besluit. So the declaration is pinned
	 * by name, along with the three parts of it that carry meaning.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-documents-in-and-out-of-the-building/specs/letter-correspondence-generation/spec.md
	 */
	public function testATemplateCanDeclareItsPlainLanguageCounterpart(): void {
		$schemas = $this->descriptor()['components']['schemas'];

		$declaration = $schemas['template']['properties']['plainLanguage'] ?? null;
		$this->assertIsArray($declaration, 'a template must be able to declare a plain-language counterpart.');
		// 1.4.0 since filinq-configurable-report-templates, which added `slug`
		// and `tenantId`; 1.4.1 since both moved inside `properties` (see
		// SchemaSlugIntegrityTest); 1.5.0 since template-merge-preview added
		// `mergeFields`; 1.6.0 since template-library-leaf added `scope` and,
		// separately, office-template-authoring added `templateType`, the office
		// source and the tag report; 1.7.0 once both are on one schema, and
		// separately since specify-capability-rows added `status` and
		// `publishedVersion`; 1.8.0 once both 1.7.0 lines are on one schema, and
		// separately since woo-request-workflow added `dataContract`; 1.9.0 once
		// both 1.8.0 lines are on one schema; 1.10.0 since
		// template-engine-renders-through-a-vendor added `vendorTemplateId`. An
		// importer skips an unchanged version, so this pin moves whenever the
		// schema actually does.
		$this->assertSame(expected: '1.10.0', actual: $schemas['template']['version']);

		foreach (['templateId', 'requiredStatements', 'source'] as $part) {
			$this->assertArrayHasKey(
				$part,
				$declaration['properties'],
				$part . ' is missing from the plain-language declaration.'
			);
		}

		// specify-capability-rows adds `status` and `publishedVersion` (1.7.0).
		foreach (['status', 'publishedVersion'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $schemas['template']['properties']);
		}

		// The source is a CLOSED set. A third value would be a plain rendition
		// whose provenance nobody can reason about, and the acceptance gate
		// decides what to hold back by reading exactly this field.
		$this->assertSame(['template', 'machine'], $declaration['properties']['source']['enum']);

		$document = $schemas['generatedDocument']['properties'];
		foreach (
			[
				'plainRenditionFileId',
				'plainRenditionFilePath',
				'plainRenditionExplains',
				'plainRenditionSource',
				'plainRenditionAcceptedBy',
				'plainRenditionAcceptedAt',
				'plainRenditionGeneratedAt',
			] as $name
		) {
			$this->assertArrayHasKey($name, $document, $name . ' is missing from generatedDocument.');
		}

	}//end testATemplateCanDeclareItsPlainLanguageCounterpart()

	/**
	 * An archive job records the ceiling, both counts and the manifest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function testAnArchiveJobRecordsWhatWasHandedOver(): void {
		$job = $this->descriptor()['components']['schemas']['archiveJob'];

		foreach (['ceilingBytes', 'includedCount', 'excludedCount', 'manifest'] as $name) {
			$this->assertArrayHasKey($name, $job['properties']);
		}

		$lifecycle = $job['x-openregister-lifecycle'];
		$this->assertSame('pending', $lifecycle['initial']);
		$this->assertTrue($lifecycle['states']['completed']['terminal']);
		$this->assertTrue($lifecycle['states']['failed']['terminal']);

	}//end testAnArchiveJobRecordsWhatWasHandedOver()

	/**
	 * One briefpapier is seeded, so a fresh install has paper to print on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function testOneLayoutIsSeeded(): void {
		$seeded = [];
		foreach ($this->descriptor()['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') === 'pageLayout') {
				$seeded[] = $object;
			}
		}

		$this->assertCount(1, $seeded);
		$this->assertSame(1, $seeded[0]['layoutVersion']);
		$this->assertTrue($seeded[0]['firstPageDiffers'], 'Briefpapier has a different first page; that is what makes it briefpapier.');

	}//end testOneLayoutIsSeeded()
}//end class
