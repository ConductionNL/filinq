<?php

/**
 * QR format and version information tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Qr
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Qr;

use OCA\Filinq\Service\Qr\QrFormatBits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * QrFormatBits writes the 15 format bits (level M, one mask) and the 18 version
 * bits of a QR symbol, and says which modules carry them.
 */
#[CoversClass(QrFormatBits::class)]
class QrFormatBitsTest extends TestCase {

	/**
	 * The format information for level M and each mask, as ISO/IEC 18004 table C.1 lists it.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	public static function formatInformation(): array {
		return [
			'mask 0' => [0, '101010000010010'],
			'mask 1' => [1, '101000100100101'],
			'mask 2' => [2, '101111001111100'],
			'mask 3' => [3, '101101101001011'],
			'mask 4' => [4, '100010111111001'],
			'mask 5' => [5, '100000011001110'],
			'mask 6' => [6, '100111110010111'],
			'mask 7' => [7, '100101010100000'],
		];
	}

	/**
	 * Each mask gets the standard's format bits.
	 *
	 * @param int    $mask     The mask pattern.
	 * @param string $expected The 15 bits, most significant first.
	 *
	 * @return void
	 */
	#[DataProvider('formatInformation')]
	public function testFormatBitsMatchTheStandard(int $mask, string $expected): void {
		$bits = (new QrFormatBits(size: 21))->bits(mask: $mask);

		$this->assertSame(expected: $expected, actual: str_pad(string: decbin(num: $bits), length: 15, pad_string: '0', pad_type: STR_PAD_LEFT));
	}

	/**
	 * Both copies of the format bits are placed: every bit index twice, around the
	 * top-left finder and split over the other two finders.
	 *
	 * @return void
	 */
	public function testFormatPositionsHoldTwoCopies(): void {
		$positions = (new QrFormatBits(size: 21))->positions();

		$this->assertCount(expectedCount: 30, haystack: $positions);
		$indexes = array_count_values(array: array_column(array: $positions, column_key: 2));
		$counted = array_replace(array_fill(start_index: 0, count: 15, value: 0), $indexes);
		$this->assertSame(expected: array_fill(start_index: 0, count: 15, value: 2), actual: $counted);

		// First copy: down column 8 skipping the timing row, then along row 8.
		$this->assertSame(expected: [0, 8, 0], actual: $positions[0]);
		$this->assertSame(expected: [7, 8, 6], actual: $positions[6]);
		$this->assertSame(expected: [8, 8, 7], actual: $positions[7]);
		$this->assertSame(expected: [8, 7, 8], actual: $positions[8]);
		$this->assertSame(expected: [8, 0, 14], actual: $positions[14]);

		// Second copy: along row 8 from the right edge, then up column 8 from the bottom finder.
		$this->assertSame(expected: [8, 20, 0], actual: $positions[15]);
		$this->assertSame(expected: [8, 13, 7], actual: $positions[22]);
		$this->assertSame(expected: [14, 8, 8], actual: $positions[23]);
		$this->assertSame(expected: [20, 8, 14], actual: $positions[29]);
	}

	/**
	 * Below version 7 a symbol carries no version information.
	 *
	 * @return void
	 */
	public function testNoVersionModulesBelowVersionSeven(): void {
		$this->assertSame(expected: [], actual: (new QrFormatBits(size: 41))->versionModules(version: 6));
	}

	/**
	 * Version 7 carries its 18 version bits (000111110010010100) twice, mirrored
	 * between the top-right and bottom-left blocks.
	 *
	 * @return void
	 */
	public function testVersionSevenModulesCarryItsBitsTwice(): void {
		$modules = (new QrFormatBits(size: 45))->versionModules(version: 7);
		$this->assertCount(expectedCount: 36, haystack: $modules);

		$bits = '';
		for ($i = 17; $i >= 0; $i--) {
			$bits .= (string)(int)$modules[(2 * $i)][2];
		}

		$this->assertSame(expected: '000111110010010100', actual: $bits);

		// Bit 0 sits at column 34 of row 0 and is mirrored to row 34, column 0.
		$this->assertSame(expected: [0, 34, false], actual: $modules[0]);
		$this->assertSame(expected: [34, 0, false], actual: $modules[1]);
		// Bit 2 is the first dark one: row 0, column 36.
		$this->assertSame(expected: [0, 36, true], actual: $modules[4]);
		// Bit 17 sits at row 5, column 36.
		$this->assertSame(expected: [5, 36, false], actual: $modules[34]);
	}
}
