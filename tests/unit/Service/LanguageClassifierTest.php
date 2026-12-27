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
	 */
	public function testTheHighestScoringTopicWins(): void {
		$text = 'The contract and the agreement and the court and the law and the legal clause, plus one invoice and a payment and the budget';
		$this->assertSame('legal', $this->classifier->classifyTopic($text));

	}//end testTheHighestScoringTopicWins()
}//end class
