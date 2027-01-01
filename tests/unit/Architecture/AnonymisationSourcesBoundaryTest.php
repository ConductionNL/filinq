<?php

/**
 * The grondslag pickers and the backend warning read their data from the shared sources.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use OCA\Filinq\Service\AnonymiserBackendStateClient;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * No picker carries its own list of grondslagen, and the backend state is only read from OpenRegister.
 */
#[CoversNothing]
class AnonymisationSourcesBoundaryTest extends TestCase {

	/**
	 * No frontend file declares a hardcoded `BASES_OPTIONS` grondslagen list.
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-no-hardcoded-mirror-remains
	 *
	 * @return void
	 */
	public function testNoPickerCarriesAHardcodedGrondslagenList(): void {
		$root = dirname(path: __DIR__, levels: 3) . '/src';
		$this->assertDirectoryExists(directory: $root);

		$scanned = 0;
		$offenders = [];
		$files = new RecursiveIteratorIterator(iterator: new RecursiveDirectoryIterator(directory: $root, flags: RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (in_array(needle: $file->getExtension(), haystack: ['vue', 'js', 'ts'], strict: true) === false) {
				continue;
			}

			$scanned++;
			if (str_contains(haystack: (string) file_get_contents(filename: $file->getPathname()), needle: 'BASES_OPTIONS') === true) {
				$offenders[] = substr(string: $file->getPathname(), offset: strlen(string: $root) + 1);
			}
		}

		$this->assertGreaterThan(minimum: 0, actual: $scanned);
		$this->assertSame(expected: [], actual: $offenders, message: 'These files still declare BASES_OPTIONS.');
	}//end testNoPickerCarriesAHardcodedGrondslagenList()

	/**
	 * The backend state client is not given the app manager, and never asks the app manager about an anonymiser app.
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-filinq-delegates-state-lookup-to-openregister
	 *
	 * @return void
	 */
	public function testTheBackendStateIsOnlyReadFromOpenRegister(): void {
		$reflection = new ReflectionClass(objectOrClass: AnonymiserBackendStateClient::class);
		$types = array_map(
			callback: static fn (\ReflectionParameter $parameter): string => (string) $parameter->getType(),
			array: $reflection->getConstructor()->getParameters()
		);
		$this->assertNotContains(needle: 'OCP\App\IAppManager', haystack: $types);
		$this->assertContains(needle: 'Psr\Container\ContainerInterface', haystack: $types);

		$source = (string) file_get_contents(filename: (string) $reflection->getFileName());
		$this->assertStringContainsString(needle: 'AnonymisationBackendService', haystack: $source);
		$this->assertStringNotContainsString(needle: 'isEnabledForUser', haystack: $source);
		$this->assertStringNotContainsString(needle: 'openanonymiser_light', haystack: $source);
	}//end testTheBackendStateIsOnlyReadFromOpenRegister()
}//end class
