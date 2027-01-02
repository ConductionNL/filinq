<?php

/**
 * NoLocalRetentionServiceTest
 *
 * Signed documents are retained and destroyed by OpenRegister's archival
 * workflow: the app declares the retention on its schemas and ships no
 * retention, archival or destruction service of its own.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Architecture
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads the class names under lib/.
 *
 * @coversNothing
 */
class NoLocalRetentionServiceTest extends TestCase {

	/**
	 * No class under lib/ is a retention, archival or destruction service, job or worker.
	 *
	 * The retention check that reads a schema's declared duration is a check, not a service that keeps or destroys anything.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md#scenario-signed-document-subject-to-or-archival-workflow
	 */
	public function testNoClassDuplicatesTheArchivalWorkflow(): void {
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../../lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (preg_match('/(Retention|Archival|Destruction|Destroy)(Service|Job|Worker|Workflow)\.php$/', $file->getFilename()) === 1) {
				$found[] = $file->getFilename();
			}
		}

		$this->assertSame([], $found, 'Retention and destruction belong to OpenRegister, not to an app-local service');
	}//end testNoClassDuplicatesTheArchivalWorkflow()
}//end class
