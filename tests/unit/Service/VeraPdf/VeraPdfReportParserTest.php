<?php

/**
 * Unit tests for VeraPdfReportParser: reports without a verdict and profiles without a flavour.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\VeraPdf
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

namespace OCA\Filinq\Tests\Unit\Service\VeraPdf;

use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Service\VeraPdf\VeraPdfReportParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A report is refused unless it carries a verdict; an unknown profile names no flavour.
 */
#[CoversClass(VeraPdfReportParser::class)]
#[UsesClass(VeraPdfException::class)]
class VeraPdfReportParserTest extends TestCase {

	/**
	 * Output that is not a report, and a report whose job has no verdict, are both refused.
	 *
	 * @return void
	 */
	public function testReportsWithoutAVerdictAreRefused(): void {
		$messages = [];
		$outputs = [
			'Exception in thread main',
			(string) json_encode(['report' => ['jobs' => [['validationResult' => [['profileName' => 'PDF/A-3b']]]]]]),
		];
		foreach ($outputs as $output) {
			try {
				(new VeraPdfReportParser())->parse($output);
				$this->fail('No verdict was accepted.');
			} catch (VeraPdfException $e) {
				$messages[] = $e->getMessage();
			}
		}

		$this->assertSame(['veraPDF did not print a report.', 'The veraPDF report has no verdict.'], $messages);
	}

	/**
	 * A job veraPDF could not run names the reason it gave.
	 *
	 * @return void
	 */
	public function testAJobThatCouldNotRunNamesItsException(): void {
		$report = ['report' => ['jobs' => [['taskException' => ['exception' => 'encrypted']]]]];

		try {
			(new VeraPdfReportParser())->parse((string) json_encode($report));
			$this->fail('A failed job was accepted.');
		} catch (VeraPdfException $e) {
			$this->assertSame('veraPDF could not read the document: encrypted', $e->getMessage());
		}
	}

	/**
	 * A profile name that names neither PDF/A nor PDF/UA has an empty flavour.
	 *
	 * @return void
	 */
	public function testAnUnknownProfileHasNoFlavour(): void {
		$report = ['report' => ['jobs' => [['validationResult' => ['profileName' => 'WCAG 2.2 Machine', 'compliant' => true]]]]];

		$verdict = (new VeraPdfReportParser())->parse((string) json_encode($report));

		$this->assertSame('', $verdict['flavour']);
		$this->assertTrue($verdict['compliant']);
		$this->assertSame('veraPDF', $verdict['validatorVersion']);
	}
}
