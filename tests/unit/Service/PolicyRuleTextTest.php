<?php

/**
 * Unit tests for the PolicyRuleText trait
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\PolicyRuleText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the PolicyRuleText trait
 */
#[CoversTrait(PolicyRuleText::class)]
class PolicyRuleTextTest extends TestCase {

	/**
	 * Run the trait's withText on a row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private function withText(array $row): array {
		$host = new class {
			use PolicyRuleText;

			/**
			 * Expose withText.
			 *
			 * @param array<string, mixed> $row The row.
			 *
			 * @return array<string, mixed>
			 */
			public static function run(array $row): array {
				return self::withText($row);
			}
		};
		return $host::run($row);
	}//end withText()

	/**
	 * Dutch wins over English, English over the first, and the first otherwise.
	 *
	 * @return void
	 */
	public function testLanguageMapsResolveInOrder(): void {
		$row = $this->withText(
			[
				'primaryName'         => ['en' => 'Name', 'nl' => 'Naam'],
				'reason'              => ['de' => 'Grund', 'en' => 'Reason'],
				'notes'               => ['de' => 'Notiz'],
				'objectionReason'     => 'plain',
				'publicationDecision' => ['de' => ['nested'], 'fr' => 7],
				'other'               => ['nl' => 'untouched'],
			]
		);

		$this->assertSame('Naam', $row['primaryName']);
		$this->assertSame('Reason', $row['reason']);
		$this->assertSame('Notiz', $row['notes']);
		$this->assertSame('plain', $row['objectionReason']);
		$this->assertSame('7', $row['publicationDecision']);
		$this->assertSame(['nl' => 'untouched'], $row['other']);
	}//end testLanguageMapsResolveInOrder()

	/**
	 * A map with no scalar text becomes the empty string.
	 *
	 * @return void
	 */
	public function testMapWithoutTextBecomesEmpty(): void {
		$row = $this->withText(['notes' => ['nl' => ['x']]]);

		$this->assertSame('', $row['notes']);
	}//end testMapWithoutTextBecomesEmpty()
}//end class
