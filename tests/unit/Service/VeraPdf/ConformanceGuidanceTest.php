<?php

/**
 * Unit tests for ConformanceGuidance: which advice a failed conformance report carries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\VeraPdf
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/verapdf-validation/spec.md#requirement-font-embedding-is-verified-and-remediation-guidance-is-attached-req-ddvpv-003
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\VeraPdf;

use OCA\Filinq\Service\VeraPdf\ConformanceGuidance;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Filinq\Service\VeraPdf\ConformanceGuidance
 */
class ConformanceGuidanceTest extends TestCase {

	/**
	 * A font failure on a document Filinq rendered itself advises regenerating it through Filinq.
	 *
	 * Scenario: Filinq-rendered artifact advises regeneration.
	 *
	 * @spec openspec/specs/verapdf-validation/spec.md#requirement-font-embedding-is-verified-and-remediation-guidance-is-attached-req-ddvpv-003
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verapdf-validation/spec.md#scenario-filinq-rendered-artifact-advises-regeneration
	 */
	public function testAFontFailureOnARenderedDocumentAdvisesRegeneration(): void {
		$guidance = new ConformanceGuidance();

		foreach ([['onlyFontRulesFailed' => true], ['fontsNotEmbedded' => ['Arial']]] as $font) {
			$verdict = ['compliant' => false] + $font;

			$this->assertSame(ConformanceGuidance::REGENERATE, $guidance->for(verdict: $verdict, origin: ConformanceGuidance::ORIGIN_RENDERED));
			$this->assertSame(ConformanceGuidance::RECONVERT_FROM_SOURCE, $guidance->for(verdict: $verdict, origin: ConformanceGuidance::ORIGIN_IMPORTED));
		}
	}//end testAFontFailureOnARenderedDocumentAdvisesRegeneration()

	/**
	 * A font failure decides the advice even beside other failed rules.
	 *
	 * @return void
	 */
	public function testAFontFailureBesideOtherFailuresStillAdvisesRegeneration(): void {
		$verdict = ['compliant' => false, 'onlyFontRulesFailed' => false, 'fontsNotEmbedded' => ['Arial']];

		$this->assertSame(ConformanceGuidance::REGENERATE, (new ConformanceGuidance())->for(verdict: $verdict, origin: ConformanceGuidance::ORIGIN_RENDERED));
	}//end testAFontFailureBesideOtherFailuresStillAdvisesRegeneration()

	/**
	 * A compliant report has no advice and a rule failure without fonts points to the rules.
	 *
	 * @return void
	 */
	public function testCompliantNeedsNoAdviceAndRuleFailuresPointToTheRules(): void {
		$guidance = new ConformanceGuidance();

		$this->assertSame(ConformanceGuidance::NONE, $guidance->for(verdict: ['compliant' => true, 'fontsNotEmbedded' => ['Arial']], origin: ConformanceGuidance::ORIGIN_RENDERED));
		$this->assertSame(ConformanceGuidance::RULE_REFERENCES, $guidance->for(verdict: ['compliant' => false], origin: ConformanceGuidance::ORIGIN_RENDERED));
		$this->assertSame(ConformanceGuidance::RULE_REFERENCES, $guidance->for(verdict: [], origin: ConformanceGuidance::ORIGIN_IMPORTED));
	}//end testCompliantNeedsNoAdviceAndRuleFailuresPointToTheRules()

	/**
	 * A PDF Filinq wrote reads as rendered, unless its failing font sits on an imported page.
	 *
	 * @return void
	 */
	public function testOriginReadsTheCreatorAndTheImportedPageFlag(): void {
		$guidance = new ConformanceGuidance();
		$info     = "%PDF-1.7\n<< /Creator (Filinq 1.0) >>";
		$xmp      = '<xmp:CreatorTool>Filinq 1.0</xmp:CreatorTool>';

		$this->assertSame(ConformanceGuidance::ORIGIN_RENDERED, $guidance->originOf(bytes: $info, verdict: []));
		$this->assertSame(ConformanceGuidance::ORIGIN_RENDERED, $guidance->originOf(bytes: $xmp, verdict: []));
		$this->assertSame(ConformanceGuidance::ORIGIN_IMPORTED, $guidance->originOf(bytes: $info, verdict: ['fontsInImportedPages' => true]));
		$this->assertSame(ConformanceGuidance::ORIGIN_IMPORTED, $guidance->originOf(bytes: "%PDF-1.7\n<< /Creator (Word) >>", verdict: []));
	}//end testOriginReadsTheCreatorAndTheImportedPageFlag()
}//end class
