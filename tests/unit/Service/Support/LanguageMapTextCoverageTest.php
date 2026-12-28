<?php

/**
 * Unit tests for LanguageMapText's handling of a map without any usable text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\LanguageMapText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A language map with no non-empty scalar text reads as the empty string.
 */
#[CoversClass(LanguageMapText::class)]
class LanguageMapTextCoverageTest extends TestCase {

	/**
	 * An empty map, or one holding only empty or non-scalar values, has no text.
	 *
	 * @return void
	 */
	public function testAMapWithoutUsableTextIsEmpty(): void {
		$text = new LanguageMapText();

		self::assertSame('', $text->text([]));
		self::assertSame('', $text->text(['nl' => '', 'en' => ['nested'], 'de' => null]));
		self::assertSame('Bonjour', $text->text(['nl' => '', 'fr' => 'Bonjour']));
	}//end testAMapWithoutUsableTextIsEmpty()

	/**
	 * Dutch wins over English, English over any other language, and a scalar is its own text.
	 *
	 * @return void
	 */
	public function testDutchWinsThenEnglishThenTheFirst(): void {
		$text = new LanguageMapText();

		self::assertSame('Hallo', $text->text(['fr' => 'Bonjour', 'en' => 'Hello', 'nl' => 'Hallo']));
		self::assertSame('Hello', $text->text(['fr' => 'Bonjour', 'en' => 'Hello']));
		self::assertSame('42', $text->text(42));
		self::assertSame('', $text->text(null));
	}//end testDutchWinsThenEnglishThenTheFirst()
}//end class
