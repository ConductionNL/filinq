<?php

/**
 * Unit tests for AcknowledgementLetterText
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AcknowledgementLetterText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for AcknowledgementLetterText
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(AcknowledgementLetterText::class)]
class AcknowledgementLetterTextTest extends TestCase {

	/**
	 * Strings and scalars pass through; anything else is empty.
	 *
	 * @return void
	 */
	public function testTextOfScalarsAndNonArrays(): void {
		$this->assertSame('Bezwaar', AcknowledgementLetterText::text('Bezwaar'));
		$this->assertSame('42', AcknowledgementLetterText::text(42));
		$this->assertSame('', AcknowledgementLetterText::text(null));
		$this->assertSame('', AcknowledgementLetterText::text(new \stdClass()));

	}//end testTextOfScalarsAndNonArrays()

	/**
	 * A language map reads nl, then en, then the first scalar language.
	 *
	 * @return void
	 */
	public function testTextOfLanguageMap(): void {
		$this->assertSame('NL', AcknowledgementLetterText::text(['en' => 'EN', 'nl' => 'NL']));
		$this->assertSame('EN', AcknowledgementLetterText::text(['de' => 'DE', 'en' => 'EN']));
		$this->assertSame('FR', AcknowledgementLetterText::text(['nl' => ['x'], 'de' => [], 'fr' => 'FR']));
		$this->assertSame('', AcknowledgementLetterText::text(['nl' => ['x'], 'de' => null]));

	}//end testTextOfLanguageMap()

	/**
	 * Dates format as day-month-year; empty is empty; garbage passes through.
	 *
	 * @return void
	 */
	public function testLetterDate(): void {
		$this->assertSame('05-03-2026', AcknowledgementLetterText::letterDate('2026-03-05T10:00:00+01:00'));
		$this->assertSame('', AcknowledgementLetterText::letterDate('   '));
		$this->assertSame('not a date', AcknowledgementLetterText::letterDate('not a date'));

	}//end testLetterDate()

	/**
	 * HTML becomes plain text with paragraphs as blank lines and entities decoded.
	 *
	 * @return void
	 */
	public function testPlainText(): void {
		$html = '<p>Geachte heer,</p><p>Wij hebben uw brief<br/>ontvangen &amp; geregistreerd.</p><div></div><div></div>';

		$this->assertSame(
			"Geachte heer,\n\nWij hebben uw brief\nontvangen & geregistreerd.",
			AcknowledgementLetterText::plainText($html)
		);

	}//end testPlainText()
}//end class
