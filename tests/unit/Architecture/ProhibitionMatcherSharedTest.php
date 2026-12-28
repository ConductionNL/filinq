<?php

/**
 * The anonymise gate and the publication-clearance flow share one prohibition matcher.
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
 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Exactly one class in lib/ implements prohibition matching, and both the
 * anonymise gate (ProhibitionPolicyService) and the publication-clearance flow
 * (ConsentService) consult it.
 */
#[CoversNothing]
class ProhibitionMatcherSharedTest extends TestCase {

	/**
	 * One matcher, two consumers.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-matcher-implementation-is-shared
	 */
	public function testOneMatcherIsConsultedByTheGateAndThePublicationFlow(): void {
		$lib = dirname(__DIR__, 3) . '/lib';
		$matchers = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$code = (string)file_get_contents($file->getPathname());
			if (preg_match('/function\s+matchProhibition\w*\s*\(/', $code) === 1) {
				$matchers[] = substr($file->getPathname(), strlen($lib) + 1);
			}
		}

		$this->assertSame(expected: ['Service/PolicyMatchService.php'], actual: $matchers);

		$gate = (string)file_get_contents($lib . '/Service/ProhibitionPolicyService.php');
		$this->assertStringContainsString(needle: "get('OCA\\Filinq\\Service\\PolicyMatchService')", haystack: $gate);
		$this->assertStringContainsString(needle: '->matchProhibitionHint(', haystack: $gate);
		$this->assertStringContainsString(needle: "\$policy['matcher']->match(", haystack: $gate);

		$clearance = (string)file_get_contents($lib . '/Service/ConsentService.php');
		$this->assertStringContainsString(needle: 'private readonly PolicyMatchService $policyMatcher', haystack: $clearance);

	}//end testOneMatcherIsConsultedByTheGateAndThePublicationFlow()
}//end class
