<?php

/**
 * Unit tests for DocumentTextExtractor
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

use OCA\Filinq\Service\DocumentTextExtractor;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for DocumentTextExtractor
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class DocumentTextExtractorTest extends TestCase {

	/**
	 * @var DocumentTextExtractor
	 */
	private DocumentTextExtractor $extractor;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mockLogger = $this->createMock(LoggerInterface::class);
		$this->extractor = new DocumentTextExtractor($this->mockLogger);

	}//end setUp()

	/**
	 * Test extractTextContent returns content field
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-extract-from-content-field
	 */
	public function testExtractTextContentFromContentField(): void {
		$result = $this->extractor->extractTextContent(['content' => 'Hello world']);
		$this->assertEquals('Hello world', $result);

	}//end testExtractTextContentFromContentField()

	/**
	 * Test extractTextContent returns text field
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-fallback-to-text-field
	 */
	public function testExtractTextContentFromTextField(): void {
		$result = $this->extractor->extractTextContent(['text' => 'Some text']);
		$this->assertEquals('Some text', $result);

	}//end testExtractTextContentFromTextField()

	/**
	 * Test extractTextContent returns description field
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-fallback-to-description-field
	 */
	public function testExtractTextContentFromDescriptionField(): void {
		$result = $this->extractor->extractTextContent(['description' => 'A description']);
		$this->assertEquals('A description', $result);

	}//end testExtractTextContentFromDescriptionField()

	/**
	 * Test extractTextContent returns empty string for no text
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-no-text-content-available
	 */
	public function testExtractTextContentReturnsEmptyForNoText(): void {
		$result = $this->extractor->extractTextContent(['other' => 'data']);
		$this->assertEquals('', $result);

	}//end testExtractTextContentReturnsEmptyForNoText()

	/**
	 * Test extractTextContent returns empty string for non-string content
	 *
	 * @return void
	 */
	public function testExtractTextContentReturnsEmptyForNonString(): void {
		$result = $this->extractor->extractTextContent(['content' => 123]);
		$this->assertEquals('', $result);

	}//end testExtractTextContentReturnsEmptyForNonString()

	/**
	 * Test normalizeDateFields normalizes valid dates
	 *
	 * @return void
	 */
	public function testNormalizeDateFieldsNormalizesValidDates(): void {
		$result = $this->extractor->normalizeDateFields([
			'created' => '2024-01-15',
			'modified' => '2024-06-20T10:30:00+00:00',
		]);

		$this->assertArrayHasKey('created', $result);
		$this->assertArrayHasKey('modified', $result);

	}//end testNormalizeDateFieldsNormalizesValidDates()

	/**
	 * Test normalizeDateFields skips empty fields
	 *
	 * @return void
	 */
	public function testNormalizeDateFieldsSkipsEmptyFields(): void {
		$result = $this->extractor->normalizeDateFields([
			'created' => '',
			'other' => 'value',
		]);

		$this->assertEmpty($result);

	}//end testNormalizeDateFieldsSkipsEmptyFields()

	/**
	 * Test normalizeDateFields handles invalid dates gracefully
	 *
	 * @return void
	 */
	public function testNormalizeDateFieldsHandlesInvalidDates(): void {
		$result = $this->extractor->normalizeDateFields([
			'created' => 'not-a-date',
		]);

		// Invalid date string "not-a-date" will cause an exception, should be skipped.
		$this->assertArrayNotHasKey('created', $result);

	}//end testNormalizeDateFieldsHandlesInvalidDates()

	/**
	 * A written-out date is normalized to ISO 8601.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-normalize-created-date
	 */
	public function testACreatedDateIsNormalizedToIso8601(): void {
		$result = $this->extractor->normalizeDateFields(['created' => 'March 15, 2024']);

		$this->assertSame('2024-03-15T00:00:00+00:00', $result['created']);

	}//end testACreatedDateIsNormalizedToIso8601()

	/**
	 * An unparseable date is skipped and the other date fields are still processed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-unparseable-date-skipped
	 */
	public function testAnUnparseableDateIsSkippedAndTheOthersStillProcessed(): void {
		$result = $this->extractor->normalizeDateFields([
			'date' => 'not a real date',
			'created' => '2024-03-15',
		]);

		$this->assertArrayNotHasKey('date', $result);
		$this->assertSame('2024-03-15T00:00:00+00:00', $result['created']);

	}//end testAnUnparseableDateIsSkippedAndTheOthersStillProcessed()

	/**
	 * Created and modified are normalized independently of each other.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md#scenario-multiple-date-fields-normalized
	 */
	public function testCreatedAndModifiedAreNormalizedIndependently(): void {
		$result = $this->extractor->normalizeDateFields([
			'created' => '2024-01-15',
			'modified' => '2024-06-20T10:30:00+00:00',
		]);

		$this->assertSame('2024-01-15T00:00:00+00:00', $result['created']);
		$this->assertSame('2024-06-20T10:30:00+00:00', $result['modified']);

	}//end testCreatedAndModifiedAreNormalizedIndependently()
}//end class
