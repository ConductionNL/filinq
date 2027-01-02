<?php

/**
 * The office-suite pages give a way to bring up and verify each suite, and name the product each measurement is about.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/office-suite-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The documentation is the deliverable of these scenarios, so the test reads it.
 */
#[CoversNothing]
class OfficeSuiteDocumentationTest extends TestCase {

	/**
	 * The four suites, their page, their compose service image and their sidecar container.
	 *
	 * @var array<string, array{image: string, container: string}>
	 */
	private const SUITES = [
		'onlyoffice' => ['image' => 'onlyoffice/documentserver', 'container' => 'filinq-onlyoffice'],
		'eurooffice' => ['image' => 'ghcr.io/euro-office/documentserver', 'container' => 'filinq-eurooffice'],
		'collabora' => ['image' => 'collabora/code', 'container' => 'filinq-collabora'],
		'libreoffice' => ['image' => 'libreofficedocker/libreoffice-unoserver', 'container' => 'filinq-libreoffice'],
	];

	/**
	 * Read a file of the repository.
	 *
	 * @param string $path Path from the repository root.
	 *
	 * @return string
	 */
	private static function read(string $path): string {
		return (string)file_get_contents(__DIR__ . '/../../../' . $path);

	}//end read()

	/**
	 * Every suite has a page, a compose profile and a verify command in the overview, and the
	 * verify script names a container that is missing as absent, so available and absent differ.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md#scenario-a-developer-can-bring-up-either-suite-from-the-documentation-alone
	 */
	public function testEachSuiteCanBeBroughtUpAndVerifiedFromTheDocumentation(): void {
		$overview = self::read(path: 'docs/office-suites/README.md');
		$compose = self::read(path: 'docker-compose.office.yml');
		$script = self::read(path: 'docs/office-suites/verify-suite.sh');

		foreach (self::SUITES as $suite => $facts) {
			$this->assertFileExists(filename: __DIR__ . '/../../../docs/office-suites/' . $suite . '.md');
			$this->assertMatchesRegularExpression(
				pattern: '/--profile ' . $suite . '\s+up -d/',
				string: $overview,
				message: $suite . ' has no bring-up command'
			);
			$this->assertMatchesRegularExpression(
				pattern: '/verify-suite\.sh ' . $suite . '\s+' . $facts['container'] . '\s/',
				string: $overview,
				message: $suite . ' has no verify command'
			);
			$this->assertStringContainsString(needle: 'container_name: ' . $facts['container'], haystack: $compose);
		}

		$this->assertStringContainsString(needle: '|| echo "absent"', haystack: $script);
		$this->assertStringContainsString(needle: 'container running', haystack: $script);

	}//end testEachSuiteCanBeBroughtUpAndVerifiedFromTheDocumentation()

	/**
	 * Each suite page names the image it was measured on, and that image is the one the
	 * compose file starts for that suite, not the image of a related suite.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md#scenario-a-measurement-names-the-product-it-was-taken-on
	 */
	public function testEachSuitePageNamesTheImageItsMeasurementsWereTakenOn(): void {
		$compose = self::read(path: 'docker-compose.office.yml');

		foreach (self::SUITES as $suite => $facts) {
			$page = self::read(path: 'docs/office-suites/' . $suite . '.md');
			$this->assertStringContainsString(needle: '`' . $facts['image'], haystack: $page, message: $suite . ' page does not name its image');
			$this->assertStringContainsString(needle: 'image: ' . $facts['image'], haystack: $compose);

			foreach (self::SUITES as $other => $otherFacts) {
				if ($other === $suite) {
					continue;
				}

				$this->assertStringNotContainsString(
					needle: 'image `' . $otherFacts['image'],
					haystack: $page,
					message: $suite . ' page claims the image of ' . $other
				);
			}
		}

	}//end testEachSuitePageNamesTheImageItsMeasurementsWereTakenOn()

	/**
	 * Every suite the overview marks verified has a page that records its own dated
	 * verification run, so a suite that was never started cannot sit in the verified column.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md#scenario-an-unexercised-suite-is-listed-as-unexercised
	 */
	public function testOnlyASuiteWithItsOwnVerificationRunIsListedAsVerified(): void {
		$overview = self::read(path: 'docs/office-suites/README.md');
		$verified = 0;

		foreach (explode(separator: "\n", string: $overview) as $line) {
			if (preg_match(pattern: '/^\|[^|]+\|\s*\[([a-z]+)\.md\]/', subject: $line, matches: $row) !== 1) {
				continue;
			}

			$this->assertArrayHasKey(key: $row[1], array: self::SUITES, message: $row[1] . ' is listed but is not a known suite');
			if (str_contains(haystack: $line, needle: '✅') === false) {
				continue;
			}

			$verified++;
			$page = self::read(path: 'docs/office-suites/' . $row[1] . '.md');
			$this->assertMatchesRegularExpression(
				pattern: '/^##( \d+\.)? Verified \d{4}-\d{2}-\d{2}$/m',
				string: $page,
				message: $row[1] . ' is listed as verified but its page records no verification run'
			);
		}

		$this->assertSame(expected: count(self::SUITES), actual: $verified, message: 'the overview table does not list every suite');

	}//end testOnlyASuiteWithItsOwnVerificationRunIsListedAsVerified()

}//end class
