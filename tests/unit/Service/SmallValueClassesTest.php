<?php

/**
 * Unit tests for small value classes and helpers: the confidentiality label,
 * the EML anonymise request, the text normaliser's fallback, the custom
 * dictionary string coercion and the form refusal.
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

use OCA\Filinq\Controller\FormDocumentRefused;
use OCA\Filinq\Service\ConfidentialityLabel;
use OCA\Filinq\Service\CustomDictionaryPayloadNormaliser;
use OCA\Filinq\Service\EmlAnonymizeRequest;
use OCA\Filinq\Service\TextNormaliser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What each small class hands back.
 *
 * @covers \OCA\Filinq\Service\ConfidentialityLabel
 * @covers \OCA\Filinq\Service\EmlAnonymizeRequest
 * @covers \OCA\Filinq\Service\TextNormaliser
 * @covers \OCA\Filinq\Service\CustomDictionaryPayloadNormaliser
 * @covers \OCA\Filinq\Controller\FormDocumentRefused
 */
class SmallValueClassesTest extends TestCase {

	/**
	 * The label serialises to its label and level.
	 *
	 * @return void
	 */
	public function testConfidentialityLabelToArray(): void {
		$label = new ConfidentialityLabel(label: 'Vertrouwelijk', level: 3);

		$this->assertSame(['label' => 'Vertrouwelijk', 'level' => 3], $label->toArray());
		$this->assertSame('Vertrouwelijk', $label->getLabel());
		$this->assertSame(3, $label->getLevel());
	}

	/**
	 * The request reads its scope and dossier key from the options.
	 *
	 * @return void
	 */
	public function testEmlAnonymizeRequestReadsOptions(): void {
		$request = new EmlAnonymizeRequest(
			fileId: 12,
			node: null,
			mappedEntities: [['text' => 'Jan']],
			options: ['scope' => 'dossier', 'dossierKey' => 'abc']
		);

		$this->assertSame(12, $request->fileId);
		$this->assertSame([['text' => 'Jan']], $request->mappedEntities);
		$this->assertSame('dossier', $request->scope());
		$this->assertSame('abc', $request->dossierKey());
	}

	/**
	 * Input the transliterator cannot handle falls back to a plain lower-case trim.
	 *
	 * @return void
	 */
	public function testTextNormaliserFallsBackOnUntransliterableInput(): void {
		// mb_strtolower() substitutes the invalid byte with "?".
		$this->assertSame("abc?", (new TextNormaliser())->normalise(value: "  ABC\xFF  "));
	}

	/**
	 * A non-string value coerces to null; a padded string to its trim.
	 *
	 * @return void
	 */
	public function testStringOrNullRefusesNonStrings(): void {
		$normaliser = new CustomDictionaryPayloadNormaliser();

		$this->assertNull($normaliser->stringOrNull(value: 42));
		$this->assertNull($normaliser->stringOrNull(value: '   '));
		$this->assertSame('x', $normaliser->stringOrNull(value: ' x '));
	}

	/**
	 * The form refusal carries its message and HTTP status.
	 *
	 * @return void
	 */
	public function testFormDocumentRefusedCarriesStatus(): void {
		$refused = new FormDocumentRefused(message: 'No such field', code: 404);

		$this->assertInstanceOf(RuntimeException::class, $refused);
		$this->assertSame('No such field', $refused->getMessage());
		$this->assertSame(404, $refused->getCode());
	}
}
