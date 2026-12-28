<?php

/**
 * filinq has no redaction verifier of its own (REQ-RWB-01, decision D2).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Redaction
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A source scan: two verifiers that can disagree are worse than one.
 */
#[CoversNothing]
class EngineOnlyTest extends TestCase {

	/**
	 * No class under lib/ is filinq's own verifier or its leak routes.
	 *
	 * @return void
	 */
	public function testFilinqHasNoVerifierOfItsOwn(): void {
		$lib = dirname(__DIR__, 4) . '/lib';
		$this->assertDirectoryExists(directory: $lib);

		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			if (preg_match('/\b(class|enum|interface)\s+(RedactionIrreversibilityVerifier|RedactionLeakRoute)\b/', $source, $match) === 1) {
				$found[] = $match[2] . ' in ' . $file->getPathname();
			}
		}

		$this->assertSame(expected: [], actual: $found);
		$this->assertFalse(condition: method_exists(\OCA\Filinq\Service\Redaction\RedactionOutputModes::class, 'isVerified'));
	}//end testFilinqHasNoVerifierOfItsOwn()
}//end class
