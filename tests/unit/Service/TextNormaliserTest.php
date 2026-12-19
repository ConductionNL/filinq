<?php

/**
 * Unit tests for the text normaliser behind the `normalized` policy match type.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\TextNormaliser;
use PHPUnit\Framework\TestCase;

/**
 * Case, accents and runs of whitespace do not change a normalised value.
 *
 * @covers \OCA\Filinq\Service\TextNormaliser
 */
class TextNormaliserTest extends TestCase {

	/**
	 * "André Dupont", "ANDRE DUPONT" and "André  Dupont" (two spaces) all normalise to "andre dupont".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#normalized-match-strips-case-and-accents
	 */
	public function testCaseAccentsAndDoubledSpacesAreStripped(): void {
		if (extension_loaded('intl') === false) {
			self::markTestSkipped('ext-intl not available, accent stripping is not functional');
		}

		$normaliser = new TextNormaliser();

		foreach (['André Dupont', 'ANDRE DUPONT', 'André  Dupont', " andre\tdupont "] as $variant) {
			self::assertSame('andre dupont', $normaliser->normalise(value: $variant), $variant);
		}

	}//end testCaseAccentsAndDoubledSpacesAreStripped()

	/**
	 * Without intl the fallback still lower-cases, trims and collapses whitespace.
	 *
	 * @return void
	 */
	public function testFallbackCollapsesWhitespaceToo(): void {
		self::assertSame('jan jansen', (new TextNormaliser())->normalise(value: "  Jan   JANSEN\n"));

	}//end testFallbackCollapsesWhitespaceToo()
}//end class
