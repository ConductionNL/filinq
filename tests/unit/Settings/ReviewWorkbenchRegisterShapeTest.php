<?php

/**
 * Unit tests for the register shapes the review workbench reads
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The review workbench stores a documentReview per file and reads the rule
 * category from the existing entityType property, without widening it.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization-review-workbench/spec.md
 */
class ReviewWorkbenchRegisterShapeTest extends TestCase {

	/**
	 * The schemas of the filinq register.
	 *
	 * @return array<string, array<string, mixed>> The schemas by slug.
	 */
	private function schemas(): array {
		$parsed = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$this->assertIsArray($parsed);

		return $parsed['components']['schemas'];

	}//end schemas()

	/**
	 * A prohibition and a standing consent keep entityType as their category,
	 * with the same three values.
	 *
	 * @return void
	 */
	public function testTheRuleCategoryIsStillTheEntityTypeEnum(): void {
		$schemas = $this->schemas();

		foreach (['publicationProhibition', 'publicationConsent'] as $slug) {
			$this->assertArrayHasKey('entityType', $schemas[$slug]['properties'], $slug);
			$this->assertSame(['PERSON', 'ORGANIZATION', 'OTHER'], $schemas[$slug]['properties']['entityType']['enum'], $slug);
			$this->assertArrayNotHasKey('category', $schemas[$slug]['properties'], $slug.' has no second category property');
		}

	}//end testTheRuleCategoryIsStillTheEntityTypeEnum()

	/**
	 * A documentReview carries its file id as the key, who checked it and when,
	 * the entity counts at that moment and an optional note.
	 *
	 * @return void
	 */
	public function testTheDocumentReviewCarriesItsFields(): void {
		$review = $this->schemas()['documentReview'];
		$properties = $review['properties'];

		$this->assertSame(['fileId'], $review['required']);
		$this->assertSame('integer', $properties['fileId']['type']);
		$this->assertSame('string', $properties['checkedOn']['type']);
		$this->assertSame('string', $properties['checkedBy']['type']);
		$this->assertSame('integer', $properties['entityCountAtCheck']['type']);
		$this->assertSame('integer', $properties['manualEntityCount']['type']);
		$this->assertSame('string', $properties['note']['type']);
		$this->assertNotContains('note', $review['required'], 'the note is optional');

	}//end testTheDocumentReviewCarriesItsFields()
}//end class
