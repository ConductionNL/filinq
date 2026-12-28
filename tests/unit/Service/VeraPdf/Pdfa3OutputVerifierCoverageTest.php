<?php

/**
 * Pdfa3OutputVerifier over a mocked conformance service: a verdict that
 * could not be stored on the source file is logged, and the verdict still holds.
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
 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-2.5
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\VeraPdf;

use OCA\Filinq\Service\VeraPdf\ConformanceService;
use OCA\Filinq\Service\VeraPdf\Pdfa3OutputVerifier;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pdfa3OutputVerifier, the verdict-storage warning.
 */
#[CoversClass(Pdfa3OutputVerifier::class)]
class Pdfa3OutputVerifierCoverageTest extends TestCase {

	/**
	 * A verifier over a conformance service answering the given report.
	 *
	 * @param array<string, mixed> $report The report checkConversion() answers.
	 * @param LoggerInterface      $logger The logger.
	 *
	 * @return Pdfa3OutputVerifier
	 */
	private function verifier(array $report, LoggerInterface $logger): Pdfa3OutputVerifier {
		$conformance = $this->createMock(ConformanceService::class);
		$conformance->method('isAvailable')->willReturn(true);
		$conformance->method('checkConversion')->willReturn($report);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);

		return new Pdfa3OutputVerifier($conformance, $config, $logger);

	}//end verifier()

	/**
	 * A compliant verdict that could not be stored on its source file is logged, and still verified.
	 *
	 * @return void
	 */
	public function testAnUnstoredVerdictIsLoggedAndStillHolds(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[Pdfa3OutputVerifier] the conversion verdict could not be stored',
			['fileId' => 42]
		);

		$verdict = $this->verifier(report: ['compliant' => true, 'stored' => false], logger: $logger)
			->verify(bytes: '%PDF-1.7', origin: 'rendered', sourceFileId: 42);

		$this->assertSame(Pdfa3OutputVerifier::VERIFIED, $verdict);

	}//end testAnUnstoredVerdictIsLoggedAndStillHolds()

	/**
	 * Without a source file there is nothing to store the verdict on, so no warning.
	 *
	 * @return void
	 */
	public function testWithoutASourceFileNothingIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$verdict = $this->verifier(report: ['compliant' => true, 'stored' => false], logger: $logger)
			->verify(bytes: '%PDF-1.7', origin: 'rendered', sourceFileId: null);

		$this->assertSame(Pdfa3OutputVerifier::VERIFIED, $verdict);

	}//end testWithoutASourceFileNothingIsLogged()
}//end class
