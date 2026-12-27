<?php

/**
 * Unit tests for TextAnalysisService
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

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\LanguageClassifier;
use OCA\Filinq\Service\TextAnalysisService;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for TextAnalysisService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class TextAnalysisServiceTest extends TestCase {

	/**
	 * The TextAnalysisService instance being tested
	 *
	 * @var TextAnalysisService
	 */
	private TextAnalysisService $service;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$classifier = new LanguageClassifier();
		$this->service = new TextAnalysisService($classifier);

	}//end setUp()

	/**
	 * Test keyword extraction returns top keywords
	 *
	 * @return void
	 */
	public function testExtractKeywordsReturnsTopKeywords(): void {
		$text = 'document processing document analysis document report analysis report';
		$result = $this->service->extractKeywords($text);

		$this->assertIsArray($result);
		$this->assertNotEmpty($result);
		$this->assertContains('document', $result);

	}//end testExtractKeywordsReturnsTopKeywords()

	/**
	 * Test keyword extraction removes stop words
	 *
	 * @return void
	 */
	public function testExtractKeywordsRemovesStopWords(): void {
		$text = 'the document is a good report for the analysis of the data';
		$result = $this->service->extractKeywords($text);

		$this->assertNotContains('the', $result);
		$this->assertNotContains('is', $result);
		$this->assertNotContains('a', $result);

	}//end testExtractKeywordsRemovesStopWords()

	/**
	 * Test keyword extraction drops every English and Dutch stop word, and
	 * keeps words that only look common.
	 *
	 * @return void
	 */
	public function testExtractKeywordsDropsTheWholeStopList(): void {
		$stop = 'the be to of and a in that have it de het een en van is zijn op voor met for not on with he as you do at';
		$result = $this->service->extractKeywords($stop . ' archive archive was');

		$this->assertSame(['archive', 'was'], $result);

	}//end testExtractKeywordsDropsTheWholeStopList()

	/**
	 * Test keyword extraction limits to 10 results
	 *
	 * @return void
	 */
	public function testExtractKeywordsLimitsToTen(): void {
		$text = 'one two three four five six seven eight nine ten eleven twelve thirteen';
		$result = $this->service->extractKeywords($text);

		$this->assertLessThanOrEqual(10, count($result));

	}//end testExtractKeywordsLimitsToTen()

	/**
	 * Test document type standardization for known types
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-standardize-docx-to-word
	 */
	public function testStandardizeDocumentTypeKnownTypes(): void {
		$this->assertEquals('word', $this->service->standardizeDocumentType('doc'));
		$this->assertEquals('word', $this->service->standardizeDocumentType('docx'));
		$this->assertEquals('spreadsheet', $this->service->standardizeDocumentType('xlsx'));
		$this->assertEquals('presentation', $this->service->standardizeDocumentType('pptx'));
		$this->assertEquals('pdf', $this->service->standardizeDocumentType('PDF'));
		$this->assertEquals('image', $this->service->standardizeDocumentType('jpg'));
		$this->assertEquals('text', $this->service->standardizeDocumentType('txt'));

	}//end testStandardizeDocumentTypeKnownTypes()

	/**
	 * Test document type standardization returns original for unknown types
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-unknown-type-passed-through
	 */
	public function testStandardizeDocumentTypeUnknown(): void {
		$this->assertEquals('unknown', $this->service->standardizeDocumentType('unknown'));
		$this->assertEquals('custom', $this->service->standardizeDocumentType('  custom  '));

	}//end testStandardizeDocumentTypeUnknown()

	/**
	 * Test language detection delegates to LanguageClassifier
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-classifier-owns-the-word-lists
	 */
	public function testDetectLanguageDelegatesToClassifier(): void {
		$text = 'Dit is de tekst van het document en het bevat de woorden van de Nederlandse taal';
		$result = $this->service->detectLanguage($text);
		$this->assertEquals('nl', $result);

	}//end testDetectLanguageDelegatesToClassifier()

	/**
	 * Test topic classification delegates to LanguageClassifier
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-classifier-owns-the-word-lists
	 */
	public function testClassifyTopicDelegatesToClassifier(): void {
		$text = 'The patient needs a diagnosis and medical treatment from the doctor for health';
		$result = $this->service->classifyTopic($text);
		$this->assertEquals('medical', $result);

	}//end testClassifyTopicDelegatesToClassifier()

	/**
	 * Test word occurrence counting
	 *
	 * @return void
	 */
	public function testCountWordOccurrences(): void {
		$text = ' hello world hello there hello again ';
		$count = $this->service->countWordOccurrences($text, ['hello']);
		$this->assertEquals(3, $count);

	}//end testCountWordOccurrences()

	/**
	 * Keywords come back ordered by how often they occur.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-keywords-ranked-by-frequency
	 */
	public function testKeywordsAreRankedByFrequency(): void {
		$text = str_repeat('budget ', 15) . str_repeat('plan ', 8) . 'agenda';
		$result = $this->service->extractKeywords($text);

		$this->assertSame(['budget', 'plan', 'agenda'], $result);

	}//end testKeywordsAreRankedByFrequency()

	/**
	 * A legal text yields its frequent terms and none of the stop words.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-extract-keywords-from-a-legal-document
	 */
	public function testKeywordsOfALegalDocumentSkipStopWords(): void {
		$text = 'the contract binds the party to the obligation and de party krijgt het contract en de obligation contract contract party';
		$result = $this->service->extractKeywords($text);

		$this->assertSame('contract', $result[0]);
		$this->assertContains('party', $result);
		$this->assertContains('obligation', $result);
		$this->assertSame([], array_intersect($result, ['the', 'to', 'and', 'de', 'het', 'en']));

	}//end testKeywordsOfALegalDocumentSkipStopWords()

	/**
	 * Fifty distinct words give exactly ten keywords, the most frequent first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-maximum-10-keywords
	 */
	public function testFiftyDistinctWordsGiveExactlyTenKeywords(): void {
		$words = [];
		for ($i = 1; $i <= 50; $i++) {
			$words[] = 'term' . chr(97 + intdiv($i - 1, 26)) . chr(97 + (($i - 1) % 26));
		}

		// The first word occurs three times so it must lead the ten.
		$result = $this->service->extractKeywords(implode(' ', $words) . ' ' . $words[0] . ' ' . $words[0]);

		$this->assertCount(10, $result);
		$this->assertSame($words[0], $result[0]);

	}//end testFiftyDistinctWordsGiveExactlyTenKeywords()

	/**
	 * Every spreadsheet extension and name maps to "spreadsheet".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-map-spreadsheet-extensions
	 */
	public function testSpreadsheetExtensionsMapToSpreadsheet(): void {
		foreach (['xls', 'xlsx', 'excel'] as $type) {
			$this->assertSame('spreadsheet', $this->service->standardizeDocumentType($type), $type);
		}

	}//end testSpreadsheetExtensionsMapToSpreadsheet()
}//end class
