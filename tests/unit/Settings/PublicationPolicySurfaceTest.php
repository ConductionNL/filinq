<?php

/**
 * The publicationProhibition schema and the single standing-consent create path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\PolicyCrudService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The install register declares the prohibition schema with its documented
 * properties, and scope=entity consent has exactly one create path.
 */
#[CoversNothing]
class PublicationPolicySurfaceTest extends TestCase {

	/**
	 * The register imported on install.
	 *
	 * @var string
	 */
	private const REGISTER = __DIR__ . '/../../../lib/Settings/filinq_register.json';

	/**
	 * The filinq register lists publicationProhibition, and the schema carries
	 * every documented property with the four supported match types.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-schema-is-registered-on-app-install
	 */
	public function testTheProhibitionSchemaIsDeclaredWithItsDocumentedProperties(): void {
		$register = json_decode((string)file_get_contents(self::REGISTER), true, 512, JSON_THROW_ON_ERROR);

		$this->assertContains(needle: 'publicationProhibition', haystack: $register['components']['registers']['filinq']['schemas']);

		$properties = $register['components']['schemas']['publicationProhibition']['properties'];
		$documented = [
			'primaryName', 'entityType', 'matchRules', 'reason', 'legalAuthority', 'caseReference', 'severity',
			'jurisdiction', 'addedBy', 'validFrom', 'validUntil', 'active', 'notes',
		];
		foreach ($documented as $name) {
			$this->assertArrayHasKey(key: $name, array: $properties, message: 'publicationProhibition lacks ' . $name);
		}

		$this->assertSame(
			expected: ['exact', 'normalized', 'bsn', 'kvk'],
			actual: $properties['matchRules']['items']['properties']['type']['enum']
		);

	}//end testTheProhibitionSchemaIsDeclaredWithItsDocumentedProperties()

	/**
	 * Exactly one method creates scope=entity consent: PolicyCrudService::
	 * createStandingConsent. No duplicate such as ConsentService::
	 * createEntityConsent is left in lib/Service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-no-orphaned-duplicate-create-path-exists
	 */
	public function testStandingConsentHasExactlyOneCreatePath(): void {
		$this->assertTrue(method_exists(PolicyCrudService::class, 'createStandingConsent'));
		$this->assertFalse(method_exists(ConsentService::class, 'createEntityConsent'));

		$creators = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib/Service', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$code = (string)file_get_contents($file->getPathname());
			if (preg_match_all('/function\s+(create(?:Entity|Standing)\w*Consent\w*)\s*\(/i', $code, $matches) > 0) {
				foreach ($matches[1] as $method) {
					$creators[] = $file->getFilename() . '::' . $method;
				}
			}
		}

		$this->assertSame(expected: ['PolicyCrudService.php::createStandingConsent'], actual: $creators);

	}//end testStandingConsentHasExactlyOneCreatePath()
}//end class
