<?php

/**
 * Unit tests for LanguageClassifier
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\LanguageClassifier;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for LanguageClassifier
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class LanguageClassifierTest extends TestCase {

	/**
	 * The LanguageClassifier instance being tested
	 *
	 * @var LanguageClassifier
	 */
	private LanguageClassifier $classifier;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->classifier = new LanguageClassifier();

	}//end setUp()

	/**
	 * Test Dutch language detection
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-detect-dutch-document
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-language-detection-threshold
	 */
	public function testDetectDutchLanguage(): void {
		$text = 'Dit is de tekst van het document en het bevat de woorden van de Nederlandse taal met een paar van de meest voorkomende woorden';
		$result = $this->classifier->detectLanguage($text);
		$this->assertEquals('nl', $result);

	}//end testDetectDutchLanguage()

	/**
	 * Test English language detection
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-detect-english-document
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-language-detection-threshold
	 */
	public function testDetectEnglishLanguage(): void {
		$text = 'The document is a report that have been written in the English language and it is a document of the company';
		$result = $this->classifier->detectLanguage($text);
		$this->assertEquals('en', $result);

	}//end testDetectEnglishLanguage()

	/**
	 * Test null returned for insufficient text
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-insufficient-text-for-detection
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-language-detection-threshold
	 */
	public function testDetectNullForInsufficientText(): void {
		$text = 'Hello world';
		$result = $this->classifier->detectLanguage($text);
		$this->assertNull($result);

	}//end testDetectNullForInsufficientText()

	/**
	 * Test topic classification for legal content
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-classify-a-legal-document
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-topic-classification-scoring
	 */
	public function testClassifyLegalTopic(): void {
		$text = 'This contract is a legal agreement between the parties and the court shall judge any disputes under the law';
		$result = $this->classifier->classifyTopic($text);
		$this->assertEquals('legal', $result);

	}//end testClassifyLegalTopic()

	/**
	 * Test topic classification for financial content
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-classify-a-financial-document
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-topic-classification-scoring
	 */
	public function testClassifyFinancialTopic(): void {
		$text = 'The invoice for the payment was sent and the budget shows the financial account balance with money';
		$result = $this->classifier->classifyTopic($text);
		$this->assertEquals('financial', $result);

	}//end testClassifyFinancialTopic()

	/**
	 * Test topic classification returns null for unclassifiable content
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-no-matching-topic
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-topic-classification-scoring
	 */
	public function testClassifyTopicReturnsNullForUnknown(): void {
		$text = 'Lorem ipsum dolor sit amet';
		$result = $this->classifier->classifyTopic($text);
		$this->assertNull($result);

	}//end testClassifyTopicReturnsNullForUnknown()

	/**
	 * The topic with the highest score wins.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-highest-score-wins
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-topic-classification-scoring
	 */
	public function testTheHighestScoringTopicWins(): void {
		$text = 'The contract and the agreement and the court and the law and the legal clause, plus one invoice and a payment and the budget';
		$this->assertSame('legal', $this->classifier->classifyTopic($text));

	}//end testTheHighestScoringTopicWins()

	/**
	 * A text of the given number of Dutch and English words, none of them part of the other list.
	 *
	 * @param int $dutch   How many padded Dutch words.
	 * @param int $english How many padded English words.
	 *
	 * @return string
	 */
	private function words(int $dutch, int $english): string {
		$parts = array_merge(array_fill(0, $dutch, 'de'), array_fill(0, $english, 'the'));

		return ' ' . implode(' xx ', $parts) . ' ';

	}//end words()

	/**
	 * Dutch needs more than five matches and more than English; English needs more than five; else nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-language-detection-threshold
	 */
	public function testTheLanguageThresholdIsMoreThanFiveMatches(): void {
		$this->assertSame(5, $this->classifier->countWordOccurrences(text: $this->words(dutch: 5, english: 0), words: LanguageClassifier::DUTCH_WORDS));

		$this->assertNull($this->classifier->detectLanguage($this->words(dutch: 5, english: 0)), 'five Dutch matches are not enough');
		$this->assertSame('nl', $this->classifier->detectLanguage($this->words(dutch: 6, english: 0)));
		$this->assertNull($this->classifier->detectLanguage($this->words(dutch: 0, english: 5)), 'five English matches are not enough');
		$this->assertSame('en', $this->classifier->detectLanguage($this->words(dutch: 0, english: 6)));

	}//end testTheLanguageThresholdIsMoreThanFiveMatches()

	/**
	 * Dutch has to beat English, not just pass five; when it does not, English wins if it passes five.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-language-detection-threshold
	 */
	public function testDutchHasToBeatEnglishToWin(): void {
		$this->assertSame('nl', $this->classifier->detectLanguage($this->words(dutch: 8, english: 7)));
		$this->assertSame('en', $this->classifier->detectLanguage($this->words(dutch: 7, english: 7)), 'a tie is not Dutch');
		$this->assertSame('en', $this->classifier->detectLanguage($this->words(dutch: 6, english: 9)));
		$this->assertNull($this->classifier->detectLanguage($this->words(dutch: 4, english: 3)), 'neither passes five');

	}//end testDutchHasToBeatEnglishToWin()

	/**
	 * A word counts only when a space stands on both sides of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-word-occurrence-helper-requires-word-boundaries
	 */
	public function testAWordCountsOnlyBetweenSpaces(): void {
		$this->assertSame(1, $this->classifier->countWordOccurrences(text: ' the theater ', words: ['the']), '"the" inside "theater" is not counted');
		$this->assertSame(0, $this->classifier->countWordOccurrences(text: 'the cat', words: ['the']), 'a word at the very start has no space before it');
		$this->assertSame(3, $this->classifier->countWordOccurrences(text: ' the be to ', words: ['the', 'be', 'to']), 'the total runs across the list');

	}//end testAWordCountsOnlyBetweenSpaces()

	/**
	 * With equal non-zero scores the first topic in the list wins, as array_search over the maximum gives.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-topic-classification-scoring
	 */
	public function testATieGoesToTheFirstTopic(): void {
		$this->assertSame('legal', $this->classifier->classifyTopic(' the contract and an invoice '));
		$text = ' the invoice and a patient and an invoice ';
		$this->assertSame('financial', $this->classifier->classifyTopic($text), 'two financial matches beat one medical');

	}//end testATieGoesToTheFirstTopic()

	/**
	 * The vocabularies live in the classifier; the analysis and enrichment services define none of their own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-classifier-owns-the-word-lists
	 */
	public function testTheClassifierOwnsTheWordLists(): void {
		$this->assertNotEmpty(LanguageClassifier::DUTCH_WORDS);
		$this->assertNotEmpty(LanguageClassifier::ENGLISH_WORDS);

		foreach (['TextAnalysisService', 'MetadataService'] as $service) {
			$source = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Service/' . $service . '.php');
			$this->assertDoesNotMatchRegularExpression(
				'/const\s+(DUTCH_WORDS|ENGLISH_WORDS|TOPIC_KEYWORDS)\s*=/',
				$source,
				$service . ' must not redefine the vocabularies'
			);
		}

	}//end testTheClassifierOwnsTheWordLists()
}//end class
