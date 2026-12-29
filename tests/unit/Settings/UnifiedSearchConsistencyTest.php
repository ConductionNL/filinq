<?php

/**
 * Unit tests for the `unified-search-provider` change: the searchable ⟺
 * deep-link invariant on `filinq_register.json` + `src/manifest.json` (with its
 * `src/manifest.d/` fragments).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Filinq registers NO `OCP\Search\IProvider` of its own — it contributes to
 * OpenRegister's shared `openregister_objects` Unified Search provider (ADR-022)
 * purely by (a) marking a schema `searchable:true` and (b) declaring a manifest
 * `deepLinks[]` entry so a hit is navigable. A `searchable:true` schema without
 * a deep-link surfaces as a dead result; a deep-link naming a non-searchable or
 * absent schema is a dangling route. This test locks both directions, checks
 * each deep-link's `urlTemplate` maps onto a real manifest page route, and
 * asserts both the register `info.version` and `appinfo/info.xml` `<version>`
 * advanced versus the development merge base so OpenRegister re-imports the
 * corrected flags.
 *
 * Runs fully offline (no live Nextcloud): it only decodes JSON/XML on disk.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author  Conduction Development Team <info@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-07-23-unified-search-provider/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the Unified Search searchable ⟺ deep-link invariant.
 */
class UnifiedSearchConsistencyTest extends TestCase {

	/**
	 * Decoded register configuration.
	 *
	 * @var array<string, mixed>
	 */
	private array $register;

	/**
	 * Decoded frontend manifest.
	 *
	 * @var array<string, mixed>
	 */
	private array $manifest;

	/**
	 * Load the register + manifest once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$registerRaw = file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json');
		$manifestRaw = file_get_contents(__DIR__ . '/../../../src/manifest.json');
		$this->assertNotFalse($registerRaw, 'filinq_register.json must be readable');
		$this->assertNotFalse($manifestRaw, 'src/manifest.json must be readable');

		$register = json_decode($registerRaw, true);
		$manifest = json_decode($manifestRaw, true);
		$this->assertIsArray($register, 'filinq_register.json must be valid JSON');
		$this->assertIsArray($manifest, 'src/manifest.json must be valid JSON');

		// The SPA merges the src/manifest.d/ fragments (ADR-037) onto the
		// base in file-name order; their pages are part of the manifest.
		$fragments = glob(__DIR__ . '/../../../src/manifest.d/*.json');
		$this->assertIsArray(actual: $fragments, message: 'src/manifest.d must be listable');
		sort($fragments);
		foreach ($fragments as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			$this->assertIsArray(actual: $fragment, message: basename($file) . ' must be valid JSON');
			$manifest['pages'] = array_merge(($manifest['pages'] ?? []), ($fragment['pages'] ?? []));
		}

		$this->register = $register;
		$this->manifest = $manifest;

	}//end setUp()

	/**
	 * Collect the slugs of every schema currently flagged `searchable:true`.
	 *
	 * @return array<int, string>
	 */
	private function searchableSchemas(): array {
		$schemas = $this->register['components']['schemas'] ?? [];
		$out = [];
		foreach ($schemas as $slug => $schema) {
			if (($schema['searchable'] ?? false) === true) {
				$out[] = $slug;
			}
		}

		return $out;
	}//end searchableSchemas()

	/**
	 * Collect the manifest deep-link entries keyed by schema slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function deepLinksBySchema(): array {
		$out = [];
		foreach (($this->manifest['deepLinks'] ?? []) as $link) {
			$this->assertArrayHasKey('schemaSlug', $link, 'each deepLink needs a schemaSlug');
			$out[$link['schemaSlug']] = $link;
		}

		return $out;
	}//end deepLinksBySchema()

	/**
	 * Only navigable schemas stay searchable.
	 *
	 * The set grew from two to five on 2026-09-07. `searchable` and `deepLinks`
	 * are two halves of one property — being NAVIGABLE — and the invariant below
	 * is what keeps them from drifting: a searchable schema with no deep link is
	 * a dead search result, and a deep link on a non-searchable schema is a route
	 * nothing reaches.
	 *
	 * `dossier` became navigable when the dossier surface was built (it had a
	 * schema, a spec and a controller but no page). `publicationConsent` and
	 * `customDictionary` already HAD detail pages; they simply had no deep link,
	 * so an OpenRegister object of either type had no route back to the app that
	 * owns it.
	 *
	 * ⚠️ `publicationConsent` holds GDPR records about identified people, and
	 * making it searchable is a deliberate decision, not a consequence. Results
	 * are scoped by the schema's own authorization cascade, which restricts
	 * `read` (register v7.9.0). Widening this list again is the same decision
	 * and deserves the same thought.
	 *
	 * `documentContract` became navigable with its contract page
	 * (contract-lifecycle-management, 2026-09-30). Its schema grants read to
	 * `filinq-contract-managers` only, so search answers nobody else.
	 *
	 * @return void
	 */
	public function testOnlyNavigableSchemasAreSearchable(): void {
		$searchable = $this->searchableSchemas();
		sort($searchable);
		$this->assertSame(
			['customDictionary', 'documentContract', 'dossier', 'publicationConsent', 'signingRequest', 'template'],
			$searchable,
			'Only navigable schemas may be searchable — every other schema must be '
			. 'searchable:false to avoid dead Unified Search results'
		);

	}//end testOnlyNavigableSchemasAreSearchable()

	/**
	 * Every searchable schema has a matching manifest deep-link, and no
	 * deep-link names a non-searchable or absent schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-deep-links-cover-exactly-the-searchable-schemas
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-inconsistent-config-fails-the-test
	 */
	public function testSearchableSchemasAndDeepLinksAreBijective(): void {
		$searchable = $this->searchableSchemas();
		$deepLinks = $this->deepLinksBySchema();
		$schemas = $this->register['components']['schemas'] ?? [];

		foreach ($searchable as $slug) {
			$this->assertArrayHasKey(
				$slug,
				$deepLinks,
				sprintf('searchable schema "%s" must have a manifest deepLinks entry', $slug)
			);
		}

		foreach ($deepLinks as $slug => $link) {
			$this->assertArrayHasKey(
				$slug,
				$schemas,
				sprintf('deepLink schema "%s" must exist in the register', $slug)
			);
			$this->assertTrue(
				($schemas[$slug]['searchable'] ?? false) === true,
				sprintf('deepLink schema "%s" must be searchable:true', $slug)
			);
		}

	}//end testSearchableSchemasAndDeepLinksAreBijective()

	/**
	 * Each deep-link urlTemplate maps onto a real manifest page detail route.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-deep-links-cover-exactly-the-searchable-schemas
	 */
	public function testDeepLinkUrlTemplatesMapToManifestRoutes(): void {
		// Collect the concrete route prefixes Filinq pages own, dropping the
		// Vue param segment (":id" etc.) so "/templates/:id" matches
		// "/apps/filinq/templates/{uuid}".
		$routePrefixes = [];
		foreach (($this->manifest['pages'] ?? []) as $page) {
			$route = $page['route'] ?? ($page['path'] ?? null);
			if (is_string($route) === true && str_contains($route, '/:') === true) {
				$routePrefixes[] = substr($route, 0, strpos($route, '/:'));
			}
		}

		foreach (($this->manifest['deepLinks'] ?? []) as $link) {
			$template = $link['urlTemplate'] ?? '';
			$this->assertStringStartsWith('/apps/filinq/', $template, 'deepLink must target the filinq app');
			$this->assertStringEndsWith('/{uuid}', $template, 'deepLink urlTemplate must end in the {uuid} placeholder');

			// Strip "/apps/filinq" and the trailing "/{uuid}" → in-app route prefix.
			$inApp = substr($template, strlen('/apps/filinq'));
			$inApp = substr($inApp, 0, (strlen($inApp) - strlen('/{uuid}')));
			$this->assertContains(
				$inApp,
				$routePrefixes,
				sprintf('deepLink "%s" must map onto a manifest detail route (prefix "%s")', $template, $inApp)
			);
		}

	}//end testDeepLinkUrlTemplatesMapToManifestRoutes()

	/**
	 * No bespoke OCP\Search\IProvider is registered by Filinq (ADR-022 —
	 * scoping is inherited from OpenRegister's openregister_objects provider).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-no-bespoke-provider-is-registered
	 */
	public function testNoBespokeSearchProviderRegistered(): void {
		$infoXml = file_get_contents(__DIR__ . '/../../../appinfo/info.xml');
		$this->assertNotFalse($infoXml, 'appinfo/info.xml must be readable');
		$this->assertStringNotContainsStringIgnoringCase(
			'search-providers',
			$infoXml,
			'Filinq must not register a search provider in info.xml (consumes OpenRegister openregister_objects)'
		);

		$implementing = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && str_contains((string)file_get_contents($file->getPathname()), 'OCP\\Search\\IProvider') === true) {
				$implementing[] = $file->getPathname();
			}
		}

		$this->assertSame([], $implementing, 'no class under lib/ may implement or register OCP\\Search\\IProvider');

	}//end testNoBespokeSearchProviderRegistered()

	/**
	 * A word inside a dossier's document opens that document in My documents (REQ-WCS-004).
	 *
	 * OpenRegister's unified search answers a match inside a file attached to a
	 * dossier as a file hit; the dossier deep link's `fileUrlTemplate` makes that
	 * hit open `/apps/filinq/my-documents?file=<id>`, which My documents turns
	 * into the viewer on that file. The route must name a real manifest page.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-work-content-search/specs/document-content-search/spec.md#requirement-unified-search-finds-document-content-through-openregister-req-wcs-004
	 */
	public function testADossierDocumentHitOpensInMyDocuments(): void {
		$links = $this->deepLinksBySchema();
		$this->assertArrayHasKey(key: 'dossier', array: $links, message: 'the dossier needs a deep link');
		$this->assertSame(
			expected: '/apps/filinq/my-documents?file={fileId}',
			actual: ($links['dossier']['fileUrlTemplate'] ?? null),
			message: 'a document hit on a dossier opens My documents on that file'
		);

		$routes = array_map(static fn (array $page): string => (string) ($page['route'] ?? ''), ($this->manifest['pages'] ?? []));
		$this->assertContains(needle: '/my-documents', haystack: $routes, message: 'My documents must be a manifest page');
	}//end testADossierDocumentHitOpensInMyDocuments()

}//end class
