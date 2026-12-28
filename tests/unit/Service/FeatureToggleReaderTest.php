<?php

/**
 * Unit tests for the Service feature toggle reader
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

use OCA\Filinq\Service\ConfidentialityLabelService;
use OCA\Filinq\Service\Support\FeatureToggleReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the feature toggle reader
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(FeatureToggleReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Support\AppConfigFlag::class)]
class FeatureToggleReaderTest extends TestCase {

	/**
	 * Build a reader over an in-memory app config.
	 *
	 * @param array<string,string> $stored The stored values by key.
	 *
	 * @return FeatureToggleReader
	 */
	private function reader(array $stored): FeatureToggleReader {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($app === 'filinq' && array_key_exists($key, $stored) === true) ? $stored[$key] : $default
		);
		$config->method('getValueBool')->willReturn(false);
		return new FeatureToggleReader($config, 'filinq');
	}//end reader()

	/**
	 * Nothing stored reads as the documented defaults.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$read = $this->reader([])->read();

		$this->assertSame(28, $read['publication_objection_period_days']);
		$this->assertTrue($read['enable_language_detection']);
		$this->assertTrue($read['enable_inbound_classification']);
		$this->assertFalse($read['signing_enabled']);
		$this->assertSame('native', $read['signing_provider']);
		$this->assertSame('SES', $read['signing_default_level']);
		$this->assertFalse($read['libresign_qualified']);
		$this->assertSame(30, $read['signing_request_expiry_days']);
		$this->assertSame('16', $read['signing_guardian_consent_age']);
		$this->assertSame('pdf-only', $read['filinq.anonymisation.default_output_format']);
		$this->assertSame('enforced', $read['filinq.review.checked_gate']);
		$this->assertSame(0.85, $read['filinq.review.certain_from']);
		$this->assertSame('0.9', $read['extraction_unattended_threshold']);
		$this->assertSame('woo', $read['redaction_four_eyes']);
		$this->assertTrue($read['ocr_enabled']);
		$this->assertSame('nld+eng', $read['ocr_languages']);
		$this->assertSame(300, $read['ocr_dpi']);
		$this->assertTrue($read['ocr_on_arrival']);
		$this->assertFalse($read['intake.brp_lookup_enabled']);
		$this->assertSame([], $read['pseudonymisation_restore_allowed_groups']);
		$this->assertSame([], $read['legal_hold_authority_groups']);
	}//end testDefaults()

	/**
	 * Stored values are cast to the type of their toggle.
	 *
	 * @return void
	 */
	public function testStoredValuesAreTyped(): void {
		$read = $this->reader(
			[
				'publication_objection_period_days' => '14',
				'enable_language_detection'         => '0',
				'enable_inbound_classification'     => '0',
				'signing_enabled'                   => '1',
				'filinq.review.certain_from'        => '0.5',
				'ocr_enabled'                       => '0',
				'ocr_languages'                     => 'eng',
				'ocr_dpi'                           => '150',
				'ocr_on_arrival'                    => '0',
				'intake.brp_lookup_enabled'         => '1',
				'legal_hold_authority_groups'       => '["a", 3, "b"]',
				'pseudonymisation_restore_allowed_groups' => 'not json',
			]
		)->read();

		$this->assertSame(14, $read['publication_objection_period_days']);
		$this->assertFalse($read['enable_language_detection']);
		$this->assertFalse($read['enable_inbound_classification']);
		$this->assertTrue($read['signing_enabled']);
		$this->assertSame(0.5, $read['filinq.review.certain_from']);
		$this->assertFalse($read['ocr_enabled']);
		$this->assertSame('eng', $read['ocr_languages']);
		$this->assertSame(150, $read['ocr_dpi']);
		$this->assertFalse($read['ocr_on_arrival']);
		$this->assertTrue($read['intake.brp_lookup_enabled']);
		$this->assertSame(['a', 'b'], $read['legal_hold_authority_groups']);
		$this->assertSame([], $read['pseudonymisation_restore_allowed_groups']);
	}//end testStoredValuesAreTyped()

	/**
	 * Inbound classification stays on for any value but an explicit zero.
	 *
	 * @return void
	 */
	public function testInboundClassificationOnlyOffForZero(): void {
		$this->assertTrue($this->reader(['enable_inbound_classification' => 'x'])->read()['enable_inbound_classification']);
		$this->assertFalse($this->reader(['enable_inbound_classification' => '0'])->read()['enable_inbound_classification']);
	}//end testInboundClassificationOnlyOffForZero()

	/**
	 * The confidentiality vocabulary falls back to the seeded default when unset, empty or undecodable.
	 *
	 * @return void
	 */
	public function testConfidentialityVocabularyFallsBack(): void {
		$key = ConfidentialityLabelService::VOCABULARY_KEY;
		foreach ([[], [$key => '[]'], [$key => 'nope'], [$key => '"str"']] as $stored) {
			$this->assertSame(ConfidentialityLabelService::DEFAULT_VOCABULARY, $this->reader($stored)->confidentiality()[$key]);
		}
	}//end testConfidentialityVocabularyFallsBack()

	/**
	 * A stored vocabulary and the prioritise flag are read as stored.
	 *
	 * @return void
	 */
	public function testConfidentialityReadsStoredValues(): void {
		$key  = ConfidentialityLabelService::VOCABULARY_KEY;
		$flag = 'filinq.confidentiality.prioritise_analysis';

		$on = $this->reader([$key => '{"geheim":"high"}', $flag => 'Yes'])->confidentiality();
		$this->assertSame(['geheim' => 'high'], $on[$key]);
		$this->assertTrue($on[$flag]);

		$this->assertFalse($this->reader([$flag => 'off'])->confidentiality()[$flag]);
		$this->assertFalse($this->reader([])->confidentiality()[$flag]);
	}//end testConfidentialityReadsStoredValues()
}//end class
