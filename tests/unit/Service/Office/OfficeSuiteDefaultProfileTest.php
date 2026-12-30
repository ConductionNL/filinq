<?php

/**
 * No office suite starts with the plain development environment.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service\Office
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Office;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the compose files a developer starts and checks that every office
 * suite sits behind a profile of its own.
 *
 * `docker compose up` with no `--profile` starts only the services without a
 * `profiles:` key. So "neither suite runs by default" holds exactly when the
 * base file carries no suite at all and every suite in the overlay names a
 * profile.
 */
#[CoversNothing]
class OfficeSuiteDefaultProfileTest extends TestCase {

	/**
	 * Image name fragments of the office suites Filinq documents.
	 */
	private const SUITE_IMAGES = ['onlyoffice', 'euro-office', 'collabora', 'libreoffice'];

	/**
	 * The services of one compose file, by name.
	 *
	 * @param string $file The compose file, relative to the app root.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function services(string $file): array {
		$parsed = Yaml::parseFile(dirname(__DIR__, 4).'/'.$file);
		$this->assertIsArray($parsed, $file.' parses');

		return (array) ($parsed['services'] ?? []);

	}//end services()

	/**
	 * Whether a service runs an office suite image.
	 *
	 * @param array<string, mixed> $service The service definition.
	 *
	 * @return bool
	 */
	private function isSuite(array $service): bool {
		$image = strtolower((string) ($service['image'] ?? ''));
		foreach (self::SUITE_IMAGES as $fragment) {
			if (str_contains($image, $fragment) === true) {
				return true;
			}
		}

		return false;

	}//end isSuite()

	/**
	 * The base environment starts no suite, and each suite in the overlay is
	 * opt-in through its own profile.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md#scenario-neither-suite-starts-by-default
	 */
	public function testNeitherSuiteStartsWithoutAProfile(): void {
		foreach ($this->services('docker-compose.yml') as $name => $service) {
			$this->assertFalse($this->isSuite((array) $service), 'the base environment starts '.$name.', an office suite');
		}

		$suites = [];
		foreach ($this->services('docker-compose.office.yml') as $name => $service) {
			if ($this->isSuite((array) $service) === false) {
				continue;
			}

			$profiles = (array) ($service['profiles'] ?? []);
			$this->assertNotSame([], $profiles, $name.' starts without a profile');
			$suites[] = $name;
		}

		// Both suites the spec names are in the overlay, so the check covers them.
		$this->assertContains('onlyoffice', $suites);
		$this->assertContains('collabora', $suites);

	}//end testNeitherSuiteStartsWithoutAProfile()
}//end class
